CREATE TABLE IF NOT EXISTS tbl_mobile_admin_recharge_requests (
    request_key CHAR(32) NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    router VARCHAR(100) NOT NULL,
    status ENUM('pending','completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    invoice VARCHAR(100) NULL,
    completed_at DATETIME NULL,
    PRIMARY KEY (request_key),
    KEY idx_mobile_recharge_customer (customer_id,created_at),
    KEY idx_mobile_recharge_actor (actor_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_mobile_admin_recharge_idempotency (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(64) NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    status ENUM('pending','completed') NOT NULL DEFAULT 'pending',
    http_status SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    result_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_recharge_actor_idempotency (actor_id,idempotency_key),
    KEY idx_mobile_recharge_idempotency_customer (customer_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
