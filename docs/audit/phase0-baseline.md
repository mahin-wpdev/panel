# Phase 0 — Baseline audit (reconciled; staging gate not passed)

**Audit date:** 2026-12-18 (+06)
**Scope:** documentation-only reconciliation of branch inventory, source evidence, and test environment.
**Feature/code changes:** none. No migrations, live deployment, production data, or service settings were changed. No branch was merged, rebased, force-pushed, or overwritten.
**Audit branch:** `audit/phase0-baseline-2026-12-18`, based on Panel `origin/master` at `7b077745ae75694102853a0aa3b66c545507d7c8`.
**Status:** **BLOCKED / INCOMPLETE**. This is not production approval and does not authorize Phase 1.

## 1. Canonical branch decisions

- Panel base: `origin/master`, version `v1.1.28`. Do not use stale `main` or `next-release` as the production base.
- Android base: `origin/main`. `origin/fix/outbox-and-ci` is an ancestor of main, not the base.
- Android tag discrepancy: the local tag refs show `origin/main` at `v0.1.12+13`; `v0.1.9+10` exists but is an older tag. The user-supplied “latest tag v0.1.9+10” note does not match the fetched repository refs. The canonical branch SHA remains `f85278b5809dd8188a36eea11f511292c20a208e`.
- Review-only security work was not merged:
  - `fix/security-audit-2026-12` / PR #22 work has five unique commits relative to master: `6301e13`, `7ba839b`, `f5c9d01`, `29d49a7`, `7e8959b`.
  - PR #23 commit `e6c291caf8a4337eba42ce6424611bcb270ffc55` is already reachable from `origin/master`; no additional merge was performed. Confirm PR #23's live GitHub state if needed.
  - `arivo-rebrand` has three unique commits: `8f50a4c`, `806ee57`, `5de8e0a` (2026-09-27/28). Not merged during this audit.
- The production deployment SHA remains unconfirmed. A development branch does not establish the deployed site-specific tree.

Full commit-by-commit inventory and changed-file lists: [`docs/audit/feature-inventory.md`](feature-inventory.md).

## 2. Corrected gap matrix

“Partial” and “Missing” describe source findings only; they are not staging acceptance results.

| Item | Corrected status | Evidence / finding |
|---|---|---|
| Reseller dashboard summaries | Partial | `ui/ui/admin/reseller/dashboard.tpl`, `system/controllers/reseller.php`; complete metric coverage and screenshots remain unverified. |
| Admin dashboard summaries / queue monitor | Unverified | Relevant controllers/templates exist; full metric and queue-state coverage not proven. |
| Reseller customer add/edit/update | Partial | `system/controllers/reseller.php:143-228`; ownership and locked fields require route tests. |
| Admin-assigned package / Admin price | Partial | `reseller/customer-recharge` exists; all write paths and assigned-only listing need tests. |
| No new reseller profit; legacy shown separately | Unverified | Profit/report classes exist; no snapshot/report acceptance test run. |
| Top-up bonus default | Partial / policy conflict | `system/updates.json:220` sets DEFAULT 50.00; policy default is 0%. Do not change until owner confirms and rollout is designed. |
| Customer↔reseller wallet mirroring | Partial | `ResellerCustomerWallet.php` has transaction, row-lock, operation-key and balance checks; end-to-end concurrency/isolation tests not run. |
| Expiry extension | Partial | `ResellerExpiryExtension.php` has idempotency and review state; router/RADIUS failure recovery needs staging proof. |
| Notification templates | Partial | `ResellerNotificationTemplates.php` supports owner templates and SMS/WhatsApp channels; complete categories and secret exclusion not tested. |
| Durable recharge outbox | Partial | `RechargeOutbox.php` has provisioning/provisioned/completed/manual_review; worker replay and stale sweep not tested. |
| SMS gateway API | Partial | Device owner, installation binding, incoming dedupe, sender allowlist and outbox lease exist; cooldown/max-attempt/retry acceptance not complete. |
| Legacy webhook retirement | Partial | Current master tree has no `autorecharge/bkash.php`, `bkash_merchant.php`, or `nogad.php`; old URLs' 410/404 and audit behavior remain unverified. |
| Mobile API/auth | Partial / unverified | Auth/session code and tests exist; every-action disabled-account checks and rate limiting need full test coverage. |
| WhatsApp per-message owner metadata | Partial | PHP `Message::sendWhatsapp()` carries `source_type`/`reseller_id` in its internal request and PHP `tbl_message_logs`; Node message schema/repository does not persist/filter owner fields. |
| Receiver-number placeholders | **Partial** | Resolver exists; SMS/WhatsApp dispatch, invoice and expiry reminders use it through owner context. Separate payment reminder and manual WhatsApp path are not fully covered; see §3. |
| Payment dashboard parity | Partial | Dedicated bKash/Nagad/Rocket reseller dashboard commits are present; exact same menu and All Transactions parity across both roles not proven. |
| Reseller SMS/WhatsApp log scoping | Partial | SMS queue owner filter exists; WhatsApp cannot be owner-scoped until message ownership is stored. |
| Handshake v2 | Partial | Existing `device_owner_type` and `device_owner_label` are present. `api_version: 2` and requested pending/status/version fields are missing. |
| Heartbeat setting UI | Working at source level | `settings.php` clamps 1–1440 and handshake returns configured interval; browser/UI propagation not staged. |
| Audit categories / append-only tables | Missing / Partial | Existing logs/audit tables cover some events, not full required category/append-only contract. |
| Ledger reconciliation view | Missing | No verified view/test found. |
| Bulk customer operations | Partial | `bulk-assign` and `ownership-bulk` routes exist; cross-reseller isolation needs tests. |
| Reseller feature restoration checklist | Partial | Several screens/routes exist; full ownership and functionality matrix not accepted. |

