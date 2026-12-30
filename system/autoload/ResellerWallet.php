<?php
require_once __DIR__.'/ResellerCommission.php';
require_once __DIR__.'/ResellerPackageManager.php';
/** Reseller prepaid wallet, immutable ledger and SMS-forwarder intents. */
class ResellerWallet
{
    private static function db(){ return ORM::get_db(); }
    public static function gateways(){ return ['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket']; }
    /** Shared gateway provider key makes TrxID uniqueness span bKash Personal and Merchant. */
    public static function gatewayEventKey(string $gateway): string { $g=strtolower($gateway);if(strpos($g,'bkash')!==false||strpos($g,'b-kash')!==false)return 'bkash';if(strpos($g,'nagad')!==false)return 'nagad';if(strpos($g,'rocket')!==false||strpos($g,'dbbl')!==false)return 'rocket';return $g; }
    public static function makeRef(){ return 'JT'.strtoupper(substr(bin2hex(random_bytes(8)),0,10)); }

    public static function parseSms($gateway,$sms)
    {
        $sms=trim((string)$sms);$m=[];
        if($gateway==='bkash_merchant'){
            $re='/You\s+have\s+received\s+payment\s+Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s+from\s+([0-9Xx+]+)\.?\s*Ref\s+([A-Za-z0-9._-]+)\.?\s*Fee\s*Tk\s*[0-9,]+(?:\.[0-9]+)?\.?\s*Balance\s*Tk\s*[0-9,]+(?:\.[0-9]+)?\.?\s*TrxID\s*([A-Za-z0-9]+)/i';
            if(!preg_match($re,$sms,$m))return null;
            return ['amount'=>round((float)str_replace(',','',$m[1]),2),'sender'=>trim($m[2]),'ref'=>rtrim(trim($m[3]),'.'),'trxid'=>trim($m[4])];
        }
        if($gateway==='bkash_personal'){
            $re='/You\s+have\s+received\s+Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s+from\s+([0-9]+)\.?\s*Ref\s+([A-Za-z0-9_-]+)\.?\s*Fee\s*Tk\s*[0-9,]+(?:\.[0-9]+)?\.?\s*Balance\s*Tk\s*[0-9,]+(?:\.[0-9]+)?\.?\s*TrxID\s*([A-Za-z0-9]+)/i';
            if(!preg_match($re,$sms,$m))return null;
            return ['amount'=>round((float)str_replace(',','',$m[1]),2),'sender'=>trim($m[2]),'ref'=>trim($m[3]),'trxid'=>trim($m[4])];
        }
        if($gateway==='nagad'){
            $re='/Money\s+Received\.?\s*Amount:?\s*Tk\s*([0-9,]+(?:\.[0-9]{1,2})?)\s*Sender:?\s*([0-9]+)\s*Ref:?\s*([A-Za-z0-9\/_-]+)\s*(?:TxnID|TrxID):?\s*([A-Za-z0-9]+)/i';
            if(preg_match($re,$sms,$m))return ['amount'=>round((float)str_replace(',','',$m[1]),2),'sender'=>trim($m[2]),'ref'=>trim($m[3]),'trxid'=>trim($m[4])];
        }
        return null;
    }

    public static function ensureWallet($rid){
        $q=self::db()->prepare("INSERT IGNORE INTO tbl_reseller_wallets(reseller_id,balance,reserved_balance,status) VALUES(?,0,0,'active')");
        $q->execute([(int)$rid]);
    }

