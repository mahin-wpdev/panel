<?php
$root = dirname(__DIR__, 2);
$controller = file_get_contents($root . '/system/controllers/reseller.php');
$settings = file_get_contents($root . '/system/autoload/ResellerSettings.php');
$template = file_get_contents($root . '/ui/ui/admin/settings/reseller-permissions.tpl');
if ($controller === false || $settings === false || $template === false) {
    throw new RuntimeException('Stage 2.1 source file is missing.');
}

// Registration is an Admin-only global switch: it gates Admin creation/attachment, not public self-signup.
if (strpos($controller, "ResellerSettings::assertAllowed(0,(\$mode==='new'||\$editProfileId===0)?'reseller_registration':'reseller_profile')") === false) {
    throw new RuntimeException('Admin reseller creation/edit path must enforce the Admin global registration/profile switches.');
}
if (strpos($settings, "'reseller_registration' => ['label' => 'Reseller Registration', 'default' => true") === false
    || strpos($settings, "'Allow Admin to create or attach new reseller accounts. This does not enable public self-registration.'") === false) {
    throw new RuntimeException('Admin registration control label/default/description is incorrect.');
}
if (strpos($template, 'Reseller accounts are created by Admin; this does not expose public self-registration.') === false) {
    throw new RuntimeException('Admin-only registration explanation is missing from the settings UI.');
}

// A global assertion must explain that the Admin globally disabled the feature.
if (strpos($settings, "(\$resellerId === 0 ? ' is disabled by Admin globally.'") === false) {
    throw new RuntimeException('assertAllowed() is missing the Admin-global message branch.');
}
if (strpos($settings, "' is disabled by Admin for this reseller account.'") === false) {
    throw new RuntimeException('Reseller-specific disabled message branch was unexpectedly removed.');
}

echo "PASS: Admin reseller creation/profile edits obey their global Admin controls; no public self-registration is exposed.\n";
echo "PASS: assertAllowed() uses the Admin-global message for resellerId 0.\n";
