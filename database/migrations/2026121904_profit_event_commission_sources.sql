-- Extend the canonical append-only profit ledger for non-recharge income sources.
-- Existing package recharge rows remain unchanged and retain their unique recharge_id.
ALTER TABLE tbl_profit_events MODIFY recharge_id INT NULL;
ALTER TABLE tbl_profit_events
  ADD COLUMN IF NOT EXISTS event_type VARCHAR(32) NOT NULL DEFAULT 'package_recharge' AFTER id,
  ADD COLUMN IF NOT EXISTS source_type VARCHAR(32) NULL AFTER event_type,
  ADD COLUMN IF NOT EXISTS source_id BIGINT UNSIGNED NULL AFTER source_type,
  ADD COLUMN IF NOT EXISTS idempotency_key VARCHAR(128) NULL AFTER source_id,
  ADD COLUMN IF NOT EXISTS actor_id INT UNSIGNED NULL AFTER status,
  ADD COLUMN IF NOT EXISTS note VARCHAR(255) NOT NULL DEFAULT '' AFTER actor_id;
ALTER TABLE tbl_profit_events
  ADD UNIQUE KEY IF NOT EXISTS uq_profit_event_idempotency (idempotency_key),
  ADD KEY IF NOT EXISTS idx_profit_event_source (event_type,source_type,source_id);
INSERT IGNORE INTO tbl_appconfig (setting,value) VALUES ('reseller_wallet_topup_commission_enabled','1');
