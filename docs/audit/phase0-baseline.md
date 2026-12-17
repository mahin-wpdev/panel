# Phase 0 — Baseline audit (preliminary; staging gate not passed)

**Audit date:** 2026-12-18 (+06)
**Scope:** read-only review of repository history/source and local test prerequisites.
**Feature changes:** none. No migration, deployment, live database operation, or production mutation was performed.
**Audit branch:** `audit/phase0-baseline-2026-12-18`, based on Panel `master` at `7b077745ae75694102853a0aa3b66c545507d7c8`.
**Status:** **BLOCKED / INCOMPLETE**. This report is not production approval and does not authorize Phase 1.

## 1. Branch decision

### Panel

- Development base: `master`, HEAD `7b077745ae75694102853a0aa3b66c545507d7c8` (2026-12-18 03:00:58 +06); `version.json` is `v1.1.28`.
- `main` is 32 commits behind master and contributes no unique commits. Do not use it as a base.
- `next-release` is divergent: 66 commits behind master and one unique merge commit (`5f5fe4d`). Its readiness document was read. It is a historical release candidate, not a merge target.
- Reviewed branch divergence (unique commits relative to master):
  - `fix/security-audit-2026-12`: 5 unique commits; 32 behind. Includes security hardening, CSRF/session/password/RADIUS work and removal of the old radius backup endpoint. Not merged; requires individual review against current master before cherry-picking.
  - `fix/autorecharge-reliability`: 1 unique commit; 71 behind. Adds safer ambiguous customer matching and retry boundaries plus tests. Not merged; the patch references an external production-only payment-claim integration and must be adapted/reviewed, not blindly merged.
  - `next-release`: one unique merge commit; 66 behind. Not merged.
  - `bkash`, `bkash-and-nogod`, `reseller-management&rocket-integration`, `feature/mobile-foundation`, `feature/monthly-bandwidth-usage`, `feature/github-managed-mobile-updates-20260924`, `fix/restore-mobile-work`, `fix/admin-profit-columns`, `fix/admin-profit-history`, `fix/reseller-history-snapshot`, `fix/settlement-history-header`, and `fix/security-hardening`: no unique commits relative to master in the fetched refs; these are historical ancestors or contain no branch-only commits.
- Local Panel checkout was clean before this audit and matched `origin/master`.
- **Production branch/commit is not confirmed.** The readiness report explicitly describes a site-specific deployed tree. The live tree's `git rev-parse HEAD` (or equivalent source fingerprint) was not available. Owner confirmation is required before calling any branch the production branch.

### Android

- Selected current development base: `main`, HEAD `f85278b5809dd8188a36eea11f511292c20a208e` (2026-12-18); tag `v0.1.12+13`.
- `fix/outbox-and-ci` at `33a1c1c` is an ancestor of main and 13 commits behind; it has no commits absent from main. Main adds device/installation binding, current SPKI pin rotation, signed update verification, local retention, retry/outbox hardening, and tests. Use `main`, not `fix/outbox-and-ci`.
- Local Android checkout was clean before this audit and matched `origin/main`.

## 2. Gap matrix

Status means source-level evidence only unless a test or staging run is explicitly recorded. **Unverified is not a pass.**

### Existing panel features (brief §3.1)

