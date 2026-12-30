<?php
declare(strict_types=1);

/**
 * Payment auto-credit is intentionally fail-closed. Configure the exact SMS
 * sender IDs reported by Android using the AUTORECHARGE_*_SENDER variables.
 * Values may be comma-separated when the provider uses more than one sender.
 */
function jm_sms_sender_key(string $sender): string {
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]+/', '', trim($sender)));
}

function jm_sms_expected_sender(string $method, ?PDO $pdo = null): array {
    $variables = [
        'bkash_personal' => 'AUTORECHARGE_BKASH_PERSONAL_SENDER',
        'bkash_merchant' => 'AUTORECHARGE_BKASH_MERCHANT_SENDER',
        'nagad' => 'AUTORECHARGE_NAGAD_SENDER',
        'rocket' => 'AUTORECHARGE_ROCKET_SENDER',
    ];
    $variable = $variables[$method] ?? '';
    if ($variable === '') return [];
    $configured = (string)getenv($variable);
    if ($configured === '' && $pdo instanceof PDO) {
        $setting = $pdo->prepare('SELECT value FROM tbl_appconfig WHERE setting=? LIMIT 1');
        $setting->execute(['sms_gateway_'.$method.'_senders']);
        $configured = (string)($setting->fetchColumn() ?: '');
    }
    // The user confirmed the Android-originating Sender/From value is exactly
    // `bKash`. Always include it for bKash Personal, while preserving any
    // additional operator-configured sender variants. Other providers remain opt-in.
    if ($method === 'bkash_personal') $configured = trim($configured . ',bKash', ',');
    if ($configured === '') return [];
    $senders = [];
    foreach (preg_split('/[,;\n]+/', $configured) ?: [] as $sender) {
        $key = jm_sms_sender_key($sender);
        if ($key !== '') $senders[] = $key;
    }
    return array_values(array_unique($senders));
}

function jm_sms_sender_is_expected(string $sender, array $expected): bool {
    $key = jm_sms_sender_key($sender);
    return $key !== '' && in_array($key, $expected, true);
}

/** Parse only the documented provider SMS formats; never infer a transaction. */
function jm_sms_parse_payment(string $message, string $method): ?array {
    $message = trim($message);
    if ($message === '' || strlen($message) > 2048) return null;

    $common = [
        'gateway' => '',
        'username' => '',
        'amount' => 0,
        'sender' => '',
        'trxid' => '',
        'raw_sms' => $message,
    ];

    if ($method === 'bkash_personal' && preg_match(
        '/\AYou\s+have\s+received\s+Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s+from\s+([0-9]{10,15})\.?\s*Ref\s+([A-Za-z0-9_-]+)\.?\s*Fee\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\.?\s*Balance\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\.?\s*TrxID\s*([A-Za-z0-9]{6,40})\.?(?:\s+at\s+[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2})?\s*\z/i',
        $message, $m
    )) {
        return array_merge($common, [
            'gateway' => 'bKash',
            'username' => trim($m[3]),
            'amount' => round((float)str_replace(',', '', $m[1]), 2),
            'sender' => trim($m[2]),
            'trxid' => trim($m[4]),
        ]);
    }

    if ($method === 'bkash_merchant' && preg_match(
        '/\AYou\s+have\s+received\s+payment\s+Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s+from\s+([0-9Xx+]{8,18})\.?\s*Ref\s+([A-Za-z0-9._-]+)\.?\s*Fee\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\.?\s*Balance\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\.?\s*TrxID\s*([A-Za-z0-9]{6,40})(?:\s+at\s+[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2})?\s*\z/i',
        $message, $m
    )) {
        return array_merge($common, [
            'gateway' => 'bKash Merchant',
            'username' => rtrim(trim($m[3]), '.'),
            'amount' => round((float)str_replace(',', '', $m[1]), 2),
            'sender' => trim($m[2]),
            'trxid' => trim($m[4]),
        ]);
    }

    if ($method === 'nagad' && preg_match(
        '/\AMoney\s+Received\.?\s*Amount:?\s*Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s*Sender:?\s*([0-9]{10,15})\s*Ref:?\s*([A-Za-z0-9._\/-]+)\s*(?:TxnID|TrxID):?\s*([A-Za-z0-9]{6,40})\s*Balance:?\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\s*[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2}\z/i',
        $message, $m
    )) {
        $ref = trim($m[3]);
        return array_merge($common, [
            'gateway' => 'Nagad',
            'username' => in_array(strtoupper($ref), ['N/A', 'NA'], true) ? '' : $ref,
            'amount' => round((float)str_replace(',', '', $m[1]), 2),
            'sender' => trim($m[2]),
            'trxid' => trim($m[4]),
        ]);
    }

    if ($method === 'nagad' && preg_match(
        '/\AReceived\s+Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s+from\s+([0-9]{10,15})\.?\s*TrxID:?\s*([A-Za-z0-9]{6,40})\.?\s*(?:Balance:?\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\.?)?\s*(?:Date:?\s*[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\.?)?\s*\z/i',
        $message, $m
    )) {
        return array_merge($common, [
            'gateway' => 'Nagad',
            'username' => '',
            'amount' => round((float)str_replace(',', '', $m[1]), 2),
            'sender' => trim($m[2]),
            'trxid' => trim($m[3]),
        ]);
    }

    return null;
}

