<?php
$source = file_get_contents(__DIR__ . '/../../system/reseller_daily_report.php');
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$template = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$checks = [
    'report is CLI-only' => strpos($source, "PHP_SAPI !== 'cli'") !== false,
    'report requires explicit opt-in' => strpos($source, 'r.daily_report_enabled=1') !== false,
    'disabled or inactive resellers are excluded' => strpos($source, "r.status='active' AND u.status='Active'") !== false,
    'profile email falls back to Agent account email' => strpos($source, 'account_email') !== false,
    'dry-run mode does not send mail' => strpos($source, "if (\$dryRun)") < strpos($source, 'Message::sendEmail'),
    'report reads wallet bonus ledger' => strpos($source, "type='topup_bonus' AND direction='credit'") !== false,
    'profile save persists report opt-in' => strpos($controller, 'daily_report_enabled=isset') !== false,
    'admin form exposes report opt-in' => strpos($template, 'name="daily_report_enabled"') !== false,
    'report script contains no financial writes' => !preg_match('/\b(INSERT\s+INTO|UPDATE\s+tbl_|DELETE\s+FROM)\b/i', $source),
];
$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $name . PHP_EOL;
    if (!$passed) $failed++;
}
exit($failed ? 1 : 0);
