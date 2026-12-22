<?php
declare(strict_types=1);
require __DIR__.'/../../system/autoload/ResellerBalanceHistory.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "SKIP: PDO SQLite unavailable\n");
    exit(0);
}
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE tbl_reseller_settlements (
    id INTEGER PRIMARY KEY, reseller_id INTEGER, amount NUMERIC, entry_type TEXT,
    note TEXT, reference TEXT, processed_by INTEGER, created_at TEXT, reversal_of INTEGER
);
CREATE TABLE tbl_reseller_wallet_transactions (
    id INTEGER PRIMARY KEY, reseller_id INTEGER, type TEXT, direction TEXT, amount NUMERIC,
    created_at TEXT, note TEXT, reference_type TEXT, reference_id INTEGER, admin_id INTEGER
);
CREATE TABLE tbl_profit_events (
    id INTEGER PRIMARY KEY, owner_reseller_id INTEGER, reseller_income NUMERIC,
    event_type TEXT, status TEXT, source_type TEXT, created_at TEXT, effective_on TEXT,
    source_id INTEGER, actor_id INTEGER, note TEXT
);
INSERT INTO tbl_reseller_settlements VALUES
 (1,1,300,'payment','cash paid','cash',1,'2026-10-12 10:00:00',NULL),
 (2,1,-25,'add','manual correction','',1,'2026-10-12 09:00:00',NULL),
 (3,1,100,'debt_repayment','applied to debt','Recharge #104',NULL,'2026-10-13 11:00:00',NULL);
INSERT INTO tbl_profit_events VALUES
 (1,1,250,'package_recharge','earned',NULL,'2026-10-13 10:31:00','2026-10-13',NULL,NULL,'Legacy package commission'),
 (2,1,-50,'admin_commission_adjustment','earned','payment_reversal','2026-10-13 12:00:00','2026-10-13',7,2,'Reverse bonus for top-up #7'),
 (3,1,10,'admin_commission_adjustment','earned','admin_adjustment','2026-10-13 13:00:00','2026-10-13',NULL,2,'Admin manual commission adjustment');
INSERT INTO tbl_reseller_wallet_transactions VALUES
 (1,1,'topup_bonus','credit',50,'2026-10-12 12:00:00','Top-up bonus 50%','topup',7,2),
 (2,1,'customer_wallet_credit','debit',40,'2026-10-12 13:00:00','Customer wallet credit','customer',10,2),
 (3,2,'topup_bonus','credit',99,'2026-10-12 14:00:00','Other reseller bonus','topup',8,2);");

$history = ResellerBalanceHistory::recent($db, 100, 1);
if (count($history) !== 6) {
    throw new RuntimeException('History should include settlements, this reseller’s credited top-up bonus, its explicit reversal, and Admin adjustments.');
}
$bonus = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'topup_bonus'))[0];
if ($bonus['history_id'] !== 'Wallet Top-up Bonus #1'
    || $bonus['reseller_profit_change'] !== 50.0
    || $bonus['admin_profit_change'] !== null
    || $bonus['reference'] !== 'topup #7') {
    throw new RuntimeException('Wallet top-up bonus should be represented with its source reference and amount.');
}
$reversal = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'topup_bonus_reversal'))[0];
if ($reversal['reseller_profit_change'] !== -50.0 || $reversal['reference'] !== 'Top-up request #7') {
    throw new RuntimeException('A reversed top-up bonus must be shown as a negative immutable history event.');
}
$adjustment = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'commission_adjustment'))[0];
if ($adjustment['reseller_profit_change'] !== 10.0 || $adjustment['reference'] !== 'Admin adjustment') {
    throw new RuntimeException('Explicit Admin commission adjustments must remain visible in the accounting history.');
}
$ids = array_column($history, 'history_id');
if (in_array('Recharge #104', $ids, true) || in_array('Recharge #103', $ids, true)) {
    throw new RuntimeException('Package-recharge and legacy earning rows must never appear as commission history.');
}
$payment = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'payment'))[0];
$credit = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'add'))[0];
if ($payment['balance_change'] !== -300.0 || $credit['balance_change'] !== 25.0
    || $payment['admin_profit_change'] !== null || $payment['reseller_profit_change'] !== null) {
    throw new RuntimeException('Payouts and manual profit credits should display the correct wallet direction.');
}
$recovery = array_values(array_filter($history, static fn(array $entry): bool => $entry['entry_type'] === 'debt_repayment'))[0];
if ($recovery['balance_change'] !== -100.0) {
    throw new RuntimeException('Debt recovery should be represented as a negative balance change.');
}
if (count(ResellerBalanceHistory::recent($db, 2, 1)) !== 2) {
    throw new RuntimeException('History limit should cap the merged result after sorting.');
}
echo "PASS: commission history contains wallet top-up bonuses and reversals only; settlements remain correct\n";
