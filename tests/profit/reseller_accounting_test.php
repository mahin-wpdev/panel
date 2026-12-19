<?php
declare(strict_types=1);
require __DIR__.'/../../system/autoload/ResellerAccounting.php';
require __DIR__.'/../../system/autoload/ResellerDebt.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "SKIP: PDO SQLite unavailable\n");
    exit(0);
}
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE tbl_transactions(id INTEGER PRIMARY KEY,user_id INTEGER,owner_reseller_id INTEGER,owner_snapshot_saved INTEGER,price NUMERIC,method TEXT,recharged_on TEXT,type TEXT,admin_id INTEGER DEFAULT 0);
CREATE TABLE tbl_users(id INTEGER PRIMARY KEY,user_type TEXT);
CREATE TABLE tbl_customers(id INTEGER PRIMARY KEY,reseller_id INTEGER);
CREATE TABLE tbl_reseller_earnings(recharge_id INTEGER,reseller_id INTEGER,status TEXT,created_at TEXT,profit_amount NUMERIC);
CREATE TABLE tbl_profit_events(recharge_id INTEGER,owner_reseller_id INTEGER,reseller_income NUMERIC,recharge_amount NUMERIC,event_type TEXT,status TEXT,effective_on TEXT,source_type TEXT);
CREATE TABLE tbl_reseller_wallet_transactions(id INTEGER PRIMARY KEY,reseller_id INTEGER,type TEXT,direction TEXT,amount NUMERIC,created_at TEXT);
CREATE TABLE tbl_reseller_settlements(id INTEGER PRIMARY KEY,reseller_id INTEGER,amount NUMERIC,entry_type TEXT);
CREATE TABLE tbl_reseller_debts(id INTEGER PRIMARY KEY,reseller_id INTEGER,amount NUMERIC,entry_type TEXT,recharge_id INTEGER);
INSERT INTO tbl_users VALUES (1,'Admin'),(2,'Agent');
INSERT INTO tbl_customers VALUES (1,10);
INSERT INTO tbl_transactions VALUES
 (101,1,9,1,500,'Recharge - Cash','2026-10-13','PPPOE',1),
 (102,1,9,1,500,'Recharge - Cash','2026-10-13','PPPOE',2),
 (103,1,9,1,100,'Admin Manual - admin','2026-10-13','Hotspot',1),
 (104,1,9,1,200,'Admin Manual - admin','2026-10-13','PPPOE',1),
 (105,1,9,1,900,'Balance - Customer','2026-10-13','Balance',0);
INSERT INTO tbl_reseller_earnings VALUES
 (101,9,'earned','2026-10-13 10:00:00',400),
 (102,9,'earned','2026-10-13 10:00:00',100),
 (103,9,'earned','2026-10-13 10:00:00',50);
INSERT INTO tbl_profit_events VALUES
 (102,9,50,500,'package_recharge','earned','2026-10-13',NULL),
 (104,9,0,200,'package_recharge','earned','2026-10-13',NULL),
 (NULL,9,-25,0,'admin_commission_adjustment','earned','2026-10-13','payment_reversal'),
 (NULL,9,10,0,'admin_commission_adjustment','earned','2026-10-13','admin_adjustment');
INSERT INTO tbl_reseller_wallet_transactions VALUES
 (1,9,'topup_bonus','credit',150,'2026-10-13 10:00:00'),
 (2,9,'customer_wallet_credit','debit',50,'2026-10-13 10:01:00'),
 (3,8,'topup_bonus','credit',999,'2026-10-13 10:02:00');
INSERT INTO tbl_reseller_settlements VALUES (1,9,20,'debt_repayment');
INSERT INTO tbl_reseller_debts VALUES (1,9,200,'debt',NULL),(2,9,-20,'recovery',103);");

$earned = ResellerAccounting::earned($db, 9);
$sales = ResellerAccounting::sales($db, 9, '2026-10-01', '2026-10-31');
if ($earned !== 135.0) {
    throw new RuntimeException('Only wallet top-up bonuses and explicit Admin adjustments count; top-up reversals subtract and package recharge/legacy profit rows are excluded.');
}
if ($sales !== 1300.0) {
    throw new RuntimeException('Sales must use the transaction-time reseller snapshot, exclude wallet loads and count each package recharge once.');
}
$allSales = ResellerAccounting::sales($db, null, '2026-10-01', '2026-10-31');
if ($allSales !== 1300.0) throw new RuntimeException('All-reseller sales summary must use the same transaction snapshots.');
$settled = ResellerAccounting::settled($db, 9);
$debt = ResellerDebt::summary($db, 9);
if ($settled !== 20.0 || $debt['recovered'] !== 20.0 || $debt['outstanding'] !== 180.0) {
    throw new RuntimeException('Debt recovery and settlement totals must remain independent of package-recharge commission.');
}
echo "PASS: wallet top-up-only commission, reversal handling, package sales attribution, and debt recovery\n";
