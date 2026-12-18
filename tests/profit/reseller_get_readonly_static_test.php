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
    'reseller templates view' => [235, 237],
    'reseller settings view' => [256, 260],
    'reseller gateway dashboards' => [262, 271],
    'reseller wallet view' => [292, 310],
    'customer-add form' => [314, 317],
    'customer list' => [360, 394],
    'customer-edit form' => [426, 432],
    'customer-view' => [490, 496],
    'invoice rendering' => [497, 502],
    'reseller report' => [503, 507],
    'reseller dashboard' => [508, 542],
    'admin queue monitor' => [545, 556],
    'admin templates view' => [563, 565],
    'admin gateway dashboards' => [611, 620],
    'admin wallets view' => [621, 630],
    'admin customer list' => [634, 672],
    'admin ownership view' => [777, 787],
    'admin reseller overview' => [788, 802],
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
$prefixBlock = implode("\n", array_slice($lines, 189, 4));
if (strpos($prefixBlock, '$profile->customer_prefix=') === false || preg_match('/->\s*save\s*\(/i', $prefixBlock)) {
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
