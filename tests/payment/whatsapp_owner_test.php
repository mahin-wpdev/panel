<?php
/* Static checks: WhatsApp messages carry an owner, and reseller log access is scoped to that owner. */
$root = __DIR__ . '/../..';
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) {
    echo ($ok ? 'PASS' : 'FAIL') . ": $label\n";
    if (!$ok) $fail++;
};
$db   = file_get_contents("$root/services/whatsapp/src/db/database.js");
$route= file_get_contents("$root/services/whatsapp/src/routes/messaging.js");
$repo = file_get_contents("$root/services/whatsapp/src/services/message-repository.js");
$svc  = file_get_contents("$root/services/whatsapp/src/services/whatsapp-service.js");
$ctl  = file_get_contents("$root/system/controllers/reseller.php");
$check(strpos($db, "'owner_type'") !== false && strpos($db, "'owner_reseller_id'") !== false, 'messages table gains owner columns (migrated on existing DB)');
$check(strpos($route, 'source_type') !== false && strpos($route, "reseller_id is required") !== false, 'send-message accepts owner and requires reseller_id for reseller');
$check(strpos($repo, "ownerType === 'reseller' ? Number(owner.resellerId)") !== false, 'owner is stored on every new message');
$check(strpos($svc, 'owner = null') !== false, 'service passes owner to repository');
$check(strpos($repo, "WHERE owner_type = 'reseller' AND owner_reseller_id = ?") !== false, 'reseller-scoped listing query exists');
$check(preg_match("/where\('source_type','reseller'\)\s*->where\('reseller_id',\(int\)\\\$waProfile\['id'\]\)/", $ctl) === 1, 'reseller WhatsApp log filters by own reseller_id');
exit($fail === 0 ? 0 : 1);
