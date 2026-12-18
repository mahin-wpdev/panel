<?php
/** Record the accounting split for a completed package recharge. */
class ResellerProfit
{
    public static function record($customer, $transaction, $plan)
    {
        $db = ORM::get_db();
        $ownsTransaction = !$db->inTransaction();
        try {
            if (empty($customer['id']) || empty($transaction['id'])) return false;
            if ($ownsTransaction) $db->beginTransaction();

            $resellerId = (int)($customer['reseller_id'] ?? 0);
            $event = $db->prepare('SELECT id FROM tbl_profit_events WHERE recharge_id=?');
            $event->execute([(int)$transaction['id']]);
            if ($event->fetchColumn()) { if ($ownsTransaction) $db->rollBack(); return false; }

            $method = (string)($transaction['method'] ?? '');
            global $admin;
            $adminActor = self::isAdminActor($method, $admin['user_type'] ?? '');
            $actorType = $adminActor ? 'admin' : ($resellerId > 0 ? 'reseller' : 'customer');
            // Reseller package recharges never create reseller commission.
            // Keep a zero-share event for immutable sales attribution and idempotency.
            if ($resellerId > 0) {
                $amount = round((float)($transaction['price'] ?? 0), 2);
                $event = $db->prepare("INSERT INTO tbl_profit_events
                    (recharge_id,customer_id,owner_reseller_id,actor_type,method,recharge_amount,
                     base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,
                     reseller_income,status,effective_on,created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'earned',?,NOW())");
                $event->execute([(int)$transaction['id'], (int)$customer['id'], $resellerId,
                    $actorType, $method, $amount, $amount, 0, 'direct', 0, 0, 0, 0,
                    (string)($transaction['recharged_on'] ?? date('Y-m-d'))]);
                if ($ownsTransaction) $db->commit();
                return true;
            }

            if ($resellerId === 0) {
                if (!in_array($method, ['Customer - Balance', 'Recharge Balance - Administrator'], true)) {
                    $amount = round((float)$transaction['price'], 2);
                    $event = $db->prepare("INSERT INTO tbl_profit_events
                        (recharge_id,customer_id,owner_reseller_id,actor_type,method,recharge_amount,
                         base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,
                         reseller_income,status,effective_on,created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'earned',?,NOW())");
                    $event->execute([(int)$transaction['id'], (int)$customer['id'], $resellerId ?: null,
                        $actorType, $method, $amount, $amount, $amount,
                        'direct', 0, $amount, 0, 0,
                        (string)($transaction['recharged_on'] ?? date('Y-m-d'))]);
                }
                if ($ownsTransaction) $db->commit();
                return true;
            }

            // Every reseller-owned recharge returns above with a zero-share canonical profit event.
            // The former commission/legacy earnings path was unreachable and is intentionally removed.
        } catch (Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
            _log('Reseller profit event skipped: '.$e->getMessage());
            if (!$ownsTransaction) throw $e;
            return false;
        }
    }

    public static function isAdminActor(string $method, string $userType): bool
    {
        return strncmp($method, 'Admin Manual - ', 15) === 0
            || in_array($userType, ['Admin', 'SuperAdmin'], true);
    }

    /**
     * @deprecated Legacy commission helper. Package recharges use zero reseller share;
     * this helper is intentionally not called by record() and must not create earnings.
     */
    public static function resolvePackageConfig($packageRule, $reseller)
    {
        if ($packageRule) return $packageRule;
        return [
            'id' => null,
            'base_cost' => 0,
            'profit_type' => 'percentage',
            'profit_value' => max(0, min(100, (float)($reseller['profit_percentage'] ?? 0))),
        ];
    }

    /** @deprecated Legacy helper retained for compatibility; not used by canonical recharge accounting. */
    public static function calculateSplit(float $selling, $packageRule): array
    {
        $base = round(max(0, (float)$packageRule['base_cost']), 2);
        $gross = round(max(0, $selling - $base), 2);
        $type = ($packageRule['profit_type'] ?? '') === 'fixed' ? 'fixed' : 'percentage';
        $value = max(0, min($type === 'percentage' ? 100 : $gross, (float)$packageRule['profit_value']));
        $resellerProfit = round($type === 'fixed' ? min($gross, $value) : $gross * $value / 100, 2);
        return [
            'base_cost' => $base,
            'gross_profit' => $gross,
            'profit_type' => $type,
            'profit_value' => $value,
            'reseller_profit' => $resellerProfit,
            'admin_profit' => round($gross - $resellerProfit, 2),
        ];
    }

}