    private static function ledger($db,$row,$type,$direction,$amount,$afterBalance,$afterReserved,$key,$refType='',$refId=null,$note='',$bonus=0,$adminId=null)
    {
        $q=$db->prepare("INSERT INTO tbl_reseller_wallet_transactions
        (reseller_id,type,direction,amount,bonus_percent,balance_before,balance_after,reserved_before,reserved_after,reference_type,reference_id,idempotency_key,note,admin_id)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $q->execute([(int)$row['reseller_id'],$type,$direction,number_format((float)$amount,2,'.',''),number_format((float)$bonus,2,'.',''),
            $row['balance'],number_format((float)$afterBalance,2,'.',''),$row['reserved_balance'],number_format((float)$afterReserved,2,'.',''),
            $refType,$refId,$key,substr((string)$note,0,255),$adminId]);
    }

    private static function assertCreditLimits($resellerId,$creditAmount,$excludePendingId=null)
    {
        $r=ORM::for_table('tbl_resellers')->find_one((int)$resellerId);
        if(!$r)throw new RuntimeException('Reseller not found.');
        $amount=round((float)$creditAmount,2);
        $daily=(float)($r['daily_wallet_limit']??0);
        if($daily>0){
            $q=self::db()->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND direction='credit' AND DATE(created_at)=CURDATE()");
            $q->execute([(int)$resellerId]);$used=(float)$q->fetchColumn();
            if($used+$amount>$daily+0.0001)throw new RuntimeException('Daily wallet credit limit exceeded. Contact Admin.');
        }
        $max=(float)($r['max_wallet_balance']??0);
        if($max>0){$w=ORM::for_table('tbl_reseller_wallets')->where('reseller_id',(int)$resellerId)->find_one();$balance=$w?(float)$w['balance']:0;
            if($balance+$amount>$max+0.0001)throw new RuntimeException('Maximum wallet balance would be exceeded. Contact Admin.');}
    }

    /** Enforce the same daily and maximum-balance limits for customer-transfer credits. */
    public static function assertCanCredit(int $resellerId,$amount): void
    {
        self::assertCreditLimits($resellerId,$amount);
    }

    /** Credit an Admin-receiver SMS wallet top-up exactly once after strict reference matching. */
    public static function processSmsWalletTopup(PDO $pdo,string $gateway,array $payment,string $sms,string $deviceId,int $localId): string
    {
        $amount=round((float)($payment['amount']??0),2);
        $trxid=trim((string)($payment['trxid']??''));
        $reference=strtolower(trim((string)($payment['username']??$payment['ref']??'')));
        if($amount<=0||$amount>1000000||!preg_match('/^[A-Za-z0-9]{6,40}$/D',$trxid)||!preg_match('/^[a-z0-9_-]{2,64}\.reseller$/D',$reference))return 'unverified';
        $gatewayKey=self::gatewayEventKey($gateway);
        if(!jm_sms_reserve_payment_receipt($pdo,$gateway,$trxid,$deviceId,$localId))return 'duplicate';
        $db=self::db();
        $lockName='jm_reseller_topup_sms_'.substr(hash('sha256',$gatewayKey.':'.$trxid),0,32);
        $lock=$db->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1){$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message='Wallet top-up processor is busy; resend SMS processing will retry safely.',completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=? AND status='processing'")->execute([$gatewayKey,$trxid,$deviceId,$localId]);return 'failed';}
        try{
            $db->beginTransaction();
            $events=$db->prepare('SELECT id,event_type,reference_code,status FROM tbl_reseller_wallet_payment_events WHERE gateway=? AND gateway_trxid=? FOR UPDATE');
            $events->execute([$gatewayKey,$trxid]);$existing=$events->fetch(PDO::FETCH_ASSOC);
            if($existing){$db->rollBack();$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message='Duplicate provider TrxID',completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute([$gatewayKey,$trxid,$deviceId,$localId]);return 'duplicate';}
            $rows=$db->query("SELECT id,name FROM tbl_resellers WHERE status='active'")->fetchAll(PDO::FETCH_ASSOC);
            $matches=[];
            foreach($rows as $row){
                $slug=strtolower((string)preg_replace('/[^a-z0-9]/i','',(string)$row['name']));
                if($slug!=='' && hash_equals($slug.'.reseller',$reference))$matches[]=$row;
            }
            if(count($matches)!==1)throw new RuntimeException(count($matches)===0?'No active reseller matches the payment reference.':'Payment reference matches multiple reseller accounts.');
            $rid=(int)$matches[0]['id'];
            $profileQ=$db->prepare('SELECT topup_bonus_percent FROM tbl_resellers WHERE id=? FOR UPDATE');$profileQ->execute([$rid]);$profile=$profileQ->fetch(PDO::FETCH_ASSOC);
            if(!$profile)throw new RuntimeException('Reseller profile is unavailable.');
            $quote=ResellerCommission::quote($amount,(float)$profile['topup_bonus_percent'],ResellerCommission::enabled());$rate=$quote['rate'];$bonus=$quote['commission'];$total=round($amount+$bonus,2);
            self::ensureWallet($rid);
            $q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$wallet=$q->fetch(PDO::FETCH_ASSOC);
            if(!$wallet||$wallet['status']!=='active')throw new RuntimeException('Reseller wallet is locked or unavailable.');
            self::assertCreditLimits($rid,$total);
            $before=round((float)$wallet['balance'],2);$reserved=round((float)$wallet['reserved_balance'],2);$principalAfter=round($before+$amount,2);$after=round($before+$total,2);
            $u=$db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance=?');$u->execute([$after,(int)$wallet['id'],$before]);
            if($u->rowCount()!==1)throw new RuntimeException('Wallet balance changed; retry required.');
            $idempotency='sms-wallet-topup:'.hash('sha256',$gatewayKey.':'.$trxid);
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'sms_wallet_topup','credit',$amount,$principalAfter,$reserved,$idempotency.':principal','payment_sms',null,'Automatic SMS wallet top-up; TrxID '.$trxid,$rate,null);
            if($bonus>0){self::ledger($db,['reseller_id'=>$rid,'balance'=>$principalAfter,'reserved_balance'=>$reserved],'topup_bonus','credit',$bonus,$after,$reserved,$idempotency.':bonus','payment_sms',null,'Verified SMS wallet top-up bonus '.$rate.'%',$rate,null);ResellerCommission::recordSmsWalletTopup($db,$rid,$amount,$bonus,$rate,$idempotency);}
            $event=$db->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message) VALUES(?,?,?,'reseller_wallet_topup',?,?, 'credited','Automatic Admin SMS verified wallet top-up')");
            $event->execute([$gatewayKey,$trxid,$rid,substr($reference,0,32),hash('sha256',$sms)]);
            $db->prepare("UPDATE tbl_mobile_payment_receipts SET status='credited',outcome_message=?,completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute(['Reseller wallet credited: '.number_format($total,2),$gatewayKey,$trxid,$deviceId,$localId]);
            $audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,NULL,'reseller.wallet.sms_topup',?,NOW())");
            $audit->execute([$rid,json_encode(['gateway'=>$gateway,'trxid'=>$trxid,'reference'=>$reference,'amount'=>$amount,'bonus'=>$bonus,'total'=>$total,'balance_before'=>$before,'balance_after'=>$after],JSON_UNESCAPED_SLASHES)]);
            $db->commit();
            try{if(!class_exists('ResellerNotificationCenter'))require_once __DIR__.'/ResellerNotificationCenter.php';ResellerNotificationCenter::notifyEvent($rid,'wallet_topup',['amount'=>number_format($total,2,'.',''),'balance'=>number_format($after,2,'.','')]);}catch(Throwable $notifyError){error_log('[ResellerNotification] '.$notifyError->getMessage());}
            return 'credited';
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            try{$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='failed',outcome_message=?,completed_at=NOW() WHERE gateway_key=? AND transaction_id=? AND device_id=? AND local_id=?")->execute([substr($e->getMessage(),0,500),$gatewayKey,$trxid,$deviceId,$localId]);}catch(Throwable $ignored){}
            error_log('[Reseller SMS wallet top-up] '.$e->getMessage());return 'failed';
        }finally{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lockName]);}
    }
    public static function saveGateway($rid,$gateway,$receiver)
    {
        $gateway=strtolower(trim((string)$gateway));$receiver=trim((string)$receiver);
        if(!isset(self::gateways()[$gateway]))throw new RuntimeException('Unsupported gateway.');
        if(!preg_match('/^[0-9+\-\s]{8,24}$/',$receiver))throw new RuntimeException('Enter a valid merchant/account number.');
        $q=self::db()->prepare("INSERT INTO tbl_reseller_gateway_configs(reseller_id,gateway,receiver_number,is_enabled) VALUES(?,?,?,1)
            ON DUPLICATE KEY UPDATE receiver_number=VALUES(receiver_number),is_enabled=1");
        $q->execute([(int)$rid,$gateway,$receiver]);
    }

    private static function validateAdminOperationKey($key)
    {
        $key=trim((string)$key);
        if(!preg_match('/^[a-f0-9]{32,64}$/i',$key))throw new InvalidArgumentException('Invalid wallet operation reference. Refresh and confirm again.');
        return strtolower($key);
    }

    private static function existingAdminOperation(PDO $db,int $rid,string $key,string $type): ?array
    {
        $q=$db->prepare("SELECT id,reseller_id,type,direction,amount,balance_after,idempotency_key FROM tbl_reseller_wallet_transactions WHERE idempotency_key LIKE ? ORDER BY id");
        $q->execute([$key.'%']);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows)return null;
        foreach($rows as $row){
            if((int)$row['reseller_id']!==$rid)throw new RuntimeException('This operation reference was already used for another reseller.');
            if(!in_array($row['type'],($type==='manual_deposit'?['manual_deposit','topup_bonus']:[$type]),true))throw new RuntimeException('This operation reference was already used for a different wallet operation.');
        }
        $last=end($rows);
        return ['duplicate'=>true,'balance'=>(float)$last['balance_after'],'ledger_ids'=>array_map('intval',array_column($rows,'id'))];
    }

    private static function auditAdminWallet(PDO $db,int $rid,int $adminId,string $action,array $details): void
    {
        $q=$db->prepare('INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,?,?,NOW())');
        $q->execute([$rid,$adminId,$action,json_encode($details,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
    }

    /** Reserve reseller funds, activate the package, then settle the debit exactly once. */
    public static function purchaseCustomer(int $rid,int $customerId,$amount,string $operationKey,callable $purchase): string
    {
        $amount=round((float)$amount,2);
        if($rid<1||$customerId<1||!is_finite($amount)||$amount<=0||!preg_match('/^[a-f0-9]{32}$/i',$operationKey))throw new InvalidArgumentException('Invalid reseller recharge request.');
        $db=self::db();$lockName='jm_reseller_wallet_'.$rid;$lock=$db->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Reseller wallet is busy; retry shortly.');
        $debitKey='reseller-recharge:'.$operationKey.':debit';$reserved=false;$reserveKey='';$releaseKey='';
        try{
            $db->beginTransaction();$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||$w['status']!=='active')throw new RuntimeException('Reseller wallet is unavailable or locked.');
            $q=$db->prepare('SELECT id FROM tbl_reseller_wallet_transactions WHERE idempotency_key=? LIMIT 1');$q->execute([$debitKey]);
            if($q->fetchColumn()){
                $db->commit();$q=$db->prepare('SELECT invoice FROM tbl_transactions WHERE user_id=? AND recharge_operation_key=? ORDER BY id DESC LIMIT 1');$q->execute([$customerId,$operationKey]);$invoice=$q->fetchColumn();
                if($invoice)return (string)$invoice;throw new RuntimeException('This recharge was already charged; Admin reconciliation is required.');
            }
            $invoiceQuery=$db->prepare('SELECT invoice FROM tbl_transactions WHERE user_id=? AND recharge_operation_key=? ORDER BY id DESC LIMIT 1');$invoiceQuery->execute([$customerId,$operationKey]);$existingInvoice=$invoiceQuery->fetchColumn();
            $reservePrefix='reseller-recharge:'.$operationKey.':reserve:';$reserveQuery=$db->prepare('SELECT idempotency_key FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND reference_type=? AND reference_id=? AND idempotency_key LIKE ? ORDER BY id DESC LIMIT 20');
            $reserveQuery->execute([$rid,'customer_recharge',$customerId,$reservePrefix.'%']);$pendingReserve=null;
            foreach($reserveQuery->fetchAll(PDO::FETCH_COLUMN) as $candidate){$token=substr((string)$candidate,strlen($reservePrefix));if($token==='')continue;$candidateRelease='reseller-recharge:'.$operationKey.':release:'.$token;$check=$db->prepare('SELECT id FROM tbl_reseller_wallet_transactions WHERE idempotency_key=? LIMIT 1');$check->execute([$candidateRelease]);if(!$check->fetchColumn()){$pendingReserve=(string)$candidate;$reserveKey=$pendingReserve;$releaseKey=$candidateRelease;break;}}
            $before=round((float)$w['balance'],2);$reservedBefore=round((float)$w['reserved_balance'],2);
            if($pendingReserve!==null){
                if($reservedBefore+0.0001<$amount)throw new RuntimeException('A previous recharge reservation needs Admin reconciliation.');
                $reserved=true;
            }else{
                if($before-$reservedBefore+self::dueLimit($rid)+0.0001<$amount)throw new RuntimeException('Insufficient reseller wallet balance and approved due limit. Top up first.');
                $token=bin2hex(random_bytes(8));$reserveKey=$reservePrefix.$token;$releaseKey='reseller-recharge:'.$operationKey.':release:'.$token;
                $reservedAfter=round($reservedBefore+$amount,2);$u=$db->prepare('UPDATE tbl_reseller_wallets SET reserved_balance=? WHERE id=? AND balance-reserved_balance>=?');$u->execute([$reservedAfter,(int)$w['id'],$amount]);if($u->rowCount()!==1)throw new RuntimeException('Unable to reserve reseller wallet funds.');
                self::ledger($db,$w,'customer_package_recharge','reserve',$amount,$before,$reservedAfter,$reserveKey,'customer_recharge',$customerId,'Reserved for package recharge');$reserved=true;
            }
            $db->commit();
            $invoice=$existingInvoice?(string)$existingInvoice:$purchase();
            if(!is_string($invoice)||$invoice==='')throw new RuntimeException('Package activation did not complete.');
            $db->beginTransaction();$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||(float)$w['reserved_balance']+0.0001<$amount||(float)$w['balance']-(float)$w['reserved_balance']+self::dueLimit($rid)<-0.0001)throw new RuntimeException('Package activated but wallet settlement failed; reserved funds are held for Admin reconciliation.');
            $after=round((float)$w['balance']-$amount,2);$reservedAfter=round((float)$w['reserved_balance']-$amount,2);
            $u=$db->prepare('UPDATE tbl_reseller_wallets SET balance=?,reserved_balance=? WHERE id=? AND balance>=? AND reserved_balance>=?');$u->execute([$after,$reservedAfter,(int)$w['id'],$amount,$amount]);if($u->rowCount()!==1)throw new RuntimeException('Package activated but wallet settlement failed; reserved funds are held for Admin reconciliation.');
            self::ledger($db,$w,'customer_package_recharge','debit',$amount,$after,$reservedAfter,$debitKey,'customer_recharge',$customerId,'Customer #'.$customerId.' recharge; invoice '.$invoice);$db->commit();$reserved=false;return $invoice;
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            if($reserved){
                $hasInvoice=false;try{$q=$db->prepare('SELECT invoice FROM tbl_transactions WHERE user_id=? AND recharge_operation_key=? ORDER BY id DESC LIMIT 1');$q->execute([$customerId,$operationKey]);$hasInvoice=(bool)$q->fetchColumn();}catch(Throwable $lookupError){}
                if($hasInvoice){_log('Reseller recharge invoice exists but wallet debit is pending; reservation retained for Admin reconciliation. Customer #'.$customerId.' reseller #'.$rid);}
                else{try{$db->beginTransaction();$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);if($w&&(float)$w['reserved_balance']+0.0001>=$amount){$after=round((float)$w['reserved_balance']-$amount,2);$u=$db->prepare('UPDATE tbl_reseller_wallets SET reserved_balance=? WHERE id=?');$u->execute([$after,(int)$w['id']]);self::ledger($db,$w,'customer_package_recharge','release',$amount,(float)$w['balance'],$after,$releaseKey,'customer_recharge',$customerId,'Released after unsuccessful recharge');}$db->commit();}catch(Throwable $releaseError){if($db->inTransaction())$db->rollBack();_log('Reseller recharge reservation release failed: '.$releaseError->getMessage());}}
            }
            throw $e;
        }finally{$releaseLock=$db->prepare('SELECT RELEASE_LOCK(?)');$releaseLock->execute([$lockName]);}
    }
    public static function adminCredit($rid,$amount,$adminId,$note,$operationKey)
    {
        $rid=(int)$rid;$adminId=(int)$adminId;$amountText=trim((string)$amount);
        if(!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D',$amountText))throw new InvalidArgumentException('Enter a valid credit amount.');
        $amount=round((float)$amountText,2);if($rid<1||$adminId<1||$amount<=0)throw new RuntimeException('Enter a valid reseller and credit amount.');
        $note=trim((string)$note);if($note==='')throw new InvalidArgumentException('A reason/reference note is required.');
        $key=self::validateAdminOperationKey($operationKey);$db=self::db();$db->beginTransaction();
        try{
            $resellerCheck=$db->prepare('SELECT id FROM tbl_resellers WHERE id=? LIMIT 1');$resellerCheck->execute([$rid]);
            if(!$resellerCheck->fetchColumn())throw new RuntimeException('Reseller not found.');
            self::ensureWallet($rid);$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w)throw new RuntimeException('Wallet not found.');
            $operationRef='admin-wallet:'.$key;
            $existing=self::existingAdminOperation($db,$rid,$operationRef,'manual_deposit');
            if($existing){$db->commit();return $existing;}
            if($w['status']!=='active')throw new RuntimeException('Wallet is locked. Unfreeze it before crediting.');
            $profile=ORM::for_table('tbl_resellers')->find_one($rid);if(!$profile)throw new RuntimeException('Reseller not found.');
            $quote=ResellerCommission::quote($amount,(float)$profile['topup_bonus_percent'],ResellerCommission::enabled());$rate=$quote['rate'];$bonus=$quote['commission'];$total=round($amount+$bonus,2);
            self::assertCreditLimits($rid,$total);
            $before=round((float)$w['balance'],2);$reserved=round((float)$w['reserved_balance'],2);$after=round($before+$total,2);
            $u=$db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance=?');$u->execute([$after,(int)$w['id'],$before]);
            if($u->rowCount()!==1)throw new RuntimeException('Wallet balance changed; retry the operation.');
            $row=['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved];
            self::ledger($db,$row,'manual_deposit','credit',$amount,$before+$amount,$reserved,$operationRef.':credit:principal','manual',null,$note,$rate,$adminId);
            if($bonus>0){$row['balance']=round($before+$amount,2);self::ledger($db,$row,'topup_bonus','credit',$bonus,$after,$reserved,$operationRef.':credit:bonus','manual',null,'Deposit bonus '.number_format($rate,2).'%', $rate,$adminId);}
            ResellerCommission::recordAdminWalletCredit($db,$rid,$amount,$bonus,$rate,$adminId,$operationRef);
            self::auditAdminWallet($db,$rid,$adminId,'reseller.wallet.credited',['amount'=>$amount,'bonus'=>$bonus,'total'=>$total,'balance_before'=>$before,'balance_after'=>$after,'reference'=>$operationRef,'note'=>(string)$note]);
            $db->commit();try{if(!class_exists('ResellerNotificationCenter'))require_once __DIR__.'/ResellerNotificationCenter.php';ResellerNotificationCenter::notifyEvent($rid,'wallet_topup',['amount'=>number_format($total,2,'.',''),'balance'=>number_format($after,2,'.','')]);ResellerNotificationCenter::notifyEvent($rid,'wallet_low',['balance'=>number_format($after,2,'.','')]);}catch(Throwable $notifyError){error_log('[ResellerNotification] '.$notifyError->getMessage());}return ['duplicate'=>false,'deposit'=>$amount,'bonus'=>$bonus,'total'=>$total,'balance'=>$after];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function adminDebit($rid,$amount,$adminId,$note,$operationKey)
    {
        $rid=(int)$rid;$adminId=(int)$adminId;$amountText=trim((string)$amount);
        if(!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D',$amountText))throw new InvalidArgumentException('Enter a valid debit amount.');
        $amount=round((float)$amountText,2);if($rid<1||$adminId<1||$amount<=0)throw new RuntimeException('Enter a valid reseller and debit amount.');
        $note=trim((string)$note);if($note==='')throw new InvalidArgumentException('A reason/reference note is required.');
        $key=self::validateAdminOperationKey($operationKey);$db=self::db();$db->beginTransaction();
        try{
            $resellerCheck=$db->prepare('SELECT id FROM tbl_resellers WHERE id=? LIMIT 1');$resellerCheck->execute([$rid]);
            if(!$resellerCheck->fetchColumn())throw new RuntimeException('Reseller not found.');
            self::ensureWallet($rid);$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w)throw new RuntimeException('Wallet not found.');
            $operationRef='admin-wallet:'.$key;
            $existing=self::existingAdminOperation($db,$rid,$operationRef,'manual_deduction');
            if($existing){$db->commit();return $existing;}
            if($w['status']!=='active')throw new RuntimeException('Wallet is locked. Unfreeze it before debiting.');
            $before=round((float)$w['balance'],2);$reserved=round((float)$w['reserved_balance'],2);
            if($before-$reserved+0.0001<$amount)throw new RuntimeException('Deduction exceeds available (unreserved) balance. Negative balances are not allowed.');
            $after=round($before-$amount,2);$u=$db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance>=?');$u->execute([$after,(int)$w['id'],$amount+$reserved]);
            if($u->rowCount()!==1)throw new RuntimeException('Wallet debit failed; retry the operation.');
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'manual_deduction','debit',$amount,$after,$reserved,
                $operationRef.':debit','manual',null,$note,0,$adminId);
            self::auditAdminWallet($db,$rid,$adminId,'reseller.wallet.debited',['amount'=>$amount,'balance_before'=>$before,'balance_after'=>$after,'reference'=>$operationRef,'note'=>(string)$note]);
            $db->commit();try{if(!class_exists('ResellerNotificationCenter'))require_once __DIR__.'/ResellerNotificationCenter.php';ResellerNotificationCenter::notifyEvent($rid,'wallet_debit',['amount'=>number_format($amount,2,'.',''),'balance'=>number_format($after,2,'.','')]);ResellerNotificationCenter::notifyEvent($rid,'wallet_low',['balance'=>number_format($after,2,'.','')]);if($after<0)ResellerNotificationCenter::notifyEvent($rid,'due_limit',['balance'=>number_format($after,2,'.',''),'due_limit'=>number_format(self::dueLimit($rid),2,'.','')]);}catch(Throwable $notifyError){error_log('[ResellerNotification] '.$notifyError->getMessage());}return ['duplicate'=>false,'balance'=>$after];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function adminAdjust($rid,$signedAmount,$adminId,$note,$operationKey)
    {
        $rid=(int)$rid;$adminId=(int)$adminId;$amountText=trim((string)$signedAmount);
        if(!preg_match('/^-?[0-9]{1,8}(?:\.[0-9]{1,2})?$/D',$amountText))throw new InvalidArgumentException('Enter a signed adjustment amount (positive or negative).');
        $delta=round((float)$amountText,2);if($rid<1||$adminId<1||abs($delta)<0.01)throw new RuntimeException('Adjustment must be at least 0.01 or -0.01.');
        $note=trim((string)$note);if($note==='')throw new InvalidArgumentException('A reason/reference note is required.');
        $key=self::validateAdminOperationKey($operationKey);$db=self::db();$db->beginTransaction();
        try{
            $resellerCheck=$db->prepare('SELECT id FROM tbl_resellers WHERE id=? LIMIT 1');$resellerCheck->execute([$rid]);
            if(!$resellerCheck->fetchColumn())throw new RuntimeException('Reseller not found.');
            self::ensureWallet($rid);$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w)throw new RuntimeException('Wallet not found.');
            $operationRef='admin-wallet:'.$key;
            $existing=self::existingAdminOperation($db,$rid,$operationRef,'manual_adjustment');
            if($existing){$db->commit();return $existing;}
            if($w['status']!=='active')throw new RuntimeException('Wallet is locked. Unfreeze it before adjusting.');
            $before=round((float)$w['balance'],2);$reserved=round((float)$w['reserved_balance'],2);$after=round($before+$delta,2);
            if($delta<0&&$before-$reserved+0.0001<abs($delta))throw new RuntimeException('Adjustment exceeds available balance. Negative balances are not allowed.');
            if($delta>0)self::assertCreditLimits($rid,$delta);
            $direction=$delta>0?'credit':'debit';$amount=abs($delta);
            $u=$db->prepare($delta>0?'UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance=?':'UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance>=?');
            $u->execute($delta>0?[$after,(int)$w['id'],$before]:[$after,(int)$w['id'],$amount+$reserved]);
            if($u->rowCount()!==1)throw new RuntimeException('Wallet adjustment failed; retry the operation.');
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'manual_adjustment',$direction,$amount,$after,$reserved,
                $operationRef.':adjustment','manual',null,$note,0,$adminId);
            self::auditAdminWallet($db,$rid,$adminId,'reseller.wallet.adjusted',['signed_amount'=>$delta,'balance_before'=>$before,'balance_after'=>$after,'reference'=>$operationRef,'note'=>(string)$note]);
            $db->commit();try{if(!class_exists('ResellerNotificationCenter'))require_once __DIR__.'/ResellerNotificationCenter.php';ResellerNotificationCenter::notifyEvent($rid,'wallet_adjustment',['amount'=>number_format($delta,2,'.',''),'balance'=>number_format($after,2,'.','')]);ResellerNotificationCenter::notifyEvent($rid,'wallet_low',['balance'=>number_format($after,2,'.','')]);if($after<0)ResellerNotificationCenter::notifyEvent($rid,'due_limit',['balance'=>number_format($after,2,'.',''),'due_limit'=>number_format(self::dueLimit($rid),2,'.','')]);}catch(Throwable $notifyError){error_log('[ResellerNotification] '.$notifyError->getMessage());}return ['duplicate'=>false,'adjustment'=>$delta,'balance'=>$after];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function adminSetWalletStatus($rid,$status,$adminId,$note='')
    {
        $rid=(int)$rid;$adminId=(int)$adminId;$status=(string)$status;
        if($rid<1||$adminId<1||!in_array($status,['active','locked'],true))throw new InvalidArgumentException('Invalid wallet status operation.');
        $note=trim((string)$note);if($note==='')throw new InvalidArgumentException('A reason is required to freeze or unfreeze a wallet.');
        $db=self::db();$db->beginTransaction();
        try{
            $resellerCheck=$db->prepare('SELECT id FROM tbl_resellers WHERE id=? LIMIT 1');$resellerCheck->execute([$rid]);
            if(!$resellerCheck->fetchColumn())throw new RuntimeException('Reseller not found.');
            self::ensureWallet($rid);$q=$db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w)throw new RuntimeException('Wallet not found.');
            $before=(string)$w['status'];
            if($before===$status){$db->commit();return ['duplicate'=>true,'status'=>$status];}
            $u=$db->prepare('UPDATE tbl_reseller_wallets SET status=? WHERE id=? AND status=?');$u->execute([$status,(int)$w['id'],$before]);
            if($u->rowCount()!==1)throw new RuntimeException('Wallet status changed; refresh and retry.');
            self::auditAdminWallet($db,$rid,$adminId,$status==='locked'?'reseller.wallet.frozen':'reseller.wallet.unfrozen',[
                'status_before'=>$before,'status_after'=>$status,'balance'=>(float)$w['balance'],'reserved_balance'=>(float)$w['reserved_balance'],'note'=>(string)$note]);
            $db->commit();return ['duplicate'=>false,'status'=>$status];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }


    /** Direct SMS flow: username in bKash Ref; amount selects one active reseller package. */
    public static function processDirectSmsCustomerPayment(PDO $pdo,array $customer,string $gateway,array $payment,string $sms,string $deviceId,int $localId,array $device=[]): string
    {
        $rid=(int)($customer['reseller_id']??0);$customerId=(int)($customer['customer_id']??0);$username=trim((string)($payment['username']??$payment['ref']??''));
        $amount=round((float)($payment['amount']??0),2);$trxid=trim((string)($payment['trxid']??''));$sender=trim((string)($payment['sender']??''));
        if($rid<1||$customerId<1||!preg_match('/^[A-Za-z0-9_.-]{2,64}$/D',$username)||$amount<=0||$amount>1000000||!preg_match('/^[A-Za-z0-9]{6,40}$/D',$trxid))return 'unverified';
        if(($device['owner_type']??'admin')==='reseller' && (int)($device['reseller_id']??0)!==$rid)return 'unverified';
        $db=self::db();$lockName='jm_reseller_sms_'.substr(hash('sha256',$gateway.':'.$trxid),0,32);$lock=$db->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);if((int)$lock->fetchColumn()!==1)return 'failed';
        try{
            $db->beginTransaction();
            $q=$db->prepare("SELECT c.id,c.username,c.status,c.reseller_id,r.user_id,r.status reseller_status FROM tbl_customers c JOIN tbl_resellers r ON r.id=c.reseller_id WHERE c.id=? AND c.username=? AND c.reseller_id=? AND c.archived_at IS NULL AND c.approval_status='approved' FOR UPDATE");
            $q->execute([$customerId,$username,$rid]);$c=$q->fetch(PDO::FETCH_ASSOC);
            if(!$c||$c['status']!=='Active'||$c['reseller_status']!=='active')throw new RuntimeException('Customer or reseller is not active.');
            $q=$db->prepare("SELECT rp.plan_id,rp.customer_price FROM tbl_reseller_packages rp JOIN tbl_plans p ON p.id=rp.plan_id WHERE rp.reseller_id=? AND rp.status=1 AND p.enabled=1 AND ABS(rp.customer_price-?)<0.005 ORDER BY rp.plan_id LIMIT 2");
            $q->execute([$rid,$amount]);$plans=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($plans)!==1)throw new RuntimeException(count($plans)===0?'Payment amount does not match an active package price.':'Multiple active packages have this price; Admin must make prices unique.');
            $dup=$db->prepare("SELECT id FROM tbl_mobile_payment_receipts WHERE gateway_key='bkash' AND transaction_id=? LIMIT 1");$dup->execute([$trxid]);if($dup->fetchColumn()){$db->rollBack();return 'duplicate';}
            $dup=$db->prepare("SELECT id FROM tbl_reseller_wallet_payment_events WHERE gateway='bkash' AND gateway_trxid=? LIMIT 1");$dup->execute([$trxid]);if($dup->fetchColumn()){$db->rollBack();return 'duplicate';}
            $dup=$db->prepare("SELECT id FROM tbl_reseller_topup_requests WHERE gateway_trxid=? LIMIT 1");$dup->execute([$trxid]);if($dup->fetchColumn()){$db->rollBack();return 'duplicate';}
            $dup=$db->prepare("SELECT id,gateway FROM tbl_payment_gateway WHERE gateway_trx_id=? LIMIT 1");$dup->execute([$trxid]);$coreDup=$dup->fetch(PDO::FETCH_ASSOC);if($coreDup && self::gatewayEventKey((string)$coreDup['gateway'])==='bkash'){$db->rollBack();return 'duplicate';}
            $dup=$db->prepare("SELECT id FROM tbl_reseller_customer_payments WHERE gateway_trxid=? LIMIT 1");$dup->execute([$trxid]);if($dup->fetchColumn()){$db->rollBack();return 'duplicate';}
            $q=$db->prepare("INSERT INTO tbl_mobile_payment_receipts(payment_method,gateway_key,transaction_id,device_id,local_id,status,outcome_message,created_at) VALUES(?, 'bkash', ?, ?, ?, 'processing', 'Direct reseller customer package payment', NOW())");
            $q->execute([$gateway,$trxid,$deviceId,$localId]);
            $syntheticRef='SMS'.strtoupper(substr(hash('sha256',$gateway.':'.$trxid),0,16));
            $q=$db->prepare("INSERT INTO tbl_reseller_customer_payments(reseller_id,customer_id,plan_id,expected_amount,gateway,ref_code,gateway_trxid,sender_phone,paid_amount,status,sms_hash,result_message,created_at,expires_at,paid_at) VALUES(?,?,?,?,?,?,?,?,?,'paid',?,'Direct username-reference SMS payment',NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY),NOW())");
            $q->execute([$rid,$customerId,(int)$plans[0]['plan_id'],$amount,$gateway,$syntheticRef,$trxid,$sender,$amount,hash('sha256',$sms)]);
            $paymentId=(int)$db->lastInsertId();
            $q=$db->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message) VALUES('bkash',?,?, 'customer_payment',?,?, 'paid',CONCAT('Direct customer package payment; Ref username: ',?))");
            $q->execute([$trxid,$rid,$syntheticRef,hash('sha256',$sms),$username]);
            $q=$db->prepare('SELECT * FROM tbl_reseller_customer_payments WHERE id=?');$q->execute([$paymentId]);$intent=$q->fetch(PDO::FETCH_ASSOC);
            $reseller=['id'=>$rid,'user_id'=>(int)$c['user_id']];
            $db->commit();
            $result=self::rechargeFromIntent($reseller,$intent,$payment);
            $q=$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='credited',outcome_message=?,completed_at=NOW() WHERE gateway_key='bkash' AND transaction_id=? AND device_id=? AND local_id=?");
            $q->execute([substr((string)($result['message']??'Package recharge completed'),0,500),$trxid,$deviceId,$localId]);
            return 'credited';
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            try{$q=$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='review',outcome_message=?,completed_at=NOW() WHERE gateway_key='bkash' AND transaction_id=? AND device_id=? AND local_id=?");$q->execute([substr($e->getMessage(),0,500),$trxid,$deviceId,$localId]);}catch(Throwable $ignored){}
            error_log('[Reseller direct SMS recharge] '.$e->getMessage());return 'review';
        }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);}
    }

    private static function dueLimit(int $resellerId): float
    {
        $q=self::db()->prepare('SELECT COALESCE(due_limit,0) FROM tbl_resellers WHERE id=? LIMIT 1');$q->execute([$resellerId]);return max(0.0,round((float)$q->fetchColumn(),2));
    }

    public static function processCustomerPayment($reseller,$gateway,array $payment,$sms,bool $adminOverride=false,int $adminId=0)
    {
        if(empty($payment['ref'])||empty($payment['trxid']))throw new RuntimeException('Customer payment SMS has no Ref or TrxID.');
        $db=self::db();$db->beginTransaction();
        try{
            $q=$db->prepare("SELECT * FROM tbl_reseller_customer_payments WHERE ref_code=? AND reseller_id=? AND gateway=? FOR UPDATE");
            $q->execute([$payment['ref'],(int)$reseller['id'],$gateway]);$intent=$q->fetch(PDO::FETCH_ASSOC);
            if(!$intent)throw new RuntimeException('Payment reference does not belong to this reseller.');
            if($intent['status']==='recharged'){if(empty($intent['gateway_trxid'])||!hash_equals((string)$intent['gateway_trxid'],(string)$payment['trxid']))throw new RuntimeException('This package payment was already recharged using a different gateway TrxID.');$db->commit();return ['status'=>'success','message'=>'Payment already recharged','duplicate'=>true,'ref'=>$intent['ref_code'],'invoice'=>$intent['invoice']];}
            $allowedStatuses=$adminOverride?['pending','paid','review','expired']:['pending'];
            if(!in_array($intent['status'],$allowedStatuses,true))throw new RuntimeException('Payment intent is not pending or reviewable ('.$intent['status'].').');
            if(!$adminOverride && strtotime($intent['expires_at'])<time()){$u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='expired' WHERE id=?");$u->execute([$intent['id']]);$db->commit();throw new RuntimeException('Payment intent expired.');}
            if(abs((float)$intent['expected_amount']-(float)$payment['amount'])>0.009)throw new RuntimeException('Customer payment amount does not match.');
            $samePayment=!empty($intent['gateway_trxid'])&&hash_equals((string)$intent['gateway_trxid'],(string)$payment['trxid']);
            if(!empty($intent['gateway_trxid'])&&!$samePayment)throw new RuntimeException('A different transaction ID is already attached to this payment intent.');
            $dup=$db->prepare("SELECT id FROM tbl_reseller_customer_payments WHERE gateway=? AND gateway_trxid=? AND id<>? LIMIT 1");$dup->execute([$gateway,$payment['trxid'],$intent['id']]);if($dup->fetch())throw new RuntimeException('Duplicate gateway TrxID.');
            $dup=$db->prepare("SELECT id FROM tbl_reseller_topup_requests WHERE gateway=? AND gateway_trxid=? LIMIT 1");$dup->execute([$gateway,$payment['trxid']]);if($dup->fetch())throw new RuntimeException('Duplicate gateway TrxID already used by a reseller top-up.');
            $dup=$db->prepare("SELECT id,reference_code,gateway FROM tbl_reseller_wallet_payment_events WHERE gateway_trxid=? FOR UPDATE");$dup->execute([$payment['trxid']]);$existingEvent=null;foreach($dup->fetchAll(PDO::FETCH_ASSOC) as $eventRow){if(self::gatewayEventKey((string)$eventRow['gateway'])===self::gatewayEventKey((string)$gateway)){if(!$samePayment||(string)$eventRow['reference_code']!==(string)$intent['ref_code'])throw new RuntimeException('Duplicate gateway TrxID already used by another payment.');$existingEvent=$eventRow;}}
            if(!$samePayment){$u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='paid',gateway_trxid=?,sender_phone=?,paid_amount=?,sms_hash=?,paid_at=NOW() WHERE id=?");$u->execute([$payment['trxid'],$payment['sender'],$payment['amount'],hash('sha256',$sms),$intent['id']]);}elseif($adminOverride&&$intent['status']!=='paid'){$u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='paid',result_message='Admin re-verification; retrying package recharge' WHERE id=?");$u->execute([$intent['id']]);}
            if(!$existingEvent){$event=$db->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message) VALUES(?,?,?,'customer_payment',?,?,'paid','Customer payment received')");$event->execute([self::gatewayEventKey((string)$gateway),$payment['trxid'],$reseller['id'],$intent['ref_code'],hash('sha256',$sms)]);}
            if($adminOverride){$audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,'payment.admin_verified',?,NOW())");$audit->execute([(int)$reseller['id'],$adminId,json_encode(['source'=>'reseller_customer_payment','payment_id'=>(int)$intent['id'],'customer_id'=>(int)$intent['customer_id'],'gateway_trxid'=>$payment['trxid'],'amount'=>(float)$payment['amount'],'reason'=>(string)$sms],JSON_UNESCAPED_SLASHES)]);}
            if($adminOverride){$reserveCheck=$db->prepare("SELECT id FROM tbl_reseller_wallet_transactions WHERE idempotency_key=? LIMIT 1");$reserveCheck->execute(['payment-intent:'.(int)$intent['id'].':reserve']);if($reserveCheck->fetchColumn())throw new RuntimeException('This package payment already reserved reseller funds. It needs Admin reconciliation; do not retry or recharge it again from this dashboard.');}
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        return self::rechargeFromIntent($reseller,$intent,$payment,$adminOverride?$adminId:0);
    }

    private static function rechargeFromIntent($reseller,array $intent,array $payment,int $adminId=0)
    {
        $db=self::db();$amount=round((float)$intent['expected_amount'],2);$rid=(int)$reseller['id'];$db->beginTransaction();
        try{
            self::ensureWallet($rid);$q=$db->prepare("SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE");$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||$w['status']!=='active')throw new RuntimeException('Reseller wallet is locked.');
            $before=(float)$w['balance'];$reserved=(float)$w['reserved_balance'];
            $due=self::dueLimit($rid);if($before-$reserved+$due+0.0001<$amount)throw new RuntimeException('Customer has paid, but reseller wallet balance plus Admin-approved due limit is insufficient; Admin review required.');
            $afterReserved=round($reserved+$amount,2);$u=$db->prepare("UPDATE tbl_reseller_wallets SET reserved_balance=? WHERE id=?");$u->execute([$afterReserved,$w['id']]);
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'package_reserve','reserve',$amount,$before,$afterReserved,
                'payment-intent:'.$intent['id'].':reserve','customer_payment',$intent['id'],'Reserved pending package recharge',0,$adminId?:null);
            $u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='processing',result_message='Wallet reserved; recharge in progress' WHERE id=? AND status='paid'");$u->execute([$intent['id']]);
            $db->commit();
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            $q=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='review',result_message=? WHERE id=?");$q->execute([substr($e->getMessage(),0,255),$intent['id']]);
            throw $e;
        }
        try{
            $customer=ORM::for_table('tbl_customers')->where('id',(int)$intent['customer_id'])->where('reseller_id',$rid)->find_one();
            $plan=ORM::for_table('tbl_plans')->where('id',(int)$intent['plan_id'])->where('enabled',1)->find_one();
            $assignedPackage=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$intent['plan_id'])->where('status',1)->find_one();
            if(!$customer||!$plan||!$assignedPackage)throw new RuntimeException('Customer or Admin-assigned package is no longer available; reserved balance held for Admin review.');
            if($customer['status']!=='Active'||($customer['approval_status']??'approved')!=='approved')throw new RuntimeException('Customer is inactive or awaiting Admin approval; reserved balance held for Admin review.');
            $currentPrice=(float)ResellerPackageManager::validatePrice($assignedPackage['customer_price']);
            if(abs($currentPrice-$amount)>0.009)throw new RuntimeException('Admin changed this package price after payment intent creation; reserved balance held for Admin review.');
            $previous=ORM::for_table('tbl_user_recharges')->where('customer_id',(int)$customer['id'])->where('status','on')->order_by_desc('id')->find_one();
            $currentAssignment=$previous?ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$previous['plan_id'])->find_one():null;
            $expiryOverride=ResellerPackageManager::assertRechargeAllowed($assignedPackage->as_array(),$previous?$previous->as_array():null,(int)$plan['id'],$currentAssignment?$currentAssignment->as_array():null);
            $note="Reseller Wallet customer payment\nRef: {$intent['ref_code']}\nGateway TrxID: {$payment['trxid']}\nPaid: {$amount}";
            $invoice=Package::rechargeUser((int)$customer['id'],(string)$plan['routers'],(int)$plan['id'],'Reseller Wallet','SmsForwarder',$note,0,$amount,null,false,null,$expiryOverride);
            if(!$invoice)throw new RuntimeException('Core recharge engine did not return an invoice; reserved balance held for Admin review.');
            $txn=ORM::for_table('tbl_transactions')->where('invoice',(string)$invoice)->where('user_id',(int)$customer['id'])->find_one();
            if(!$txn)throw new RuntimeException('Recharge invoice was not found; reserved balance held for Admin review.');
            $txn->price=number_format($amount,2,'.','');$txn->note=substr($note,0,250);$txn->save();
            try{ResellerPackageManager::auditCustomerChange($rid,(int)$customer['id'],$adminId?:0,$previous?$previous->as_array():null,$plan->as_array(),number_format($amount,2,'.',''),(string)$invoice,$expiryOverride);}catch(Throwable $auditError){error_log('Reseller package audit write failed: '.$auditError->getMessage());}
            $db->beginTransaction();
            $q=$db->prepare("SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE");$q->execute([$rid]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||(float)$w['balance']-(float)$w['reserved_balance']+self::dueLimit($rid)<-0.0001||(float)$w['reserved_balance']+0.0001<$amount)throw new RuntimeException('Wallet reserve reconciliation required.');
            $before=(float)$w['balance'];$reserved=(float)$w['reserved_balance'];$after=round($before-$amount,2);$afterReserved=round($reserved-$amount,2);
            $u=$db->prepare("UPDATE tbl_reseller_wallets SET balance=?,reserved_balance=? WHERE id=?");$u->execute([$after,$afterReserved,$w['id']]);
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'package_debit','debit',$amount,$after,$afterReserved,
                'payment-intent:'.$intent['id'].':debit','customer_payment',$intent['id'],'Recharge invoice '.$invoice,0,$adminId?:null);
            $u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='recharged',phpnuxbill_transaction_id=?,invoice=?,result_message='Recharge completed',recharged_at=NOW() WHERE id=? AND status='processing'");
            $u->execute([(int)$txn['id'],(string)$invoice,$intent['id']]);$db->commit();
            try{if(!class_exists('ResellerNotificationCenter'))require_once __DIR__.'/ResellerNotificationCenter.php';ResellerNotificationCenter::notifyEvent($rid,'customer_recharge',['customer'=>(string)$customer['username'],'amount'=>number_format($amount,2,'.',''),'balance'=>number_format($after,2,'.',''),'reference'=>(string)$intent['ref_code']]);ResellerNotificationCenter::notifyEvent($rid,'wallet_low',['balance'=>number_format($after,2,'.','')]);if($after<0)ResellerNotificationCenter::notifyEvent($rid,'due_limit',['balance'=>number_format($after,2,'.',''),'due_limit'=>number_format(self::dueLimit($rid),2,'.','')]);}catch(Throwable $notifyError){error_log('[ResellerNotification] '.$notifyError->getMessage());}
            return ['status'=>'success','message'=>'Customer payment received and package recharge completed','ref'=>$intent['ref_code'],'invoice'=>$invoice,
                'username'=>$customer['username'],'debited'=>$amount,'wallet_balance'=>$after];
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            $q=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='review',result_message=? WHERE id=?");$q->execute([substr($e->getMessage(),0,255),$intent['id']]);
            throw new RuntimeException('Payment is received but recharge needs Admin review; wallet funds remain reserved. '.$e->getMessage());
        }
    }

    public static function getGatewayConfig($rid){return ORM::for_table('tbl_reseller_gateway_configs')->where('reseller_id',(int)$rid)->find_array();}
}