## 3. Corrected PR #24 findings

### 3.1 Receiver placeholders — Partial (previous “Missing” was wrong)

`system/autoload/ResellerNotificationTemplates.php:46-66` implements the four required receiver tokens:
- `[[bkash_personal_receiver]]`
- `[[bkash_merchant_receiver]]`
- `[[nagad_receiver]]`
- `[[rocket_receiver]]`

It selects reseller receiver numbers from `tbl_reseller_gateway_configs` for the supplied reseller ID, or admin receiver numbers from `tbl_autopayment_gateway_settings` for admin-owned customers. Missing reseller configuration does not fall back to another owner. Unknown tokens remain unchanged.

Channel/flow coverage:
- SMS: `Message::sendSMS` calls resolver (`system/autoload/Message.php:62-71`).
- WhatsApp: `Message::sendWhatsapp` calls resolver (`Message.php:161-170`).
- Paid invoice: `Message::sendInvoice` uses owner-specific invoice template and sends with `customerOwnershipContext` (`Message.php:430-483`).
- Balance invoice: `Package.php:609-634,677-700` sends through SMS/WhatsApp with owner context.
- Expiry reminders: `cron_reminder.php:52-84` chooses owner template; package notification dispatches through the owner-context send path.
- Separate pending-payment reminder: no dedicated template/dispatch path confirmed; not marked Working.
- Manual message controller's direct WhatsApp call does not pass customer ownership context; that path is not proven owner-aware.
- Template preview rendering and unknown-placeholder warning logging were not found.

Overall status remains **Partial**, not Missing or fully Working.

### 3.2 Handshake — Partial

Existing handshake response already includes `device_owner_type` and `device_owner_label` in `sms-gateway-api.php`. Missing v2 behavior: explicit `api_version: 2` gating, pending incoming count, failed message count, last successful sync, app version, and API version negotiation. Existing v1 response remains the only verified payload.

### 3.3 WhatsApp ownership — Partial; durable Node ownership is missing

The PHP layer does carry owner context:
- `system/autoload/Message.php:164-169` derives `source_type` and `reseller_id` and resolves receiver placeholders.
- `Message.php:186-187` passes `source_type` and `reseller_id` in the request body to the bundled Node service (and the legacy HTTPS path); `Message.php:197-201,234-237` writes those values to PHP `tbl_message_logs` through `logMessage()`.
- `Message.php:518-528` persists `source_type` and `reseller_id` in PHP message-log rows.

However, the Node layer does not persist or filter those fields:
- `services/whatsapp/src/db/database.js` message schema has no `owner_type`, `owner_id`, or `reseller_id` columns.
- `services/whatsapp/src/services/message-repository.js` INSERT/SELECT/list/count paths do not accept, persist, or filter owner metadata.
- `system/controllers/whatsapp.php` reads the Node `/api/messages?limit=25` endpoint without an owner filter; the shared session/admin log view is not reseller-scoped by this code.

