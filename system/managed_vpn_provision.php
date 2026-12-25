<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/init.php';
require __DIR__ . '/autoload/ManagedVpnNetwork.php';
require __DIR__ . '/autoload/ManagedVpnCrypto.php';
require __DIR__ . '/autoload/ManagedVpnProvisioner.php';
try {
    $requestId = isset($argv[1]) ? (int)$argv[1] : 0;
    if ($requestId < 1) throw new InvalidArgumentException('Usage: php managed_vpn_provision.php REQUEST_ID');
    $result = ManagedVpnProvisioner::provisionApprovedSite($requestId);
    echo json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Provisioning failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
