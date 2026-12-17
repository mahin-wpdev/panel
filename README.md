# Arivo ISP Billing — JM Broadband

Arivo ISP Billing is JM Broadband's ISP customer, billing and network-management
platform, based on the upstream PHPNuxBill project. It manages MikroTik Hotspot
and PPPoE customers, plans, vouchers, reseller accounts, invoices, payment
collections, RADIUS integration and the Android SMS gateway.

## Requirements

- Docker Engine 24+ and Docker Compose v2.
- MariaDB 11.4.
- A public DNS name pointing to the server; TCP ports 80 and 443 must reach Caddy.
- PHP 8.2+ for non-Docker deployments. The included image uses PHP 8.3.
- PHP extensions: PDO MySQL, MySQLi, GD, cURL, ZIP, mbstring, bcmath, intl and XML.

MikroTik RouterOS and FreeRADIUS are optional integrations. Configure router and
RADIUS access separately; do not expose management ports to the public internet.

## Quick Docker deployment

1. Clone this repository and enter its directory.
2. Copy .env.example to .env. Set strong, unique database passwords and set
   DOMAIN and APP_URL to your public hostname, such as panel.example.com and
   https://panel.example.com.
3. Run:

   ~~~sh
   scripts/bootstrap-docker.sh
   ~~~

   The bootstrap script starts the stack. The PHP container generates its local
   config.php from environment variables. Compose builds PHP 8.3, initializes
   MariaDB 11.4 from the bundled schema on a new database volume, and starts Caddy.
4. Apply the mobile API, SMS gateway, and admin-recharge tables:

   ~~~sh
   scripts/apply-mobile-migrations.sh
   ~~~

5. Open the HTTPS URL configured in APP_URL. The initial SQL schema creates the
   upstream admin account with the legacy default password admin; change it
   immediately after the first login.
6. Confirm that Caddy is the only public web entry point. PHP/Apache and MariaDB
   remain internal to the Compose network. If the Compose subnet overlaps an
   existing Docker/VPN network, change its subnet and the trusted Caddy IP together.

The installer and migration SQL paths are intentionally not exposed through
Caddy. The bootstrap process applies the existing system/updates.json journal
from the PHP container; the mobile-specific migrations are a separate step. Back up existing databases before applying migrations. The legacy
20261217_autorecharge_transaction_id_length.sql migration is only needed where
tbl_autorecharge_receipts already exists.

### Environment variables

.env.example documents the supported variables:

| Variable | Purpose |
| --- | --- |
| DOMAIN | Public hostname used by Caddy for HTTPS |
| APP_URL | Absolute public panel URL, without a trailing slash |
| DB_HOST, DB_NAME, DB_USER, DB_PASSWORD | PHPNuxBill database connection |
| MARIADB_ROOT_PASSWORD | MariaDB root password used at first initialization |
| TZ | Container timezone |
| TRUSTED_PROXY_IPS | Exact trusted reverse-proxy address; defaults to Caddy's static IP |
| RADIUS_REST_ALLOWED_IPS | Optional comma-separated RADIUS REST source-IP allowlist |
| RADIUS_REST_SHARED_SECRET | Optional RADIUS REST shared secret; keep it only in the local .env |
| JM_OLT_SECURE_DIR | Absolute persistent OLT credential-key and sync-lock directory; update the volume target if changed |
| JMAPP_PUBLIC_DOWNLOAD_URL | Optional public APK download URL override |
| WHATSAPP_INTERNAL_URL | Optional private WhatsApp gateway base URL |
| AUTORECHARGE_BKASH_PERSONAL_SENDER | Exact Android SMS sender ID for bKash Personal |
| AUTORECHARGE_BKASH_MERCHANT_SENDER | Exact Android SMS sender ID for bKash Merchant |
| AUTORECHARGE_NAGAD_SENDER | Exact Android SMS sender ID for Nagad |

SMS sender variables accept comma-separated sender IDs. Leave them empty until
the exact sender values reported by the Android phone are known. Unknown senders
or messages that do not match a supported format are retained as unverified and
are never auto-credited.

Never commit .env or config.php. Replace every CHANGE_THIS placeholder before
exposing the service to the internet.

## Tests

Install the development dependency and run the PHPUnit suite:

~~~sh
composer install
composer test
~~~

Run standalone security checks:

~~~sh
composer test:security
php tests/security/security_hardening_test.php
~~~

Check the local Caddy deny list after starting the Compose stack:

~~~sh
scripts/check-caddy-exposure.sh
~~~

The isolated database tests use PDO SQLite when available; those specific tests
are skipped if the driver is absent. Production migrations target MariaDB 11.4.

## Security notes

- Caddy is deny-by-default. Only panel entry points, required UI assets, the
  QR-code route and image uploads are proxied to Apache. Sensitive paths,
  installers, SQL files, logs, backups, runtime configuration and unknown paths
  return 404.
- Do not publish PHP/Apache or MariaDB ports directly. Keep Caddy as public
  ingress and use TLS.
- TRUSTED_PROXY_IPS must contain only the immediate proxy IP. The mobile API
  accepts X-Forwarded-Proto: https only from those configured addresses.
- rad.php requires an explicit source-IP allowlist or a strong shared secret.
- Android SMS payment crediting is sender-allowlisted, format-validated,
  rate-limited per device and protected by a unique payment-method/TrxID
  receipt. Duplicate transactions cannot credit twice.
- Admin manual recharge requires an actor-scoped Idempotency-Key UUID.
- Refresh-token reuse revokes the associated mobile session family. Login
  attempts are limited per source IP and globally per username.
- The legacy unauthenticated Nagad webhook has been removed. Payment ingest is
  handled through the authenticated Android SMS gateway API.
- Legacy wa_url WhatsApp gateways now receive HTTPS POST JSON with X-API-Key;
  the receiving service must verify the key with a constant-time hash_equals check.

## API and release information

- Mobile API contract: docs/API-CONTRACT.md
- Security notes: docs/security-hardening.md
- Release history: CHANGELOG.md
- Latest panel tag: v1.1.28

## License and upstream attribution

The upstream license is preserved in LICENSE. See NOTICE.md for PHPNuxBill
attribution and fork information.
