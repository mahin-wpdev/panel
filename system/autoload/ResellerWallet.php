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

    public static function createTopup($reseller,$amount,$gateway)
    {
        $amount=round((float)$amount,2);$gateway=strtolower(trim((string)$gateway));
        if($amount<=0||$amount>1000000)throw new RuntimeException('Enter a valid top-up amount.');
        if(!isset(self::gateways()[$gateway]))throw new RuntimeException('Unsupported payment gateway.');
        $setting=ORM::for_table('tbl_autopayment_gateway_settings')->where('gateway',$gateway)->find_one();
        if(!$setting||(int)$setting['is_enabled']!==1||trim((string)$setting['receiver_number'])==='')throw new RuntimeException('This Admin gateway is not configured or enabled.');
        $quote=ResellerCommission::quote($amount,(float)$reseller['topup_bonus_percent'],ResellerCommission::enabled());$rate=$quote['rate'];$bonus=$quote['commission'];self::assertCreditLimits((int)$reseller['id'],$amount+$bonus);$ref=self::makeRef();
        $q=self::db()->prepare("INSERT INTO tbl_reseller_topup_requests(reseller_id,amount,bonus_percent,bonus_amount,total_credit,gateway,ref_code,status,expires_at)
            VALUES(?,?,?,?,?,?,?,'pending',DATE_ADD(NOW(),INTERVAL 30 MINUTE))");
        $q->execute([(int)$reseller['id'],$amount,$rate,$bonus,$amount+$bonus,$gateway,$ref]);
        return ['id'=>(int)self::db()->lastInsertId(),'amount'=>$amount,'bonus_percent'=>$rate,'bonus'=>$bonus,'total'=>$amount+$bonus,
            'gateway'=>$gateway,'gateway_name'=>self::gateways()[$gateway],'receiver'=>$setting['receiver_number'],'ref'=>$ref,'expires'=>date('Y-m-d H:i:s',time()+1800)];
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

    public static function createCustomerIntent($rid,$customerId,$planId,$gateway)
    {
        $gateway=strtolower(trim((string)$gateway));
        if(!isset(self::gateways()[$gateway]))throw new RuntimeException('Unsupported gateway.');
        $customer=ORM::for_table('tbl_customers')->where('id',(int)$customerId)->where('reseller_id',(int)$rid)->find_one();
        if(!$customer)throw new RuntimeException('Customer is not assigned to this reseller.');
        if($customer['status']!=='Active')throw new RuntimeException('Customer service must be Active before a paid package recharge can be created.');
        if(($customer['approval_status']??'approved')!=='approved')throw new RuntimeException('Customer requires Admin approval.');
        $pkg=ORM::for_table('tbl_reseller_packages')->where('reseller_id',(int)$rid)->where('plan_id',(int)$planId)->where('status',1)->find_one();
        if(!$pkg)throw new RuntimeException('This package is not assigned to your reseller account.');
        $plan=ORM::for_table('tbl_plans')->where('id',(int)$planId)->where('enabled',1)->find_one();
        if(!$plan)throw new RuntimeException('Package is disabled.');
        $active=ORM::for_table('tbl_user_recharges')->where('customer_id',(int)$customerId)->where('status','on')->order_by_desc('id')->find_one();
        $currentAssignment=$active?ORM::for_table('tbl_reseller_packages')->where('reseller_id',(int)$rid)->where('plan_id',(int)$active['plan_id'])->find_one():null;
        ResellerPackageManager::assertRechargeAllowed($pkg->as_array(),$active?$active->as_array():null,(int)$planId,$currentAssignment?$currentAssignment->as_array():null);
        $cfg=ORM::for_table('tbl_reseller_gateway_configs')->where('reseller_id',(int)$rid)->where('gateway',$gateway)->where('is_enabled',1)->find_one();
        if(!$cfg||trim((string)$cfg['receiver_number'])==='')throw new RuntimeException('Configure your merchant receiver first.');
        // The Admin-set reseller customer price is authoritative; request data cannot override it.
        $price=(float)ResellerPackageManager::validatePrice($pkg['customer_price']);
        $ref=self::makeRef();
        $q=self::db()->prepare("INSERT INTO tbl_reseller_customer_payments(reseller_id,customer_id,plan_id,expected_amount,gateway,ref_code,status,expires_at)
            VALUES(?,?,?,?,?,?,'pending',DATE_ADD(NOW(),INTERVAL 30 MINUTE))");
        $q->execute([(int)$rid,(int)$customerId,(int)$planId,$price,$gateway,$ref]);
        return ['id'=>(int)self::db()->lastInsertId(),'customer'=>$customer['username'],'plan'=>$plan['name_plan'],'amount'=>$price,
            'gateway'=>$gateway,'gateway_name'=>self::gateways()[$gateway],'receiver'=>$cfg['receiver_number'],'ref'=>$ref];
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
            $db->commit();return ['duplicate'=>false,'deposit'=>$amount,'bonus'=>$bonus,'total'=>$total,'balance'=>$after];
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
            $db->commit();return ['duplicate'=>false,'balance'=>$after];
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
            $db->commit();return ['duplicate'=>false,'adjustment'=>$delta,'balance'=>$after];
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

    public static function creditTopupFromSms($gateway,array $payment,$sms,int $adminId=0,bool $adminOverride=false)
    {
        if(empty($payment['ref'])||empty($payment['trxid']))throw new RuntimeException('Payment SMS has no reference or TrxID.');
        $db=self::db();$db->beginTransaction();
        try{
            $q=$db->prepare("SELECT * FROM tbl_reseller_topup_requests WHERE ref_code=? AND gateway=? FOR UPDATE");$q->execute([$payment['ref'],$gateway]);$req=$q->fetch(PDO::FETCH_ASSOC);
            if(!$req)throw new RuntimeException('Top-up reference not found.');
            if($req['status']==='credited'){if(empty($req['gateway_trxid'])||!hash_equals((string)$req['gateway_trxid'],(string)$payment['trxid']))throw new RuntimeException('This top-up was already credited using a different gateway TrxID.');$db->commit();return ['status'=>'success','message'=>'Top-up already credited','duplicate'=>true,'ref'=>$req['ref_code']];}
            if(!empty($req['gateway_trxid'])&&!hash_equals((string)$req['gateway_trxid'],(string)$payment['trxid']))throw new RuntimeException('A different gateway TrxID is already attached to this top-up request.');
            if($adminOverride ? !in_array($req['status'],['pending','review','expired'],true) : $req['status']!=='pending')throw new RuntimeException('Top-up request is not pending or reviewable.');
            if(!$adminOverride && strtotime($req['expires_at'])<time()){$u=$db->prepare("UPDATE tbl_reseller_topup_requests SET status='expired' WHERE id=?");$u->execute([$req['id']]);$db->commit();throw new RuntimeException('Top-up request has expired.');}
            if(abs((float)$req['amount']-(float)$payment['amount'])>0.009)throw new RuntimeException('Received amount does not match top-up request.');
            $dup=$db->prepare("SELECT id FROM tbl_reseller_topup_requests WHERE gateway=? AND gateway_trxid=? LIMIT 1");$dup->execute([$gateway,$payment['trxid']]);if($dup->fetch())throw new RuntimeException('Duplicate gateway TrxID.');
            $dup=$db->prepare("SELECT id FROM tbl_reseller_customer_payments WHERE gateway=? AND gateway_trxid=? LIMIT 1");$dup->execute([$gateway,$payment['trxid']]);if($dup->fetch())throw new RuntimeException('Duplicate gateway TrxID already used by a customer payment.');
            $dup=$db->prepare("SELECT id,gateway FROM tbl_reseller_wallet_payment_events WHERE gateway_trxid=? FOR UPDATE");$dup->execute([$payment['trxid']]);foreach($dup->fetchAll(PDO::FETCH_ASSOC) as $eventRow)if(self::gatewayEventKey((string)$eventRow['gateway'])===self::gatewayEventKey((string)$gateway))throw new RuntimeException('Duplicate gateway TrxID already used by another payment.');
            self::ensureWallet($req['reseller_id']);$q=$db->prepare("SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE");$q->execute([$req['reseller_id']]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||$w['status']!=='active')throw new RuntimeException('Reseller wallet is locked.');
            $before=(float)$w['balance'];$reserved=(float)$w['reserved_balance'];$deposit=(float)$req['amount'];$quote=ResellerCommission::quote($deposit,(float)$req['bonus_percent'],ResellerCommission::enabled());$rate=$quote['rate'];$bonus=$quote['commission'];self::assertCreditLimits((int)$req['reseller_id'],$deposit+$bonus);$after=round($before+$deposit+$bonus,2);
            $u=$db->prepare("UPDATE tbl_reseller_wallets SET balance=? WHERE id=?");$u->execute([$after,$w['id']]);
            $row=['reseller_id'=>(int)$req['reseller_id'],'balance'=>$before,'reserved_balance'=>$reserved];$prefix='sms-topup:'.$gateway.':'.$payment['trxid'];
            self::ledger($db,$row,'topup_deposit','credit',$deposit,$before+$deposit,$reserved,$prefix.':principal','topup',$req['id'],'Gateway TrxID '.$payment['trxid'],$rate,$adminOverride?($adminId?:null):null);
            $row['balance']=$before+$deposit;
            if($bonus>0)self::ledger($db,$row,'topup_bonus','credit',$bonus,$after,$reserved,$prefix.':bonus','topup',$req['id'],'Top-up bonus '.number_format($rate,2).'%', $rate,$adminOverride?($adminId?:null):null);
            ResellerCommission::recordWalletTopup($db,$req,$bonus,$rate,$payment['ref']);
            $u=$db->prepare("UPDATE tbl_reseller_topup_requests SET status='credited',bonus_percent=?,bonus_amount=?,total_credit=?,gateway_trxid=?,sender_phone=?,sms_hash=?,paid_at=NOW(),credited_at=NOW() WHERE id=?");
            $u->execute([$rate,$bonus,$deposit+$bonus,$payment['trxid'],$payment['sender'],hash('sha256',$sms),$req['id']]);
            $event=$db->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message) VALUES(?,?,?,'admin_topup',?,?,'credited','Top-up credited')");
            $event->execute([self::gatewayEventKey((string)$gateway),$payment['trxid'],$req['reseller_id'],$payment['ref'],hash('sha256',$sms)]);
            if($adminOverride){$audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,'payment.admin_verified',?,NOW())");$audit->execute([(int)$req['reseller_id'],$adminId,json_encode(['source'=>'reseller_topup','topup_id'=>(int)$req['id'],'gateway_trxid'=>$payment['trxid'],'amount'=>$deposit,'reason'=>(string)$sms],JSON_UNESCAPED_SLASHES)]);}
            $db->commit();return ['status'=>'success','message'=>'Reseller wallet top-up credited','reseller_id'=>(int)$req['reseller_id'],
                'deposit'=>$deposit,'bonus'=>$bonus,'total_credit'=>$deposit+$bonus,'balance'=>$after,'ref'=>$req['ref_code']];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function creditTopupByResellerReference($gateway, array $payment, $sms, ?int $expectedResellerId = null, int $adminId = 0)
    {
        $incomingRef = strtolower(trim((string)($payment['ref'] ?? '')));
        if (!preg_match('/^([a-z0-9_-]{2,64})\.reseller$/', $incomingRef, $match)) {
            return null;
        }
        $code = $match[1];
        $resellers = ORM::for_table('tbl_resellers')->table_alias('r')->select_many('r.*','u.username')
            ->join('tbl_users',['r.user_id','=','u.id'],'u')->where('r.status','active')
            ->where_raw('(LOWER(r.reseller_code)=? OR LOWER(r.customer_prefix)=? OR LOWER(u.username)=?)',[$code,$code,$code])
            ->find_many();
        if (count($resellers) !== 1) {
            throw new RuntimeException(count($resellers) ? 'Reseller reference is ambiguous; Admin review required.' : 'No active reseller matches Ref '.$incomingRef);
        }
        $reseller=$resellers[0];
        if ($expectedResellerId !== null && (int)$reseller['id'] !== $expectedResellerId) {
            throw new RuntimeException('SMS gateway device is not assigned to the reseller in this payment reference.');
        }
        $amount=round((float)($payment['amount']??0),2);$trxid=trim((string)($payment['trxid']??''));
        if($amount<=0||$trxid==='')throw new RuntimeException('Invalid amount or missing gateway TrxID.');
        $db=self::db();$db->beginTransaction();
        try{
            $dup=$db->prepare("SELECT id,reseller_id,payment_reference FROM tbl_reseller_topup_requests WHERE gateway=? AND gateway_trxid=? FOR UPDATE");
            $dup->execute([$gateway,$trxid]);
            $existingTopup=$dup->fetch(PDO::FETCH_ASSOC);if($existingTopup){if((int)$existingTopup['reseller_id']!==(int)$reseller['id']||(string)$existingTopup['payment_reference']!==$incomingRef)throw new RuntimeException('This gateway TrxID has already been used for another reseller payment.');$db->commit();return ['status'=>'success','message'=>'Reseller top-up already processed','duplicate'=>true,'trxid'=>$trxid];}
            $dup=$db->prepare("SELECT id,event_type,gateway FROM tbl_reseller_wallet_payment_events WHERE gateway_trxid=? FOR UPDATE");
            $dup->execute([$trxid]);
            foreach($dup->fetchAll(PDO::FETCH_ASSOC) as $eventRow)if(self::gatewayEventKey((string)$eventRow['gateway'])===self::gatewayEventKey((string)$gateway))throw new RuntimeException('This gateway TrxID has already been used by another wallet payment.');
            self::ensureWallet((int)$reseller['id']);
            $q=$db->prepare("SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE");$q->execute([(int)$reseller['id']]);$w=$q->fetch(PDO::FETCH_ASSOC);
            if(!$w||$w['status']!=='active')throw new RuntimeException('Reseller wallet is locked.');
            $quote=ResellerCommission::quote($amount,(float)$reseller['topup_bonus_percent'],ResellerCommission::enabled());$rate=$quote['rate'];$bonus=$quote['commission'];self::assertCreditLimits((int)$reseller['id'],$amount+$bonus);
            $before=(float)$w['balance'];$reserved=(float)$w['reserved_balance'];$after=round($before+$amount+$bonus,2);
            $internalRef='AUTO'.strtoupper(substr(hash('sha256',$gateway.':'.$trxid),0,20));
            $q=$db->prepare("INSERT INTO tbl_reseller_topup_requests
              (reseller_id,amount,bonus_percent,bonus_amount,total_credit,gateway,ref_code,payment_reference,gateway_trxid,sender_phone,status,sms_hash,paid_at,credited_at,expires_at)
              VALUES(?,?,?,?,?,?,?,?,?,?,'credited',?,NOW(),NOW(),NOW())");
            $q->execute([(int)$reseller['id'],$amount,$rate,$bonus,$amount+$bonus,$gateway,$internalRef,$incomingRef,$trxid,
              (string)($payment['sender']??''),hash('sha256',(string)$sms)]);
            $topupId=(int)$db->lastInsertId();
            $u=$db->prepare("UPDATE tbl_reseller_wallets SET balance=? WHERE id=?");$u->execute([$after,(int)$w['id']]);
            $row=['reseller_id'=>(int)$reseller['id'],'balance'=>$before,'reserved_balance'=>$reserved];$prefix='sms-topup:'.$gateway.':'.$trxid;
            self::ledger($db,$row,'topup_deposit','credit',$amount,$before+$amount,$reserved,$prefix.':principal','topup',$topupId,'Automatic reseller top-up Ref '.$incomingRef,$rate,$adminId?:null);
            $row['balance']=$before+$amount;
            if($bonus>0)self::ledger($db,$row,'topup_bonus','credit',$bonus,$after,$reserved,$prefix.':bonus','topup',$topupId,'Automatic top-up bonus '.number_format($rate,2).'%', $rate,$adminId?:null);
            ResellerCommission::recordWalletTopup($db,['id'=>$topupId,'reseller_id'=>(int)$reseller['id'],'amount'=>$amount],$bonus,$rate,$incomingRef);
            $event=$db->prepare("INSERT INTO tbl_reseller_wallet_payment_events(gateway,gateway_trxid,reseller_id,event_type,reference_code,sms_hash,status,message)
              VALUES(?,?,?,'admin_topup',?,?,'credited','Automatic reseller reference top-up')");
            $event->execute([self::gatewayEventKey((string)$gateway),$trxid,(int)$reseller['id'],$incomingRef,hash('sha256',(string)$sms)]);
            if($adminId>0){$audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,'payment.admin_verified',?,NOW())");$audit->execute([(int)$reseller['id'],$adminId,json_encode(['source'=>'sms_reseller_reference','reference'=>$incomingRef,'gateway_trxid'=>$trxid,'amount'=>$amount],JSON_UNESCAPED_SLASHES)]);}
            $db->commit();
            return ['status'=>'success','message'=>'Reseller wallet auto top-up credited','reseller'=>$reseller['username'],
              'reference'=>$incomingRef,'deposit'=>$amount,'bonus_percent'=>$rate,'bonus'=>$bonus,'total_credit'=>$amount+$bonus,'wallet_balance'=>$after,'trxid'=>$trxid];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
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
            if($before-$reserved+0.0001<$amount)throw new RuntimeException('Customer has paid, but reseller wallet has insufficient available balance; Admin review required.');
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
            if(!$w||(float)$w['balance']+0.0001<$amount||(float)$w['reserved_balance']+0.0001<$amount)throw new RuntimeException('Wallet reserve reconciliation required.');
            $before=(float)$w['balance'];$reserved=(float)$w['reserved_balance'];$after=round($before-$amount,2);$afterReserved=round($reserved-$amount,2);
            $u=$db->prepare("UPDATE tbl_reseller_wallets SET balance=?,reserved_balance=? WHERE id=?");$u->execute([$after,$afterReserved,$w['id']]);
            self::ledger($db,['reseller_id'=>$rid,'balance'=>$before,'reserved_balance'=>$reserved],'package_debit','debit',$amount,$after,$afterReserved,
                'payment-intent:'.$intent['id'].':debit','customer_payment',$intent['id'],'Recharge invoice '.$invoice,0,$adminId?:null);
            $u=$db->prepare("UPDATE tbl_reseller_customer_payments SET status='recharged',phpnuxbill_transaction_id=?,invoice=?,result_message='Recharge completed',recharged_at=NOW() WHERE id=? AND status='processing'");
            $u->execute([(int)$txn['id'],(string)$invoice,$intent['id']]);$db->commit();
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
