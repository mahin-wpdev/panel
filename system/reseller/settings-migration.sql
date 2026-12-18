CREATE TABLE IF NOT EXISTS tbl_reseller_global_setting_policies (
 section_key VARCHAR(64) NOT NULL,
 access_mode ENUM('enabled','read_only','disabled') NOT NULL DEFAULT 'enabled',
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (section_key), KEY idx_reseller_global_policy_mode (access_mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_setting_policies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 section_key VARCHAR(64) NOT NULL,
 access_mode ENUM('enabled','read_only','disabled') NOT NULL DEFAULT 'enabled',
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id), UNIQUE KEY uq_reseller_setting_policy (reseller_id,section_key),
 KEY idx_reseller_setting_policy_owner (reseller_id,access_mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_customer_defaults (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 default_service_type ENUM('Hotspot','PPPoE','Others') NOT NULL DEFAULT 'PPPoE',
 default_gateway VARCHAR(40) NOT NULL DEFAULT '',
 welcome_sms TINYINT(1) NOT NULL DEFAULT 1,
 welcome_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
 expiry_reminder TINYINT(1) NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id), UNIQUE KEY uq_reseller_customer_defaults (reseller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_settings_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NULL,
 actor_user_id INT UNSIGNED NULL,
 actor_role VARCHAR(32) NOT NULL DEFAULT '',
 section_key VARCHAR(64) NOT NULL,
 action VARCHAR(100) NOT NULL,
 before_data LONGTEXT NULL,
 after_data LONGTEXT NULL,
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 user_agent VARCHAR(500) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (id), KEY idx_reseller_settings_audit_owner (reseller_id,id),
 KEY idx_reseller_settings_audit_actor (actor_user_id,id),
 KEY idx_reseller_settings_audit_section (section_key,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tbl_reseller_notification_templates
 MODIFY channel ENUM('sms','whatsapp','email') NOT NULL DEFAULT 'sms';

ALTER TABLE tbl_reseller_customer_defaults
 ADD COLUMN IF NOT EXISTS welcome_email TINYINT(1) NOT NULL DEFAULT 0 AFTER welcome_whatsapp;
