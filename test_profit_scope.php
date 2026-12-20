<?php
require '/var/www/phpnuxbill/config.php';
$pdo=new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4",$db_user,$db_pass);
require '/var/www/phpnuxbill/system/autoload/ResellerAccounting.php';
require '/var/www/phpnuxbill/system/autoload/ResellerBalanceHistory.php';
$a=ResellerAccounting::earned($pdo);
$b=(float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE type='topup_bonus' AND direction='credit'")->fetchColumn();
if(abs($a-$b)>0.001) throw new RuntimeException('Lifetime bonus total mismatch');
$history=ResellerBalanceHistory::recent($pdo,50);
foreach($history as $row){if(($row['entry_type']??'')==='profit_earned')throw new RuntimeException('Legacy package profit leaked into history');}
echo 'Lifetime top-up bonus accounting PASS: '.$a.PHP_EOL;
echo 'Profit/settlement history PASS: '.count($history).' rows; no package commission rows'.PHP_EOL;