| Item | Status | Evidence / finding |
|---|---|---|
| Reseller dashboard summaries | Partial | `ui/ui/admin/reseller/dashboard.tpl` exists; controller `system/controllers/reseller.php`. Complete metric coverage (expiry buckets, reserved/available wallet, bonus history, gateways, SMS/WhatsApp, monthly/lifetime reports) not validated against a restored database or screenshots. |
| Admin dashboard summaries and queue monitor | Unverified | Relevant controllers/templates exist, but all required admin dashboard summaries and pending/failed queue states were not proven. |
| Reseller customer add/edit/update | Partial | `system/controllers/reseller.php:143-228`; edit/update routes exist. Ownership and editable/locked field policy require route-level tests; no owner-isolation test baseline was run. |
| Admin-assigned package / Admin price policy | Partial | `customer-recharge` exists around `reseller.php:233`; legacy reseller package/earning schema remains in `system/reseller/migration.sql:34-74`. Need prove every reseller route/API cannot create or re-price packages. |
| No new reseller profit on package recharge; legacy shown separately | Unverified | `ResellerProfit.php`, balance/profit reporting and legacy earnings tables exist. No complete snapshot/report test was run. |
| Top-up bonus configurable; default 0% | **Partial / policy conflict** | Configurable per reseller in `reseller.php:366-369,483`; wallet applies `topup_bonus_percent` in `ResellerWallet.php:67,114,203`. But `system/updates.json:220` adds the column with **DEFAULT 50.00**, conflicting with required 0%. Do not run or alter live data until the owner-approved correction/rollout is prepared. |
| Customer↔reseller wallet mirroring | Partial | `ResellerCustomerWallet.php:8-92` uses transaction, lock, operation key, row locks, available-balance and customer-balance checks. End-to-end parallel/idempotency/owner-isolation tests remain unverified. |
| Expiry extension | Partial | `ResellerExpiryExtension.php:30-127` uses operation key, customer lock, records before/after expiry and moves uncertain outcomes to `review`. Router/RADIUS failure recovery and complete audit/wallet-before-after fields were not proven. |
| Notification templates | Partial | `ResellerNotificationTemplates.php` and template UI exist. Required category coverage and OTP/password exclusion were not verified. |
| Durable recharge outbox | Partial | `RechargeOutbox.php:3-123` implements provisioning/provisioned/completed/manual_review and a 30-minute stale sweep. Worker crash/replay, max attempts/dead-letter and monitoring behavior need tests. |
| SMS gateway API | Partial | `sms-gateway-api.php:70-102,114-187,190-225`: device owner lookup, installation binding via auth helper, duplicate lookup, GET_LOCK rate serialization, 3-minute leases and status route exist. Retry cooldown/max-attempt semantics and all owner cases remain unverified; current query includes failed rows without an evident 10-minute cooldown. |
| Legacy payment webhooks removed | Partial | `autorecharge/` contains only `autorecharge.php`, `db_check.php`, `migration.sql`; no bKash/Nagad webhook PHP files are tracked on master. Old paths should naturally 404 if no rewrite maps them, but there is no demonstrated 410 handler or attempt audit. Nginx routing must be tested on staging. |
| Mobile API/auth | Unverified | `mobile-api.php` and `system/mobile/*` exist. Refresh-token reuse protection, account-disabled checks on every action and login rate limiting were not exhaustively verified by tests. |

### Known gaps / required additions (brief §3.2)

| Item | Status | Evidence / finding |
|---|---|---|
| WhatsApp per-message owner metadata | **Missing** | `services/whatsapp/src/db/database.js:25-38` creates `messages` without owner fields; `message-repository.js:12-36` inserts/selects by API key/status only. Shared session exists, but admin/reseller ownership is not persisted in the message repository. |
| Receiver-number placeholders | **Missing** | `system/controllers/message.php:73-90` resolves name/user/phone/company/payment_link only. No resolver for the four required receiver placeholders was found. |
| Admin/reseller payment dashboard parity | Partial | Admin payment list/audit templates exist in `ui/ui/admin/paymentgateway/`; reseller wallet gateway views exist. Full same-menu parity including Rocket history and All Transactions was not established. |
| Reseller SMS/WhatsApp log scoping | Partial | `reseller.php:35-47` applies server-side device-owner filtering to reseller SMS queue. WhatsApp message repository has no owner field, so owner-scoped WhatsApp history cannot be established. |
| Handshake v2 | **Missing** | `sms-gateway-api.php:102` returns v1 fields (server time, interval, outgoing/incoming counts, senders, owner display); no api_version-gated v2 payload was found. |
| Heartbeat setting UI | Working (source-level) | `system/controllers/settings.php:57-59,108-112` clamps 1–1440 and persists the setting; handshake reads it at `sms-gateway-api.php:75-76`. UI/browser verification still pending. |
| Audit categories / append-only audit | Missing / Partial | Existing reseller activity, SMS payment audit and WhatsApp logs exist, but the required unified category coverage and append-only enforcement/test are not present as verified. |
| Ledger reconciliation view | Missing | No reconciliation view/test was found in the audited routes/templates. |
| Bulk customer operations | Partial | `reseller.php:497-503` contains `bulk-assign` and `ownership-bulk`; owner isolation and preview/confirm behavior need explicit tests. |
| Reseller feature restoration checklist | Partial | Customer, wallet, settlements, templates, invoice, SMS queue and dashboard code exists. Full scope (dues, reports/export, support, login security, bandwidth/live PPPoE, assigned-only package list) and ownership for each route remains unverified. |

