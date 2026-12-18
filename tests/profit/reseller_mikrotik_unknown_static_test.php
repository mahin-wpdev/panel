<?php
declare(strict_types=1);

function methodSource(string $file, string $method): string
{
    $source = file_get_contents($file);
    if ($source === false) throw new RuntimeException('Cannot read '.$file);
    $start = strpos($source, 'function '.$method.'(');
    if ($start === false) throw new RuntimeException('Missing '.$method.' in '.$file);
    $next = strpos($source, '\n    function ', $start + 10);
    return substr($source, $start, $next === false ? null : $next - $start);
}

foreach (['MikrotikPppoe.php', 'MikrotikHotspot.php'] as $driver) {
    $body = methodSource(__DIR__.'/../../system/devices/'.$driver, 'online_customer');
    preg_match_all('/catch\s*\([^)]*\)\s*\{([^}]*)\}/s', $body, $catches);
    if (count($catches[0]) < 1) throw new RuntimeException($driver.': no exception handler in online_customer().');
    if (!preg_match('/catch\s*\([^)]*\)\s*\{[^}]*return\s+null\s*;/s', $body)
        || preg_match('/catch\s*\([^)]*\)\s*\{[^}]*return\s+false\s*;/s', $body)) {
        throw new RuntimeException($driver.': every catch path must return null, never false.');
    }
    if (!preg_match('/return\s+!empty\(\$id\)\s*;/', $body)) {
        throw new RuntimeException($driver.': router response must distinguish session found from no session.');
    }
}

$radius = file_get_contents(__DIR__.'/../../system/devices/Radius.php');
if ($radius === false || !preg_match('/catch\s*\(Throwable\s+\$e\)\s*\{[^}]*return\s+null\s*;/s', $radius)) {
    throw new RuntimeException('Radius.php must continue returning null on backend failure.');
}

$controller = file_get_contents(__DIR__.'/../../system/controllers/reseller.php');
if ($controller === false
    || strpos($controller, 'elseif ($online === false) $status = \'Offline\';') === false
    || strpos($controller, '$value === false') === false
    || strpos($controller, '$notChecked++') === false) {
    throw new RuntimeException('Reseller live-status must map null to Unknown and count Unknown separately from Offline.');
}
echo "PASS: MikroTik exception paths return null; explicit no-session returns false; RADIUS failure remains null.\n";