/** Strict parser for the supplied bKash Personal Send Money sample. */
function jm_sms_parse_send_money_bkash_personal(string $message): ?array {
    $message=trim($message); if($message===''||strlen($message)>2048)return null;
    $re='/\AYou\s+have\s+received\s+Tk\s*([0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)\s+from\s+([0-9]{10,15})\.?\s*Ref\s+([A-Za-z0-9_.-]{2,64}?)\.?\s*Fee\s+Tk\s*[0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?\.?\s*Balance\s+Tk\s*[0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?\.?\s*TrxID\s+([A-Za-z0-9]{6,40})(?:\s+at\s+[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2})?\s*\z/i';
    if(!preg_match($re,$message,$m))return null;
    $amount=round((float)str_replace(',','',$m[1]),2); if($amount<=0||$amount>1000000)return null;
    return ['gateway'=>'bkash_personal','amount'=>$amount,'sender'=>trim($m[2]),'username'=>trim($m[3]),'trxid'=>trim($m[4]),'raw_sms'=>$message];
}

function jm_sms_rate_limit_exceeded(int $recentCount, int $newCount): bool {
    return $recentCount < 0 || $newCount < 0 || ($recentCount + $newCount) > 120;
}

function jm_sms_gateway_key(string $method): string {
    $key = strtolower((string)preg_replace('/[^a-z0-9]+/i', '', trim($method)));
    if (strpos($key, 'bkash') !== false) return 'bkash';
    if (strpos($key, 'nagad') !== false) return 'nagad';
    if (strpos($key, 'rocket') !== false || strpos($key, 'dbbl') !== false) return 'rocket';
    return $key !== '' ? $key : 'unknown';
}

function jm_sms_reserve_payment_receipt(PDO $pdo, string $method, string $trxid, string $deviceId, int $localId): bool {
    try {
        $reserve = $pdo->prepare(
            "INSERT INTO tbl_mobile_payment_receipts
             (payment_method,gateway_key,transaction_id,device_id,local_id,status,created_at)
             VALUES (?,?,?,?,?,'processing',CURRENT_TIMESTAMP)"
        );
        $reserve->execute([$method, jm_sms_gateway_key($method), $trxid, $deviceId, $localId]);
        return true;
    } catch (PDOException $error) {
        $mysqlCode = (int)($error->errorInfo[1] ?? 0);
        if ((string)$error->getCode() === '23000' || $mysqlCode === 1062 || $mysqlCode === 19) {
            // A receipt explicitly marked failed can be safely retried for the
            // same device/local SMS. Review/processing/credited receipts remain
            // locked to prevent a second wallet credit after an uncertain result.
            $existing = $pdo->prepare('SELECT device_id,local_id,status FROM tbl_mobile_payment_receipts WHERE gateway_key=? AND transaction_id=? LIMIT 1');
            $existing->execute([jm_sms_gateway_key($method), $trxid]);
            $row = $existing->fetch(PDO::FETCH_ASSOC);
            if ($row && (string)$row['device_id'] === $deviceId && (int)$row['local_id'] === $localId && (string)$row['status'] === 'failed') {
                $retry = $pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='processing',outcome_message='Automatic retry in progress',completed_at=NULL WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=? AND status='failed'");
                $retry->execute([jm_sms_gateway_key($method), $trxid, $deviceId, $localId]);
                return $retry->rowCount() === 1;
            }
            return false;
        }
        throw $error;
    }
}

