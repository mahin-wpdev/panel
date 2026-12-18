<?php
declare(strict_types=1);
require_once __DIR__.'/../../system/autoload/ResellerCommission.php';
$cases=[
    ['normal percentage',1000.00,10.00,true,10.00,100.00],
    ['zero rate',1000.00,0.00,true,0.00,0.00],
    ['disabled commission',1000.00,25.00,false,0.00,0.00],
    ['rate capped at 100 percent',100.00,150.00,true,100.00,100.00],
    ['negative configured rate floored',100.00,-5.00,true,0.00,0.00],
    ['round half up to cents',10.01,12.50,true,12.50,1.25],
    ['large top-up',1000000.00,2.50,true,2.50,25000.00],
];
foreach($cases as [$label,$amount,$rate,$enabled,$expectedRate,$expectedCommission]){
    $actual=ResellerCommission::quote($amount,$rate,$enabled);
    if($actual['rate']!==$expectedRate||$actual['commission']!==$expectedCommission)throw new RuntimeException('Failed: '.$label.'; got '.json_encode($actual));
    echo 'PASS: '.$label."\n";
}
try{ResellerCommission::quote(0,10,true);throw new RuntimeException('Zero amount was accepted.');}
catch(InvalidArgumentException $expected){echo "PASS: zero amount rejected\n";}
try{ResellerCommission::quote(-1,10,true);throw new RuntimeException('Negative amount was accepted.');}
catch(InvalidArgumentException $expected){echo "PASS: negative amount rejected\n";}
echo "PASS: all commission calculation edge cases\n";
