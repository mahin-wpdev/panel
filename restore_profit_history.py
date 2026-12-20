from pathlib import Path
root=Path('/var/www/phpnuxbill')
p=root/'system/autoload/ResellerBalanceHistory.php'
s=p.read_text()
start=s.index('        $queries = [')
end=s.index('\n        usort($history',start)
new='''        $bonuses = $db->query("SELECT w.id,w.reseller_id,w.amount,w.created_at,w.note,w.reference_type,w.reference_id,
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
'''
s=s[:start]+new+s[end:]
p.write_text(s)
# Update UI wording to avoid calling package commissions reseller profit share.
for rel in ['ui/ui/admin/reseller/settlements.tpl','ui/ui/admin/reseller/debt-overview.tpl','ui/ui/admin/reseller/dashboard.tpl']:
    p=root/rel; t=p.read_text()
    t=t.replace('recharge split','wallet top-up bonus')
    t=t.replace('Reseller Profit','Wallet Top-up Bonus')
    t=t.replace('Profit earned','Top-up bonus')
    t=t.replace('Profit Share','Top-up Bonus Due')
    t=t.replace('Available Balance','Available Top-up Bonus')
    t=t.replace('profit share earned','wallet top-up bonus credited')
    p.write_text(t)
