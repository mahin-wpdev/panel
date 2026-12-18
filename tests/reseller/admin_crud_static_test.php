<?php
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$template = file_get_contents(__DIR__ . '/../../ui/ui/admin/reseller/users.tpl');
$checks = [
    'POST handler has CSRF validation' => strpos($controller, "if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller')") !== false,
    'new reseller creates native Agent only' => strpos($controller, '$user->user_type=\'Agent\'') !== false,
    'username uniqueness checked for create and edit' => strpos($controller, 'where(\'username\',$username)') !== false && strpos($controller, 'where(\'username\',$accountUsername)') !== false,
    'email and phone uniqueness checked' => strpos($controller, 'where(\'email\',$accountEmail)') !== false && strpos($controller, 'where(\'phone\',$accountPhone)') !== false,
    'reseller code uniqueness checked' => strpos($controller, 'where(\'reseller_code\',$resellerCode)') !== false,
    'self assignment and inactive Agent are rejected' => strpos($controller, 'You cannot assign your own administrator account') !== false && strpos($controller, 'selected Agent account is inactive') !== false && strpos($controller, '$user[\'status\']!==\'Active\'&&$editProfileId===0') !== false,
    'Agent role/root/status are not editable on update' => strpos($controller, 'role, root ownership and status are immutable') !== false,
    'create/update uses a transaction and rollback' => strpos($controller, '$db->beginTransaction()') !== false && strpos($controller, '$db->rollBack()') !== false,
    'create and update write activity audit records' => strpos($controller, "'reseller.created':'reseller.updated'") !== false && strpos($controller, 'INSERT INTO tbl_reseller_activity_logs') !== false,
    'existing package pricing is preserved on profile edit' => strpos($controller, 'if($isNewProfile){') !== false,
    'form protects reseller-to-Agent association' => strpos($template, 'name="reseller_id"') !== false && strpos($template, 'name="user_id" value="{$selected_agent[\'id\']}"') !== false,
    'form separates account email from profile email' => strpos($template, 'name="account_email"') !== false && strpos($template, 'name="email"') !== false,
];
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
