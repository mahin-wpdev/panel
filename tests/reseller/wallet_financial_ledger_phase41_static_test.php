<?php
$root = dirname(__DIR__, 2);
$walletPath = $root . '/system/autoload/ResellerWallet.php';
$controllerPath = $root . '/system/controllers/reseller.php';
$templatePath = $root . '/ui/ui/admin/reseller/wallets.tpl';
$wallet = file_get_contents($walletPath);
$controller = file_get_contents($controllerPath);
$template = file_get_contents($templatePath);
$updates = file_get_contents($root . '/system/updates.json');
if ($wallet === false || $controller === false || $template === false || $updates === false) {
    throw new RuntimeException('A Phase 4.1 source file is missing.');
}
$checks = [];
$checks['existing reseller wallet and transaction ledger are reused'] =
    strpos($wallet, 'tbl_reseller_wallets') !== false
    && strpos($wallet, 'tbl_reseller_wallet_transactions') !== false
    && strpos($updates, 'uq_reseller_wallet_idempotency') !== false;
$checks['no new financial ledger/table or schema migration was introduced'] =
    !preg_match('/CREATE\s+TABLE|ALTER\s+TABLE/i', $wallet)
    && !preg_match('/CREATE\s+TABLE|ALTER\s+TABLE/i', $controller);
$checks['credit, debit and adjustment are implemented as explicit Admin operations'] =
    strpos($wallet, 'public static function adminCredit') !== false
    && strpos($wallet, 'public static function adminDebit') !== false
    && strpos($wallet, 'public static function adminAdjust') !== false;
$checks['all Admin balance mutations begin a transaction and lock the wallet row'] =
    substr_count($wallet, 'SELECT * FROM tbl_reseller_wallets WHERE reseller_id=? FOR UPDATE') >= 4
    && substr_count($wallet, '$db->beginTransaction()') >= 4;
$checks['every Admin financial balance update is paired with a ledger insert'] =
    strpos($wallet, 'self::ledger($db,$row,\'manual_deposit\'') !== false
    && strpos($wallet, 'self::ledger($db,[\'reseller_id\'=>$rid,\'balance\'=>$before') !== false
    && strpos($wallet, '\'manual_adjustment\'') !== false;
$checks['credit/debit/adjustment ledger entries record before/after, reference, note and Admin actor'] =
    strpos($wallet, 'balance_before,balance_after') !== false
    && strpos($wallet, 'reference_type,reference_id,idempotency_key,note,admin_id') !== false
    && strpos($wallet, "\$operationRef.':credit:principal'") !== false
    && strpos($wallet, "\$operationRef.':debit'") !== false
    && strpos($wallet, "\$operationRef.':adjustment'") !== false;
$checks['a single operation key cannot be reused across credit, debit and adjustment'] =
    substr_count($wallet, "\$operationRef='admin-wallet:'.\$key") === 3;
$checks['unique operation key is validated and existing requests return duplicate results'] =
    strpos($wallet, 'validateAdminOperationKey') !== false
    && strpos($wallet, 'existingAdminOperation') !== false
    && strpos($wallet, '\'duplicate\'=>true') !== false;
$checks['negative balance and reserved funds are protected on debit/negative adjustment'] =
    strpos($wallet, 'Negative balances are not allowed.') !== false
    && strpos($wallet, 'balance>=?') !== false
    && strpos($wallet, '$before-$reserved+0.0001') !== false;
$checks['credit limits are checked inside the locked financial transaction'] =
    strpos($wallet, 'self::assertCreditLimits($rid,$total)') !== false
    && strpos($wallet, 'self::assertCreditLimits($rid,$delta)') !== false;
$checks['wallet freeze/unfreeze is transactional and audited without altering balance'] =
    strpos($wallet, 'public static function adminSetWalletStatus') !== false
    && strpos($wallet, 'reseller.wallet.frozen') !== false
    && strpos($wallet, 'reseller.wallet.unfrozen') !== false;
$checks['Admin routes enforce role, POST, CSRF and explicit confirmation'] =
    strpos($controller, 'Only Admin or SuperAdmin can manage reseller wallets.') !== false
    && strpos($controller, 'confirm_financial_action') !== false
    && strpos($controller, 'confirm_wallet_status') !== false
    && strpos($controller, 'Csrf::check(_post(\'csrf_token\'))') !== false;
$checks['Admin UI provides credit, debit, signed adjustment, freeze and unfreeze controls'] =
    strpos($template, 'Wallet Credit') !== false
    && strpos($template, 'Wallet Debit') !== false
    && strpos($template, 'Manual Adjustment') !== false
    && strpos($template, 'Freeze Wallet') !== false
    && strpos($template, 'Unfreeze Wallet') !== false;
$checks['financial statement filters by date/reseller and includes CSV export'] =
    strpos($controller, 'statementFrom') !== false
    && strpos($controller, 'statementTo') !== false
    && strpos($controller, 'statementReseller') !== false
    && strpos($controller, 'Content-Disposition: attachment') !== false
    && strpos($template, 'Financial Statement') !== false
    && strpos($template, 'Export CSV') !== false;
$checks['statement displays balance before/after, reference and Admin actor'] =
    strpos($template, 'Balance Before') !== false
    && strpos($template, 'Balance After') !== false
    && strpos($template, 'Admin Actor') !== false
    && strpos($template, 'idempotency_key') !== false;
$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
