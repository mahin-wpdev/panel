# Android SMS gateway sender allowlist

The Android app accepts an optional additive `allowed_senders` array from
`GET /handshake?device_id=...`. Existing handshake fields are unchanged.

The server reads `tbl_appconfig.setting='sms_gateway_allowed_senders'`.
The migration `database/migrations/20261217_sms_gateway_sender_allowlist.sql`
creates the setting only when it does not already exist. Default value:

```
bKash,NAGAD,ROCKET
```

Configure exact sender IDs (case-sensitive) as comma- or newline-separated
values, or as a JSON string array. Example SQL:

```sql
UPDATE tbl_appconfig
SET value='bKash,16247,NAGAD,16167,ROCKET'
WHERE setting='sms_gateway_allowed_senders';
```

Use the actual sender IDs displayed by the SIM/network; the example numeric
IDs are illustrative only. The setting is returned only after the device's
Bearer token is authenticated. The Android app merges these server senders
with its locally editable allowlist; it does not replace the local list.

Apply the migration with `scripts/apply-mobile-migrations.sh` for the
Docker deployment, or import the SQL file into the existing PHPNuxBill
database. No endpoint path, authentication rule, or existing response field
has changed.

## Heartbeat interval

SuperAdmin/Admin can select the Android gateway heartbeat in
**Settings → App → SMS Notification → Android SMS Gateway Heartbeat**.
Supported values are 1, 2, 5, 10, 15, 30, 60, 120, 360, 720, and 1440
minutes. The setting is saved as
`tbl_appconfig.sms_gateway_heartbeat_minutes`; the authenticated handshake
returns it as `heartbeat_interval_seconds`. The Android app applies the
new interval after its next successful handshake.


## Android app version reporting

Authenticated Android API requests may include `X-App-Version` and `X-App-Version-Code`. The API accepts only a short safe version string and a positive integer code, then stores them on the registered device row. Admin → Settings → SMS Gateway displays the latest reported app version and when it was reported. These headers are informational only and never affect device authentication, SMS ownership or payment verification.
