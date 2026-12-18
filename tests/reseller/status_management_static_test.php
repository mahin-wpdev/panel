<?php
$adminAuth = file_get_contents(__DIR__ . '/../../system/autoload/Admin.php');
$adminLogin = file_get_contents(__DIR__ . '/../../system/controllers/admin.php');
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$template = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$mobileAuth = file_get_contents(__DIR__ . '/../../system/mobile/auth-core.php');
$statusStart = strpos($controller, 'if($action===\'status\'){');
$statusEnd = strpos($controller, 'if($action===\'approve-customer\')', $statusStart);
$statusBlock = ($statusStart !== false && $statusEnd !== false) ? substr($controller, $statusStart, $statusEnd - $statusStart) : '';
$saveStart = strpos($controller, 'if($action===\'save\'){');
$saveEnd = strpos($controller, 'if($action===\'assign\'||$action===\'unassign\')', $saveStart);
$saveBlock = ($saveStart !== false && $saveEnd !== false) ? substr($controller, $saveStart, $saveEnd - $saveStart) : '';
$checks = [
    'Active, Inactive and Suspended are distinct states' => strpos($adminAuth, "=== 'suspended'") !== false && strpos($adminAuth, "=== 'disabled'") !== false && strpos($adminAuth, "!== 'Active'") !== false,
    'Agent login checks reseller state before creating a session' => strpos($adminLogin, 'Admin::accountAccessStatus($d)') !== false && strpos($adminLogin, '$_SESSION[\'aid\'] = $d[\'id\']') > strpos($adminLogin, 'Admin::accountAccessStatus($d)'),
    'every authenticated Admin session revalidates Agent status' => substr_count($adminAuth, 'self::validatedID(') >= 3 && strpos($adminAuth, 'private static function validatedID') !== false,
    'status endpoint requires POST, CSRF, Admin and whitelisted operation' => strpos($controller, 'if($_SERVER[\'REQUEST_METHOD\']==\'POST\')') < $statusStart && strpos($controller, "if(!Csrf::check(_post('csrf_token')))") < $statusStart && strpos($statusBlock, '!$isAdmin') !== false && strpos($statusBlock, "['activate','deactivate','suspend','unsuspend']") !== false,
    'status endpoint locks target and restricts to Agent' => strpos($statusBlock, 'FOR UPDATE') !== false && strpos($statusBlock, "user_type']!=='Agent'") !== false,
    'status endpoint prevents self suspension' => strpos($statusBlock, 'You cannot change the status of your own administrator account') !== false,
    'activate/deactivate/suspend/unsuspend transitions exist' => strpos($statusBlock, '$operation===\'activate\'') !== false && strpos($statusBlock, '$operation===\'deactivate\'') !== false && strpos($statusBlock, '$operation===\'suspend\'') !== false && strpos($statusBlock, 'Only a suspended reseller can be unsuspended') !== false,
    'unsuspend restores the pre-suspension state' => strpos($statusBlock, "['previous_status']") !== false && strpos($statusBlock, "['active','disabled']") !== false && strpos($statusBlock, 'Use Unsuspend before activating or deactivating') !== false,
    'status change and audit are transactional' => strpos($statusBlock, '$db->beginTransaction()') !== false && strpos($statusBlock, '$db->commit()') !== false && strpos($statusBlock, '$db->rollBack()') !== false && strpos($statusBlock, 'INSERT INTO tbl_reseller_activity_logs') !== false,
    'audit stores old/new status, Admin username, IP and timestamp' => strpos($statusBlock, "'previous_status'") !== false && strpos($statusBlock, "'new_status'") !== false && strpos($statusBlock, "'admin_username'") !== false && strpos($statusBlock, "'ip'") !== false && strpos($statusBlock, "'timestamp'") !== false,
    'CRUD save cannot change status through a forged POST' => $saveBlock !== '' && strpos($saveBlock, "_post('status')") === false && strpos($saveBlock, '$record->status=$status') === false,
    'status form controls are POST forms with CSRF and all four actions' => strpos($template, "Text::url('reseller/status')") !== false && strpos($template, 'name="csrf_token"') !== false && strpos($template, 'value="activate"') !== false && strpos($template, 'value="deactivate"') !== false && strpos($template, 'value="suspend"') !== false && strpos($template, 'value="unsuspend"') !== false,
    'mobile Agent authentication also requires active reseller profile' => strpos($mobileAuth, '$reseller[\'status\'] === \'active\'') !== false,
    'status endpoint does not touch financial history tables' => !preg_match('/(?:UPDATE|DELETE\s+FROM)\s+tbl_reseller_(?:wallet|.*ledger|earnings|settlements|customer_payments|topup_requests)/i', $statusBlock),
];
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
