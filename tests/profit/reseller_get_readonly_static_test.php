<?php
declare(strict_types=1);

$file = __DIR__.'/../../system/controllers/reseller.php';
$lines = file($file, FILE_IGNORE_NEW_LINES);
if ($lines === false) throw new RuntimeException('Cannot read reseller controller.');

// Explicit GET-only rendering/dispatch ranges. POST handlers are intentionally excluded.
$getOnlyRanges = [
    'GET-reachable live-status helpers' => [10, 145],
    'payment-overview/payment-all' => [149, 167],
    'whatsapp-log' => [170, 183],
    'reseller live-status/traffic/SMS queue view' => [186, 218],
    'reseller templates GET rendering' => [418, 420],
    'reseller settings GET rendering' => [443, 455],
    'reseller wallet GET rendering' => [485, 503],
    'customer-add form' => [507, 510],
    'customer list GET rendering' => [668, 675],
    'admin templates GET rendering' => [812, 814],
];

$writePatterns = [
    '/->\s*save\s*\(/i',
    '/->\s*delete(?:_many)?\s*\(/i',
    '/->\s*create\s*\(/i',
    '/->\s*update\s*\(/i',
    '/\b(?:INSERT\s+INTO|UPDATE\s+[A-Za-z_`]+\s+SET|DELETE\s+FROM)\b/i',
    '/\b(?:ResellerWallet::ensureWallet|ResellerWallet::saveGateway|ResellerWallet::createTopup|ResellerWallet::createCustomerIntent|ResellerNotificationTemplates::save|ResellerExpiryExtension::extend|ResellerCustomerWallet::adjust|Package::rechargeUser)\s*\(/i',
];
$violations = [];
foreach ($getOnlyRanges as $action => [$start, $end]) {
    for ($lineNo = $start; $lineNo <= $end; $lineNo++) {
        $line = $lines[$lineNo - 1] ?? '';
        foreach ($writePatterns as $pattern) {
            if (preg_match($pattern, $line)) $violations[] = $action.' at '.$lineNo.': '.$line;
        }
    }
}
if ($violations) throw new RuntimeException("GET-only write detected:\n".implode("\n", $violations));

// Prefix fallback is an in-memory value only; it must not persist during GET.
$prefixLine = null;
foreach ($lines as $index => $line) {
    if (strpos($line, '$profile->customer_prefix=') !== false) { $prefixLine = $index; break; }
}
$prefixBlock = $prefixLine === null ? '' : implode("\n", array_slice($lines, $prefixLine - 1, 4));
if ($prefixLine === null || preg_match('/->\s*save\s*\(/i', $prefixBlock)) {
    throw new RuntimeException('Customer-prefix fallback must remain in-memory only on GET.');
}

// GET-reachable live-status helpers must not call Package::getDevice(), which can save inferred device values.
$controller = implode("\n", $lines);
if (strpos($controller, 'ResellerWallet::ensureWallet(') !== false) {
    throw new RuntimeException('ResellerWallet::ensureWallet() must not be called from the controller GET path.');
}
$liveHelperEnd = strpos($controller, '$isAdmin=in_array');
$liveHelpers = $liveHelperEnd === false ? $controller : substr($controller, 0, $liveHelperEnd);
if (strpos($liveHelpers, 'Package::getDevice(') !== false) {
    throw new RuntimeException('GET-reachable live-status helper must not call the mutating Package::getDevice().');
}

// Session-only writes are explicitly enumerated: CSRF tokens, cache, flash/session scope.
if (strpos($controller, 'Csrf::generateAndStoreToken()') === false) throw new RuntimeException('Expected CSRF token generation was not found.');
echo 'PASS: '.count($getOnlyRanges).' GET-only ranges contain no ORM/raw-SQL writes or known mutating helpers.' . "\n";
echo "INFO: CSRF token generation and request/session cache/flash state are session-only writes, not database writes.\n";
