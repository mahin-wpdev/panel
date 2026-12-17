ALTER TABLE tbl_sms_gateway_inbox
    ADD COLUMN IF NOT EXISTS payment_status ENUM('unverified','credited','failed','duplicate') NOT NULL DEFAULT 'unverified',
    ADD COLUMN IF NOT EXISTS payment_method VARCHAR(32) NULL,
    ADD COLUMN IF NOT EXISTS transaction_id VARCHAR(100) NULL;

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
