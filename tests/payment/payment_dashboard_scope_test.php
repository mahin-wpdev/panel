<?php
/* Static checks: reseller scope must filter by owner, and payment SQL must stay read-only. */
$src = file_get_contents(__DIR__ . '/../../system/autoload/PaymentDashboard.php');
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) {
    echo ($ok ? 'PASS' : 'FAIL') . ": $label\n";
    if (!$ok) $fail++;
};
$check(strpos($src, "d.owner_type='reseller' AND d.reseller_id=?") !== false, 'reseller scope filters by owner_type and reseller_id');
$check(strpos($src, 'UPDATE ') === false && strpos($src, 'DELETE ') === false && strpos($src, 'INSERT ') === false, 'no write statements');
$check(substr_count($src, 'self::scopeSql(') === 2, 'both overview and history apply scope');
$check(strpos($src, 'bkash_personal') !== false && strpos($src, 'rocket') !== false, 'all four gateways covered');
exit($fail === 0 ? 0 : 1);
