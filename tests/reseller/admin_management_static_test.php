<?php
declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$template = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$settings = file_get_contents(__DIR__ . '/../../system/autoload/ResellerSettings.php');

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

expect(strpos($controller, "if(\$action==='status')") !== false, 'Dedicated reseller status action is missing.');
expect(strpos($controller, "if(!\$isAdmin)_alert('Only administrators can change reseller account status.'") !== false, 'Reseller status changes must be admin-only.');
expect(strpos($controller, "!in_array(\$newStatus,['active','suspended'],true)") !== false, 'Reseller status input must be allow-listed.');
expect(strpos($controller, "Csrf::check(_post('csrf_token'))") !== false, 'Reseller management POST actions must validate CSRF.');
expect(strpos($controller, "ResellerSettings::audit(\$rid,(int)\$admin['id'],'admin','account','status_changed'") !== false, 'Reseller status changes must be written to the settings audit trail.');
expect(strpos($controller, 'COALESCE(MAX(w.balance),0) wallet_balance') !== false, 'Admin reseller list must include the wallet balance.');
expect(strpos($template, "name=\"status\"") !== false && strpos($template, 'Suspend') !== false && strpos($template, 'Activate') !== false, 'Admin reseller list must expose status filters and account controls.');
expect(strpos($template, "Text::url('reseller/settings-audit/')") !== false, 'Admin reseller list must link to the audit trail.');
expect(strpos($settings, 'tbl_reseller_settings_audit') !== false, 'Reseller audit persistence must remain available.');

echo "PASS: reseller admin management static regression checks\n";
