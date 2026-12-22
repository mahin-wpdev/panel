<?php

/** Admin-facing history of wallet top-up bonuses and profit settlements. */
class ResellerBalanceHistory
{
    public static function recent(PDO $db, int $limit = 100, int $resellerId = 0): array
    {
        $limit = max(1, min(500, $limit));
        $settlementSql = "SELECT * FROM tbl_reseller_settlements";
        if ($resellerId > 0) $settlementSql .= " WHERE reseller_id=".(int)$resellerId;
        $settlementSql .= " ORDER BY created_at DESC, id DESC LIMIT $limit";
        $history = $db->query($settlementSql)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($history as &$entry) {
            $entry['history_id'] = '#'.$entry['id'];
            $entry['balance_change'] = round(0 - (float)$entry['amount'], 2);
            $entry['balance_change_abs'] = abs($entry['balance_change']);
            $entry['admin_profit_change'] = null;
            $entry['reseller_profit_change'] = null;
            $entry['history_admin'] = !empty($entry['processed_by'])
                ? '#'.$entry['processed_by']
                : 'System';
        }
        unset($entry);

        // Package recharge rows and legacy earnings are deliberately not commission.
        $bonusSql = "SELECT id, reseller_id, amount, created_at, note,
                reference_type, reference_id, admin_id
            FROM tbl_reseller_wallet_transactions
            WHERE type='topup_bonus' AND direction='credit'";
        if ($resellerId > 0) $bonusSql .= " AND reseller_id=".(int)$resellerId;
        $bonusSql .= " ORDER BY id DESC LIMIT $limit";
        $bonuses = $db->query($bonusSql)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($bonuses as $bonus) {
            $reference = trim((string)($bonus['reference_type'] ?? ''));
            if ($reference !== '') $reference .= ' #'.(string)($bonus['reference_id'] ?? '');
            $history[] = [
                'id' => 'topup-bonus-'.(int)$bonus['id'],
                'history_id' => 'Wallet Top-up Bonus #'.(int)$bonus['id'],
                'created_at' => (string)$bonus['created_at'],
                'reseller_id' => (int)$bonus['reseller_id'],
                'entry_type' => 'topup_bonus',
                'balance_change' => null,
                'balance_change_abs' => null,
                'admin_profit_change' => null,
                'reseller_profit_change' => round((float)$bonus['amount'], 2),
                'reseller_profit_change_abs' => abs(round((float)$bonus['amount'], 2)),
                'note' => (string)($bonus['note'] ?? 'Wallet top-up bonus'),
                'reference' => $reference,
                'processed_by' => $bonus['admin_id'] ?? null,
                'history_admin' => !empty($bonus['admin_id']) ? '#'.$bonus['admin_id'] : 'System',
                'reversal_of' => null,
            ];
        }

        $reversalSql = "SELECT id, owner_reseller_id, reseller_income, created_at,
                effective_on, source_type, source_id, actor_id, note
            FROM tbl_profit_events
            WHERE event_type='admin_commission_adjustment'
              AND source_type IN ('payment_reversal','admin_adjustment')
              AND status='earned'";
        if ($resellerId > 0) $reversalSql .= " AND owner_reseller_id=".(int)$resellerId;
        $reversalSql .= " ORDER BY id DESC LIMIT $limit";
        $reversals = $db->query($reversalSql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($reversals as $reversal) {
            $isTopupReversal = (string)$reversal['source_type'] === 'payment_reversal';
            $history[] = [
                'id' => ($isTopupReversal ? 'topup-bonus-reversal-' : 'commission-adjustment-').(int)$reversal['id'],
                'history_id' => ($isTopupReversal ? 'Top-up Bonus Reversal #' : 'Commission Adjustment #').(int)$reversal['id'],
                'created_at' => (string)$reversal['created_at'],
                'reseller_id' => (int)$reversal['owner_reseller_id'],
                'entry_type' => $isTopupReversal ? 'topup_bonus_reversal' : 'commission_adjustment',
                'balance_change' => null,
                'balance_change_abs' => null,
                'admin_profit_change' => null,
                'reseller_profit_change' => round((float)$reversal['reseller_income'], 2),
                'reseller_profit_change_abs' => abs(round((float)$reversal['reseller_income'], 2)),
                'note' => (string)($reversal['note'] ?? 'Reversed wallet top-up bonus'),
                'reference' => $isTopupReversal ? 'Top-up request #'.(string)($reversal['source_id'] ?? '') : 'Admin adjustment',
                'processed_by' => $reversal['actor_id'] ?? null,
                'history_admin' => !empty($reversal['actor_id']) ? '#'.$reversal['actor_id'] : 'System',
                'reversal_of' => null,
            ];
        }

        usort($history, static function (array $left, array $right): int {
            $date = strcmp((string)$right['created_at'], (string)$left['created_at']);
            return $date !== 0 ? $date : strcmp((string)$right['history_id'], (string)$left['history_id']);
        });

        return array_slice($history, 0, $limit);
    }
}
