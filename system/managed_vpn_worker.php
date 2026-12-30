<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/init.php';
require_once __DIR__ . '/autoload/ManagedVpnLifecycle.php';
require_once __DIR__ . '/autoload/CustomerAutoRenewal.php';
require_once __DIR__ . '/autoload/ManagedVpnStatus.php';
$dryRun = in_array('--dry-run', $argv ?? [], true);
try {
    if (!$dryRun) {
        $renewals = CustomerAutoRenewal::processCronRenewals(500);
        echo 'Shared service auto-renewal: ' . json_encode($renewals, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        if (!empty($renewals['vpn_errors'])) throw new RuntimeException('Managed VPN auto-renewal reported errors.');
    }
    if (!$dryRun) {
        require_once __DIR__ . '/autoload/ManagedVpnProvisioner.php';
        $restored = ManagedVpnProvisioner::restoreRenewedSites(ORM::get_db(), 100);
        echo 'Managed VPN restored peers: ' . json_encode($restored, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        if (!empty($restored['errors'])) throw new RuntimeException('Managed VPN peer restoration reported errors.');
    }
    $stats = ManagedVpnLifecycle::processExpired(100, $dryRun);
    echo 'Managed VPN expiry worker: ' . json_encode($stats, JSON_UNESCAPED_SLASHES) . PHP_EOL;
    if (!empty($stats['errors'])) exit(1);
    if (!$dryRun) {
        $status = ManagedVpnStatus::sync(ORM::get_db());
        echo 'Managed VPN tunnel status: ' . json_encode($status, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        $queueOutput=[]; $queueCode=0;
        exec('/usr/bin/php ' . escapeshellarg(__DIR__ . '/managed_vpn_provision_queue_worker.php') . ' 2>&1', $queueOutput, $queueCode);
        foreach ($queueOutput as $line) echo $line . PHP_EOL;
        if ($queueCode !== 0) exit(1);
    }
} catch (Throwable $error) {
    error_log('Managed VPN worker fatal: ' . $error->getMessage());
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
