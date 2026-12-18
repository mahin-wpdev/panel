-- Stage 2: centralized reseller feature permissions (additive only).
CREATE TABLE IF NOT EXISTS tbl_reseller_global_settings (
    setting_key VARCHAR(64) NOT NULL,
    enabled TINYINT(1) NOT NULL,
    updated_by INT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_reseller_setting_overrides (
    id INT NOT NULL AUTO_INCREMENT,
    reseller_id INT NOT NULL,
    setting_key VARCHAR(64) NOT NULL,
    enabled TINYINT(1) NOT NULL,
    updated_by INT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reseller_setting_override (reseller_id, setting_key),
    KEY idx_reseller_setting_overrides_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tbl_reseller_global_settings (setting_key, enabled, updated_by, updated_at) VALUES
('reseller_registration', 1, NULL, NOW()),
('customer_creation', 1, NULL, NOW()),
('customer_edit', 1, NULL, NOW()),
('customer_delete', 0, NULL, NOW()),
('package_change', 1, NULL, NOW()),
('customer_recharge', 1, NULL, NOW()),
('wallet_topup', 1, NULL, NOW()),
('send_money', 0, NULL, NOW()),
('payment_gateway', 1, NULL, NOW()),
('sms_management', 1, NULL, NOW()),
('sms_templates', 1, NULL, NOW()),
('customer_notification', 1, NULL, NOW()),
('android_device_name', 1, NULL, NOW()),
('two_fa_security', 0, NULL, NOW()),
('reseller_profile', 1, NULL, NOW());
