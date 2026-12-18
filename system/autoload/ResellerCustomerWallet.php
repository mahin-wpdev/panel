<?php
/**
 * Atomic Send Money operation: credits only the owned Customer Wallet.
 * Package activation/recharge is handled by a separate billing workflow.
 */
class ResellerCustomerWallet
{
    /** Atomically credit only Customer Wallet from a verified bKash Personal SMS. */
    public static function creditFromSms(PDO $db,int $resellerId,int $customerId,int $actorId,string $deviceId,int $localId,array $payment,string $smsHash): string
    {
        $amount=round((float)($payment['amount']??0),2);$trxid=trim((string)($payment['trxid']??''));$username=trim((string)($payment['username']??''));$sender=trim((string)($payment['sender']??''));
        if($amount<=0||$amount>1000000||!preg_match('/^[A-Za-z0-9]{6,40}$/D',$trxid)||!preg_match('/^[A-Za-z0-9_-]{2,64}$/D',$username)||!preg_match('/^[0-9]{10,15}$/D',$sender)||$actorId<=0)throw new InvalidArgumentException('Invalid bKash Send Money payment details.');
        $op=hash('sha256','sms-send-money:bkash_personal:'.$trxid);$lockName='jm_wallet_sms_'.substr(hash('sha256','bkash_personal:'.$trxid),0,32);$lock=$db->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);if((int)$lock->fetchColumn()!==1)return 'failed';
        try{$db->beginTransaction();try{
            $q=$db->prepare("INSERT INTO tbl_mobile_payment_receipts(payment_method,transaction_id,device_id,local_id,status,outcome_message,created_at) VALUES('bkash_personal',?,?,?,'processing','Wallet-only Send Money claim',NOW())");
            try{$q->execute([$trxid,$deviceId,$localId]);}catch(PDOException $e){if((string)$e->getCode()==='23000'||(int)($e->errorInfo[1]??0)===1062){$db->rollBack();return 'duplicate';}throw $e;}
            $q=$db->prepare('SELECT id,balance,reserved_balance,status FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');$q->execute([$resellerId]);$w=$q->fetch(PDO::FETCH_ASSOC);if(!$w||$w['status']!=='active')throw new RuntimeException('Reseller wallet is unavailable.');
            $q=$db->prepare("SELECT id,username,balance FROM tbl_customers WHERE id=? AND username=? AND reseller_id=? AND archived_at IS NULL AND approval_status='approved' FOR UPDATE");$q->execute([$customerId,$username,$resellerId]);$c=$q->fetch(PDO::FETCH_ASSOC);if(!$c)throw new RuntimeException('Customer reference does not match an approved customer.');
            $rb=round((float)$w['balance'],2);$reserved=round((float)$w['reserved_balance'],2);if($rb-$reserved+0.0001<$amount)throw new RuntimeException('Insufficient available reseller wallet balance.');$cb=round((float)$c['balance'],2);$ca=round($cb+$amount,2);$ra=round($rb-$amount,2);
            $q=$db->prepare('UPDATE tbl_customers SET balance=? WHERE id=? AND reseller_id=?');$q->execute([$ca,$customerId,$resellerId]);if($q->rowCount()!==1)throw new RuntimeException('Customer wallet credit failed.');
            $q=$db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance>=?');$q->execute([$ra,(int)$w['id'],$amount]);if($q->rowCount()!==1)throw new RuntimeException('Reseller wallet debit failed.');
            $q=$db->prepare("INSERT INTO tbl_reseller_wallet_transactions(reseller_id,type,direction,amount,bonus_percent,balance_before,balance_after,reserved_before,reserved_after,reference_type,reference_id,idempotency_key,note,admin_id) VALUES(?,'customer_wallet_credit','debit',?,0,?,?,?,?,?,?,?,?,NULL)");$q->execute([$resellerId,$amount,$rb,$ra,$reserved,$reserved,'sms_send_money',$customerId,'sms-send-money:'.$trxid,'bKash Send Money to '.$username]);
            $q=$db->prepare("INSERT INTO tbl_reseller_customer_wallet_ledger(reseller_id,customer_id,actor_id,operation,amount,customer_balance_before,customer_balance_after,reseller_balance_before,reseller_balance_after,operation_key,note,created_at) VALUES(?,?,?,'credit',?,?,?,?,?,?,?,NOW())");$q->execute([$resellerId,$customerId,$actorId,$amount,$cb,$ca,$rb,$ra,$op,'bKash Personal Send Money TrxID '.$trxid.' from '.$sender]);
            $details=json_encode(['gateway'=>'bkash_personal','transaction_id'=>$trxid,'customer_id'=>$customerId,'username'=>$username,'sender'=>$sender,'amount'=>$amount,'sms_hash'=>$smsHash,'device_id'=>$deviceId,'local_id'=>$localId,'customer_balance_before'=>$cb,'customer_balance_after'=>$ca,'reseller_balance_before'=>$rb,'reseller_balance_after'=>$ra],JSON_UNESCAPED_SLASHES);
            $q=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,'customer_wallet_sms_credit',?,NOW())");$q->execute([$resellerId,$actorId,$details]);
            $q=$db->prepare("UPDATE tbl_mobile_payment_receipts SET status='credited',outcome_message=?,completed_at=NOW() WHERE payment_method='bkash_personal' AND transaction_id=? AND device_id=? AND local_id=? AND status='processing'");$q->execute(['Customer Wallet credited: '.$username.'; amount '.$amount,$trxid,$deviceId,$localId]);
            $q=$db->prepare("UPDATE tbl_sms_gateway_inbox SET payment_status='credited',payment_method='bkash_personal',transaction_id=? WHERE device_id=? AND local_id=?");$q->execute([$trxid,$deviceId,$localId]);
            $q=$db->prepare("UPDATE tbl_sms_gateway_payment_audit SET transaction_id=?,payment_method='bkash_personal',outcome='credited',updated_at=NOW() WHERE device_id=? AND local_id=?");$q->execute([$trxid,$deviceId,$localId]);$db->commit();return 'credited';
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);}
    }

    public static function adjust(int $resellerId, int $customerId, string $operation, $amount, string $operationKey, int $actorId): array
    {
        $amountText = trim((string)$amount);
        if (!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $amountText)) {
            throw new InvalidArgumentException('Enter a valid amount.');
        }
        $amount = round((float)$amountText, 2);
        if ($amount <= 0 || $operation !== 'credit') {
            throw new InvalidArgumentException('Invalid wallet operation or amount.');
        }
        if (!preg_match('/^[a-f0-9]{32,64}$/i', $operationKey)) {
            throw new InvalidArgumentException('Invalid operation reference. Refresh and try again.');
        }

        ResellerWallet::ensureWallet($resellerId);
        $db = ORM::get_db();
        // Share the core customer-wallet lock used by Balance::purchase().
        $lockName = 'jm_wallet_' . $customerId;
        $lock = $db->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Customer wallet is busy; retry shortly.');
        $db->beginTransaction();
        try {
            $dupe = $db->prepare('SELECT * FROM tbl_reseller_customer_wallet_ledger WHERE operation_key=? FOR UPDATE');
            $dupe->execute([$operationKey]);
            $existing = $dupe->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ((int)$existing['reseller_id'] !== $resellerId || (int)$existing['customer_id'] !== $customerId) {
                    throw new RuntimeException('Operation reference has already been used.');
                }
                $db->commit();
                return ['duplicate'=>true,'customer_balance'=>(float)$existing['customer_balance_after'],
                    'reseller_balance'=>(float)$existing['reseller_balance_after']];
            }

            $q = $db->prepare('SELECT id,balance,reserved_balance,status FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');
            $q->execute([$resellerId]);
            $wallet = $q->fetch(PDO::FETCH_ASSOC);
            if (!$wallet || $wallet['status'] !== 'active') throw new RuntimeException('Reseller wallet is unavailable.');
            $q = $db->prepare('SELECT id,username,balance,reseller_id FROM tbl_customers WHERE id=? AND reseller_id=? AND archived_at IS NULL FOR UPDATE');
            $q->execute([$customerId,$resellerId]);
            $customer = $q->fetch(PDO::FETCH_ASSOC);
            if (!$customer) throw new RuntimeException('Customer does not belong to this reseller.');

            $customerBefore = round((float)$customer['balance'],2);
            $resellerBefore = round((float)$wallet['balance'],2);
            $reserved = round((float)$wallet['reserved_balance'],2);
            if ($resellerBefore - $reserved + 0.0001 < $amount) throw new RuntimeException('Insufficient available reseller wallet balance.');
            $customerAfter = round($customerBefore + $amount,2);
            $resellerAfter = round($resellerBefore - $amount,2);

            $u = $db->prepare('UPDATE tbl_customers SET balance=? WHERE id=? AND reseller_id=?');
            $u->execute([$customerAfter,$customerId,$resellerId]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Customer wallet update failed.');
            $u = $db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance>=?');
            $u->execute([$resellerAfter,(int)$wallet['id'],$amount]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Reseller wallet update failed.');

            $direction = 'debit';
            $key = 'customer-wallet:'.$operationKey;
            $q = $db->prepare("INSERT INTO tbl_reseller_wallet_transactions
                (reseller_id,type,direction,amount,bonus_percent,balance_before,balance_after,reserved_before,reserved_after,reference_type,reference_id,idempotency_key,note,admin_id)
                VALUES(?,?,?,?,0,?,?,?,?,?,?,?, ?,NULL)");
            $q->execute([$resellerId,'customer_wallet_'.$operation,$direction,$amount,$resellerBefore,$resellerAfter,
                $reserved,$reserved,'customer',$customerId,$key,'Customer '.$customer['username'].' wallet '.$operation]);

            $q = $db->prepare("INSERT INTO tbl_reseller_customer_wallet_ledger
                (reseller_id,customer_id,actor_id,operation,amount,customer_balance_before,customer_balance_after,
                 reseller_balance_before,reseller_balance_after,operation_key,note,created_at)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW())");
            $q->execute([$resellerId,$customerId,$actorId,$operation,$amount,$customerBefore,$customerAfter,
                $resellerBefore,$resellerAfter,$operationKey,'Reseller customer wallet '.$operation]);

            $q = $db->prepare('INSERT INTO tbl_reseller_activity_logs(reseller_id,customer_id,action,details,created_at) VALUES(?,?,?,?,NOW())');
            $q->execute([$resellerId,$customerId,'customer_wallet_'.$operation,
                'Actor #'.$actorId.'; amount '.$amount.'; customer balance '.$customerBefore.' -> '.$customerAfter.
                '; reseller balance '.$resellerBefore.' -> '.$resellerAfter.'; ref '.$operationKey]);
            $db->commit();
            return ['duplicate'=>false,'customer_balance'=>$customerAfter,'reseller_balance'=>$resellerAfter];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
