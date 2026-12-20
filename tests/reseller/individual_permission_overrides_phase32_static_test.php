<?php
$root = dirname(__DIR__, 2);
$settingsPath = $root . '/system/autoload/ResellerSettings.php';
$controllerPath = $root . '/system/controllers/reseller.php';
$templatePath = $root . '/ui/ui/admin/reseller/users.tpl';
$settings = file_get_contents($settingsPath);
$controller = file_get_contents($controllerPath);
$settingsController = file_get_contents($root . '/system/controllers/settings.php');
$template = file_get_contents($templatePath);
$message = file_get_contents($root . '/system/autoload/Message.php');
$lang = file_get_contents($root . '/system/autoload/Lang.php');
$mobileApi = file_get_contents($root . '/system/mobile/panel-app.php');
foreach ([$settings, $controller, $settingsController, $template, $message, $lang, $mobileApi] as $source) {
    if ($source === false) throw new RuntimeException('A Phase 3.2 source file is missing.');
}
require_once $settingsPath;
$expected = [
    'reseller_registration', 'customer_creation', 'customer_edit', 'customer_delete',
    'package_change', 'customer_recharge', 'wallet_topup', 'send_money', 'payment_gateway',
    'sms_management', 'sms_templates', 'customer_notification', 'android_device_name',
    'two_fa_security', 'reseller_profile',
];
$definitions = ResellerSettings::keys();
$actual = array_column($definitions, 'key');
$adminOnlyDefinitions = array_values(array_filter($definitions, static fn(array $setting): bool => !empty($setting['admin_only'])));
$resellerOverrideDefinitions = array_values(array_filter($definitions, static fn(array $setting): bool => empty($setting['admin_only'])));
$adminOnlyKeys = array_column($adminOnlyDefinitions, 'key');
$checks = [];
$checks['all 15 canonical controls exist, with 12 reseller overrides and 3 Admin-only global controls'] = $actual === $expected && count($resellerOverrideDefinitions) === 12 && $adminOnlyKeys === ['reseller_registration','android_device_name','reseller_profile'];
$matrixPassed = true;
foreach ($resellerOverrideDefinitions as $definition) {
    $default = (bool)$definition['default'];
    $matrixPassed = $matrixPassed
        && ResellerSettings::evaluate(false, true, $default) === false
        && ResellerSettings::evaluate(false, false, $default) === false
        && ResellerSettings::evaluate(false, null, $default) === false
        && ResellerSettings::evaluate(true, false, $default) === false
        && ResellerSettings::evaluate(true, true, $default) === true
        && ResellerSettings::evaluate(true, null, $default) === true
        && ResellerSettings::evaluate(null, null, $default) === $default;
}
$checks['all 12 reseller-scoped controls pass the Global AND Individual truth-table cases'] = $matrixPassed;
$checks['state resolver exposes Global, Inherited, Allowed, Disabled and global-blocked states'] = strpos($settings, 'public static function permissionStates') !== false
    && strpos($settings, "'global_state'") !== false
    && strpos($settings, "'override_state'") !== false
    && strpos($settings, "'effective_state'") !== false
    && strpos($settings, "'blocked_by_global'") !== false;
$checks['Admin UI visibly separates Global boundary, Individual override and Effective permission'] = strpos($template, 'Global boundary') !== false
    && strpos($template, 'Individual override') !== false
    && strpos($template, 'Effective permission') !== false
    && strpos($template, 'Blocked by Global OFF') !== false
    && strpos($template, 'Inherited') !== false
    && strpos($template, 'Allowed') !== false
    && strpos($template, 'Disabled') !== false;
$checks['only Admin and SuperAdmin may save individual overrides'] = strpos($controller, "if (!\$isAdmin) \$denyResellerAccess('Only Admin or SuperAdmin can manage reseller permissions.'") !== false;
$checks['override writes require POST and a valid CSRF token'] = strpos($controller, "\$_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))") !== false;
$checks['partial payloads are rejected and all 12 reseller-scoped keys must be submitted'] = strpos($controller, 'Submit all 12 reseller permission controls') !== false
    && strpos($controller, '$missingOverrideKeys = array_diff') !== false
    && strpos($controller, '$resellerOverrideDefinitions = array_values(array_filter') !== false;
$checks['unknown keys and invalid override values are rejected'] = strpos($controller, 'Invalid reseller override setting.') !== false
    && strpos($controller, "['inherit', 'on', 'off']") !== false;
$checks['individual permission audit records capture old/new, global boundary and effective result'] = strpos($controller, 'reseller.settings.overrides.updated') !== false
    && strpos($controller, "'effective_old'") !== false
    && strpos($controller, "'effective_new'") !== false
    && strpos($controller, "'blocked_by_global'") !== false;
$checks['existing tables and storage helper are reused without new schema'] = strpos($settings, 'tbl_reseller_setting_overrides') !== false
    && strpos($settings, 'tbl_reseller_global_settings') !== false
    && !preg_match('/CREATE\\s+TABLE/i', $settings)
    && !preg_match('/ALTER\\s+TABLE/i', $settings);
$checks['all active controls remain server-enforced in reseller controllers and notification services'] = true;
$enforcement = $controller . "\n" . $settingsController . "\n" . $message . "\n" . $lang;
foreach ($definitions as $definition) {
    if ($definition['availability'] !== 'active') continue;
    $key = $definition['key'];
    if (strpos($enforcement, "'" . $key . "'") === false) {
        $checks['all active controls remain server-enforced in reseller controllers and notification services'] = false;
        break;
    }
}
$checks['mobile SMS API enforces the same effective reseller permission'] = strpos($mobileApi, "ResellerSettings::effective((int)\$identity['reseller_id'], 'sms_management')") !== false && strpos($mobileApi, "'FEATURE_DISABLED'") !== false;
$checks['reseller UI clearly identifies permissions as Admin-controlled'] = strpos($template, 'Admin-controlled') !== false;
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
echo 'GLOBAL CONTROL COUNT: ' . count($actual) . ' | RESELLER OVERRIDE COUNT: ' . count($resellerOverrideDefinitions) . ' | ADMIN-ONLY COUNT: ' . count($adminOnlyDefinitions) . PHP_EOL;
exit($failed ? 1 : 0);
