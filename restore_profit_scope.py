from pathlib import Path
root=Path('/var/www/phpnuxbill')
# Central profit definition: only wallet top-up bonus transactions count as earned profit.
p=root/'system/autoload/ResellerAccounting.php'
s=p.read_text()
start=s.index('    public static function earned(')
end=s.index('\n    public static function settled(', start)
new='''    public static function earned(PDO $db, ?int $resellerId = null, ?string $from = null, ?string $through = null): float
    {
        $where = "type='topup_bonus' AND direction='credit'";
        $params = [];
        if ($resellerId !== null) { $where .= ' AND reseller_id=?'; $params[] = $resellerId; }
        if ($from !== null) { $where .= ' AND created_at>=?'; $params[] = $from.' 00:00:00'; }
        if ($through !== null) { $where .= ' AND created_at<=?'; $params[] = $through.' 23:59:59'; }
        $q = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE $where");
        $q->execute($params);
        return round((float)$q->fetchColumn(), 2);
    }
'''
s=s[:start]+new+s[end:]
p.write_text(s)
# Admin wallet page: remove reserved/available and ledger; add lifetime top-up and bonus totals.
p=root/'system/controllers/reseller.php'
s=p.read_text()
old='''    $walletRows=ORM::for_table('tbl_reseller_wallets')->raw_query("SELECT w.*,r.name,r.topup_bonus_percent,r.status reseller_status,u.username FROM tbl_reseller_wallets w JOIN tbl_resellers r ON r.id=w.reseller_id JOIN tbl_users u ON u.id=r.user_id ORDER BY r.name")->find_array();
    $walletLedger=ORM::for_table('tbl_reseller_wallet_transactions')->raw_query("SELECT l.*,r.name reseller_name,u.username FROM tbl_reseller_wallet_transactions l LEFT JOIN tbl_resellers r ON r.id=l.reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id ORDER BY l.id DESC LIMIT 100")->find_array();'''
new='''    $walletRows=ORM::for_table('tbl_reseller_wallets')->raw_query("SELECT w.*,r.name,r.topup_bonus_percent,r.status reseller_status,u.username,
        COALESCE(x.lifetime_topups,0) lifetime_topups,COALESCE(x.lifetime_bonus,0) lifetime_bonus
        FROM tbl_reseller_wallets w JOIN tbl_resellers r ON r.id=w.reseller_id JOIN tbl_users u ON u.id=r.user_id
        LEFT JOIN (SELECT reseller_id,SUM(CASE WHEN type='topup_deposit' AND direction='credit' THEN amount ELSE 0 END) lifetime_topups,
        SUM(CASE WHEN type='topup_bonus' AND direction='credit' THEN amount ELSE 0 END) lifetime_bonus
        FROM tbl_reseller_wallet_transactions GROUP BY reseller_id) x ON x.reseller_id=w.reseller_id ORDER BY r.name")->find_array();'''
if old not in s: raise SystemExit('wallet query block missing')
s=s.replace(old,new,1)
s=s.replace("$ui->assign('admin_wallet_rows',$walletRows);$ui->assign('admin_wallet_ledger',$walletLedger);","$ui->assign('admin_wallet_rows',$walletRows);",1)
p.write_text(s)
# Remove admin reserved/available and recent ledger presentation, retain lifetime accounting.
p=root/'ui/ui/admin/reseller/wallets.tpl'
s=p.read_text()
s=s.replace('<th>Balance</th><th>Reserved</th><th>Available</th><th>Manual adjust</th>','<th>Balance</th><th>Lifetime Top-ups</th><th>Lifetime Bonus</th><th>Manual adjust</th>',1)
s=s.replace("<td>{$w['balance']}</td><td>{$w['reserved_balance']}</td><td>{$w['balance']-$w['reserved_balance']}</td><td><form", "<td>{$w['balance']}</td><td>{$w['lifetime_topups']}</td><td>{$w['lifetime_bonus']}</td><td><form",1)
start=s.find('<div class="box"><div class="box-header"><h3 class="box-title">Recent ledger</h3>')
if start!=-1:
    end=s.find('{include file="sections/footer.tpl"}',start)
    if end==-1: raise SystemExit('footer include after ledger missing')
    s=s[:start]+s[end:]
p.write_text(s)
