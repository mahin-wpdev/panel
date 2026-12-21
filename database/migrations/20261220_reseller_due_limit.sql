ALTER TABLE tbl_resellers ADD COLUMN due_limit DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER max_wallet_balance;
