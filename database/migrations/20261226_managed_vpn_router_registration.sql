-- Adds a staging field for RouterOS-generated public keys before the root worker
-- atomically replaces the pre-provisioned wg-mgmt peer.
ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN IF NOT EXISTS pending_public_key VARCHAR(64) NULL AFTER peer_public_key;
