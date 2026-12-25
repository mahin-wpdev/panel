<?php
/**
 * Wallet billing isolated from legacy Hotspot/PPPoE package recharge.
 * All changes are transactional and serialized with the existing customer wallet lock.
 */
final class ManagedVpnBilling
{
    public static function purchaseWithWallet(int $customerId, int $planId, string $operationKey): array
    {
        if ($customerId < 1 || $planId < 1 || !preg_match('/^[a-f0-9]{32}$/D', $operationKey)) {
            throw new InvalidArgumentException('Invalid VPN purchase request.');
        }
        $db = ORM::get_db();
        $lockName = 'jm_wallet_' . $customerId;
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Wallet is busy. Please retry.');
        try {
            $db->beginTransaction();
            $q = $db->prepare('SELECT id,username,balance,reseller_id,status FROM tbl_customers WHERE id=? FOR UPDATE');
            $q->execute([$customerId]);
            $customer = $q->fetch(PDO::FETCH_ASSOC);
            if (!$customer || $customer['status'] !== 'Active') throw new RuntimeException('Customer account is not active.');

            $q = $db->prepare('SELECT id,name,price,validity_days,site_limit,device_limit,enabled FROM tbl_managed_vpn_plans WHERE id=? FOR UPDATE');
            $q->execute([$planId]);
            $plan = $q->fetch(PDO::FETCH_ASSOC);
            if (!$plan || (int)$plan['enabled'] !== 1) throw new RuntimeException('VPN plan is unavailable.');
            $amount = round((float)$plan['price'], 2);
            $days = (int)$plan['validity_days'];
            if (!is_finite($amount) || $amount <= 0 || $days < 1 || $days > 3650) throw new RuntimeException('VPN plan billing settings are invalid.');

            $q = $db->prepare('SELECT id,customer_id,plan_id,subscription_id,amount FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');
            $q->execute([$operationKey]);
            if ($existing = $q->fetch(PDO::FETCH_ASSOC)) {
                if ((int)$existing['customer_id'] !== $customerId || (int)$existing['plan_id'] !== $planId) {
                    throw new RuntimeException('This purchase request key is already bound to another account or plan.');
                }
                $db->commit();
                return ['subscription_id'=>(int)$existing['subscription_id'],'amount'=>(float)$existing['amount'],'idempotent'=>true];
            }

            if ((float)$customer['balance'] + 0.0001 < $amount) throw new RuntimeException('Insufficient wallet balance. Please add balance first.');
            $now = new DateTimeImmutable('now');
            $q = $db->prepare("SELECT id,plan_id,expires_at FROM tbl_managed_vpn_subscriptions WHERE customer_id=? AND status='active' AND expires_at>NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$customerId]);
            $active = $q->fetch(PDO::FETCH_ASSOC);
            if ($active && (int)$active['plan_id'] !== $planId) {
                throw new RuntimeException('An active VPN plan already exists. Renew the current plan before changing plans.');
            }

            if ($active) {
                $base = new DateTimeImmutable($active['expires_at']);
                if ($base < $now) $base = $now;
                $expires = $base->modify('+' . $days . ' days');
                $subscriptionId = (int)$active['id'];
                $q = $db->prepare("UPDATE tbl_managed_vpn_subscriptions SET expires_at=?,amount=amount+?,billing_status='paid',billing_operation_key=?,updated_at=NOW() WHERE id=? AND status='active'");
                $q->execute([$expires->format('Y-m-d H:i:s'),$amount,$operationKey,$subscriptionId]);
                if ($q->rowCount() !== 1) throw new RuntimeException('Could not renew the active VPN subscription.');
            } else {
                $expires = $now->modify('+' . $days . ' days');
                $q = $db->prepare("INSERT INTO tbl_managed_vpn_subscriptions (customer_id,reseller_id,plan_id,starts_at,expires_at,status,amount,billing_status,billing_operation_key,activated_at,created_by) VALUES (?,?,?,?,?,'active',?,'paid',?,NOW(),?)");
                $q->execute([$customerId,(int)$customer['reseller_id'],$planId,$now->format('Y-m-d H:i:s'),$expires->format('Y-m-d H:i:s'),$amount,$operationKey,$customerId]);
                $subscriptionId = (int)$db->lastInsertId();
            }

            $debit = $db->prepare('UPDATE tbl_customers SET balance=balance-? WHERE id=? AND balance>=?');
            $debit->execute([$amount,$customerId,$amount]);
            if ($debit->rowCount() !== 1) throw new RuntimeException('Wallet debit failed; VPN purchase was rolled back.');

            $q = $db->prepare("INSERT INTO tbl_managed_vpn_payments (customer_id,reseller_id,plan_id,subscription_id,amount,payment_method,status,operation_key,created_at) VALUES (?,?,?,?,?,'wallet','paid',?,NOW())");
            $q->execute([$customerId,(int)$customer['reseller_id'],$planId,$subscriptionId,$amount,$operationKey]);
            $q = $db->prepare("INSERT INTO tbl_managed_vpn_events (site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES (0,?,?,'customer',?,'wallet_purchase_paid',?)");
            $q->execute([$customerId,(int)$customer['reseller_id'],$customerId,'Subscription #'.$subscriptionId.' · Plan '.$planId.' · Amount '.$amount]);
            $db->commit();
            return ['subscription_id'=>$subscriptionId,'amount'=>$amount,'expires_at'=>$expires->format('Y-m-d H:i:s'),'idempotent'=>false];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
