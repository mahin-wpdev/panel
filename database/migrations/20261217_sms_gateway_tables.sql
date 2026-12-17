CREATE TABLE IF NOT EXISTS tbl_sms_gateway_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id VARCHAR(64) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    label VARCHAR(120) NOT NULL DEFAULT '',
    owner_type ENUM('admin','reseller') NOT NULL DEFAULT 'admin',
    reseller_id BIGINT UNSIGNED NULL,
    installation_id CHAR(36) NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sms_gateway_device_id (device_id),
    UNIQUE KEY uq_sms_gateway_token_hash (token_hash),
    KEY idx_sms_gateway_device_enabled (is_enabled,last_seen_at),
    KEY idx_sms_gateway_device_owner (owner_type,reseller_id,is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_sms_gateway_inbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id VARCHAR(64) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    sender VARCHAR(64) NOT NULL,
    message_content TEXT NOT NULL,
    received_at_ms BIGINT UNSIGNED NOT NULL,
    payment_status ENUM('unverified','credited','failed','duplicate') NOT NULL DEFAULT 'unverified',
    payment_method VARCHAR(32) NULL,
    transaction_id VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sms_inbox_device_local_received (device_id,local_id,received_at_ms),
    KEY idx_sms_inbox_device_created (device_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_sms_gateway_outbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id VARCHAR(64) NOT NULL,
    recipient VARCHAR(32) NOT NULL,
    message_content TEXT NOT NULL,
    status ENUM('queued','leased','failed','submitted_to_sim','sent') NOT NULL DEFAULT 'queued',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    lease_until DATETIME NULL,
    error_message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_sms_outbox_device_status (device_id,status,created_at),
    KEY idx_sms_outbox_lease (lease_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_sms_gateway_payment_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id VARCHAR(100) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    transaction_id VARCHAR(100) NULL,
    payment_method VARCHAR(32) NULL,
    outcome VARCHAR(32) NOT NULL DEFAULT 'unverified',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sms_gateway_payment_audit_device_local (device_id,local_id),
    KEY idx_sms_gateway_payment_audit_outcome (outcome,created_at),
    KEY idx_sms_gateway_payment_audit_trxid (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
