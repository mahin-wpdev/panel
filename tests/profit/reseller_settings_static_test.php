<?php

$root = dirname(__DIR__, 2);
$settingsPath = $root . '/system/autoload/ResellerSettings.php';
$settings = file_get_contents($settingsPath);
if ($settings === false) throw new RuntimeException('ResellerSettings helper is missing.');
require_once $settingsPath;

$expected = [
    'reseller_registration' => true,
    'customer_creation' => true,
    'customer_edit' => true,
    'customer_delete' => false,
    'package_change' => true,
    'customer_recharge' => true,
    'wallet_topup' => true,
    'send_money' => false,
    'payment_gateway' => true,
    'sms_management' => true,
    'sms_templates' => true,
    'customer_notification' => true,
    'android_device_name' => true,
    'two_fa_security' => false,
    'reseller_profile' => true,
];
$expectedLabels = [
    'reseller_registration' => 'Reseller Registration', 'customer_creation' => 'Customer Creation',
    'customer_edit' => 'Customer Edit', 'customer_delete' => 'Customer Delete',
    'package_change' => 'Package Change', 'customer_recharge' => 'Customer Recharge',
    'wallet_topup' => 'Wallet Top-up', 'send_money' => 'Send Money',
    'payment_gateway' => 'Payment Gateway', 'sms_management' => 'SMS Management',
    'sms_templates' => 'SMS Templates', 'customer_notification' => 'Customer Notification',
    'android_device_name' => 'Android Device Name', 'two_fa_security' => '2FA Security',
    'reseller_profile' => 'Reseller Profile',
];
$actual = []; $actualLabels = [];
foreach (ResellerSettings::keys() as $definition) { $actual[$definition['key']] = $definition['default']; $actualLabels[$definition['key']] = $definition['label']; }
if ($actual !== $expected || $actualLabels !== $expectedLabels) throw new RuntimeException('The 15 setting keys/labels/defaults do not match the approved table.');

if (ResellerSettings::evaluate(false, true, true) !== false) throw new RuntimeException('D5 failed: global OFF + override ON must be OFF.');
if (ResellerSettings::evaluate(true, false, true) !== false) throw new RuntimeException('D5 failed: global ON + override OFF must be OFF.');
if (ResellerSettings::evaluate(true, null, true) !== true) throw new RuntimeException('D5 failed: global ON + no override must be ON.');
if (ResellerSettings::evaluate(true, true, true) !== true) throw new RuntimeException('D5 failed: global ON + override ON must be ON.');
if (ResellerSettings::evaluate(null, null, false) !== false) throw new RuntimeException('Default OFF must apply when the global row is absent.');
if (!preg_match('/public static function effective\(int \$resellerId, string \$key\): bool\s*\{(.*?)\n    \}/s', $settings, $effectiveMatch)) throw new RuntimeException('effective() implementation was not found.');
$effectiveBody = $effectiveMatch[1];
$globalCheck = strpos($effectiveBody, 'if (!$globalEnabled)');
$overrideRead = strpos($effectiveBody, 'overrideValue(');
if ($globalCheck === false || $overrideRead === false || $globalCheck > $overrideRead) throw new RuntimeException('effective() must enforce global OFF before reading a reseller override.');

try { ResellerSettings::evaluate(true, null, true); ResellerSettings::assertAllowed(0, 'not_a_real_setting'); throw new RuntimeException('Unknown setting did not throw.'); }
catch (InvalidArgumentException $e) { /* expected */ }

$controller = file_get_contents($root . '/system/controllers/reseller.php');
$customers = file_get_contents($root . '/system/controllers/customers.php');
$settingsController = file_get_contents($root . '/system/controllers/settings.php');
$checks = [
    'customer_creation' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'customer_creation')") !== false,
    'customer_edit' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'customer_edit')") !== false,
    'package_change' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'package_change')") !== false,
    'customer_recharge' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'customer_recharge')") !== false,
    'wallet_topup' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'wallet_topup')") !== false,
    'payment_gateway' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'payment_gateway')") !== false,
    'sms_management' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'sms_management')") !== false,
    'sms_templates' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'sms_templates')") !== false,
    'customer_notification' => strpos($controller, "ResellerSettings::assertAllowed((int)\$profile['id'], 'customer_notification')") !== false,
];
foreach ($checks as $key => $passed) if (!$passed) throw new RuntimeException('Missing server-side guard for ' . $key . '.');
if (strpos($settingsController, "case 'reseller-permissions'") === false) throw new RuntimeException('Admin global permissions route is missing.');
if (strpos($controller, "\$action==='customer-delete'") !== false) throw new RuntimeException('Unexpected reseller permanent-delete route exists without a customer_delete guard.');
if (strpos($controller, "'customer-archive'") === false) throw new RuntimeException('Existing reseller archive route must remain distinct from permanent delete.');

// Existing legacy columns remain reads/legacy settings only; Stage 2 adds no writes to them.
if (preg_match('/allow_(?:sms|whatsapp|email)\s*=|auto_approve_customers\s*=/i', $settings)) {
    throw new RuntimeException('ResellerSettings helper must not write legacy tbl_resellers columns.');
}
$migration = file_get_contents($root . '/database/migrations/stage2_reseller_settings.sql');
$seedRows = [];
if (preg_match_all("/\('([a-z_]+)',\s*([01]),/", $migration, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $match) $seedRows[$match[1]] = $match[2] === '1';
}
if ($seedRows !== $expected) throw new RuntimeException('Migration seed keys/defaults do not match the approved 15-row list.');
if (preg_match('/UPDATE\s+tbl_resellers|ALTER\s+TABLE\s+tbl_resellers|DROP\s+TABLE\s+tbl_resellers/i', $migration)) {
    throw new RuntimeException('Stage 2 migration must not mutate tbl_resellers.');
}
$rollback = file_get_contents($root . '/database/migrations/stage2_reseller_settings.rollback.sql');
if (preg_match('/DROP\s+TABLE(?!\s+IF\s+EXISTS\s+tbl_reseller_(?:setting_overrides|global_settings))\s+/i', $rollback)) {
    throw new RuntimeException('Rollback may drop only the two Stage 2 tables.');
}

// These three controls are Admin-only global settings, never individual reseller overrides.
$adminOnly = [];
foreach (ResellerSettings::keys() as $definition) if (!empty($definition['admin_only'])) $adminOnly[] = $definition['key'];
if ($adminOnly !== ['reseller_registration', 'android_device_name', 'reseller_profile']) {
    throw new RuntimeException('Registration, Android device naming and reseller profile must be Admin-only global controls.');
}
foreach ($adminOnly as $adminOnlyKey) {
    try {
        ResellerSettings::saveOverride(1, $adminOnlyKey, true, 1);
        throw new RuntimeException('Admin-only setting was incorrectly accepted as a reseller override: ' . $adminOnlyKey);
    } catch (RuntimeException $e) {
        if (strpos($e->getMessage(), 'Admin-only global control') === false) throw $e;
    }
}

echo "PASS: 15 reseller setting keys/defaults and SQL seed match the approved list.\n";
echo "PASS: D5 precedence matrix, effective() global-first check, and missing-global default are correct.\n";
echo "PASS: server-side guards exist for all implemented Stage 2 action routes; customer_delete has no reseller route (archive only).\n";
echo "PASS: unknown keys throw; no Stage 2 writes to legacy tbl_resellers flags; migration/rollback are additive and scoped.\n";
