ALTER TABLE tbl_message_logs ADD COLUMN IF NOT EXISTS source_type ENUM('admin','reseller') NOT NULL DEFAULT 'admin' AFTER error_message;
ALTER TABLE tbl_message_logs ADD COLUMN IF NOT EXISTS reseller_id INT UNSIGNED NULL AFTER source_type;
CREATE INDEX idx_message_logs_owner ON tbl_message_logs (source_type, reseller_id, id);
