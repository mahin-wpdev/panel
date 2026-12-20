<?php
$root = dirname(__DIR__, 2);
$controller = file_get_contents($root . '/system/controllers/reseller.php');
$template = file_get_contents($root . '/ui/ui/admin/reseller/wallets.tpl');
$header = file_get_contents($root . '/ui/ui/admin/header.tpl');
$pages = ['overview','resellers','topups','transactions','commission-settings','commission-reports','payment-gateways'];
$checks = [
    'Wallet routes accept an explicit page segment' => strpos($controller, '$routes[2]??') !== false,
    'Wallet page title is assigned' => strpos($controller, "wallet_page_title") !== false,
    'Overview summary is assigned for the dashboard cards' => strpos($controller, "wallet_overview") !== false,
    'Wallet template has balanced conditional blocks' => substr_count($template, '{if ') === substr_count($template, '{/if}'),
    'Wallet template has balanced loops' => substr_count($template, '{foreach ') === substr_count($template, '{/foreach}'),
    'Customer payment review is not duplicated inside Wallet pages' => strpos($template, 'Customer payments needing review') === false,
    'Transaction statement submits to its own page' => strpos($template, 'value="reseller/wallets/transactions"') !== false,
    'Commission report submits to its own page' => strpos($template, 'value="reseller/wallets/commission-reports"') !== false,
    'Commission Reports has a visible submenu link' => strpos($header, "reseller/wallets/commission-reports") !== false,
];
foreach ($pages as $page) $checks["{$page} page has a dedicated content condition"] = strpos($template, "wallet_page eq '{$page}'") !== false;
$failed = 0;
foreach ($checks as $name => $ok) { echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n"; if (!$ok) $failed++; }
echo count($checks) . ' checks, ' . $failed . " failures\n";
exit($failed ? 1 : 0);