### Android (brief §6)

| Item | Status | Evidence / finding |
|---|---|---|
| Durable outgoing outbox/status retry | Partial | `GatewayStore.kt:217-284` persists statuses and unreported status rows; `GatewaySyncWorker.kt:89` reports then marks reported only after successful HTTP call. Existing reliability tests cover several state transitions, but reboot/offline end-to-end tests were not run. |
| Incoming save-before-upload/dedupe | Partial | `GatewayStore.kt:15,53,138-144`; `IncomingSmsWorker.kt:15`; worker only marks accepted IDs uploaded. Server key is device/local_id/received_at_ms in `sms-gateway-api.php:114-128`. Offline/restart test not executed. |
| Installation ID / device token | Implemented in source; migration unverified | `GatewayConfig.kt`, `GatewaySyncWorker.kt:78`, and `docs/API-CONTRACT.md` describe installation binding and Bearer token. Legacy install migration needs device-backed tests. |
| Heartbeat reschedule / reboot | Partial | `GatewaySyncWorker.kt:36-38,54-56`; `BootReceiver.kt:5-10`; `GatewaySyncScheduler.kt:7-25`. Scheduler uses `APPEND_OR_REPLACE`; behavior when a server interval changes while an older delayed work item is queued needs a deterministic test. |
| Handshake v2 client fields | Missing | Current worker reads existing heartbeat/sender/owner fields; app version and pending local counts are not sent as v2 fields. |
| SPKI pinning | Implemented in source; rotation documentation missing | `CertificatePins.kt:6-30`, `GatewaySyncWorker.kt:59-80`; API contract documents SPKI and legacy migration. No dedicated pin-rotation procedure was found in `docs/`. |
| Signed GitHub update flow | Implemented in source; runtime test unverified | `GitHubUpdateWorker.kt:50`, `UpdateSignatureVerifier.kt`, existing verifier test. Do not weaken it. |
| UI/navigation/theme/SIM/list parity | Unverified | MainActivity and existing UI code present; no device/emulator screenshots or visual comparison were possible. |
| Required tests | Partial | Existing tests: CertificatePinsTest, GatewayStoreReliabilityTest, UpdateSignatureVerifierTest. Required offline/reboot/restart/duplicate-upload cases are not all explicitly covered by the visible test names. |

## 3. Schema and migration snapshot

### Environment limitation

No local `config.php`, `.env`, running Docker stack, staging database credentials, or authorized database connection was present in the inspected checkout. Therefore **no live/staging schema dump was taken**, no table row counts were queried, and the set/order of migrations actually applied in production is unknown. The following is a source-DDL inventory, not a production schema snapshot.

### Source-declared tables in scope

