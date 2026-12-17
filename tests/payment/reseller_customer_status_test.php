<?php
/* Static checks for reseller customer suspend / activate / archive. */
$root = __DIR__ . '/../..';
$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) {
    echo ($ok ? 'PASS' : 'FAIL') . ": $label\n";
    if (!$ok) $fail++;
};
$c = file_get_contents("$root/system/controllers/reseller.php");
$t = file_get_contents("$root/ui/ui/admin/reseller/dashboard.tpl");
$block = substr($c, strpos($c, "in_array(\$action,['customer-suspend'"), 4000);
$check(strpos($block, "Csrf::check(_post('csrf_token'))") !== false, 'status actions require POST and CSRF');
$check(strpos($block, "->where('reseller_id',\$profile['id'])->find_one()") !== false, 'status actions enforce reseller ownership');
$check(strpos($block, "remove_customer(") !== false && strpos($block, 'Suspend aborted') !== false, 'suspend disconnects first and aborts (no DB change) if router fails');
$check(strpos($block, "round((float)\$statusCustomer['balance'],2)!==0.0") !== false, 'archive requires zero wallet balance');
$check(strpos($block, "where_in('status',['Unpaid','Pending'") !== false, 'archive blocks on open invoices');
$check(substr_count($c, "where_null('archived_at')") >= 3 && strpos(file_get_contents("$root/system/autoload/ResellerCustomerWallet.php"),"archived_at IS NULL")!==false && strpos(file_get_contents("$root/system/autoload/ResellerExpiryExtension.php"),"archived_at IS NULL")!==false, 'archived customers hidden from list, dashboard and recharge');
$check(strpos($t, 'reseller/customer-archive') !== false && strpos($t, 'reseller/customer-suspend') !== false, 'customer view exposes suspend and archive forms');
exit($fail === 0 ? 0 : 1);
