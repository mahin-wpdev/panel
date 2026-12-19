<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$ingest=file_get_contents($root.'/system/mobile/sms-payment-ingest.php');
$admin=file_get_contents($root.'/system/autoload/AdminPaymentManagement.php');
$wallet=file_get_contents($root.'/system/autoload/ResellerCustomerWallet.php');
$updates=json_decode(file_get_contents($root.'/system/updates.json'),true);
$controller=file_get_contents($root.'/system/controllers/reseller.php');
$tpl=file_get_contents($root.'/ui/ui/admin/reseller/payment-management.tpl');
$checks=[
 'fractional amount parser uses two-decimal rounding'=>strpos($ingest,'round((float)str_replace(')!==false && strpos($ingest,', 2)')!==false,
 'canonical provider key used in receipt reservation'=>strpos($ingest,'gateway_key,transaction_id,device_id')!==false,
 'bKash personal and merchant share provider key'=>strpos($ingest,"return 'bkash'")!==false,
 'billing exceptions enter manual review'=>strpos($ingest,'$safeStatus = $billingStarted ? \'review\' : \'failed\'')!==false,
 'manual approval blocks uncertain receipts'=>strpos($admin,'in_array($prior[\'status\'],[\'processing\',\'review\'],true)')!==false,
 'admin reconciliation method exists'=>strpos($admin,'function reconcileSmsReceipt')!==false,
 'admin reconciliation refuses active processing receipts'=>strpos($admin,'$status!==\'review\'')!==false && strpos($admin,'worker state is independently verified')!==false,
 'processing receipts remain locked in the UI'=>strpos($tpl,'Automatic retry and Admin reconciliation are blocked')!==false,
 'reconciliation audit insert uses cross-version stable columns'=>strpos($admin,'INSERT INTO tbl_reseller_activity_logs(reseller_id,action,details,created_at)')!==false,
 'reconciliation class is loaded before the route action'=>strpos($controller,"require_once __DIR__.'/../autoload/AdminPaymentManagement.php';") < strpos($controller,"if(\$action==='payment-reconcile')"),
 'customer Send Money uses canonical bKash key'=>strpos($wallet,"'bkash_personal','bkash'")!==false,
 'migration adds gateway-level uniqueness and review statuses'=>isset($updates['2026.12.19.10']) && strpos(implode(' ', $updates['2026.12.19.10']),'uq_mobile_payment_receipt_gateway_trxid')!==false,
 'migration restores legacy activity-log actor column'=>strpos(implode(' ', $updates['2026.12.19.10']),'ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL')!==false,
 'admin controller exposes reconciliation action'=>strpos($controller,"'payment-reconcile'")!==false,
 'admin UI has both evidence-based outcomes'=>strpos($tpl,'Confirm not credited')!==false && strpos($tpl,'Mark already credited')!==false,
];
$failed=0;foreach($checks as $name=>$ok){echo ($ok?'PASS':'FAIL').' - '.$name.PHP_EOL;if(!$ok)$failed++;}echo count($checks).' checks; '.$failed.' failures.'.PHP_EOL;exit($failed?1:0);
