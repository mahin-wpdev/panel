ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN public_access_configured TINYINT(1) NOT NULL DEFAULT 0;
UPDATE tbl_managed_vpn_sites
SET public_access_configured=1
WHERE public_winbox_port IS NOT NULL AND status='active' AND provisioning_state='provisioned';
