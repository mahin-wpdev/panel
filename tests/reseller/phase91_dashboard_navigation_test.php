<?php
$root = dirname(__DIR__, 2);
$header = file_get_contents($root . '/ui/ui/admin/header.tpl');
$controller = file_get_contents($root . '/system/controllers/reseller.php');
$dashboard = file_get_contents($root . '/ui/ui/admin/reseller/dashboard.tpl');
$wallets = file_get_contents($root . '/ui/ui/admin/reseller/wallets.tpl');
$security = file_get_contents($root . '/ui/ui/admin/reseller/security-management.tpl');
$adminDashboard = file_get_contents($root . '/ui/ui/admin/dashboard.tpl');
$checks = [
    'Admin reseller overview navigation' => strpos($header, 'Reseller Overview') !== false,
    'Suspended reseller navigation is restored while dashboard filters remain' => strpos($header, "addPage('reseller/resellers', 'Suspended Resellers'") !== false && strpos($dashboard, "status=suspended") !== false,
    'Wallet and commission navigation' => strpos($header, 'Wallet &amp; Commission') !== false,
    'Payment management navigation' => strpos($header, 'Payment Management') !== false,
    'Settings submenu exposes Global Reseller Settings and JM SMS Gateway with active route state' => strpos($header, 'Global Reseller Settings') !== false && strpos($header, 'JM SMS Gateway') !== false && strpos($header, "Text::url('settings/sms-gateway')") !== false && strpos($header, "\$_routes[1] eq 'sms-gateway'") !== false,
    'Suspended reseller filter' => strpos($controller, "_req('status','all')") !== false && strpos($controller, 'strtolower((string)$row[\'status\'])===\'suspended\'') !== false,
    'Database-backed online reseller metric' => strpos($controller, 'tbl_reseller_login_sessions') !== false,
    'Database-backed wallet metric' => strpos($controller, 'SUM(balance)') !== false,
    'Database-backed commission metric' => strpos($controller, 'ResellerAccounting::earned($dashDb)') !== false,
    'Database-backed pending payment metric' => strpos($controller, 'tbl_reseller_topup_requests') !== false && strpos($controller, 'tbl_reseller_customer_payments') !== false,
    'Database-backed daily recharge metric' => strpos($controller, "event_type='package_recharge'") !== false && strpos($controller, 'ResellerAccounting::sales($dashDb,null,$today,$today)') !== false,
    'All nine requested KPI labels' => substr_count($dashboard, '<p>') >= 9 && strpos($dashboard, "Today's Recharge") !== false,
    'Reseller-wise performance columns' => strpos($dashboard, 'total_commission') !== false && strpos($dashboard, 'wallet_balance') !== false,
    'Commission report anchor' => strpos($wallets, 'id="commission-reports"') !== false,
    'Admin security management page' => strpos($controller, '$action===\'security-management\'') !== false && strpos($security, 'Reseller Security Status') !== false,
];
$failed = [];
foreach ($checks as $name => $passed) { if (!$passed) $failed[] = $name; }
if ($failed) { fwrite(STDERR, "FAIL: " . implode('; ', $failed) . "\n"); exit(1); }
echo 'Phase 9.1 dashboard/navigation static checks: ' . count($checks) . " passed\n";
