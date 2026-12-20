<?php
require '/var/www/phpnuxbill/system/autoload/ResellerTwoFactor.php';
$expected='287082';
$actual=ResellerTwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',59);
if($actual!==$expected){fwrite(STDERR,"TOTP RFC vector failed: $actual\n");exit(1);}
echo "TOTP RFC vector PASS\n";
