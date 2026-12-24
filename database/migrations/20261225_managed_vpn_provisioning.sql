ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN IF NOT EXISTS private_key_ciphertext MEDIUMBLOB NULL AFTER peer_public_key,
  ADD COLUMN IF NOT EXISTS private_key_nonce VARBINARY(24) NULL AFTER private_key_ciphertext,
  ADD COLUMN IF NOT EXISTS provisioning_state VARCHAR(24) NOT NULL DEFAULT 'pending' AFTER status,
  ADD COLUMN IF NOT EXISTS provisioning_error VARCHAR(255) NULL AFTER provisioning_state,
  ADD COLUMN IF NOT EXISTS operation_key CHAR(36) NULL AFTER provisioning_error,
  ADD COLUMN IF NOT EXISTS provisioned_at DATETIME NULL AFTER operation_key,
  ADD COLUMN IF NOT EXISTS revoked_at DATETIME NULL AFTER provisioned_at;
ALTER TABLE tbl_managed_vpn_subscriptions
  ADD COLUMN IF NOT EXISTS billing_status VARCHAR(20) NOT NULL DEFAULT 'unbilled' AFTER amount,
  ADD COLUMN IF NOT EXISTS billing_operation_key CHAR(36) NULL AFTER billing_status,
  ADD COLUMN IF NOT EXISTS activated_at DATETIME NULL AFTER billing_operation_key;
