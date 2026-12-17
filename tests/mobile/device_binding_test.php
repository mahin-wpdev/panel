<?php
require_once __DIR__ . '/../../system/mobile/auth-core.php';
$legacy=['device_id'=>null];
$bound=['device_id'=>'install-12345678'];
$cases=[
    'legacy session remains compatible'=>jm_mobile_device_matches($legacy,''),
    'bound session accepts same installation'=>jm_mobile_device_matches($bound,'install-12345678'),
    'bound session rejects another installation'=>!jm_mobile_device_matches($bound,'install-87654321'),
    'bound session rejects missing installation'=>!jm_mobile_device_matches($bound,''),
    'valid installation id'=>jm_mobile_normalize_device_id('install-12345678')==='install-12345678',
];
foreach($cases as $name=>$ok){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
try{jm_mobile_normalize_device_id('bad id');fwrite(STDERR,"FAIL: invalid ID accepted\n");exit(1);}catch(InvalidArgumentException $e){echo "PASS: invalid installation ID rejected\n";}
