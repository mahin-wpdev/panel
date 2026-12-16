CREATE TABLE IF NOT EXISTS tbl_mobile_payment_collections (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 idempotency_key VARCHAR(80) NOT NULL,
 owner_type ENUM('admin','reseller') NOT NULL,
 owner_user_id INT UNSIGNED NOT NULL,
 reseller_id INT UNSIGNED NULL,
 customer_id INT UNSIGNED NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 payment_method VARCHAR(40) NOT NULL,
 reference VARCHAR(120) NULL,
 note VARCHAR(500) NULL,
 status ENUM('collected','voided') NOT NULL DEFAULT 'collected',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 UNIQUE KEY uq_payment_collection_idempotency (idempotency_key),
 KEY idx_payment_collection_owner (owner_type,owner_user_id,created_at),
 KEY idx_payment_collection_reseller (reseller_id,created_at),
 KEY idx_payment_collection_customer (customer_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