/** Credit the complete SMS amount to the customer wallet, then renew only the
 * currently active package when the resulting wallet can cover its full price. */
function jm_sms_credit_customer_wallet_and_renew(PDO $pdo,string $method,array $payment,string $sms,string $deviceId,int $localId,array $device): ?string {
    // Admin-owned receiver SIMs must never auto-credit a reseller-owned customer by username reference.
    // Funds received by the admin are handled outside reseller/customer wallets.
    if (($device["owner_type"] ?? "admin") === "admin") return null;
    $reference=strtolower(trim((string)($payment['username']??'')));
    $amount=round((float)($payment['amount']??0),2);
    $trxid=trim((string)($payment['trxid']??''));
    $sender=trim((string)($payment['sender']??''));
    if($reference==='' || str_ends_with($reference,'.reseller')) return null;
    if($amount<=0 || $amount>1000000 || !preg_match('/^[A-Za-z0-9]{6,40}$/D',$trxid)) return null;

    $q=$pdo->prepare("SELECT c.*,r.user_id AS reseller_user_id,r.status AS reseller_status
        FROM tbl_customers c LEFT JOIN tbl_resellers r ON r.id=c.reseller_id
        WHERE (LOWER(c.username)=? OR LOWER(c.pppoe_username)=?)
          AND c.archived_at IS NULL AND c.approval_status='approved' LIMIT 2");
    $q->execute([$reference,$reference]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);
    if(!$matches) return null;
    if(count($matches)!==1) throw new RuntimeException('Customer reference matches more than one account.');
    $customer=$matches[0];$customerId=(int)$customer['id'];$rid=(int)($customer['reseller_id']??0);
    if(($customer['status']??'')!=='Active') throw new RuntimeException('Customer account is not active.');
    if($rid>0 && ($customer['reseller_status']??'')!=='active') throw new RuntimeException('Customer reseller account is not active.');
    if(($device['owner_type']??'admin')==='reseller' && (int)($device['reseller_id']??0)!==$rid) throw new RuntimeException('Customer does not belong to this reseller SMS device.');

    $gatewayKey=jm_sms_gateway_key($method);
    if(!jm_sms_reserve_payment_receipt($pdo,$method,$trxid,$deviceId,$localId)) return 'duplicate';
    $eventRef='SMS'.strtoupper(substr(hash('sha256',$deviceId.':'.$localId),0,16));
    $creditKey=hash('sha256','sms-customer-wallet-credit:'.$gatewayKey.':'.$trxid);
    $actorId=(int)(($device['owner_type']??'admin')==='reseller' ? ($customer['reseller_user_id']??0) : 1);
    if($actorId<1)$actorId=1;
    try {
        require_once dirname(__DIR__,2).'/init.php';
        require_once dirname(__DIR__,2).'/system/autoload/ResellerCustomerWallet.php';
        require_once dirname(__DIR__,2).'/system/autoload/Balance.php';
        require_once dirname(__DIR__,2).'/system/autoload/Package.php';
        require_once dirname(__DIR__,2).'/system/autoload/ResellerPackageManager.php';
        $dupe=$pdo->prepare('SELECT id,gateway,event_type,reference_code,status FROM tbl_reseller_wallet_payment_events WHERE gateway_trxid=?');
        $dupe->execute([$trxid]);
        $resumeEventId=0;
        foreach($dupe->fetchAll(PDO::FETCH_ASSOC) as $existingEvent){
            if(jm_sms_gateway_key((string)$existingEvent['gateway'])!==$gatewayKey) continue;
            $sameSmsEvent=(string)$existingEvent['event_type']==='customer_wallet_sms'
                && (string)$existingEvent['reference_code']===$eventRef;
            if($sameSmsEvent && in_array((string)$existingEvent['status'],['review','processing'],true)){
                $resume=$pdo->prepare("UPDATE tbl_reseller_wallet_payment_events SET status='processing',message='Customer SMS wallet credit retry in progress' WHERE id=? AND status IN ('review','processing')");
                $resume->execute([(int)$existingEvent['id']]);
                if($resume->rowCount()===1){$resumeEventId=(int)$existingEvent['id'];break;}
            }
            $pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message='Duplicate provider TrxID already claimed by another payment.',completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute([$gatewayKey,$trxid,$deviceId,$localId]);
            return 'duplicate';
        }
        $dupe=$pdo->prepare('SELECT gateway FROM tbl_payment_gateway WHERE gateway_trx_id=? LIMIT 1');
        $dupe->execute([$trxid]);$oldGateway=$dupe->fetchColumn();
        if($oldGateway!==false && jm_sms_gateway_key((string)$oldGateway)===$gatewayKey){
            $pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message='Duplicate provider TrxID already used by a gateway payment.',completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute([$gatewayKey,$trxid,$deviceId,$localId]);
            return 'duplicate';
        }
        foreach(['tbl_reseller_customer_payments','tbl_reseller_topup_requests'] as $duplicateTable){
            $dupe=$pdo->prepare("SELECT gateway FROM {$duplicateTable} WHERE gateway_trxid=? LIMIT 1");
            $dupe->execute([$trxid]);$oldGateway=$dupe->fetchColumn();
            if($oldGateway!==false && jm_sms_gateway_key((string)$oldGateway)===$gatewayKey){
                $pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message='Duplicate provider TrxID already used by another payment.',completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute([$gatewayKey,$trxid,$deviceId,$localId]);
                return 'duplicate';
            }
        }
        if($resumeEventId===0){
            $event=$pdo->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message) VALUES(?,?,?,'customer_wallet_sms',?,?,'processing','Customer SMS wallet credit in progress')");
            $event->execute([$gatewayKey,$trxid,$rid?:null,$eventRef,hash('sha256',$sms)]);
        }
        $note='Automatic SMS wallet credit; Gateway '.$method.'; TrxID '.$trxid.'; Sender '.$sender;
        $creditResult=ResellerCustomerWallet::adminAdjust($customerId,'credit',$amount,$actorId,$note,$creditKey);
        $balanceAfterCredit=(float)($creditResult['balance']??0);
        if($balanceAfterCredit<=0) {
            $balanceQuery=$pdo->prepare('SELECT balance FROM tbl_customers WHERE id=?');
            $balanceQuery->execute([$customerId]);$balanceAfterCredit=(float)$balanceQuery->fetchColumn();
        }
        $walletTxnKey=substr(hash('sha256','sms-wallet-topup:'.$gatewayKey.':'.$trxid),0,32);
        $oldTxn=ORM::for_table('tbl_transactions')->where('recharge_operation_key',$walletTxnKey)->find_one();
        if(!$oldTxn){
            $walletTxn=ORM::for_table('tbl_transactions')->create();
            $walletTxn->invoice='INV-'.Package::_raid();
            $walletTxn->recharge_operation_key=$walletTxnKey;
            $walletTxn->username=(string)$customer['username'];
            $walletTxn->user_id=$customerId;
            $walletTxn->owner_reseller_id=$rid;
            $walletTxn->owner_snapshot_saved=1;
            $walletTxn->plan_name='SMS Wallet Top-up';
            $walletTxn->price=number_format($amount,2,'.','');
            $walletTxn->recharged_on=date('Y-m-d');
            $walletTxn->recharged_time=date('H:i:s');
            $walletTxn->expiration=date('Y-m-d');
            $walletTxn->time=date('H:i:s');
            $walletTxn->method=$method.' SMS';
            $walletTxn->routers='balance';
            $walletTxn->type='Balance';
            $walletTxn->note=substr('Automatic wallet credit; TrxID '.$trxid.'; Ref '.$reference,0,250);
            $walletTxn->admin_id=$actorId;
            $walletTxn->save();
        } elseif((int)$oldTxn['user_id']!==$customerId || abs((float)$oldTxn['price']-$amount)>0.009 || strtolower((string)$oldTxn['routers'])!=='balance') {
            throw new RuntimeException('Existing SMS wallet transaction does not match this payment.');
        }
        if($rid>0){
            require_once dirname(__DIR__,2).'/system/autoload/ResellerWallet.php';
            ResellerWallet::ensureWallet($rid);
            $rw=$pdo->prepare('SELECT balance,reserved_balance FROM tbl_reseller_wallets WHERE reseller_id=? LIMIT 1');
            $rw->execute([$rid]);$resellerWallet=$rw->fetch(PDO::FETCH_ASSOC);
            if($resellerWallet){
                $resellerBalance=(float)$resellerWallet['balance'];$reservedBalance=(float)$resellerWallet['reserved_balance'];
                $customerBefore=round($balanceAfterCredit-$amount,2);
                $customerLedgerKey=hash('sha256','sms-external-wallet-credit:'.$gatewayKey.':'.$trxid);
                $exists=$pdo->prepare('SELECT id FROM tbl_reseller_customer_wallet_ledger WHERE operation_key=? LIMIT 1');
                $exists->execute([$customerLedgerKey]);
                if(!$exists->fetchColumn()){
                    $ledger=$pdo->prepare("INSERT INTO tbl_reseller_customer_wallet_ledger(reseller_id,customer_id,actor_id,operation,amount,customer_balance_before,customer_balance_after,reseller_balance_before,reseller_balance_after,operation_key,note,created_at) VALUES(?,?,?,'credit',?,?,?,?,?,?,?,NOW())");
                    $ledger->execute([$rid,$customerId,$actorId,$amount,$customerBefore,$balanceAfterCredit,$resellerBalance,$resellerBalance,$customerLedgerKey,'External SMS payment credited to customer wallet; TrxID '.$trxid]);
                }
            }
        }
        $renewal='Eligible active services were checked for immediate auto-renewal.';
        $message='Customer wallet credited Tk '.number_format($amount,2).'. '.$renewal.' Wallet balance Tk '.number_format($balanceAfterCredit,2).'.';
        $u=$pdo->prepare("UPDATE tbl_reseller_wallet_payment_events SET status='credited',message=? WHERE gateway=? AND gateway_trxid=? AND event_type='customer_wallet_sms' AND reference_code=? AND status='processing'");
        $u->execute([mb_substr($message,0,255),$gatewayKey,$trxid,$eventRef]);
        $u=$pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='credited',outcome_message=?,completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=? AND status='processing'");
        $u->execute([mb_substr($message,0,500),$gatewayKey,$trxid,$deviceId,$localId]);
        return 'credited';
    } catch(Throwable $error) {
        try{$pdo->prepare("UPDATE tbl_reseller_wallet_payment_events SET status='review',message=? WHERE gateway=? AND gateway_trxid=? AND event_type='customer_wallet_sms' AND reference_code=? AND status='processing'")->execute([substr($error->getMessage(),0,255),$gatewayKey,$trxid,$eventRef]);}catch(Throwable $ignored){}
        // The credit operation has its own idempotency key. Keep the receipt in
        // review so a retry can never credit the same provider TrxID twice.
        $u=$pdo->prepare("UPDATE tbl_mobile_payment_receipts SET status='review',outcome_message=?,completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=? AND status='processing'");
        $u->execute([mb_substr('Wallet credit/renewal needs reconciliation: '.$error->getMessage(),0,500),$gatewayKey,$trxid,$deviceId,$localId]);
        error_log('[SMS customer wallet payment] '.$error->getMessage());
        return 'review';
    }
}

