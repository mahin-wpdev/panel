CREATE TABLE IF NOT EXISTS tbl_reseller_audit_trail (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, reseller_id INT UNSIGNED NULL, actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0, actor_username VARCHAR(80) NOT NULL DEFAULT '', actor_type ENUM('Admin','SuperAdmin','Agent','system') NOT NULL DEFAULT 'system', action VARCHAR(100) NOT NULL, previous_value LONGTEXT NULL, new_value LONGTEXT NULL, meta LONGTEXT NULL, ip_address VARCHAR(45) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(id), KEY idx_reseller_audit_date(created_at), KEY idx_reseller_audit_owner(reseller_id,created_at), KEY idx_reseller_audit_actor(actor_username,created_at), KEY idx_reseller_audit_action(action,created_at), KEY idx_reseller_audit_ip(ip_address,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS trg_reseller_audit_no_update;
DROP TRIGGER IF EXISTS trg_reseller_audit_no_delete;
CREATE TRIGGER trg_reseller_audit_no_update BEFORE UPDATE ON tbl_reseller_audit_trail FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Reseller audit history is append-only';
CREATE TRIGGER trg_reseller_audit_no_delete BEFORE DELETE ON tbl_reseller_audit_trail FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Reseller audit history is append-only';
