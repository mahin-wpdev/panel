CREATE TABLE IF NOT EXISTS tbl_managed_vpn_config_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  site_id BIGINT UNSIGNED NOT NULL,
  customer_id INT(11) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  format VARCHAR(20) NOT NULL DEFAULT 'wireguard',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_ip VARCHAR(45) NULL,
  used_ip VARCHAR(45) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mvpn_config_token_hash (token_hash),
  KEY idx_mvpn_config_token_expiry (expires_at,used_at),
  KEY idx_mvpn_config_token_site (site_id,customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
