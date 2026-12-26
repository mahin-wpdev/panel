-- Public Winbox access per managed MikroTik site.
-- Existing live installation already has this column and unique index.
ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN public_winbox_port INT UNSIGNED NULL,
  ADD UNIQUE KEY uq_managed_vpn_public_winbox_port (public_winbox_port);
UPDATE tbl_managed_vpn_sites SET public_winbox_port = 31000 + id
WHERE public_winbox_port IS NULL AND status = 'active'
  AND provisioning_state = 'provisioned';
