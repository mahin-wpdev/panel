-- Auto Recharge receipt ledger. Safe for both clean installs and older panels.
-- A gateway + transaction ID may be processed only once.

CREATE TABLE IF NOT EXISTS `tbl_autorecharge_receipts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `gateway` VARCHAR(100) NOT NULL,
    `trxid` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `customer_id` INT UNSIGNED NULL DEFAULT NULL,
    `transaction_id` VARCHAR(100) NULL DEFAULT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'processing',
    `error_message` TEXT NULL,
    `received_at` DATETIME NOT NULL,
    `completed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_autorecharge_gateway_trxid` (`gateway`,`trxid`),
    KEY `idx_autorecharge_customer` (`customer_id`),
    KEY `idx_autorecharge_status_received` (`status`,`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `tbl_autorecharge_receipts`
    MODIFY `transaction_id` VARCHAR(100) NULL;
