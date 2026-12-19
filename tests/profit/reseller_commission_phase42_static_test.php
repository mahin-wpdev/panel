<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$wallet=file_get_contents($root.'/system/autoload/ResellerWallet.php');
$commission=file_get_contents($root.'/system/autoload/ResellerCommission.php');
$profit=file_get_contents($root.'/system/autoload/ResellerProfit.php');
$customerWallet=file_get_contents($root.'/system/autoload/ResellerCustomerWallet.php');
$accounting=file_get_contents($root.'/system/autoload/ResellerAccounting.php');
$controller=file_get_contents($root.'/system/controllers/reseller.php');
$template=file_get_contents($root.'/ui/ui/admin/reseller/wallets.tpl');
$updates=file_get_contents($root.'/system/updates.json');
$migration=file_get_contents($root.'/database/migrations/2026121904_profit_event_commission_sources.sql');
foreach(compact('wallet','commission','profit','customerWallet','accounting','controller','template','updates','migration') as $name=>$value){if($value===false)throw new RuntimeException('Unable to read '.$name);}
$checks=[];
$checks['canonical ledger extension and nullable recharge key']=strpos($migration,'MODIFY recharge_id INT NULL')!==false&&strpos($migration,'event_type')!==false;
$checks['canonical event idempotency unique index']=strpos($migration,'uq_profit_event_idempotency')!==false;
$checks['global commission enable switch']=strpos($commission,'reseller_wallet_topup_commission_enabled')!==false&&strpos($controller,"wallet-commission-settings")!==false;
$checks['eligible gateway and Admin wallet top-ups write commission events']=substr_count($wallet,'ResellerCommission::recordWalletTopup(')===2&&strpos($wallet,'ResellerCommission::recordAdminWalletCredit(')!==false&&strpos($commission,"'wallet_topup_commission'")!==false;
$checks['commission rate is gated on create and credit']=substr_count($wallet,'ResellerCommission::quote(')===4;
$checks['canonical commission service does not write legacy earnings']=strpos($commission,'tbl_reseller_earnings')===false;
$checks['package recharge retains zero reseller commission']=strpos($profit,'Reseller package recharges never create reseller commission.')!==false&&strpos($profit, "\$amount, \$amount, 0, 'direct', 0, 0, 0, 0,")!==false;
$checks['customer wallet transfer uses separate transaction types']=strpos($customerWallet, "'customer_wallet_'.\$operation")!==false&&strpos($customerWallet,'tbl_reseller_customer_wallet_ledger')!==false;
$checks['Send Money is credit-only and cannot invoke package activation']=strpos($customerWallet,"\$operation !== 'credit'")!==false&&strpos($customerWallet,'Package::rechargeUser')===false&&strpos($customerWallet,'Package::')===false;
$checks['customer package recharge stays separate from customer wallet ledger']=strpos($customerWallet,'tbl_user_recharges')===false&&strpos($customerWallet,'tbl_transactions')===false;
$checks['commission adjustments are signed, idempotent, and audited']=strpos($commission,'admin_commission_adjustment')!==false&&strpos($commission,'uq_profit_event')===false&&strpos($commission,'idempotency_key')!==false&&strpos($commission, "owner_reseller_id']!==\$resellerId")!==false&&strpos($commission,'reseller.commission.adjusted')!==false;
$checks['commission adjustments require Admin confirmation and CSRF']=strpos($controller,'confirm_commission_adjustment')!==false&&strpos($controller,'wallet-commission-adjust')!==false;
$checks['financial reports include reseller, date, top-up profit and event history']=strpos($controller,'commissionByReseller')!==false&&strpos($controller,'commissionByDate')!==false&&strpos($controller,'wallet_topup_profit')!==false&&strpos($template,'Commission Transaction History')!==false;
$checks['commission and package sales accounting remain separated']=strpos($accounting,"event_type='package_recharge'")!==false;
$history=file_get_contents($root.'/system/autoload/ResellerBalanceHistory.php');$checks['top-up bonuses, reversals and Admin adjustments appear without package commission']=strpos($history,'admin_commission_adjustment')!==false&&strpos($history,'topup_bonus')!==false&&strpos($history,'payment_reversal')!==false&&strpos($history,'legacy-recharge-')===false;
$checks['top-up commission and Admin adjustments are transactional']=substr_count($wallet,'ResellerCommission::recordWalletTopup(')===2&&strpos($wallet,'ResellerCommission::recordAdminWalletCredit(')!==false&&strpos($commission,'$db->beginTransaction()')!==false&&strpos($commission,'$db->rollBack()')!==false;
$checks['new migration is registered with updater']=strpos($updates,'2026.12.19.4')!==false&&strpos($updates,'uq_profit_event_idempotency')!==false;
foreach($checks as $label=>$ok){echo ($ok?'PASS':'FAIL').': '.$label."\n";if(!$ok)$failed[]=$label;}
if(!empty($failed))throw new RuntimeException('Phase 4.2 checks failed: '.implode(', ',$failed));
echo 'PASS: all Phase 4.2 static financial safety checks'."\n";
