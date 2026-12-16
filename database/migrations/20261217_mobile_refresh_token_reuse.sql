CREATE TABLE IF NOT EXISTS tbl_mobile_auth_retired_refresh (
    refresh_hash CHAR(64) NOT NULL,
    session_id BIGINT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    retired_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (refresh_hash),
    KEY idx_mobile_retired_session (session_id,expires_at),
    KEY idx_mobile_retired_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
