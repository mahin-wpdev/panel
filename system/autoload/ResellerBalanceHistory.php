<?php

/** Build the admin-facing available-profit ledger from earnings and settlements. */
class ResellerBalanceHistory
{
    public static function recent(PDO $db, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $history = $db->query("SELECT * FROM tbl_reseller_settlements
            ORDER BY created_at DESC, id DESC LIMIT $limit")->fetchAll(PDO::FETCH_ASSOC);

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

        $bonuses = $db->query("SELECT w.id,w.reseller_id,w.amount,w.created_at,w.note,w.reference_type,w.reference_id,
                t.ref_code,t.gateway,r.name reseller_name,u.username
            FROM tbl_reseller_wallet_transactions w
            LEFT JOIN tbl_reseller_topup_requests t ON w.reference_type='topup' AND t.id=w.reference_id
            LEFT JOIN tbl_resellers r ON r.id=w.reseller_id
            LEFT JOIN tbl_users u ON u.id=r.user_id
            WHERE w.type='topup_bonus' AND w.direction='credit'
            ORDER BY w.id DESC LIMIT $limit")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($bonuses as $bonus) {
            $history[] = [
                'id' => 'topup-bonus-'.$bonus['id'],
                'history_id' => 'Top-up Bonus #'.$bonus['id'],
                'created_at' => $bonus['created_at'],
                'reseller_id' => (int)$bonus['reseller_id'],
                'entry_type' => 'topup_bonus',
                'balance_change' => null,
                'balance_change_abs' => null,
                'admin_profit_change' => null,
                'reseller_profit_change' => round((float)$bonus['amount'],2),
                'note' => 'Wallet top-up bonus'.(!empty($bonus['note'])?' — '.$bonus['note']:''),
                'reference' => !empty($bonus['ref_code']) ? $bonus['ref_code'] : ($bonus['reference_type'] ? $bonus['reference_type'].' #'.$bonus['reference_id'] : ''),
                'processed_by' => null,
                'history_admin' => 'System',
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