- **Reseller wallets/payments:** `tbl_resellers`, `tbl_reseller_wallets`, `tbl_reseller_wallet_transactions`, `tbl_reseller_topup_requests`, `tbl_reseller_customer_payments`, `tbl_reseller_gateway_configs`, `tbl_reseller_wallet_admin_webhook_tokens`, `tbl_reseller_wallet_webhook_events`, `tbl_reseller_wallet_payment_events`, `tbl_reseller_customer_wallet_ledger`, `tbl_reseller_earnings`, `tbl_reseller_settlements`, `tbl_reseller_debts`, `tbl_reseller_balance_history`.
- **Expiry/recharge:** `tbl_reseller_expiry_extension_operations`, `tbl_recharge_provisioning_outbox`, `tbl_user_recharges`, `tbl_autorecharge_receipts`.
- **SMS/devices:** `tbl_sms_gateway_devices`, `tbl_sms_gateway_inbox`, `tbl_sms_gateway_outbox`, `tbl_sms_gateway_payment_audit`, `tbl_mobile_payment_receipts`.
- **Mobile/payment collections:** `tbl_mobile_auth_sessions`, `tbl_mobile_auth_attempts`, `tbl_mobile_payment_collections`, `tbl_mobile_admin_recharge_requests`, `tbl_mobile_admin_recharge_idempotency`, `tbl_mobile_push_tokens`, `tbl_mobile_app_notifications`, `tbl_mobile_support_tickets`, `tbl_mobile_support_events`, `tbl_mobile_support_notifications`, `tbl_mobile_radius_speed_state`, `tbl_mobile_radius_speed_peaks`.
- **Logs/templates:** `tbl_reseller_activity_logs`, `tbl_reseller_notification_templates`, `tbl_sms_gateway_payment_audit`.
- **WhatsApp SQLite:** `messages`, `logs`, `api_keys`, `settings`, `whatsapp_auth` in `services/whatsapp/src/db/database.js`. Message rows currently have no owner columns.

### Migration files / source order and safety notes

- Versioned updates in `system/updates.json`: 2025.11.17; 2026.9.27; 2026.12.17.1; 2026.12.18.1 through 2026.12.18.11. Applied state is unknown.
- Standalone SQL files found: `autorecharge/migration.sql`; `system/reseller/migration.sql`; `system/mobile/migration.sql`; `system/mobile/admin-recharge-migration.sql`; `system/mobile/admin-recharge-idempotency-migration.sql`; `system/mobile/push-migration.sql`; `system/mobile/support-tickets-migration.sql`; `system/mobile/traffic-peaks-migration.sql`.
- Many CREATE TABLE / ADD COLUMN statements use `IF NOT EXISTS`; this does **not** make every file fully idempotent. `autorecharge/migration.sql:22-24` uses ALTER/MODIFY. `system/reseller/migration.sql:125-127,168-169` uses MODIFY statements. `system/updates.json:217` has an ADD COLUMN without IF NOT EXISTS. The two admin-recharge migration files define overlapping tables with different column layouts; do not apply both without reconciling the intended schema.
- **Critical data-safety conflict:** `system/updates.json:264-269` contains DROP TABLE, DROP COLUMN and DELETE statements in update `2026.12.18.10`. This violates the task's non-negotiable no-delete migration rule. It was not run. No rollback SQL files were found alongside the listed migration files.
- **Policy conflict:** `system/updates.json:220` defaults top-up bonus to 50.00, not the required 0.00.
- No migration was executed during this audit.

## 4. Test baseline

| Suite | Result |
|---|---|
| Panel PHPUnit (`phpunit.xml.dist`) | **Blocked:** neither `vendor/bin/phpunit` nor global `phpunit` is installed in the local checkout. PHP CLI is 8.5.9. |
| Panel standalone security regression | **PASS:** `php tests/security/security_hardening_test.php` → “PASS: panel security regression checks”. |
| Android `./gradlew testDebugUnitTest --no-daemon` | **Blocked:** Android SDK location missing; no `ANDROID_HOME` or `local.properties` SDK path. JDK 17 and Gradle wrapper 8.14.8 are present. |
| Android assembleDebug | Not run; same SDK prerequisite is missing. |
| Staging integration/payment/RouterOS tests | Not run; no staging environment/database or sandbox credentials supplied. |
| UI screenshot parity | Not run; no staging login/database or emulator available. |

Do not interpret blocked suites as passing.

## 5. Backup / restore drill

