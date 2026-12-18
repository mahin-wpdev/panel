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
$msgCtl = file_get_contents("$root/system/controllers/message.php");
$install = file_get_contents("$root/install/phpnuxbill.sql");
$updates = file_get_contents("$root/system/updates.json");
$check(strpos($db, "'source_type'") !== false && strpos($db, "'reseller_id'") !== false, 'messages table gains owner columns (migrated on existing DB)');
$check(strpos($install, '`source_type` ENUM(\'admin\',\'reseller\')') !== false && strpos($updates, '2026.12.19.3') !== false, 'panel message log ownership columns are installed and migrated');
$check(strpos($route, 'source_type') !== false && strpos($route, "req.apiKey.role === 'admin'") !== false && strpos($route, "reseller_id is required") !== false, 'send-message accepts owner and requires reseller_id for reseller');
$check(strpos($repo, "sourceType === 'reseller'") !== false && strpos($repo, 'resellerId') !== false, 'owner is stored on every new message');
$check(strpos($svc, "sourceType = 'admin', resellerId = null") !== false, 'service passes owner to repository');
$check(strpos($repo, "WHERE source_type = 'reseller' AND reseller_id = ?") !== false, 'reseller-scoped listing query exists');
$check(preg_match("/where\('source_type','reseller'\)\s*->where\('reseller_id',\(int\)\\\$waProfile\['id'\]\)/", $ctl) === 1, 'reseller WhatsApp log filters by own reseller_id');
$check(strpos($msgCtl, 'Message::sendWhatsapp($c[\'phonenumber\'], $message, Message::customerOwnershipContext($c))') !== false, 'single-customer WhatsApp sends preserve reseller ownership');
exit($fail === 0 ? 0 : 1);
