CREATE TABLE IF NOT EXISTS tbl_mobile_payment_receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_method VARCHAR(32) NOT NULL,
    transaction_id VARCHAR(100) NOT NULL,
    device_id VARCHAR(100) NOT NULL,
    local_id BIGINT UNSIGNED NOT NULL,
    status ENUM('processing','credited','failed') NOT NULL DEFAULT 'processing',
    outcome_message VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_payment_receipt_method_trxid (payment_method, transaction_id),
    UNIQUE KEY uq_mobile_payment_receipt_device_local (device_id, local_id),
    KEY idx_mobile_payment_receipt_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
