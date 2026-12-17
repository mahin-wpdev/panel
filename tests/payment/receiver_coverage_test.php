<?php
/* Static check: email and inbox writes must resolve receiver placeholders before sending or storing. */
$root = __DIR__ . '/../..';
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) {
    echo ($ok ? 'PASS' : 'FAIL') . ": $label\n";
    if (!$ok) $fail++;
};
$msg = file_get_contents("$root/system/autoload/Message.php");
$pkg = file_get_contents("$root/system/autoload/Package.php");
$ctl = file_get_contents("$root/system/controllers/message.php");
$all = $msg . $pkg . $ctl;
$check(strpos($msg, 'public static function resolveReceivers(') !== false, 'resolveReceivers helper exists');
$check(strpos($msg, 'replaceReceiverPlaceholders') !== false, 'helper uses owner-scoped resolver');
$bareEmail = preg_match_all('/sendEmail\([^;]*,\s*\$(msg|textInvoice|currentMessage)\)\s*;/', $all);
$check($bareEmail === 0, 'no email send uses an unresolved body variable');
$bareInbox = preg_match_all('/addToInbox\([^;]*,\s*\$(msg|currentMessage)(,[^;]*)?\)\s*;/', $all);
$check($bareInbox === 0, 'no inbox write uses an unresolved body variable');
$res = file_get_contents("$root/system/autoload/ResellerNotificationTemplates.php");
$check(strpos($res, "if (\$receiver === '')") !== false, 'missing receiver keeps placeholder (never another owner number)');
exit($fail === 0 ? 0 : 1);