/**
 * Reserve the unique provider+TrxID before calling the legacy billing engine.
 * A failed/uncertain recharge remains reserved for manual reconciliation;
 * it is never retried automatically and therefore cannot double-credit.
 */
function jm_sms_credit_payment(PDO $pdo, string $deviceId, int $localId, string $smsSender, string $message, ?array &$metadata = null, array $device = [], ?string $forcedMethod = null): string {
    $metadata = ['payment_method' => null, 'transaction_id' => null];
    $methods = ['bkash_personal', 'bkash_merchant', 'nagad', 'rocket'];
    $method = null;
    if ($forcedMethod !== null) {
        if (in_array($forcedMethod, $methods, true)
            && jm_sms_sender_is_expected($smsSender, jm_sms_expected_sender($forcedMethod, $pdo))) {
            $method = $forcedMethod;
        }
    } else {
        foreach ($methods as $candidate) {
            if (jm_sms_sender_is_expected($smsSender, jm_sms_expected_sender($candidate, $pdo))) {
                $method = $candidate;
                break;
            }
        }
    }
    if ($method === null) return 'unverified';
    $metadata['payment_method'] = $method;

    // Admin receiver SIM: a strict <reseller-name>.reseller Ref credits that reseller wallet.
    // Customer username references are handled by the wallet-first flow below.
    $walletTopup = $method === 'bkash_personal'
        ? jm_sms_parse_send_money_bkash_personal($message)
        : jm_sms_parse_payment($message, $method);
    if (($device['owner_type'] ?? 'admin') === 'admin' && $walletTopup && preg_match('/^[a-z0-9_-]{2,64}\.reseller$/i', (string)($walletTopup['username'] ?? ''))) {
        $metadata['transaction_id'] = $walletTopup['trxid'];
        try {
            require_once dirname(__DIR__, 2) . '/init.php';
            require_once dirname(__DIR__, 2) . '/system/autoload/ResellerWallet.php';
            return ResellerWallet::processSmsWalletTopup($pdo, $method, $walletTopup, $message, $deviceId, $localId);
        } catch (Throwable $error) {
            error_log('[SMS reseller wallet top-up] '.$error->getMessage());
            return 'failed';
        }
    }

    // The same wallet-first rule applies to Admin and Reseller receiver SIMs.
    // Unknown references are never guessed or sent through legacy direct recharge.
    if ($walletTopup) {
        $walletResult=jm_sms_credit_customer_wallet_and_renew($pdo,$method,$walletTopup,$message,$deviceId,$localId,$device);
        if ($walletResult!==null) {
            $metadata['transaction_id']=$walletTopup['trxid'];
            return $walletResult;
        }
    }
    return 'unverified';
}

