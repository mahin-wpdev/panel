ALTER TABLE tbl_managed_vpn_subscriptions ADD COLUMN IF NOT EXISTS router_limit SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER plan_id;
ALTER TABLE tbl_managed_vpn_payments ADD COLUMN IF NOT EXISTS quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER amount;
ALTER TABLE tbl_managed_vpn_site_requests ADD COLUMN IF NOT EXISTS subscription_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reseller_id;
ALTER TABLE tbl_managed_vpn_site_requests ADD INDEX IF NOT EXISTS idx_mvpn_request_subscription (subscription_id, status);
UPDATE tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id SET s.router_limit=p.site_limit WHERE s.router_limit=0;
UPDATE tbl_managed_vpn_site_requests r JOIN (SELECT customer_id,MAX(id) subscription_id FROM tbl_managed_vpn_subscriptions WHERE status="active" GROUP BY customer_id) s ON s.customer_id=r.customer_id SET r.subscription_id=s.subscription_id WHERE r.subscription_id=0 AND r.status IN ("pending","approved");
