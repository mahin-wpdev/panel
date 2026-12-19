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
        '/\AMoney\s+Received\.?\s*Amount:?\s*Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s*Sender:?\s*([0-9]{10,15})\s*Ref:?\s*([A-Za-z0-9\/]+)\s*(?:TxnID|TrxID):?\s*([A-Za-z0-9]{6,40})\s*Balance:?\s*Tk\s*[0-9,]+(?:\.[0-9]{1,2})?\s*[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2}\z/i',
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
    $re='/\AYou\s+have\s+received\s+Tk\s*([0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)\s+from\s+([0-9]{10,15})\.?\s*Ref\s+([A-Za-z0-9_-]{2,64})\.?\s*Fee\s+Tk\s*[0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?\.?\s*Balance\s+Tk\s*[0-9]{1,8}(?:,[0-9]{3})*(?:\.[0-9]{1,2})?\.?\s*TrxID\s+([A-Za-z0-9]{6,40})(?:\s+at\s+[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}\s+[0-9]{1,2}:[0-9]{2})?\s*\z/i';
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
        if ((string)$error->getCode() === '23000' || $mysqlCode === 1062 || $mysqlCode === 19) return false;
        throw $error;
    }
}

/**
 * Reserve the unique provider+TrxID before calling the legacy billing engine.
 * A failed/uncertain recharge remains reserved for manual reconciliation;
 * it is never retried automatically and therefore cannot double-credit.
 */
function jm_sms_credit_payment(PDO $pdo, string $deviceId, int $localId, string $smsSender, string $message, ?array &$metadata = null, array $device = []): string {
    $metadata = ['payment_method' => null, 'transaction_id' => null];
    $methods = ['bkash_personal', 'bkash_merchant', 'nagad', 'rocket'];
    $method = null;
    foreach ($methods as $candidate) {
        if (jm_sms_sender_is_expected($smsSender, jm_sms_expected_sender($candidate, $pdo))) {
            $method = $candidate;
            break;
        }
    }
    if ($method === null) return 'unverified';
    $metadata['payment_method'] = $method;

    // A bKash Personal SMS whose Ref resolves to a customer username is
    // Send Money and must credit Customer Wallet only. Other references retain
    // the existing reseller top-up/package/autorecharge processing.
    if ($method === 'bkash_personal') {
        $walletPayment = jm_sms_parse_send_money_bkash_personal($message);
        if (!$walletPayment) return 'unverified';
        $metadata['transaction_id'] = $walletPayment['trxid'];
        try {
            require_once dirname(__DIR__, 2) . '/init.php';
            require_once dirname(__DIR__, 2) . '/system/autoload/ResellerCustomerWallet.php';
            $customerQuery = $pdo->prepare("SELECT c.id AS customer_id,c.reseller_id,r.user_id,r.status AS reseller_status FROM tbl_customers c LEFT JOIN tbl_resellers r ON r.id=c.reseller_id WHERE c.username=? AND c.archived_at IS NULL AND c.approval_status='approved' LIMIT 2");
            $customerQuery->execute([$walletPayment['username']]);
            $matches = $customerQuery->fetchAll(PDO::FETCH_ASSOC);
            if (count($matches) > 1) throw new RuntimeException('Customer username in SMS Ref is ambiguous.');
            if (count($matches) === 1) {
                $target = $matches[0];
                if (empty($target['reseller_id']) || (int)$target['reseller_id'] <= 0 || ($target['reseller_status'] ?? '') !== 'active') throw new RuntimeException('Customer is not assigned to an active reseller wallet.');
                if (($device['owner_type'] ?? 'admin') === 'reseller' && (int)$device['reseller_id'] !== (int)$target['reseller_id']) throw new RuntimeException('Customer username belongs to a different reseller than this SMS device.');
                return ResellerCustomerWallet::creditFromSms($pdo, (int)$target['reseller_id'], (int)$target['customer_id'], (int)$target['user_id'], $deviceId, $localId, $walletPayment, hash('sha256', $message));
            }
        } catch (Throwable $error) {
            error_log('[SMS Send Money] '.$error->getMessage());
            return 'failed';
        }
        // No matching customer username: preserve the legacy gateway flow.
    }

    $payment = jm_sms_parse_payment($message, $method);
    if (!$payment || $payment['amount'] <= 0 || $payment['trxid'] === '') return 'unverified';
    $metadata['transaction_id'] = $payment['trxid'];

    $billingStarted = false;
    try {
        if (!jm_sms_reserve_payment_receipt($pdo, $method, $payment['trxid'], $deviceId, $localId)) {
            return 'duplicate';
        }
        require_once dirname(__DIR__, 2) . '/init.php';
        if (($device['owner_type'] ?? 'admin') === 'reseller') {
            $resellerId = (int)($device['reseller_id'] ?? 0);
            $reseller = $resellerId > 0 ? ORM::for_table('tbl_resellers')->where('id', $resellerId)->where('status', 'active')->find_one() : null;
            if (!$reseller) throw new RuntimeException('SMS gateway reseller owner is missing or inactive.');
            require_once dirname(__DIR__, 2) . '/system/autoload/ResellerWallet.php';
            $walletPayment = ResellerWallet::parseSms($method, $message);
            if (!$walletPayment) throw new RuntimeException('Reseller payment SMS format was not recognized.');
            $incomingRef = strtolower(trim((string)($walletPayment['ref'] ?? '')));
            if (preg_match('/^[a-z0-9_-]{2,64}\.reseller$/', $incomingRef)) {
                $billingStarted = true;
                $result = ResellerWallet::creditTopupByResellerReference($method, $walletPayment, $message, $resellerId);
            } else {
                $billingStarted = true;
                $result = ResellerWallet::processCustomerPayment($reseller, $method, $walletPayment, $message);
            }
            if (!is_array($result) || ($result['status'] ?? '') !== 'success') throw new RuntimeException('Reseller payment was not credited.');
            $outcome = 'credited';
        } else {
            require_once dirname(__DIR__, 2) . '/autorecharge/autorecharge.php';
            $billingStarted = true;
            $result = autoRechargeUser($payment);
            if (!is_array($result) || ($result['status'] ?? '') !== 'success') throw new RuntimeException((string)($result['message'] ?? 'Payment engine did not confirm credit.'));
            $outcome = 'credited';
        }
        $detail = (string)($result['message'] ?? 'No result');
        $update = $pdo->prepare(
            'UPDATE tbl_mobile_payment_receipts SET status=?,outcome_message=?,completed_at=CURRENT_TIMESTAMP WHERE gateway_key=? AND transaction_id=?'
        );
        $update->execute([$outcome, mb_substr($detail, 0, 500), jm_sms_gateway_key($method), $payment['trxid']]);
        return $outcome;
    } catch (Throwable $error) {
        $safeStatus = $billingStarted ? 'review' : 'failed';
        $safeMessage = ($billingStarted ? 'Billing call started; manual reconciliation required. ' : '') . $error->getMessage();
        try {
            $update = $pdo->prepare(
                'UPDATE tbl_mobile_payment_receipts SET status=?,outcome_message=?,completed_at=CURRENT_TIMESTAMP WHERE gateway_key=? AND transaction_id=?'
            );
            $update->execute([$safeStatus, mb_substr($safeMessage, 0, 500), jm_sms_gateway_key($method), $payment['trxid']]);
        } catch (Throwable $receiptError) {
            error_log('[SMS payment receipt update] ' . $receiptError->getMessage());
        }
        error_log('[SMS payment ingest] ' . $error->getMessage());
        return $safeStatus;
    }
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
