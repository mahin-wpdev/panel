CREATE TABLE IF NOT EXISTS tbl_reseller_global_setting_policies (
 section_key VARCHAR(64) NOT NULL,
 access_mode ENUM('enabled','read_only','disabled') NOT NULL DEFAULT 'enabled',
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (section_key), KEY idx_reseller_global_policy_mode (access_mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
