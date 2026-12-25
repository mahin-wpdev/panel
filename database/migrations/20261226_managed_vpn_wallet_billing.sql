CREATE TABLE IF NOT EXISTS tbl_managed_vpn_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id INT(11) NOT NULL,
  reseller_id INT(10) UNSIGNED NOT NULL DEFAULT 0,
  plan_id INT(10) UNSIGNED NOT NULL,
  subscription_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_method VARCHAR(24) NOT NULL DEFAULT 'wallet',
  status VARCHAR(20) NOT NULL DEFAULT 'paid',
  operation_key CHAR(32) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mvpn_payment_operation (operation_key),
  KEY idx_mvpn_payment_customer (customer_id,created_at),
  KEY idx_mvpn_payment_reseller (reseller_id,created_at),
  KEY idx_mvpn_payment_subscription (subscription_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tbl_managed_vpn_plans (name,description,price,validity_days,site_limit,device_limit,enabled)
SELECT 'JM VPN 30 Days','Managed WireGuard remote access for MikroTik routers',100.00,30,1,1,1
WHERE NOT EXISTS (
  SELECT 1 FROM tbl_managed_vpn_plans
  WHERE name='JM VPN 30 Days' AND price=100.00 AND validity_days=30
);
