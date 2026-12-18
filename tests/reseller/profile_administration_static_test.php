<?php
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$auth = file_get_contents(__DIR__ . '/../../system/autoload/Admin.php');
$list = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$profile = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/profile.tpl');
$start = strpos($controller, "if($" . "action==='profile'){");
$end = strpos($controller, "if($" . "action==='customers')", $start);
$view = ($start !== false && $end !== false) ? substr($controller, $start, $end - $start) : '';
$actionStart = strpos($controller, "if(in_array($" . "action,['profile-password-reset'");
$actionEnd = strpos($controller, "if($" . "action==='status')", $actionStart);
$actions = ($actionStart !== false && $actionEnd !== false) ? substr($controller, $actionStart, $actionEnd - $actionStart) : '';
$checks = [
    'Admin-only profile route loads linked Agent and core profile fields' => $view !== '' && strpos($view, '!$isAdmin') !== false && strpos($view, "u.user_type='Agent'") !== false && strpos($view, 'u.last_login') !== false && strpos($view, 'total_customers') !== false,
    'profile shows identity, address, status, wallet, commission and registration' => strpos($profile, 'Account Information') !== false && strpos($profile, 'Wallet Balance') !== false && strpos($profile, 'Commission') !== false && strpos($profile, 'Registration Date') !== false && strpos($profile, 'Last Login') !== false,
    'profile exposes customer list, wallet ledger and login activity' => strpos($profile, 'View Customer List') !== false && strpos($profile, 'Wallet Transaction History') !== false && strpos($profile, 'Login Activity') !== false,
    'reseller list links to the dedicated profile' => strpos($list, "Text::url('reseller/profile/')") !== false,
    'admin actions require POST CSRF and Admin permission' => strpos($controller, 'REQUEST_METHOD') !== false && strpos($controller, "if(!Csrf::check(_post('csrf_token')))") < $actionStart && strpos($actions, '!$isAdmin') !== false,
    'password reset validates length, hashes password and rotates login token' => strpos($actions, 'strlen($newPassword)<12') !== false && strpos($actions, 'Password::_crypt($newPassword)') !== false && strpos($actions, 'login_token=?') !== false,
    'session revocation rotates token and Agent tokens are always checked' => strpos($actions, 'profile-revoke-sessions') !== false && strpos($auth, "user_type !== 'Agent'") !== false,
    'archive is soft-only and preserves customer and financial history' => strpos($actions, "SET status='disabled'") !== false && strpos($actions, "SET status='Inactive'") !== false && strpos($actions, 'archive_only') !== false && !preg_match('/DELETE\\s+FROM|TRUNCATE|DROP\\s+TABLE/i', $actions),
    'admin actions are transactionally audited' => strpos($actions, 'beginTransaction') !== false && strpos($actions, 'commit()') !== false && strpos($actions, 'rollBack()') !== false && strpos($actions, 'INSERT INTO tbl_reseller_activity_logs') !== false,
    'archive does not update or delete customer or financial records' => !preg_match('/(?:UPDATE|DELETE\\s+FROM)\\s+tbl_(?:customers|reseller_wallet|reseller_.*ledger|reseller_earnings|reseller_settlements|reseller_customer_payments|reseller_topup_requests)/i', $actions),
];
$failed = false;
foreach ($checks as $label => $passed) { echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL; $failed = $failed || !$passed; }
exit($failed ? 1 : 0);
