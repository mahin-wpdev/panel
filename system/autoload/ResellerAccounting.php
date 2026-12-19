<?php
/** One definition of earned reseller profit for the Panel and mobile API. */
class ResellerAccounting
{
    public static function sales(PDO $db, ?int $resellerId, string $from, string $through): float
    {
        $ownerFilter = $resellerId === null ? 'owner_reseller_id>0' : 'owner_reseller_id=?';
        $legacyParams = $resellerId === null ? [$from,$through] : [$resellerId,$from,$through];
        $legacy = $db->prepare("SELECT COALESCE(SUM(CAST(t.price AS DECIMAL(15,2))),0) FROM tbl_transactions t
            WHERE t.owner_snapshot_saved=1 AND $ownerFilter AND t.type IN ('Hotspot','PPPOE')
            AND NOT EXISTS(SELECT 1 FROM tbl_profit_events pe WHERE pe.recharge_id=t.id)
            AND t.recharged_on>=? AND t.recharged_on<=?");
        $legacy->execute($legacyParams);
        $eventOwnerFilter = $resellerId === null ? 'owner_reseller_id IS NOT NULL' : 'owner_reseller_id=?';
        $eventParams = $resellerId === null ? [$from,$through] : [$resellerId,$from,$through];
        $events = $db->prepare("SELECT COALESCE(SUM(recharge_amount),0) FROM tbl_profit_events
            WHERE $eventOwnerFilter AND status='earned' AND event_type='package_recharge'
            AND effective_on>=? AND effective_on<=?");
        $events->execute($eventParams);
        return round((float)$legacy->fetchColumn()+(float)$events->fetchColumn(),2);
    }

    /**
     * Commission is earned only from credited reseller wallet top-up bonuses.
     * Historical package-recharge profit rows are intentionally excluded; package
     * sales remain available separately through sales().
     */
    public static function earned(PDO $db, ?int $resellerId = null, ?string $from = null, ?string $through = null): float
    {
        $where = "type='topup_bonus' AND direction='credit'";
        $params = [];
        if ($resellerId !== null) { $where .= ' AND reseller_id=?'; $params[] = $resellerId; }
        if ($from !== null) { $where .= ' AND created_at>=?'; $params[] = $from.' 00:00:00'; }
        if ($through !== null) { $where .= ' AND created_at<=?'; $params[] = $through.' 23:59:59'; }
        $query = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE $where");
        $query->execute($params);
        $creditedBonuses = (float)$query->fetchColumn();

        // A reversed top-up remains in the immutable credit ledger; subtract its
        // explicit reversal event so available bonus never includes a reversed credit.
        $reversalWhere = "event_type='admin_commission_adjustment' AND source_type='payment_reversal' AND status='earned' AND reseller_income<0";
        $reversalParams = [];
        if ($resellerId !== null) { $reversalWhere .= ' AND owner_reseller_id=?'; $reversalParams[] = $resellerId; }
        if ($from !== null) { $reversalWhere .= ' AND effective_on>=?'; $reversalParams[] = $from; }
        if ($through !== null) { $reversalWhere .= ' AND effective_on<=?'; $reversalParams[] = $through; }
        $reversals = $db->prepare("SELECT COALESCE(SUM(reseller_income),0) FROM tbl_profit_events WHERE $reversalWhere");
        $reversals->execute($reversalParams);

        // Explicit Admin commission adjustments remain separate from package-recharge
        // commission and are included only when they are written to the adjustment ledger.
        $adjustmentWhere = "event_type='admin_commission_adjustment' AND source_type='admin_adjustment' AND status='earned'";
        $adjustmentParams = [];
        if ($resellerId !== null) { $adjustmentWhere .= ' AND owner_reseller_id=?'; $adjustmentParams[] = $resellerId; }
        if ($from !== null) { $adjustmentWhere .= ' AND effective_on>=?'; $adjustmentParams[] = $from; }
        if ($through !== null) { $adjustmentWhere .= ' AND effective_on<=?'; $adjustmentParams[] = $through; }
        $adjustments = $db->prepare("SELECT COALESCE(SUM(reseller_income),0) FROM tbl_profit_events WHERE $adjustmentWhere");
        $adjustments->execute($adjustmentParams);
        return round($creditedBonuses + (float)$reversals->fetchColumn() + (float)$adjustments->fetchColumn(), 2);
    }

    public static function settled(PDO $db, ?int $resellerId = null): float
    {
        $where = '1=1';
        $params = [];
        if ($resellerId !== null) { $where .= ' AND s.reseller_id=?'; $params[] = $resellerId; }
        $q = $db->prepare("SELECT COALESCE(SUM(s.amount),0) FROM tbl_reseller_settlements s WHERE $where");
        $q->execute($params);
        return round((float)$q->fetchColumn(), 2);
    }

    public static function available(PDO $db, int $resellerId): float
    {
        return round(self::earned($db, $resellerId) - self::settled($db, $resellerId), 2);
    }
}
