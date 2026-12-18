-- Stage 2 rollback: drops only the two Stage 2 tables.
DROP TABLE IF EXISTS tbl_reseller_setting_overrides;
DROP TABLE IF EXISTS tbl_reseller_global_settings;
