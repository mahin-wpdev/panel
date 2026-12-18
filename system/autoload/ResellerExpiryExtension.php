<?php
/** Customer-wallet-funded prorata extension of an Admin-assigned active package. */
require_once __DIR__.'/ResellerPackageManager.php';

class ResellerExpiryExtension
{
    private static function validityDays(array $plan): float
    {
        $value = (float)($plan['validity'] ?? 0);
        if ($value <= 0) return 0;
        $unit = strtolower((string)($plan['validity_unit'] ?? ''));
        if ($unit === 'days') return $value;
        if ($unit === 'hrs') return $value / 24;
        if ($unit === 'mins') return $value / 1440;
        if ($unit === 'months' || $unit === 'period') {
            $start = new DateTimeImmutable('today');
            $end = $start->modify('+' . (int)$value . ' months');
            return max(1, (float)$start->diff($end)->days);
        }
        return 0;
    }

    private static function taxAmount(float $baseAmount): float
    {
        global $config;
        if (($config['enable_tax'] ?? 'no') !== 'yes') return 0.0;
        $rateSetting=$config['tax_rate'] ?? 0;
        $rate=$rateSetting === 'custom' ? (float)($config['custom_tax_rate'] ?? 0) : (float)$rateSetting;
        return round((float)Package::tax($baseAmount,$rate),2);
    }

