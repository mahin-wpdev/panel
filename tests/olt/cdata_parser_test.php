<?php
require_once __DIR__ . '/../../system/autoload/OltManager.php';
$sample = "onuId           mac            type         CTC-Ver    distance\n"
    . "onu-03    e0:67:b3:00:00:06    FD104HC      30         6m\n"
    . "onu-10    00:a1:02:01:30:d8    FD111H       20         12m\n";
$rows=OltManager::parseCdataOnlineOnus($sample,1);
$checks=[
    'two documented ONU rows parsed'=>count($rows)===2,
    'ONU id and PON preserved'=>$rows[0]['onu_id']==='03'&&$rows[0]['pon_port']==='1',
    'MAC normalized'=> $rows[0]['mac_address']==='E0:67:B3:00:00:06',
    'distance parsed'=>$rows[1]['distance']===12.0,
    'valid empty inventory accepted'=>OltManager::parseCdataOnlineOnus("onuId mac type CTC-Ver distance\n",4)===[]
];
foreach($checks as $name=>$ok){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
try{OltManager::parseCdataOnlineOnus("Invalid command\n",1);fwrite(STDERR,"FAIL: invalid CLI response accepted\n");exit(1);}
catch(Throwable $e){echo "PASS: invalid CLI response rejected\n";}
