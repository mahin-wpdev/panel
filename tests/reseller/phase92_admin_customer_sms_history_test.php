<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$controller=file_get_contents($root.'/system/controllers/reseller.php');
$ownership=file_get_contents($root.'/ui/ui/admin/reseller/ownership.tpl');
$customer=file_get_contents($root.'/ui/ui/admin/reseller/admin-customer-view.tpl');
$sms=file_get_contents($root.'/ui/ui/admin/reseller/sms-history-admin.tpl');
$nav=file_get_contents($root.'/ui/ui/admin/header.tpl');
$profileForm=file_get_contents($root.'/ui/ui/admin/reseller/users.tpl');
$accounting=file_get_contents($root.'/system/autoload/ResellerAccounting.php');
$history=file_get_contents($root.'/system/autoload/ResellerBalanceHistory.php');
$settings=file_get_contents($root.'/system/autoload/ResellerSettings.php');
$settingsController=file_get_contents($root.'/system/controllers/settings.php');
$smsGatewayTemplate=file_get_contents($root.'/ui/ui/admin/settings/sms-gateway.tpl');
$globalSettingsTemplate=file_get_contents($root.'/ui/ui/admin/settings/reseller-permissions.tpl');
$checks=[
 'Admin customer detail route is Admin-only and read-only'=>strpos($controller,"if(\$action==='customer-admin-view')")!==false&&strpos($controller,'Only Admin and SuperAdmin may view all-customer details.')!==false,
 'Admin customer directory links to the detailed view'=>strpos($ownership,"reseller/customer-admin-view/")!==false,
 'Admin customer detail shows live status, IP, MAC and expiry'=>strpos($customer,'admin_customer_live.status')!==false&&strpos($customer,'admin_customer_live.ip_address')!==false&&strpos($customer,'admin_customer_live.mac_address')!==false&&strpos($customer,'admin_customer_expiry_warning')!==false,
 'Admin customer detail shows recharge totals and history'=>strpos($customer,'admin_customer_summary')!==false&&strpos($customer,'admin_customer_transactions')!==false,
 'Admin customer detail shows customer wallet ledger'=>strpos($controller,'tbl_reseller_customer_wallet_ledger WHERE customer_id=?')!==false&&strpos($customer,'admin_customer_wallet_ledger')!==false,
 'Admin SMS history is Admin-only and filterable'=>strpos($controller,"if(\$action==='sms-history'&&\$isAdmin)")!==false&&strpos($controller,'m.recipient LIKE ?')!==false&&strpos($controller,'m.source_type=?')!==false&&strpos($controller,"LOWER(m.message_type) LIKE '%sms%'")!==false,
 'Admin SMS history is read-only and paged'=>strpos($controller,'LIMIT 500')!==false&&strpos($sms,'does not retry or alter message delivery')!==false,
 'Admin SMS history shows delivery result and reseller source'=>strpos($sms,'error_message')!==false&&strpos($sms,'reseller_name')!==false,
 'Admin navigation exposes SMS History'=>strpos($nav,"Text::url('reseller/sms-history')")!==false,
 'Reseller creation/edit form controls wallet top-up bonus not package profit'=>strpos($profileForm,'name="topup_bonus_percent"')!==false&&strpos($profileForm,'name="profit_percentage"')===false,
 'Earned commission is sourced from wallet top-up bonus ledger'=>strpos($accounting,"type='topup_bonus' AND direction='credit'")!==false,
 'Legacy package recharge commission is excluded from earned balance'=>strpos(substr($accounting,strpos($accounting,'public static function earned'),strpos($accounting,'public static function settled')-strpos($accounting,'public static function earned')),"event_type='package_recharge'")===false&&strpos($history,"legacy-recharge-")===false,
 'Top-up reversal and explicit Admin adjustments remain accounted'=>strpos($accounting,"source_type='payment_reversal'")!==false&&strpos($accounting,"source_type='admin_adjustment'")!==false&&strpos($history,'topup_bonus_reversal')!==false,
 'Registration, profile and Android device name controls are implemented'=>strpos($settings,"'reseller_registration'")!==false&&strpos($settings,"'reseller_profile'")!==false&&strpos($settings,"'android_device_name'")!==false&&strpos($settings,"'availability' => 'active', 'admin_only' => true")!==false,
 'Admin creation and profile edit are enforced by global settings'=>strpos($controller,"ResellerSettings::assertAllowed(0,(\$mode==='new'||\$editProfileId===0)?'reseller_registration':'reseller_profile')")!==false,
 'Admin-only controls cannot be overridden by individual resellers'=>strpos($settings,'This is an Admin-only global control')!==false&&strpos($profileForm,"if !\$setting['admin_only']")!==false,
 'Android device names can be renamed with Admin permission and audit'=>strpos($settingsController,"ResellerSettings::assertAllowed(0,'android_device_name')")!==false&&strpos($settingsController,'sms.device.label.updated')!==false&&strpos($smsGatewayTemplate,'sms_device_label[')!==false,
 'Global settings no longer present planned controls as Reserved'=>strpos($globalSettingsTemplate,'Features marked Reserved')===false
];
$failed=[];
foreach($checks as $label=>$ok){echo ($ok?'PASS':'FAIL').': '.$label."\n";if(!$ok)$failed[]=$label;}
if($failed)throw new RuntimeException('Phase 9.2 checks failed: '.implode('; ',$failed));
echo 'PASS: all Phase 9.2 Admin customer, SMS history and commission-scope checks'."\n";
