CREATE TABLE IF NOT EXISTS tbl_reseller_sms_permissions (
  reseller_id INT UNSIGNED NOT NULL,
  use_global_gateway TINYINT(1) NOT NULL DEFAULT 0,
  allow_own_gateway TINYINT(1) NOT NULL DEFAULT 1,
  allow_test_sms TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (reseller_id),
  KEY idx_reseller_sms_gateway_access (use_global_gateway,allow_own_gateway)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_sms_template_permissions (
  reseller_id INT UNSIGNED NOT NULL,
  template_key VARCHAR(64) NOT NULL,
  allowed TINYINT(1) NOT NULL DEFAULT 1,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (reseller_id,template_key),
  KEY idx_reseller_sms_template_allowed (reseller_id,allowed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_sms_audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_type VARCHAR(80) NOT NULL,
  actor_type ENUM('admin','reseller','system') NOT NULL DEFAULT 'system',
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  reseller_id INT UNSIGNED NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sms_audit_event (event_type,created_at),
  KEY idx_sms_audit_owner (reseller_id,created_at),
  KEY idx_sms_audit_actor (actor_type,actor_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tbl_sms_gateway_outbox
  ADD COLUMN IF NOT EXISTS source_type ENUM('admin','reseller') NOT NULL DEFAULT 'admin' AFTER error_message,
  ADD COLUMN IF NOT EXISTS reseller_id INT UNSIGNED NULL AFTER source_type,
  MODIFY status ENUM('queued','leased','failed','submitted_to_sim','sent','manual_review') NOT NULL DEFAULT 'queued',
  ADD COLUMN IF NOT EXISTS message_log_id BIGINT UNSIGNED NULL AFTER reseller_id,
  ADD COLUMN IF NOT EXISTS idempotency_key CHAR(64) NULL AFTER message_log_id,
  ADD UNIQUE KEY IF NOT EXISTS uq_sms_outbox_idempotency (idempotency_key),
  ADD KEY IF NOT EXISTS idx_sms_outbox_message_log (message_log_id);

INSERT IGNORE INTO tbl_appconfig(setting,value) VALUES
 ('sms_gateway_global_enabled','1'),
 ('sms_gateway_allow_reseller_global','0');

CREATE TABLE IF NOT EXISTS tbl_sms_send_dedup (
  idempotency_key CHAR(64) NOT NULL,
  recipient VARCHAR(32) NOT NULL,
  message_hash CHAR(64) NOT NULL,
  status ENUM('processing','sent','failed') NOT NULL DEFAULT 'processing',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (idempotency_key),
  KEY idx_sms_send_dedup_status (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
