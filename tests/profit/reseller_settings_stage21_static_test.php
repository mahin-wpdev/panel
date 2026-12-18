<?php

$root = dirname(__DIR__, 2);
$controller = file_get_contents($root . '/system/controllers/reseller.php');
$settings = file_get_contents($root . '/system/autoload/ResellerSettings.php');
$template = file_get_contents($root . '/ui/ui/admin/settings/reseller-permissions.tpl');
if ($controller === false || $settings === false || $template === false) {
    throw new RuntimeException('Stage 2.1 source file is missing.');
}

// Admin's own reseller creation/profile creation must not be controlled by a reseller-facing switch.
if (preg_match("/ResellerSettings::assertAllowed\\s*\\(\\s*0\\s*,\\s*['\\\"]reseller_registration['\\\"]\\s*\\)/", $controller)) {
    throw new RuntimeException('Admin reseller creation path must not call assertAllowed(0, reseller_registration).');
}
if (strpos($settings, "'reseller_registration' => ['label' => 'Reseller Registration (reserved: self-signup not built)', 'default' => true,") === false) {
    throw new RuntimeException('Reserved registration label/default is incorrect.');
}
if (strpos($template, 'No self-registration route exists yet. This toggle has no effect until one is built.') === false) {
    throw new RuntimeException('Registration reserved note is missing from the Admin settings UI.');
}

// A global assertion must explain that the Admin globally disabled the feature.
if (strpos($settings, "(\$resellerId === 0 ? ' is disabled by Admin globally.'") === false) {
    throw new RuntimeException('assertAllowed() is missing the Admin-global error message branch.');
}
if (strpos($settings, "' is disabled by Admin for this reseller account.'") === false) {
    throw new RuntimeException('Reseller-specific disabled message branch was unexpectedly removed.');
}

echo "PASS: Admin reseller creation has no reseller_registration guard; reserved label and UI note are present.\n";
echo "PASS: assertAllowed() uses the Admin-global message for resellerId 0.\n";
