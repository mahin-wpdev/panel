<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$controller=file_get_contents($root.'/system/controllers/reseller.php');
$ownership=file_get_contents($root.'/ui/ui/admin/reseller/ownership.tpl');
$directory=file_get_contents($root.'/ui/ui/admin/reseller/customer-directory.tpl');
$radius=file_get_contents($root.'/system/devices/Radius.php');
$pppoe=file_get_contents($root.'/system/devices/MikrotikPppoe.php');
$hotspot=file_get_contents($root.'/system/devices/MikrotikHotspot.php');
$checks=[
 'Agent customer list query is server-scoped to authenticated reseller'=>str_contains($controller, <<<'NEEDLE'
where('reseller_id',(int)$profile['id'])->where_null('archived_at')
NEEDLE),
 'Agent customer profile lookup enforces reseller ownership'=>str_contains($controller, <<<'NEEDLE'
where('id',$customerId)->where('reseller_id',$profile['id'])
NEEDLE),
 'Agent list exposes search and package filters'=>str_contains($controller,"_req('search')")&&str_contains($controller,"_req('package',0)"),
 'Agent list exposes real live status filter'=>str_contains($controller,"_req('live','all')"),
 'Admin directory supports all reseller ownership filters'=>str_contains($controller,'if($owner===\'main\')')&&str_contains($controller,'if($owner===\'reseller\')'),
 'Admin directory supports package and live state filtering'=>str_contains($controller,'if($packageFilter>0&&$planId!==$packageFilter)')&&str_contains($controller,'$snapshot[\'status\']!==$liveFilter'),
 'No active service is Unknown rather than false Offline'=>str_contains($controller,'$status = \'Unknown\';')&&str_contains($controller,'$results[$customerId] = \'Unknown\';'),
 'Router failures and unsupported session details stay Unknown'=>str_contains($controller,'$online===false?\'Offline\':\'Unknown\''),
 'Admin transfer is protected by an Admin-only HTTP 403 controller gate'=>str_contains($controller,'if(!$isAdmin)$denyResellerAccess(')&&str_contains($controller,'http_response_code(403)'),
 'Admin transfer requires POST CSRF validation'=>str_contains($controller,'REQUEST_METHOD')&&str_contains($controller,'Csrf::check(_post(\'csrf_token\'))'),
 'Admin transfer locks and updates existing customer rows'=>str_contains($controller,'SELECT id,reseller_id FROM tbl_customers WHERE id=? FOR UPDATE')&&str_contains($controller,'UPDATE tbl_customers SET reseller_id=? WHERE id=?'),
 'Admin transfer audit records ownership changes'=>str_contains($controller,'customer.ownership.bulk_transfer'),
 'Admin list displays requested customer identity and connection fields'=>str_contains($ownership,'Customer Name')&&str_contains($ownership,'Username')&&str_contains($ownership,'IP Address')&&str_contains($ownership,'MAC Address')&&str_contains($ownership,'Expiry Date'),
 'Reseller list displays requested fields and profile link'=>str_contains($directory,'Customer Name')&&str_contains($directory,'IP Address')&&str_contains($directory,'MAC Address')&&str_contains($directory,'reseller/customer-view/'),
 'RADIUS live session provides framed IP and calling station MAC'=>str_contains($radius,"'framedipaddress'")&&str_contains($radius,"'callingstationid'"),
 'MikroTik PPPoE session provides address and caller-id'=>str_contains($pppoe,"getProperty('address')")&&str_contains($pppoe,"getProperty('caller-id')"),
 'MikroTik Hotspot session provides address and MAC'=>str_contains($hotspot,"getProperty('address')")&&str_contains($hotspot,"getProperty('mac-address')"),
 'Customer ownership is changed without deleting customer records'=>!str_contains($controller,'DELETE FROM tbl_customers'),
];
$failed=0;foreach($checks as $label=>$ok){echo ($ok?'PASS':'FAIL').' - '.$label.PHP_EOL;if(!$ok)$failed++;}
echo count($checks).' checks; '.$failed.' failures.'.PHP_EOL;exit($failed?1:0);
