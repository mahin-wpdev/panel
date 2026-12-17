-- PHPNuxBill -> Android SMS gateway sender allowlist.
-- Admins may edit this value in tbl_appconfig as JSON or comma/newline-separated IDs.
INSERT INTO tbl_appconfig (setting, value)
SELECT 'sms_gateway_allowed_senders', 'bKash,NAGAD,ROCKET'
WHERE NOT EXISTS (
    SELECT 1 FROM tbl_appconfig WHERE setting='sms_gateway_allowed_senders'
);
