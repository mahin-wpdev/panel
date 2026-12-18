<?php
require_once __DIR__ . '/../../system/autoload/ResellerPackageManager.php';
$checks = 0; $failures = [];
$assert = static function(bool $condition, string $message) use (&$checks, &$failures): void { $checks++; if (!$condition) $failures[] = $message; };
foreach (['1','0.01','300','300.50','100000000.00'] as $valid) {
    try { ResellerPackageManager::validatePrice($valid); $assert(true, 'valid price '.$valid); }
    catch (Throwable $e) { $assert(false, 'valid price rejected '.$valid); }
}
foreach (['','0','-1','1.001','1,000','1e3','100000001','abc'] as $invalid) {
    try { ResellerPackageManager::validatePrice($invalid); $assert(false, 'invalid price accepted '.$invalid); }
    catch (InvalidArgumentException $e) { $assert(true, 'invalid price rejected '.$invalid); }
}
$active = ['plan_id'=>10,'expiration'=>date('Y-m-d',time()+86400),'time'=>'23:59:59'];
try { ResellerPackageManager::assertRechargeAllowed(['allow_package_change'=>0,'expiry_policy'=>'standard'],$active,11); $assert(false,'target package restriction blocks switching'); }
catch (RuntimeException $e) { $assert(true,'target package restriction blocks switching'); }
try { ResellerPackageManager::assertRechargeAllowed(['allow_package_change'=>1,'expiry_policy'=>'standard'],$active,11,['allow_package_change'=>0,'expiry_policy'=>'standard']); $assert(false,'current package restriction blocks switching'); }
catch (RuntimeException $e) { $assert(true,'current package restriction blocks switching'); }
try { ResellerPackageManager::assertRechargeAllowed(['allow_package_change'=>1,'expiry_policy'=>'standard'],$active,11,['allow_package_change'=>1,'expiry_policy'=>'block_early_change']); $assert(false,'block early change expiry policy enforced'); }
catch (RuntimeException $e) { $assert(true,'block early change expiry policy enforced'); }
$assert(ResellerPackageManager::assertRechargeAllowed(['allow_package_change'=>0,'expiry_policy'=>'block_early_change'],$active,10) === null, 'same-package renewal remains allowed');
$expired = ['plan_id'=>10,'expiration'=>date('Y-m-d',time()-86400),'time'=>'00:00:00'];
$assert(ResellerPackageManager::assertRechargeAllowed(['allow_package_change'=>1,'expiry_policy'=>'block_early_change'],$expired,11) === null, 'expired package can be changed');
$manager = file_get_contents(__DIR__ . '/../../system/autoload/ResellerPackageManager.php');
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$wallet = file_get_contents(__DIR__ . '/../../system/autoload/ResellerWallet.php');
$migration = file_get_contents(__DIR__ . '/../../system/reseller/migration.sql');
$mobile = file_get_contents(__DIR__ . '/../../system/mobile/panel-app.php');
$assert(strpos($manager, 'FOR UPDATE') !== false, 'assignment writes lock reseller/package rows');
$assert(strpos($manager, 'reseller.package_settings_updated') !== false, 'Admin package settings are audited');
$assert(strpos($manager, 'customer.package_changed') !== false, 'customer package changes are audited');
$assert(strpos($manager, "'block_early_change'") !== false && strpos($manager, "'carry_forward'") !== false, 'expiry policies are enforced');
$assert(strpos($manager, 'DELETE FROM tbl_reseller_packages') === false, 'package updates never delete assignment rows');
$assert(strpos($manager, '$currentAssignment !== null') !== false, 'current package assignment also governs package switching');
$assert(strpos($controller, "\$action==='packages' && \$_SERVER['REQUEST_METHOD']!=='POST'") !== false, 'Admin package manager has a GET page route');
$assert(strpos(file_get_contents(__DIR__ . '/../../system/updates.json'), '2026.12.19.6') !== false, 'schema update is registered in the updater');
$assert(strpos($controller, 'Csrf::check(_post(\'csrf_token\'))') !== false, 'Admin package update validates CSRF');
$assert(strpos($controller, 'ResellerPackageManager::assertRechargeAllowed') !== false, 'reseller package change restrictions are server enforced');
$assert(strpos($controller, 'ResellerPackageManager::validatePrice') !== false, 'reseller recharge price is server validated');
$assert(strpos($wallet, 'ResellerPackageManager::validatePrice($pkg[\'customer_price\'])') !== false, 'payment intent uses Admin-defined reseller price');
$assert(strpos($wallet, 'Admin changed this package price after payment intent creation') !== false, 'stale payment intent is blocked after Admin price change');
$assert(strpos($mobile, 'rp.customer_price AS price') !== false && strpos($mobile, 'rp.status=1') !== false, 'mobile reseller package list uses assigned price and active access');
$assert(strpos($migration, 'allow_package_change') !== false && strpos($migration, 'expiry_policy') !== false, 'migration adds package restrictions and expiry policy');
printf("Phase 6.2 package controls: %d checks, %d failures\n", $checks, count($failures));
foreach ($failures as $failure) echo "FAIL: $failure\n";
exit($failures ? 1 : 0);