**Not performed.** No authorized staging database, production-like DB snapshot, site archive, or restore target was available. No production or customer data was accessed or changed. The 2026-09-27 readiness document describes a previous restore exercise on its then-current release-candidate stack, but it does not prove the current master/live site can be restored.

Required before Phase 0 can pass:
1. Owner identifies the live deployment commit/tree and approves read-only inspection.
2. Provide/authorize a staging host and production-like sanitized database + site files, or the owner performs the backup and supplies the restore target.
3. Dump schema and data, record hashes/counts, restore to isolated staging, and verify table/ledger/customer counts and selected checksums.
4. Record backup paths, retention, encryption, and rollback operator. Do not expose secrets in the report.

## 6. Security review

- `deploy/security/nginx-panel-deny.conf` exists and denies installer paths, sensitive extensions, config, internal directories and legacy `radius_backup.php`. It is a repository template; no staging Nginx config was available and `nginx -t` was not run.
- Installer guard exists at `install/_release_guard.php:5-20`; it checks root and parent `config.php`. Guard execution tests were not run.
- Current master has no tracked bKash/Nagad/Rocket webhook PHP files under `autorecharge/`. Legacy URL 404 behavior and request logging remain unverified; the Nginx sample's comment still describes webhook endpoints as accessible behind secret verification.
- Payment ingest has sender allowlists, a unique receipt reservation and owner-based admin/reseller credit routing (`system/mobile/sms-payment-ingest.php:13-39,116-184`). Rocket is included as a candidate sender/method but has no parser branch in `jm_sms_parse_payment`; it therefore cannot parse/credit via this parser and should remain history-only until a real redacted sample is approved.
- Incoming SMS content is stored and processed; do not log or expose full SMS bodies, sender values, transaction IDs or references in operational logs/screenshots. `autorecharge_log` redacts Sender/Ref values (`autorecharge/autorecharge.php:10-20`). WhatsApp logger redacts API key/auth/token/QR paths (`services/whatsapp/src/logger.js:11-22`), but full-message and recipient redaction/rotation still need review.
- Readiness document identifies historic public Git commits containing payment/SMS logs and possible secrets. This is an outstanding incident-response blocker. Authorized history review and credential rotation are owner-controlled; no force-push or secret rotation was performed.
- `install/radius.sql` must not be run on production.
- **Critical:** migration `2026.12.18.10` deletes existing webhook token tables/config and drops columns. It is unsafe under this brief and must be replaced with a non-destructive retirement approach before any migration path can be approved.
- **Critical:** current default top-up bonus of 50% conflicts with required 0%; do not assume this is safe for existing reseller wallets.
- No secrets, tokens, passwords, OTPs, or runtime logs were copied into this report.

## 7. Phase 0 exit blockers

1. Live production commit/tree and production DB identity not confirmed by owner.
2. No staging environment or production-like database/site archive; backup/restore drill and schema snapshot incomplete.
3. PHP PHPUnit and Android Gradle test suites could not run due missing PHPUnit and Android SDK.
4. Current migration stream contains destructive DROP/DELETE statements and non-idempotent MODIFY/ADD statements; no rollback files were found.
5. Top-up bonus migration default is 50%, not the required 0%.
6. Live Nginx rules and installer guard not validated with `nginx -t`/HTTP probes on staging.
7. Historic public Git exposure incident review/credential rotation remains outstanding.
8. Android visual parity and restart/reboot/offline acceptance tests remain unverified.

## 8. Required owner inputs to finish Phase 0

- Confirm the live server's deployed commit SHA or authorize a read-only command to capture it; also confirm which site-specific directory/database is the live deployment.
- Provide/authorize isolated staging access and a sanitized production-like DB + site backup/restore target. Do not send passwords or tokens in chat; use the approved secret channel.
- Make PHPUnit 11.5 available in the local test environment and provide an Android SDK installation path (or an authorized build runner).
- Confirm who will conduct the historic Git exposure review and credential rotation, and record rotated credential categories only (never values).

**No Phase 1 work should begin until these blockers are resolved, the report is updated with actual schema/restore/test evidence, and the owner accepts the Phase 0 baseline.**
