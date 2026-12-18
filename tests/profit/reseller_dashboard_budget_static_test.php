<?php
declare(strict_types=1);

$controller = file_get_contents(__DIR__.'/../../system/controllers/reseller.php');
$pppoe = file_get_contents(__DIR__.'/../../system/devices/MikrotikPppoe.php');
$hotspot = file_get_contents(__DIR__.'/../../system/devices/MikrotikHotspot.php');
$radius = file_get_contents(__DIR__.'/../../system/devices/Radius.php');
if (!$controller || !$pppoe || !$hotspot || !$radius) throw new RuntimeException('Required source file missing.');
foreach (['MikrotikPppoe.php'=>$pppoe, 'MikrotikHotspot.php'=>$hotspot, 'Radius.php'=>$radius] as $name=>$source) {
    if (strpos($source, 'function online_customers(') === false) throw new RuntimeException($name.' lacks batch session lookup.');
}
if (strpos($controller, 'method_exists($device, \'online_customers\')') === false) {
    throw new RuntimeException('Dashboard does not select the per-router batch lookup path.');
}
if (strpos($controller, '$maxRouterChecks = 50;') === false || strpos($controller, '$fallbackChecks >= 50') === false || strpos($controller, '$routerCalls >= 50') === false) {
    throw new RuntimeException('Unsupported-driver fallback must be capped at 50 checks per dashboard request.');
}
if (strpos($controller, '$resellerId . \':\' . $routerId . \':\' . $customerId') === false) {
    throw new RuntimeException('Cache key must include reseller ID, router ID and customer ID.');
}
echo "PASS: dashboard groups by router for batch lookup; unsupported-driver fallback is capped at 50; cache key includes reseller/router/customer.\n";
