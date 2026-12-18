CREATE TABLE IF NOT EXISTS tbl_reseller_security_settings (
 reseller_id INT UNSIGNED NOT NULL,
 two_fa_policy ENUM('optional','force_enable','force_disable') NOT NULL DEFAULT 'optional',
 allow_self_service TINYINT(1) NOT NULL DEFAULT 0,
 ip_restriction_enabled TINYINT(1) NOT NULL DEFAULT 0,
 allowed_ips TEXT NULL,
 account_locked TINYINT(1) NOT NULL DEFAULT 0,
 lock_reason VARCHAR(255) NOT NULL DEFAULT '',
 lock_until DATETIME NULL,
 failed_login_count INT UNSIGNED NOT NULL DEFAULT 0,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(reseller_id), KEY idx_reseller_security_lock(account_locked,lock_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_security_credentials (
 reseller_id INT UNSIGNED NOT NULL,
 secret_enc TEXT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 enabled_at DATETIME NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(reseller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_login_sessions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 user_agent VARCHAR(255) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revoked_at DATETIME NULL,
 revoke_reason VARCHAR(80) NULL,
 PRIMARY KEY(id), UNIQUE KEY uq_reseller_login_token(token_hash), KEY idx_reseller_login_sessions(reseller_id,user_id,revoked_at), KEY idx_reseller_login_seen(last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_login_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL DEFAULT 0,
 event_type VARCHAR(64) NOT NULL,
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 user_agent VARCHAR(255) NOT NULL DEFAULT '',
 details VARCHAR(500) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_reseller_login_events_owner(reseller_id,created_at), KEY idx_reseller_login_events_type(event_type,created_at), KEY idx_reseller_login_events_ip(ip_address,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_security_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 actor_type ENUM('admin','reseller','system') NOT NULL DEFAULT 'system',
 actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 event_type VARCHAR(80) NOT NULL,
 details TEXT NULL,
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id), KEY idx_reseller_security_audit_owner(reseller_id,created_at), KEY idx_reseller_security_audit_event(event_type,created_at), KEY idx_reseller_security_audit_actor(actor_type,actor_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
