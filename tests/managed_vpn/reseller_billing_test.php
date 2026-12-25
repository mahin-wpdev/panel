<?php
$root = dirname(__DIR__, 2);
$billing = file_get_contents($root . '/system/autoload/ManagedVpnBilling.php');
$controller = file_get_contents($root . '/system/controllers/managed-vpn.php');
$template = file_get_contents($root . '/ui/ui/admin/vpn/managed.tpl');
$checks = [
    'reseller purchase uses its own wallet lock' => preg_match('/purchaseWithResellerWallet[\\s\\S]{0,1400}GET_LOCK\\(\\?, 5\\)/', $billing),
    'customer must belong to the purchasing reseller' => strpos($billing, "(int)\$customer['reseller_id'] !== \$resellerId") !== false,
    'reseller wallet must be active and have unreserved funds' => preg_match('/reserved_balance.{0,100}amount/', $billing),
    'wallet debit is atomic' => strpos($billing, 'UPDATE tbl_reseller_wallets SET balance=? WHERE id=? AND balance-reserved_balance>=?') !== false,
    'debit is written to the existing immutable wallet ledger' => strpos($billing, "managed_vpn_purchase','debit'") !== false && strpos($billing, 'INSERT INTO tbl_reseller_wallet_transactions') !== false,
    'payment is recorded as reseller_wallet' => strpos($billing, "'reseller_wallet','paid'") !== false,
    'payment idempotency binds customer, reseller, plan and method' => strpos($billing, "existing['payment_method'] !== 'reseller_wallet'") !== false,
    'controller exposes purchase only for authenticated reseller' => strpos($controller, "elseif(\$act==='purchase' && \$reseller)") !== false,
    'reseller dashboard shows available balance and purchase form' => strpos($template, 'Purchase Managed VPN from Reseller Wallet') !== false && strpos($template, 'managed-vpn/purchase') !== false,
];
$failed = false;
foreach ($checks as $name => $ok) {
    if (!$ok) $failed = true;
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . PHP_EOL;
}
exit($failed ? 1 : 0);
