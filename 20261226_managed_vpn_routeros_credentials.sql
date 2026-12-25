ALTER TABLE tbl_managed_vpn_sites
  ADD COLUMN routeros_username varchar(32) DEFAULT NULL AFTER private_key_nonce,
  ADD COLUMN routeros_password_ciphertext mediumblob DEFAULT NULL AFTER routeros_username,
  ADD COLUMN routeros_password_nonce varbinary(24) DEFAULT NULL AFTER routeros_password_ciphertext;
