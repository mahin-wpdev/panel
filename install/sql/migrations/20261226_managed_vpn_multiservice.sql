ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN router_winbox_port INT UNSIGNED NOT NULL DEFAULT 28291,
  ADD COLUMN router_ssh_port INT UNSIGNED NULL,
  ADD COLUMN router_api_port INT UNSIGNED NULL,
  ADD COLUMN router_webfig_https_port INT UNSIGNED NULL,
  ADD COLUMN public_ssh_port INT UNSIGNED NULL,
  ADD COLUMN public_api_port INT UNSIGNED NULL,
  ADD COLUMN public_webfig_https_port INT UNSIGNED NULL,
  ADD COLUMN enable_winbox TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN enable_ssh TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN enable_api TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN enable_webfig_https TINYINT(1) NOT NULL DEFAULT 0,
  ADD UNIQUE KEY uq_managed_vpn_public_ssh_port (public_ssh_port),
  ADD UNIQUE KEY uq_managed_vpn_public_api_port (public_api_port),
  ADD UNIQUE KEY uq_managed_vpn_public_webfig_port (public_webfig_https_port);
UPDATE tbl_managed_vpn_sites SET router_winbox_port=28291 WHERE public_winbox_port IS NOT NULL;