/** Resume only rows that were durably accepted but not yet processed. Historical
 * unverified rows are deliberately excluded because they may have been manually
 * reconciled before this worker existed. */
function jm_sms_process_pending_inbox(PDO $pdo, string $deviceId, array $device, int $limit = 25): int {
    $limit=max(1,min(100,$limit));
    $q=$pdo->prepare("SELECT local_id,sender,message_content,received_at_ms FROM tbl_sms_gateway_inbox
        WHERE device_id=? AND payment_status='pending' ORDER BY created_at ASC LIMIT ".$limit);
    $q->execute([$deviceId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$processed=0;
    foreach($rows as $row){
        $metadata=[];
        $outcome=jm_sms_credit_payment($pdo,$deviceId,(int)$row['local_id'],(string)$row['sender'],
            (string)$row['message_content'],$metadata,$device);
        $status=$pdo->prepare("UPDATE tbl_sms_gateway_inbox SET payment_status=?,payment_method=?,transaction_id=? WHERE device_id=? AND local_id=? AND received_at_ms=? AND payment_status='pending'");
        $status->execute([$outcome,$metadata['payment_method']??null,$metadata['transaction_id']??null,
            $deviceId,(int)$row['local_id'],(int)$row['received_at_ms']]);
        $audit=$pdo->prepare('UPDATE tbl_sms_gateway_payment_audit SET transaction_id=?,payment_method=?,outcome=?,updated_at=NOW() WHERE device_id=? AND local_id=?');
        $audit->execute([$metadata['transaction_id']??null,$metadata['payment_method']??null,$outcome,$deviceId,(int)$row['local_id']]);
        $processed++;
    }
    return $processed;
}
