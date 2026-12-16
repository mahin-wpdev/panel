# Security hardening notes

## RADIUS and network boundaries

- The public `rad.php` endpoint now rejects requests unless the caller is an explicitly configured source-IP allowlist, or supplies the configured `X-FreeRADIUS-Secret` value. If enabling a remote REST caller, use an exact source-IP allowlist or a strong shared secret; never trust a public reverse-proxy address as the caller identity.
- `radius.php` (debug echo) and the duplicate `radius_backup.php` are removed.
- The active VPS uses bare-metal FreeRADIUS 3.2.5. Its current `security.require_message_authenticator` value is `auto`, which the FreeRADIUS BlastRADIUS guidance recommends for most deployments. Do not force `yes` without checking all NAS/proxy packet paths. RouterOS 7.25 sends Message-Authenticator on Access-Requests; accounting packets are different.
- UDP 3799 is the MikroTik CoA/Disconnect listener on the router side, not a reason to publish a 3799 listener on this VPS. Restrict the router's incoming CoA rule to the VPS source IP.
- The old Docker `RADIUS_CLIENT_NETWORK=0.0.0.0/0` default is not used by the current bare-metal VPS. Any future container deployment must define exact router/NAS CIDRs.

## HTTPS and reverse proxies

- `mobile-api.php` accepts forwarded HTTPS only from an exact address in `TRUSTED_PROXY_IPS`; arbitrary private-network addresses are not implicitly trusted.
- `init.php` only uses `CF-Connecting-IP` / `X-Forwarded-For` when `REMOTE_ADDR` exactly matches a configured trusted proxy. Otherwise it records `REMOTE_ADDR`.
- The current VPS terminates the mobile API on its explicit HTTPS Nginx server block. If changing the proxy topology, re-test the `HTTPS` FastCGI parameter and configure trusted proxy addresses explicitly.

## Passwords and authentication

- Staff SHA-1 hashes remain verifiable for migration, then upgrade to `password_hash()` on successful login. New staff passwords use `PASSWORD_DEFAULT`.
- Customer portal passwords use `portal_password_hash`; legacy plaintext portal passwords are migrated after successful login. The separate `password` and `pppoe_password` fields remain plaintext for the current PAP/CHAP/RADIUS integration. Removing those requires a coordinated RADIUS credential redesign and is not silently changed here.
- Existing production databases receive `portal_password_hash` through the `system/updates.json` migration; clean installs get the column from `install/phpnuxbill.sql`.
- Mobile login uses an account-level lockout key, so rotating source IPs does not bypass the failed-login counter.

## Updater and executable widgets

- `update.php` accepts POST + session CSRF only and downloads archives only from `mahin-wpdev/panel` `master` or a pinned 40-character commit. The extracted GitHub archive root is `panel-<ref>`.
- Only SuperAdmin can create or edit PHP-evaluated dashboard widgets; widget writes also require CSRF validation.
- `.user.ini` is host-local and ignored by Git. The active Nginx configuration already denies dotfiles and sensitive source/config extensions; add a deny rule for `/system/uploads/invoices/` because invoice PDFs are email attachments, not public web assets.

## Android SMS gateway

- The Android queue uses a `sending` state, per-message exception isolation, bounded retries, and a stale callback timeout. A crash after handing an SMS to Android but before persisting the submitted state can still cause an at-least-once retry; SMS delivery cannot be made exactly-once across that OS boundary.
- Device credentials migrate to Android Keystore-backed encrypted preferences. Incoming SMS content is still intentionally uploaded to the panel; define server-side retention/minimization according to operational requirements.
- Certificate pinning remains a hardcoded leaf-certificate pin, so certificate rotation requires a signed app update. The app validates the normal CA chain and hostname before enforcing the pin.

## Reviewed and retained

- ORM `unserialize()` is retained for internally stored serialized values; never pass request or other untrusted data into it.
- Android's APK install permission remains because the self-update flow installs downloaded, SHA-256-checked and signature-verified APKs.
