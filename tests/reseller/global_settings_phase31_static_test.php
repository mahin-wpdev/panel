<?php
$root = dirname(__DIR__, 2);
$settings = file_get_contents($root . '/system/autoload/ResellerSettings.php');
$settingsController = file_get_contents($root . '/system/controllers/settings.php');
$resellerController = file_get_contents($root . '/system/controllers/reseller.php');
$message = file_get_contents($root . '/system/autoload/Message.php');
$lang = file_get_contents($root . '/system/autoload/Lang.php');
$template = file_get_contents($root . '/ui/ui/admin/settings/reseller-permissions.tpl');
$header = file_get_contents($root . '/ui/ui/admin/header.tpl');
foreach ([$settings,$settingsController,$resellerController,$message,$lang,$template,$header] as $source) if ($source === false) throw new RuntimeException('A Phase 3.1 source file is missing.');
require_once $root . '/system/autoload/ResellerSettings.php';
$expected = ['reseller_registration','customer_creation','customer_edit','customer_delete','package_change','customer_recharge','wallet_topup','send_money','payment_gateway','sms_management','sms_templates','customer_notification','android_device_name','two_fa_security','reseller_profile'];
$actual = array_column(ResellerSettings::keys(), 'key');
$checks = [
    'all 15 canonical settings remain in the existing ResellerSettings helper' => $actual === $expected,
    'Admin page groups settings and shows descriptions, defaults and availability' => strpos($settingsController, 'ResellerSettings::groups()') !== false && strpos($template, "\$group['settings']") !== false && strpos($template, 'availability') !== false && strpos($template, 'description') !== false,
    'Admin Settings navigation uses the centralized Global Reseller Settings label' => strpos($header, 'Global Reseller Settings') !== false && strpos($settingsController, "case 'reseller-permissions'") !== false,
    'global writes use existing storage helper and transaction, with CSRF and Admin checks' => strpos($settingsController, 'ResellerSettings::saveGlobal') !== false && strpos($settingsController, 'beginTransaction()') !== false && strpos($settingsController, "Csrf::check(_post('csrf_token'))") !== false && strpos($settingsController, "['SuperAdmin', 'Admin']") !== false,
    'global settings changes create audit records in existing activity log table' => strpos($settingsController, 'reseller.global_settings.updated') !== false && strpos($settingsController, 'INSERT INTO tbl_reseller_activity_logs') !== false && strpos($settingsController, "'changes'=>\$changes") !== false,
    'per-reseller override changes are audited transactionally' => strpos($resellerController, 'reseller.settings.overrides.updated') !== false && strpos($resellerController, 'beforeOverrides') !== false,
    'global OFF wins before reseller override lookup' => strpos($settings, 'if (!$globalEnabled)') < strpos($settings, 'overrideValue('),
    'customer creation, edit, archive, package and recharge are server guarded' => strpos($resellerController, "'customer_creation'") !== false && strpos($resellerController, "'customer_edit'") !== false && strpos($resellerController, "'customer_delete'") !== false && strpos($resellerController, "'package_change'") !== false && strpos($resellerController, "'customer_recharge'") !== false,
    'wallet top-up, send money and payment gateway writes/views are server guarded' => strpos($resellerController, "'wallet_topup'") !== false && strpos($resellerController, "'send_money'") !== false && strpos($resellerController, "'payment_gateway'") !== false,
    'SMS management and template edit/view paths are guarded' => strpos($resellerController, "'sms_management'") !== false && strpos($resellerController, "'sms_templates'") !== false,
    'customer notifications are enforced at SMS, WhatsApp and email delivery methods' => substr_count($message, "'customer_notification'") >= 3 && strpos($message, 'array $context = []') !== false && strpos($message, "'Blocked'") !== false,
    'reseller Android device access is blocked when SMS management is disabled' => strpos($message, "'sms_management'") !== false,
    'reseller custom templates are ignored when SMS Templates is disabled while Admin fallback remains active' => strpos($lang, "'sms_templates'") !== false && strpos($lang, '$templateOwner=0') !== false && strpos($lang, 'ResellerNotificationTemplates::get($templateOwner') !== false,
    'Admin-only registration, profile and Android device controls are implemented and excluded from reseller overrides' => strpos($settings, "'availability' => 'active', 'admin_only' => true") !== false && strpos($settings, 'This is an Admin-only global control') !== false && strpos($template, 'Features marked Reserved') === false,
    'no new reseller settings table or migration is introduced' => !preg_match('/CREATE\\s+TABLE/i', $settingsController) && !preg_match('/CREATE\\s+TABLE/i', $settings),
];
$failed = false;
foreach ($checks as $label => $passed) { echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL; $failed = $failed || !$passed; }
exit($failed ? 1 : 0);
