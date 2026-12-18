<?php
declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$template = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$settings = file_get_contents(__DIR__ . '/../../system/autoload/ResellerSettings.php');
$header = file_get_contents(__DIR__ . '/../../ui/ui/admin/header.tpl');
$migration = file_get_contents(__DIR__ . '/../../database/migrations/20261218_reseller_global_setting_policies.sql');
$dashboard = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/dashboard.tpl');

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
expect(strpos($settings, 'function globalPolicies') !== false && strpos($settings, 'function overrides') !== false, 'Global defaults and per-reseller inheritance must be available.');
expect(strpos($settings, "'inherit','enabled','read_only','disabled'") !== false, 'Per-reseller overrides must support inheritance.');
expect(strpos($controller, "if(\$action==='global-settings')") !== false && strpos($controller, "if(\$action==='settings-policy')") !== false, 'Admin global and per-reseller settings routes are missing.');
expect(strpos($header, "Text::url('reseller/global-settings')") !== false, 'Global reseller defaults must be linked from the Admin Settings dropdown.');
expect(strpos($migration, 'CREATE TABLE IF NOT EXISTS tbl_reseller_global_setting_policies') !== false, 'Global policy migration is missing.');
expect(strpos($dashboard, 'Suspended Resellers') !== false && strpos($dashboard, 'Total Reseller Wallet') !== false && strpos($dashboard, 'Pending Payments') !== false && strpos($dashboard, "Today's Package Recharge") !== false, 'Admin reseller dashboard is missing the new management metrics.');

echo "PASS: reseller admin management static regression checks\n";
