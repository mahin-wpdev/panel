CREATE TABLE IF NOT EXISTS tbl_mobile_auth_sessions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 actor_type ENUM('customer','staff') NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 device_id VARCHAR(64) NULL,
 access_hash CHAR(64) NOT NULL,
 refresh_hash CHAR(64) NOT NULL,
 access_expires_at DATETIME NOT NULL,
 refresh_expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 last_seen_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 UNIQUE KEY uq_mobile_access_hash (access_hash),
 UNIQUE KEY uq_mobile_refresh_hash (refresh_hash),
 KEY idx_mobile_actor (actor_type,actor_id,revoked_at),
 KEY idx_mobile_device (device_id,revoked_at),
 KEY idx_mobile_access_expiry (access_expires_at),
 KEY idx_mobile_refresh_expiry (refresh_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tbl_mobile_auth_attempts (
 attempt_key CHAR(64) NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 window_start DATETIME NOT NULL,
 blocked_until DATETIME NULL,
 PRIMARY KEY (attempt_key),
 KEY idx_mobile_attempt_block (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
