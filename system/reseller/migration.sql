-- Reseller management schema.
-- Safe to run repeatedly on MariaDB 10.6+ / 11.x.
ALTER TABLE tbl_customers
  ADD COLUMN IF NOT EXISTS reseller_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved';

ALTER TABLE tbl_customers
  ADD INDEX IF NOT EXISTS idx_customers_reseller (reseller_id),
  ADD INDEX IF NOT EXISTS idx_customers_approval (approval_status);

CREATE TABLE IF NOT EXISTS tbl_resellers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  reseller_code VARCHAR(64) NOT NULL,
  customer_prefix VARCHAR(64) NOT NULL DEFAULT '',
  name VARCHAR(120) NOT NULL,
  mobile VARCHAR(32) NOT NULL DEFAULT '',
  email VARCHAR(128) NOT NULL DEFAULT '',
  profit_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  status ENUM('active','suspended','disabled') NOT NULL DEFAULT 'active',
  auto_approve_customers TINYINT(1) NOT NULL DEFAULT 0,
  allow_sms TINYINT(1) NOT NULL DEFAULT 1,
  allow_whatsapp TINYINT(1) NOT NULL DEFAULT 1,
  allow_email TINYINT(1) NOT NULL DEFAULT 1,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_user (user_id),
  UNIQUE KEY uq_reseller_code (reseller_code),
  KEY idx_reseller_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_reseller_packages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NOT NULL,
  plan_id INT NOT NULL,
  customer_price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  base_cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  profit_type ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  profit_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  status TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_plan (reseller_id, plan_id),
  KEY idx_reseller_package_status (reseller_id, status),
  KEY idx_reseller_package_plan (plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE tbl_reseller_packages
  ADD COLUMN IF NOT EXISTS allow_package_change TINYINT(1) NOT NULL DEFAULT 1 AFTER status,
  ADD COLUMN IF NOT EXISTS expiry_policy ENUM('standard','block_early_change','carry_forward') NOT NULL DEFAULT 'standard' AFTER allow_package_change;

CREATE TABLE IF NOT EXISTS tbl_reseller_earnings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NOT NULL,
  customer_id INT NOT NULL,
  recharge_id INT NOT NULL,
  package_id INT NOT NULL,
  reseller_package_id BIGINT UNSIGNED NULL,
  recharge_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  base_cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  gross_profit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  profit_type ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  profit_value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  profit_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  profit_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  admin_profit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  status VARCHAR(20) NOT NULL DEFAULT 'earned',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_earning_recharge (recharge_id),
  KEY idx_reseller_earning_reseller (reseller_id, status, created_at),
  KEY idx_reseller_earning_customer (customer_id),
  KEY idx_reseller_earning_package (package_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_reseller_settlements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  payment_method VARCHAR(64) NOT NULL DEFAULT 'Cash',
  reference VARCHAR(191) NOT NULL DEFAULT '',
  note TEXT NULL,
  processed_by INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reseller_settlement_reseller (reseller_id, created_at),
  KEY idx_reseller_settlement_admin (processed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_reseller_activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL DEFAULT '',
  details TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reseller_activity_reseller (reseller_id, created_at),
  KEY idx_reseller_activity_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_reseller_customer_wallet_ledger (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NOT NULL,
  customer_id INT NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  operation ENUM('credit','debit') NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  customer_balance_before DECIMAL(15,2) NOT NULL,
  customer_balance_after DECIMAL(15,2) NOT NULL,
  reseller_balance_before DECIMAL(15,2) NOT NULL,
  reseller_balance_after DECIMAL(15,2) NOT NULL,
  operation_key CHAR(64) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_customer_wallet_operation (operation_key),
  KEY idx_reseller_customer_wallet_owner (reseller_id, customer_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


ALTER TABLE tbl_recharge_provisioning_outbox
  ADD COLUMN IF NOT EXISTS expiry_override DATETIME NULL AFTER price_override;

ALTER TABLE tbl_reseller_customer_wallet_ledger
  MODIFY reseller_balance_before DECIMAL(15,2) NULL,
  MODIFY reseller_balance_after DECIMAL(15,2) NULL;

CREATE TABLE IF NOT EXISTS tbl_reseller_expiry_extension_operations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  operation_key CHAR(32) NOT NULL,
  reseller_id INT UNSIGNED NOT NULL,
  customer_id INT NOT NULL,
  plan_id INT NOT NULL,
  extra_days INT NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  expiry_before DATETIME NULL,
  expiry_after DATETIME NOT NULL,
  status ENUM('processing','completed','review','failed') NOT NULL DEFAULT 'processing',
  invoice VARCHAR(80) NULL,
  customer_balance_after DECIMAL(15,2) NULL,
  result_message VARCHAR(500) NULL,
  actor_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_expiry_operation (operation_key),
  KEY idx_reseller_expiry_owner (reseller_id,customer_id,status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS tbl_reseller_notification_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reseller_id INT UNSIGNED NOT NULL DEFAULT 0,
  template_key VARCHAR(64) NOT NULL,
  channel ENUM('sms','whatsapp') NOT NULL DEFAULT 'sms',
  body TEXT NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reseller_notification_template (reseller_id,template_key,channel),
  KEY idx_reseller_notification_owner (reseller_id,is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


ALTER TABLE tbl_sms_gateway_inbox
  MODIFY payment_status ENUM('pending','unverified','credited','failed','duplicate') NOT NULL DEFAULT 'pending';


CREATE TABLE IF NOT EXISTS tbl_reseller_wallet_payment_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  gateway VARCHAR(40) NOT NULL,
  gateway_trxid VARCHAR(100) NOT NULL,
  reseller_id INT NULL,
  event_type VARCHAR(32) NOT NULL,
  reference_code VARCHAR(32) NOT NULL,
  sms_hash CHAR(64) NOT NULL,
  status VARCHAR(24) NOT NULL,
  message VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wallet_payment_event (gateway,gateway_trxid),
  KEY idx_wallet_payment_ref (reference_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
