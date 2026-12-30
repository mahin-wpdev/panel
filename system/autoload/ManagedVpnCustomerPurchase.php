<?php
/**
 * Public customer Managed VPN purchases.
 * Reuses PHPNuxBill's customer wallet debit API and native payment history.
 */
final class ManagedVpnCustomerPurchase
{
    public static function purchase(int $customerId, int $planId, string $operationKey, int $quantity): array
    {
        if ($customerId < 1 || $planId < 1 || !preg_match('/^[a-f0-9]{32}$/D', $operationKey) || $quantity < 1 || $quantity > 20) {
            throw new InvalidArgumentException('Invalid purchase. Select between 1 and 20 VPN packages.');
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
            $q = $db->prepare('SELECT id,name,price,validity_days,enabled FROM tbl_managed_vpn_plans WHERE id=? FOR UPDATE');
            $q->execute([$planId]);
            $plan = $q->fetch(PDO::FETCH_ASSOC);
            if (!$plan || (int)$plan['enabled'] !== 1) throw new RuntimeException('VPN package is unavailable.');
            $unitPrice = round((float)$plan['price'], 2);
            $amount = round($unitPrice * $quantity, 2);
            $days = (int)$plan['validity_days'];
            if (!is_finite($amount) || $unitPrice <= 0 || $amount <= 0 || $days < 1 || $days > 3650) throw new RuntimeException('VPN package billing settings are invalid.');

            $q = $db->prepare('SELECT customer_id,plan_id,subscription_id,amount,quantity,payment_method FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');
            $q->execute([$operationKey]);
            if ($existing = $q->fetch(PDO::FETCH_ASSOC)) {
                if ((int)$existing['customer_id'] !== $customerId || (int)$existing['plan_id'] !== $planId || (int)$existing['quantity'] !== $quantity || $existing['payment_method'] !== 'wallet') {
                    throw new RuntimeException('This purchase request key is already used by another purchase.');
                }
                $db->commit();
                return ['subscription_id'=>(int)$existing['subscription_id'],'amount'=>(float)$existing['amount'],'quantity'=>(int)$existing['quantity'],'idempotent'=>true];
            }
            if ((float)$customer['balance'] + 0.0001 < $amount) throw new RuntimeException('Insufficient wallet balance. Use PHPNuxBill Buy Balance to add funds.');

            $now = new DateTimeImmutable('now');
            $q = $db->prepare("SELECT id,plan_id,expires_at,router_limit FROM tbl_managed_vpn_subscriptions WHERE customer_id=? AND status='active' AND expires_at>NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$customerId]);
            $active = $q->fetch(PDO::FETCH_ASSOC);
            if ($active && (int)$active['plan_id'] !== $planId) throw new RuntimeException('An active VPN package already exists. Renew the current package before changing packages.');

            if ($active) {
                $base = new DateTimeImmutable($active['expires_at']);
                if ($base < $now) $base = $now;
                $expires = $base->modify('+' . $days . ' days');
                $subscriptionId = (int)$active['id'];
                $routerLimit = (int)$active['router_limit'] + $quantity;
                $q = $db->prepare("UPDATE tbl_managed_vpn_subscriptions SET expires_at=?,amount=amount+?,router_limit=?,billing_status='paid',billing_operation_key=?,updated_at=NOW() WHERE id=? AND status='active'");
                $q->execute([$expires->format('Y-m-d H:i:s'),$amount,$routerLimit,$operationKey,$subscriptionId]);
                if ($q->rowCount() !== 1) throw new RuntimeException('Could not renew the VPN subscription.');
            } else {
                $expires = $now->modify('+' . $days . ' days');
                $routerLimit = $quantity;
                $q = $db->prepare("INSERT INTO tbl_managed_vpn_subscriptions (customer_id,reseller_id,plan_id,router_limit,starts_at,expires_at,status,amount,billing_status,billing_operation_key,activated_at,created_by) VALUES (?,?,?,?,?,?,'active',?,'paid',?,NOW(),?)");
                $q->execute([$customerId,(int)$customer['reseller_id'],$planId,$routerLimit,$now->format('Y-m-d H:i:s'),$expires->format('Y-m-d H:i:s'),$amount,$operationKey,$customerId]);
                $subscriptionId = (int)$db->lastInsertId();
            }

            if (!class_exists('Balance')) require_once __DIR__ . '/Balance.php';
            if (!Balance::min($customerId, $amount)) throw new RuntimeException('PHPNuxBill wallet debit failed; purchase was rolled back.');

            $q = $db->prepare("INSERT INTO tbl_managed_vpn_payments (customer_id,reseller_id,plan_id,subscription_id,amount,quantity,payment_method,status,operation_key,created_at) VALUES (?,?,?,?,?,?,'wallet','paid',?,NOW())");
            $q->execute([$customerId,(int)$customer['reseller_id'],$planId,$subscriptionId,$amount,$quantity,$operationKey]);
            $details = 'Subscription #' . $subscriptionId . ' · Plan ' . $planId . ' · Quantity ' . $quantity . ' · Router slots ' . $routerLimit . ' · Amount ' . number_format($amount,2,'.','');
            $q = $db->prepare("INSERT INTO tbl_managed_vpn_events (site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES (0,?,?,'customer',?,'wallet_purchase_paid',?)");
            $q->execute([$customerId,(int)$customer['reseller_id'],$customerId,$details]);

            $invoice = 'MV' . date('ymd') . strtoupper(substr(hash('sha256',$operationKey),0,10));
            $q = $db->prepare("INSERT INTO tbl_payment_gateway (username,user_id,gateway,gateway_trx_id,plan_id,plan_name,routers_id,routers,price,pg_url_payment,payment_method,payment_channel,created_date,paid_date,expired_date,trx_invoice,status) VALUES (?,?,'balance','',0,?,0,'managed-vpn',?,'balance','Customer','Balance',NOW(),NOW(),NOW(),?,2)");
            $q->execute([(string)$customer['username'],$customerId,'JM Managed VPN x'.$quantity,number_format($amount,2,'.',''),$invoice]);
            $db->commit();

            try {
                if (!class_exists('CustomerEventNotifications')) require_once __DIR__ . '/CustomerEventNotifications.php';
                CustomerEventNotifications::notify($customerId,'customer_managed_vpn_purchase',[
                    'package'=>(string)$plan['name'].' × '.$quantity,
                    'amount'=>number_format($amount,2,'.',''),
                    'expiry'=>$expires->format('d-M-Y')
                ],'managed-vpn:'.$operationKey);
            } catch (Throwable $notifyError) {
                error_log('[ManagedVpn customer notification] '.$notifyError->getMessage());
            }
            return ['subscription_id'=>$subscriptionId,'amount'=>$amount,'quantity'=>$quantity,'router_limit'=>$routerLimit,'expires_at'=>$expires->format('Y-m-d H:i:s'),'invoice'=>$invoice,'idempotent'=>false];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
