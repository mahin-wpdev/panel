<?php
declare(strict_types=1);
$source = file_get_contents(__DIR__ . '/../../system/olt_sync_cron.php');
$checks = [
    'OLT sync lock is stored under the writable runtime cache directory' => strpos($source, "\$rootPath . 'system/cache'") !== false,
    'OLT sync lock does not share the secret credential directory' => strpos($source, "rtrim(\$secureDir, '/') . '/olt-sync.lock'") === false,
    'Lock acquisition remains non-blocking to prevent overlapping sync jobs' => strpos($source, 'LOCK_EX | LOCK_NB') !== false,
    'OLT sync lock storage failure is reported and exits safely' => strpos($source, 'OLT sync lock storage is unavailable') !== false,
];
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
