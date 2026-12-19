<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$api = file_get_contents($root . '/mobile-api.php');
$dashboard = file_get_contents($root . '/system/controllers/dashboard.php');
$template = file_get_contents($root . '/ui/ui/admin/dashboard.tpl');

$checks = [
    'new mobile login initializes last_seen_at' =>
        str_contains($api, 'refresh_expires_at,last_seen_at)') &&
        str_contains($api, 'INTERVAL 30 DAY),NOW())'),
    'authenticated API requests refresh last_seen_at' =>
        str_contains($api, 'UPDATE tbl_mobile_auth_sessions SET last_seen_at=NOW()') &&
        str_contains($api, 'INTERVAL 30 SECOND'),
    'dashboard uses a five-minute online window' =>
        str_contains($dashboard, 'last_seen_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)'),
    'revoked and expired sessions are excluded' =>
        str_contains($dashboard, 's.revoked_at IS NULL') &&
        str_contains($dashboard, 's.refresh_expires_at>NOW()'),
    'only active admin and reseller staff are listed' =>
        str_contains($dashboard, "u.user_type IN ('Admin','SuperAdmin','Agent')") &&
        str_contains($dashboard, "u.status='Active'"),
    'dashboard renders online users and last-seen values' =>
        str_contains($template, 'Online Mobile App Users') &&
        str_contains($template, 'last_seen_at|escape'),
];

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: $name\n");
        exit(1);
    }
    echo "PASS: $name\n";
}
echo 'PASS: ' . count($checks) . " mobile presence integration checks\n";