Thus PHP transport/log metadata exists, but the required durable per-message owner metadata and Node-side tenant filtering are not implemented. `api_key_id` is not an owner ID. Status: **Partial** (required Node persistence/isolation remains missing).

### 3.4 Top-up bonus default

`system/updates.json:220` currently adds `topup_bonus_percent DECIMAL(7,2) NOT NULL DEFAULT 50.00`. Required policy default is 0%. This remains a recorded migration conflict only; no change was made.

### 3.5 Destructive migration classification

| Line | Statement | Class | Reconciliation |
|---|---|---|---|
| 22 | `DROP TABLE tbl_language` (`2023.9.5`) | (b) Not required by webhook removal | Remove from any unapplied migration path; verify historical applied state first. |
| 67 | `DROP TABLE IF EXISTS tbl_customers_meta` (`2024.2.20.1`) | (b) Not required by webhook removal | Potential customer metadata loss; remove from unapplied path and preserve/verify data. |
| 115 | Drop `tbl_plans.pool_expired` and `list_expired` (`2024.6.11`) | (c) Needs non-destructive alternative | Archive/copy values or retain columns until a proven mapping to `plan_expired` is complete. |
| 265 | Drop `tbl_reseller_wallet_admin_webhook_tokens` | (b) Not required; must be removed from unapplied path | Brief says retire UI/config but keep DB rows. |
| 266 | Drop `tbl_reseller_wallet_webhook_events` | (c) Archive/rename alternative required | Preserve historical webhook event/audit rows. |
| 267 | Drop `tbl_resellers.wallet_webhook_token_hash` | (b) Not required; must be removed from unapplied path | UI/config retirement does not authorize dropping stored values. |
| 268 | Drop `webhook_token` and `webhook_token_required` from `tbl_autopayment_gateway_settings` | (b) Not required; must be removed from unapplied path | Keep DB rows/columns per brief; retire behavior/UI separately. |
| 269 | Delete `tbl_appconfig.auto_payment_sms_secret` | (b) Not required as a migration delete | Retire/rotate secret through separately approved secret procedure; no migration row deletion. |

No destructive SQL was run or changed.

## 4. Test status (report only)

| Command | Result | Exact error/output |
|---|---|---|
| `php tests/security/security_hardening_test.php` | PASS | `PASS: panel security regression checks` (exit 0). |
| `vendor/bin/phpunit --configuration phpunit.xml.dist` | Not run — environment gap | `/bin/bash: line 1: vendor/bin/phpunit: No such file or directory` |
| `./vendor/bin/phpunit --configuration phpunit.xml.dist` | Not run — environment gap | `/bin/bash: line 1: ./vendor/bin/phpunit: No such file or directory` |
| `phpunit --configuration phpunit.xml.dist` | Not run — environment gap | `/bin/bash: line 1: phpunit: command not found` |
| `./gradlew testDebugUnitTest --no-daemon` | Not run — environment gap, not Kotlin test failure | `Could not determine the dependencies of task ':app:testDebugUnitTest'. > SDK location not found. Define a valid SDK location with an ANDROID_HOME environment variable or by setting the sdk.dir path in your project's local properties file at '/home/mahin-linux/jm-sms-gateway-android/local.properties'.` (exit 1). `ANDROID_HOME`/`ANDROID_SDK_ROOT` unset; `local.properties` absent. |

PHP CLI is 8.5.9. JDK 17 and Gradle 8.14.8 are present; Android SDK is not. No PHPUnit/Android unit-test code failure was observed because those suites did not start. No staging integration, schema dump, backup/restore, Nginx validation or screenshot tests were run.

## 5. Open blockers

1. Production deployed SHA/tree is unknown.
2. Isolated staging host and sanitized production-like database/site backup are unavailable in this audit.
3. Actual migration-applied state/schema snapshot is unknown.
4. Destructive statements and 50% top-up default conflict with the data/policy requirements.
5. PHPUnit and Android SDK are missing from the audit workstation.
6. Live Nginx rules and installer guard were not tested on staging.
7. Historic public Git exposure review and credential-rotation ownership remain unconfirmed.

## 6. Questions for owner

1. What exact commit SHA is currently deployed on production?
2. Is an isolated staging server and sanitized production-like database available?
3. Confirm that the top-up bonus default should be 0%.
4. May webhook tables be dropped, or must they be archived first?

**Phase 0 remains blocked. No Phase 1 work should start until the owner questions and staging/test/restore blockers are resolved.**