    public static function extend(int $resellerId, int $customerId, int $extraDays, string $operationKey, int $actorId): array
    {
        if ($extraDays < 1 || $extraDays > 365) throw new InvalidArgumentException('Extension must be between 1 and 365 days.');
        if (!preg_match('/^[a-f0-9]{32}$/i', $operationKey)) throw new InvalidArgumentException('Invalid operation reference.');

        $db = ORM::get_db();
        $lockName = 'jm_wallet_' . $customerId;
        $lock = $db->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Customer wallet is busy; retry shortly.');

        try {
            $q = $db->prepare('SELECT * FROM tbl_reseller_expiry_extension_operations WHERE operation_key=? LIMIT 1');
            $q->execute([$operationKey]);
            $prior = $q->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                if ((int)$prior['reseller_id'] !== $resellerId || (int)$prior['customer_id'] !== $customerId) {
                    throw new RuntimeException('Operation reference is already in use.');
                }
                if ($prior['status'] === 'completed') return ['duplicate'=>true,'invoice'=>$prior['invoice'],
                    'amount'=>(float)$prior['amount'],'expires_at'=>$prior['expiry_after']];
                throw new RuntimeException('This expiry operation is pending Admin reconciliation and cannot be repeated.');
            }

            $q = $db->prepare('SELECT id,username,balance,status,approval_status,reseller_id FROM tbl_customers WHERE id=? AND reseller_id=? AND archived_at IS NULL FOR UPDATE');
            $q->execute([$customerId,$resellerId]);
            $customer = $q->fetch(PDO::FETCH_ASSOC);
            if (!$customer) throw new RuntimeException('Customer does not belong to this reseller.');
            if ($customer['status'] !== 'Active' || $customer['approval_status'] !== 'approved') {
                throw new RuntimeException('Customer must be approved and active.');
            }

            $q = $db->prepare("SELECT * FROM tbl_user_recharges WHERE customer_id=? AND routers NOT IN ('balance','Custom Balance') ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$customerId]);
            $active = $q->fetch(PDO::FETCH_ASSOC);
            if (!$active) throw new RuntimeException('Customer has no previous internet package to extend.');

            $plan = ORM::for_table('tbl_plans')->where('id',(int)$active['plan_id'])->where('enabled',1)->find_one();
            if (!$plan) throw new RuntimeException('The active package is no longer enabled.');
            $assigned = ORM::for_table('tbl_reseller_packages')->where('reseller_id',$resellerId)
                ->where('plan_id',(int)$plan['id'])->where('status',1)->find_one();
            if (!$assigned) throw new RuntimeException('The active package is not assigned to this reseller.');

            $validityDays = self::validityDays($plan->as_array());
            $packagePrice = (float)ResellerPackageManager::validatePrice($assigned['customer_price']);
            if ($validityDays <= 0 || $packagePrice <= 0) throw new RuntimeException('Package validity or Admin price is invalid.');
            $baseAmount = round(($packagePrice / $validityDays) * $extraDays,2);
            if ($baseAmount < 0.01) throw new RuntimeException('Prorata extension amount is below the minimum charge.');
            $taxAmount=self::taxAmount($baseAmount);$amount=round($baseAmount+$taxAmount,2);

            $oldTs = strtotime((string)$active['expiration'].' '.(string)$active['time']);
            $baseTs = ($oldTs !== false && $oldTs > time()) ? $oldTs : time();
            $newTs = $baseTs + ($extraDays * 86400);
            $expiryAfter = date('Y-m-d H:i:s',$newTs);
            $expiryBefore = $oldTs === false ? null : date('Y-m-d H:i:s',$oldTs);
            if ((float)$customer['balance'] + 0.0001 < $amount) throw new RuntimeException('Insufficient customer wallet balance.');

            $q = $db->prepare("INSERT INTO tbl_reseller_expiry_extension_operations
                (operation_key,reseller_id,customer_id,plan_id,extra_days,amount,expiry_before,expiry_after,status,actor_id,created_at,updated_at)
                VALUES(?,?,?,?,?,?,?,?,'processing',?,NOW(),NOW())");
            $q->execute([$operationKey,$resellerId,$customerId,(int)$plan['id'],$extraDays,$amount,$expiryBefore,$expiryAfter,$actorId]);

            $note = 'Prorata expiry extension: '.$extraDays.' day(s); Admin package price '.number_format($packagePrice,2).
                '; validity '.number_format($validityDays,4).' days; base '.number_format($baseAmount,2).'; tax '.number_format($taxAmount,2).'; customer wallet debit '.number_format($amount,2).
                '; operation '.$operationKey;
            try {
                $invoice = Package::rechargeUser($customerId,(string)$plan['routers'],(int)$plan['id'],
                    'Customer Wallet','Reseller Expiry Extension',$note,$taxAmount,$baseAmount,$operationKey,false,null,$expiryAfter);
                if (!is_string($invoice) || $invoice === '') throw new RuntimeException('Package engine did not confirm expiry extension.');
                $txn = ORM::for_table('tbl_transactions')->where('invoice',$invoice)->where('user_id',$customerId)->find_one();
                if (!$txn) throw new RuntimeException('Expiry extension invoice is missing; Admin review required.');

                $db->beginTransaction();
                $q = $db->prepare('SELECT balance FROM tbl_customers WHERE id=? AND reseller_id=? AND archived_at IS NULL FOR UPDATE');
                $q->execute([$customerId,$resellerId]);
                $before = $q->fetchColumn();
                if ($before === false || (float)$before + 0.0001 < $amount) throw new RuntimeException('Customer wallet balance changed; Admin reconciliation required.');
                $after = round((float)$before - $amount,2);
                $u = $db->prepare('UPDATE tbl_customers SET balance=? WHERE id=? AND reseller_id=? AND archived_at IS NULL AND balance>=?');
                $u->execute([$after,$customerId,$resellerId,$amount]);
                if ($u->rowCount() !== 1) throw new RuntimeException('Customer wallet debit failed.');
                $q = $db->prepare("INSERT INTO tbl_reseller_customer_wallet_ledger
                    (reseller_id,customer_id,actor_id,operation,amount,customer_balance_before,customer_balance_after,
                     reseller_balance_before,reseller_balance_after,operation_key,note,created_at)
                    VALUES(?,?,?,'debit',?,?,?,?,?,?,?,NOW())");
                $q->execute([$resellerId,$customerId,$actorId,$amount,(float)$before,$after,null,null,$operationKey,
                    'Prorata expiry extension invoice '.$invoice]);
                $u = $db->prepare("UPDATE tbl_reseller_expiry_extension_operations SET status='completed',invoice=?,customer_balance_after=?,updated_at=NOW() WHERE operation_key=? AND status='processing'");
                $u->execute([$invoice,$after,$operationKey]);
                if ($u->rowCount() !== 1) throw new RuntimeException('Could not finalize expiry extension record.');
                $q = $db->prepare('INSERT INTO tbl_reseller_activity_logs(reseller_id,customer_id,action,details,created_at) VALUES(?,?,?,?,NOW())');
                $q->execute([$resellerId,$customerId,'customer_expiry_extended',
                    'Actor #'.$actorId.'; +'.$extraDays.' days; debit '.$amount.'; expiry '.$expiryAfter.'; invoice '.$invoice]);
                $db->commit();
                return ['duplicate'=>false,'invoice'=>$invoice,'amount'=>$amount,'expires_at'=>$expiryAfter,'customer_balance'=>$after];
            } catch (Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                $u = $db->prepare("UPDATE tbl_reseller_expiry_extension_operations SET status='review',result_message=?,updated_at=NOW() WHERE operation_key=? AND status='processing'");
                $u->execute([mb_substr($error->getMessage(),0,500),$operationKey]);
                throw new RuntimeException('Expiry extension needs Admin reconciliation; do not retry this reference. '.$error->getMessage(),0,$error);
            }
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
