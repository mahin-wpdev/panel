<?php
/**
 * Atomic reseller/customer wallet transfers.
 * A customer credit consumes reseller funds; a customer debit returns funds.
 */
class ResellerCustomerWallet
{
    public static function adjust(int $resellerId, int $customerId, string $operation, $amount, string $operationKey, int $actorId): array
    {
        $amountText = trim((string)$amount);
        if (!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $amountText)) {
            throw new InvalidArgumentException('Enter a valid amount.');
        }
        $amount = round((float)$amountText, 2);
        if ($amount <= 0 || !in_array($operation, ['credit','debit'], true)) {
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
            if ($operation === 'credit') {
                if ($resellerBefore - $reserved + 0.0001 < $amount) throw new RuntimeException('Insufficient available reseller wallet balance.');
                $customerAfter = round($customerBefore + $amount,2);
                $resellerAfter = round($resellerBefore - $amount,2);
            } else {
                if ($customerBefore + 0.0001 < $amount) throw new RuntimeException('Insufficient customer wallet balance.');
                $customerAfter = round($customerBefore - $amount,2);
                $resellerAfter = round($resellerBefore + $amount,2);
            }

            $u = $db->prepare('UPDATE tbl_customers SET balance=? WHERE id=? AND reseller_id=?');
            $u->execute([$customerAfter,$customerId,$resellerId]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Customer wallet update failed.');
            $u = $db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance>=?');
            $u->execute([$resellerAfter,(int)$wallet['id'],$operation === 'credit' ? $amount : 0]);
            if ($u->rowCount() !== 1) throw new RuntimeException('Reseller wallet update failed.');

            $direction = $operation === 'credit' ? 'debit' : 'credit';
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
