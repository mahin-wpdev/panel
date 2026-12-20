<?php
require '/var/www/phpnuxbill/config.php';
$db=new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4",$db_user,$db_pass);
$wallet=$db->query("SELECT w.reseller_id,COALESCE(x.lifetime_topups,0) lifetime_topups,COALESCE(x.lifetime_bonus,0) lifetime_bonus FROM tbl_reseller_wallets w LEFT JOIN (SELECT reseller_id,SUM(CASE WHEN type='topup_deposit' AND direction='credit' THEN amount ELSE 0 END) lifetime_topups,SUM(CASE WHEN type='topup_bonus' AND direction='credit' THEN amount ELSE 0 END) lifetime_bonus FROM tbl_reseller_wallet_transactions GROUP BY reseller_id) x ON x.reseller_id=w.reseller_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
echo 'Admin wallet lifetime query PASS'.PHP_EOL;
