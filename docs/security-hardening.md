# Security hardening notes

## FreeRADIUS

- Set `RADIUS_CLIENT_NETWORK` to the exact router/NAS CIDR(s). The sample and installer default is loopback only; do not use `0.0.0.0/0`.
- UDP 3799/CoA is not published by the Compose stack. If CoA is required, expose it only through a host firewall rule restricted to the router/NAS source IPs.
- `require_message_authenticator` is enabled for the generated FreeRADIUS client.
- The legacy `rad.php` REST endpoint accepts either a matching `RADIUS_REST_SHARED_SECRET` sent in `X-FreeRADIUS-Secret`, or an exact `REMOTE_ADDR` in `RADIUS_REST_ALLOWED_IPS`. Do not add a public reverse-proxy address to the allowlist. Configure the FreeRADIUS REST client to send `header = "X-FreeRADIUS-Secret: <same-secret>"` if it connects through a reverse proxy. Keep the value out of source control and logs.

## Reverse proxies and HTTPS

- Caddy forwards `X-Forwarded-Proto`. The mobile API accepts it only from a private/trusted proxy peer; keep the panel container private behind Caddy.
- Set `TRUSTED_PROXY_IPS` to exact proxy addresses before relying on Cloudflare/X-Forwarded-For values in audit logs. Untrusted forwarding headers are ignored.

## Legacy credentials

- Staff SHA-1 hashes are verified in constant time and upgraded to `password_hash()` on successful login.
- Customer portal passwords use `portal_password_hash` (bcrypt/PASSWORD_DEFAULT); legacy plaintext portal passwords are migrated after a successful login. The separate `password` and `pppoe_password` values remain plaintext for the current PAP/CHAP/RADIUS integration. Removing those requires a coordinated RADIUS credential redesign and is not silently changed by this PR.

## Executable widgets and updater

- Only SuperAdmin can create or edit PHP-evaluated dashboard widgets.
- `update.php` accepts POST + session CSRF only and downloads archives only from `mahin-wpdev/panel` main or a 40-character commit SHA.
- `radius.php`, `radius_backup.php`, and the legacy GET-based `whatsapp-gateway.php` bridge are removed.
- `.user.ini` is host-local and ignored; Caddy blocks PHP configuration, debug, backup, composer, changelog and invoice-upload paths.

## Android SMS gateway

- The Android queue now uses a `sending` state, per-message exception isolation, bounded retries, and a stale callback timeout. A crash after handing an SMS to Android but before persisting the submitted state can still cause an at-least-once retry; SMS delivery cannot be made exactly-once across that OS boundary.
- Device credentials are migrated to Android Keystore-backed encrypted preferences. Incoming SMS content is still intentionally uploaded to the panel; define server-side retention/minimization according to the operator's legal and operational requirements.

## Reviewed but intentionally retained

- The ORM `unserialize()` call is retained for internally stored serialized values; do not pass request or other untrusted data into it. No user-controlled path was identified in the reviewed call sites.
- Android certificate pinning remains a hardcoded leaf-certificate pin, so certificate rotation still requires a signed app update. The change validates the normal CA chain and hostname before enforcing that pin.
- Android's APK install permission remains because the app's self-update flow installs downloaded, signature-checked APKs. It should not be granted outside that app/update flow.
