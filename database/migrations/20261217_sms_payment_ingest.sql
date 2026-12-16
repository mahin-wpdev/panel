ALTER TABLE tbl_sms_gateway_inbox
    ADD COLUMN IF NOT EXISTS payment_status VARCHAR(20) NOT NULL DEFAULT 'unverified',
    ADD COLUMN IF NOT EXISTS payment_method VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS transaction_id VARCHAR(100) NULL;

CREATE TABLE IF NOT EXISTS tbl_mobile_payment_receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_method VARCHAR(40) NOT NULL,
    transaction_id VARCHAR(100) NOT NULL,
    device_id VARCHAR(64) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    status ENUM('processing','credited','failed') NOT NULL DEFAULT 'processing',
    outcome_message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_payment_method_trxid (payment_method, transaction_id),
    KEY idx_mobile_payment_device_local (device_id, local_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_sms_gateway_payment_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id VARCHAR(64) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    transaction_id VARCHAR(100) NULL,
    payment_method VARCHAR(40) NULL,
    outcome VARCHAR(20) NOT NULL DEFAULT 'unverified',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sms_payment_audit_device_local (device_id, local_id),
    KEY idx_sms_payment_audit_trxid (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
