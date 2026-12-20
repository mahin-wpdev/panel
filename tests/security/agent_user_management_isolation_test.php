<?php
declare(strict_types=1);
$source = file_get_contents(__DIR__ . '/../../system/controllers/settings.php');
$roleAllowlist = <<<'CODE'
$allowedUserTypes = $admin['user_type'] === 'SuperAdmin'
            ? ['Report', 'Agent', 'Sales', 'Admin', 'SuperAdmin']
            : ($admin['user_type'] === 'Admin' ? ['Report', 'Agent', 'Sales'] : ['Sales']);
CODE;
$ownedSalesLookup = <<<'CODE'
where('root', $admin['id'])->where('user_type', 'Sales')->find_one($id)
CODE;
$checks = [
    'Agent and Admin role creation is restricted by server-side allowlists' => strpos($source, $roleAllowlist) !== false,
    'Agent-created accounts are bound to the current Agent root' => strpos($source, '$d->root = $admin[\'id\'];') !== false,
    'Agent user-view and edit lookups are scoped to owned Sales accounts' => substr_count($source, $ownedSalesLookup) >= 3,
    'Agent and Admin cannot promote managed accounts to privileged roles' => substr_count($source, "['Report', 'Agent', 'Sales'] : ['Sales']") >= 2,
    'Agent cannot view arbitrary user IDs through an OR condition' => strpos($source, "where_any_is([['root' => \$admin['id']], ['id' => \$id]])") === false,
];
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
