<?php
if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/init.php';
require __DIR__ . '/autoload/ManagedVpnNetwork.php';
require __DIR__ . '/autoload/ManagedVpnCrypto.php';
require __DIR__ . '/autoload/ManagedVpnProvisioner.php';
require __DIR__ . '/autoload/ManagedVpnPublicAccess.php';

$db = ORM::get_db();
$lock = fopen('/run/lock/jm-managed-vpn-queue-worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    if (is_resource($lock)) fclose($lock);
    echo "Provision queue already running.\n";
    exit(0);
}
$stats = ['checked'=>0,'completed'=>0,'failed'=>0];
try {
    $db->exec("UPDATE tbl_managed_vpn_provision_jobs SET status='pending',last_error='Recovered stale worker lease',updated_at=NOW() WHERE status='running' AND started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
    for ($n=0; $n<5; $n++) {
        $db->beginTransaction();
        $q=$db->query("SELECT * FROM tbl_managed_vpn_provision_jobs WHERE status='pending' ORDER BY id ASC LIMIT 1 FOR UPDATE");
        $job=$q->fetch(PDO::FETCH_ASSOC);
        if (!$job) { $db->commit(); break; }
        $db->prepare("UPDATE tbl_managed_vpn_provision_jobs SET status='running',attempts=attempts+1,started_at=NOW(),updated_at=NOW() WHERE id=?")->execute([(int)$job['id']]);
        $db->commit();
        $stats['checked']++;
        try {
            $result=ManagedVpnProvisioner::provisionApprovedSite((int)$job['request_id']);
            $db->prepare("UPDATE tbl_managed_vpn_provision_jobs SET status='completed',last_error=NULL,finished_at=NOW(),updated_at=NOW() WHERE id=?")->execute([(int)$job['id']]);
            echo 'Provision job '.$job['id'].' completed: '.json_encode($result,JSON_UNESCAPED_SLASHES).PHP_EOL;
            $stats['completed']++;
        } catch (Throwable $e) {
            $safe=substr(preg_replace('/[^A-Za-z0-9 ._:\\/-]/','',$e->getMessage())??'provision failed',0,255);
            $db->prepare("UPDATE tbl_managed_vpn_provision_jobs SET status='failed',last_error=?,finished_at=NOW(),updated_at=NOW() WHERE id=?")->execute([$safe,(int)$job['id']]);
            error_log('Managed VPN provision job '.$job['id'].' failed: '.$safe);
            $stats['failed']++;
        }
    }
    try {
        $routerKeys = ManagedVpnProvisioner::activatePendingRouterKeys($db);
        echo 'Router key activation: '.json_encode($routerKeys,JSON_UNESCAPED_SLASHES).PHP_EOL;
        if (!empty($routerKeys['failed'])) $stats['failed'] += (int)$routerKeys['failed'];
    } catch (Throwable $activationError) {
        $safe = substr(preg_replace('/[^A-Za-z0-9 ._:\\/-]/','',$activationError->getMessage()) ?? 'router key activation failed',0,255);
        error_log('Managed VPN router key activation failed: '.$safe);
        echo 'Router key activation error: '.$safe.PHP_EOL;
        $stats['failed']++;
    }
    $access = ManagedVpnPublicAccess::reconcileAll($db, 500);
    echo 'Public access reconciliation: '.json_encode($access,JSON_UNESCAPED_SLASHES).PHP_EOL;
    if (!empty($access['errors'])) $stats['failed'] += (int)$access['errors'];
} finally {
    flock($lock,LOCK_UN);
    fclose($lock);
}
echo 'Provision queue: '.json_encode($stats,JSON_UNESCAPED_SLASHES).PHP_EOL;
if ($stats['failed']) exit(1);
