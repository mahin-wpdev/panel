<?php
$root = dirname(__DIR__, 2);
$dashboard = file_get_contents($root . '/ui/ui/admin/reseller/dashboard.tpl');
$receiver = file_get_contents($root . '/ui/ui/admin/reseller/wallet-gateway.tpl');
$footer = file_get_contents($root . '/ui/ui/admin/footer.tpl');
$addCustomer = file_get_contents($root . '/ui/ui/admin/reseller/dashboard.tpl');
$security = file_get_contents($root . '/ui/ui/admin/reseller/security.tpl');
$controller = file_get_contents($root . '/system/controllers/reseller.php');
$css = file_get_contents($root . '/ui/ui/styles/phpnuxbill.css');
$checks = [
    'Reseller dashboard no longer depends on jQuery shorthand' => strpos($dashboard, '$(') === false,
    'Dashboard traffic monitor uses same-origin fetch' => strpos($dashboard, "fetch(endpoint, { credentials: 'same-origin'") !== false,
    'Dashboard live-check uses delegated native event handling' => strpos($dashboard, "document.addEventListener('click'") !== false,
    'Receiver Accounts template has no inline jQuery dependency' => strpos($receiver, '$(') === false && strpos($receiver, 'jQuery(') === false,
    'Footer restores jQuery before Bootstrap if header load failed' => strpos($footer, 'if (!window.jQuery)') !== false && strpos($footer, 'jquery.min.js') < strpos($footer, 'bootstrap.min.js'),
    'Add Customer browser validation requires 12 characters' => preg_match('/name="password"[^>]*minlength="12"/', $addCustomer) === 1,
    'Add Customer backend validation requires 12 characters' => strpos($controller, 'strlen($password)<12||strlen($password)>35') !== false,
    'Account Security browser validation requires 12 characters' => strpos($security, 'name="new_password" minlength="12"') !== false && strpos($security, 'name="confirm_password" minlength="12"') !== false,
    'Account Security backend validation requires 12 characters' => strpos($controller, 'strlen($new)<12||strlen($new)>4096') !== false,
    'Restricted reseller routes share real HTTP 403 response helper' => strpos($controller, 'http_response_code(403)') !== false && strpos($controller, 'admin/403.tpl') !== false && strpos($controller, '$denyResellerAccess(') !== false,
    'Sidebar menu search focus/typing uses high contrast colors' => strpos($css, 'body .main-sidebar .sidebar-menu-search .form-control:focus') !== false && strpos($css, '-webkit-text-fill-color: #f8fafc') !== false,
];
$failed = [];
foreach ($checks as $name => $passed) if (!$passed) $failed[] = $name;
if ($failed) { fwrite(STDERR, "FAIL: " . implode("; ", $failed) . "\n"); exit(1); }
echo 'Phase 9.3 QA regression checks: ' . count($checks) . " passed\n";
