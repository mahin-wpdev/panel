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

            $q = $db->prepare('SELECT id,customer_id,reseller_id,plan_id,subscription_id,amount,payment_method FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');
            $q->execute([$operationKey]);
            if ($existing = $q->fetch(PDO::FETCH_ASSOC)) {
                if ((int)$existing['customer_id'] !== $customerId || (int)$existing['plan_id'] !== $planId || (int)$existing['reseller_id'] !== (int)$customer['reseller_id'] || $existing['payment_method'] !== 'wallet') {
                    throw new RuntimeException('This purchase request key is already bound to another account, plan or payment method.');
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
            try {
                if (!class_exists('CustomerEventNotifications')) require_once __DIR__ . '/CustomerEventNotifications.php';
                CustomerEventNotifications::notify($customerId,'customer_managed_vpn_purchase',['package'=>(string)$plan['name'],'amount'=>number_format($amount,2,'.',''),'expiry'=>$expires->format('d-M-Y')],'managed-vpn:'.$operationKey);
            } catch (Throwable $notifyError) { error_log('[ManagedVpn customer notification] '.$notifyError->getMessage()); }
            return ['subscription_id'=>$subscriptionId,'amount'=>$amount,'expires_at'=>$expires->format('Y-m-d H:i:s'),'idempotent'=>false];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    public static function purchaseWithResellerWallet(int $resellerId, int $customerId, int $planId, string $operationKey): array
    {
        if ($resellerId < 1 || $customerId < 1 || $planId < 1 || !preg_match('/^[a-f0-9]{32}$/D', $operationKey)) {
            throw new InvalidArgumentException('Invalid reseller VPN purchase request.');
        }
        $db = ORM::get_db();
        $lockName = 'jm_reseller_wallet_' . $resellerId;
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Reseller wallet is busy. Please retry.');
        try {
            $db->beginTransaction();
            $q = $db->prepare('SELECT id,username,reseller_id,status FROM tbl_customers WHERE id=? FOR UPDATE');
            $q->execute([$customerId]);
            $customer = $q->fetch(PDO::FETCH_ASSOC);
            if (!$customer || $customer['status'] !== 'Active' || (int)$customer['reseller_id'] !== $resellerId) {
                throw new RuntimeException('Customer is not active or does not belong to this reseller.');
            }
            $q = $db->prepare('SELECT id,name,price,validity_days,enabled FROM tbl_managed_vpn_plans WHERE id=? FOR UPDATE');
            $q->execute([$planId]);
            $plan = $q->fetch(PDO::FETCH_ASSOC);
            if (!$plan || (int)$plan['enabled'] !== 1) throw new RuntimeException('VPN plan is unavailable.');
            $amount = round((float)$plan['price'], 2);
            $days = (int)$plan['validity_days'];
            if (!is_finite($amount) || $amount <= 0 || $days < 1 || $days > 3650) throw new RuntimeException('VPN plan billing settings are invalid.');

            $q = $db->prepare('SELECT id,customer_id,reseller_id,plan_id,subscription_id,amount,payment_method FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');
            $q->execute([$operationKey]);
            if ($existing = $q->fetch(PDO::FETCH_ASSOC)) {
                if ((int)$existing['customer_id'] !== $customerId || (int)$existing['plan_id'] !== $planId || (int)$existing['reseller_id'] !== $resellerId || $existing['payment_method'] !== 'reseller_wallet') {
                    throw new RuntimeException('This purchase key is already bound to another payment.');
                }
                $db->commit();
                return ['subscription_id'=>(int)$existing['subscription_id'],'amount'=>(float)$existing['amount'],'idempotent'=>true];
            }

            $q = $db->prepare("SELECT id,plan_id,expires_at FROM tbl_managed_vpn_subscriptions WHERE customer_id=? AND status='active' AND expires_at>NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$customerId]);
            $active = $q->fetch(PDO::FETCH_ASSOC);
            if ($active && (int)$active['plan_id'] !== $planId) throw new RuntimeException('An active VPN plan already exists. Renew the current plan before changing plans.');

            $q = $db->prepare('SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE');
            $q->execute([$resellerId]);
            $wallet = $q->fetch(PDO::FETCH_ASSOC);
            if (!$wallet || $wallet['status'] !== 'active') throw new RuntimeException('Reseller wallet is unavailable or locked.');
            if ((float)$wallet['balance'] - (float)$wallet['reserved_balance'] + 0.0001 < $amount) {
                throw new RuntimeException('Insufficient available reseller wallet balance.');
            }

            $now = new DateTimeImmutable('now');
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
                $q->execute([$customerId,$resellerId,$planId,$now->format('Y-m-d H:i:s'),$expires->format('Y-m-d H:i:s'),$amount,$operationKey,$resellerId]);
                $subscriptionId = (int)$db->lastInsertId();
            }

            $before = round((float)$wallet['balance'], 2);
            $reserved = round((float)$wallet['reserved_balance'], 2);
            $after = round($before - $amount, 2);
            $q = $db->prepare('UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance-reserved_balance>=? AND status=\'active\'');
            $q->execute([$after,(int)$wallet['id'],$amount]);
            if ($q->rowCount() !== 1) throw new RuntimeException('Reseller wallet debit failed; VPN purchase was rolled back.');

            $ledgerKey = 'managed-vpn-purchase:' . $operationKey;
            $q = $db->prepare("INSERT INTO tbl_reseller_wallet_transactions (reseller_id,type,direction,amount,bonus_percent,balance_before,balance_after,reserved_before,reserved_after,reference_type,reference_id,idempotency_key,note,admin_id) VALUES (?,'managed_vpn_purchase','debit',?,0,?,?,?,?, 'managed_vpn',?,?,?,NULL)");
            $q->execute([$resellerId,$amount,$before,$after,$reserved,$reserved,$subscriptionId,$ledgerKey,'Customer '.$customer['username'].' · VPN plan '.$planId]);
            $q = $db->prepare("INSERT INTO tbl_managed_vpn_payments (customer_id,reseller_id,plan_id,subscription_id,amount,payment_method,status,operation_key,created_at) VALUES (?,?,?,?,?,'reseller_wallet','paid',?,NOW())");
            $q->execute([$customerId,$resellerId,$planId,$subscriptionId,$amount,$operationKey]);
            $q = $db->prepare("INSERT INTO tbl_managed_vpn_events (site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES (0,?,?,'reseller',?,'reseller_wallet_purchase_paid',?)");
            $q->execute([$customerId,$resellerId,$resellerId,'Subscription #'.$subscriptionId.' · Plan '.$planId.' · Amount '.$amount]);
            $db->commit();
            try {
                if (!class_exists('ResellerNotificationCenter')) require_once __DIR__ . '/ResellerNotificationCenter.php';
                ResellerNotificationCenter::notifyEvent($resellerId, 'wallet_debit', ['amount'=>number_format($amount,2,'.',''),'balance'=>number_format($after,2,'.','')]);
                if (!class_exists('CustomerEventNotifications')) require_once __DIR__ . '/CustomerEventNotifications.php';
                CustomerEventNotifications::notify($customerId,'customer_managed_vpn_purchase',['package'=>(string)$plan['name'],'amount'=>number_format($amount,2,'.',''),'expiry'=>$expires->format('d-M-Y')],'managed-vpn:'.$operationKey);
            } catch (Throwable $notifyError) {
                error_log('[ManagedVpn reseller/customer notification] '.$notifyError->getMessage());
            }
            return ['subscription_id'=>$subscriptionId,'amount'=>$amount,'expires_at'=>$expires->format('Y-m-d H:i:s'),'balance'=>$after,'idempotent'=>false];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

}
