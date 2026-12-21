CREATE TABLE IF NOT EXISTS tbl_reseller_notifications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 reseller_id INT UNSIGNED NOT NULL,
 title VARCHAR(180) NOT NULL,
 message TEXT NOT NULL,
 notification_type ENUM('manual','automatic') NOT NULL DEFAULT 'manual',
 event_type VARCHAR(64) NULL,
 channels VARCHAR(32) NOT NULL DEFAULT '',
 sms_status VARCHAR(24) NOT NULL DEFAULT 'not_selected',
 whatsapp_status VARCHAR(24) NOT NULL DEFAULT 'not_selected',
 sms_result VARCHAR(255) NULL,
 whatsapp_result VARCHAR(255) NULL,
 created_by INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 read_at DATETIME NULL,
 PRIMARY KEY(id),
 KEY idx_reseller_notifications_owner(reseller_id,created_at),
 KEY idx_reseller_notifications_type(event_type,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tbl_reseller_notification_rules (
 event_type VARCHAR(64) NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 sms_enabled TINYINT(1) NOT NULL DEFAULT 0,
 whatsapp_enabled TINYINT(1) NOT NULL DEFAULT 0,
 message_template VARCHAR(1000) NOT NULL DEFAULT '',
 threshold_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
