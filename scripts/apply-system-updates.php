<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/config.php';

$updatesFile = $root . '/system/updates.json';
$cacheDir = $root . '/system/cache';
$doneFile = $cacheDir . '/updates.done.json';
if (!is_file($updatesFile)) {
    fwrite(STDERR, "system/updates.json is missing.\n");
    exit(1);
}
if (!is_dir($cacheDir) && !mkdir($cacheDir, 0750, true) && !is_dir($cacheDir)) {
    fwrite(STDERR, "Could not create system/cache.\n");
    exit(1);
}

try {
    $db = new PDO(
        "mysql:host={$db_host};dbname={$db_name};charset=utf8mb4",
        $db_user,
        $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $updates = json_decode((string)file_get_contents($updatesFile), true, 512, JSON_THROW_ON_ERROR);
    $done = is_file($doneFile)
        ? json_decode((string)file_get_contents($doneFile), true, 512, JSON_THROW_ON_ERROR)
        : [];
    if (!is_array($done)) $done = [];

    foreach ($updates as $version => $queries) {
        if (in_array((string)$version, $done, true)) continue;
        foreach ((array)$queries as $query) {
            try {
                $db->exec((string)$query);
            } catch (PDOException $error) {
                // Match the upstream updater's idempotent behavior for already-applied SQL.
                error_log('[Arivo DB update ' . $version . '] ' . $error->getMessage());
            }
        }
        $done[] = (string)$version;
        if (file_put_contents($doneFile, json_encode($done, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Could not persist the applied-update journal.');
        }
    }
    echo 'System database updates applied: ' . count($done) . PHP_EOL;
} catch (Throwable $error) {
    error_log('[Arivo system updates] ' . $error->getMessage());
    fwrite(STDERR, "System database update failed. Check the PHP error log.\n");
    exit(1);
}
