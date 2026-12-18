# Phase 9.2 – Reseller System Acceptance Test Report

**Date:** 2026-12-19  
**Branch:** `feat/reseller-phase2-settings`  
**Base reviewed:** `3127761 stage9.1: final reseller admin dashboard and navigation`  
**Scope:** Read-only source audit and safe local tests only.

## Safety and environment

- No production database connection was opened and no production records were read or changed.
- No migration or updater was run.
- No real customer/reseller wallet balances or payment transactions were used.
- No application source or existing tracked file was changed during the audit.
- Existing 18 untracked files were left untouched.
- PHP reports `PDO` but `PDO::getAvailableDrivers()` is empty: neither MySQL nor SQLite PDO drivers are available.
- PHPUnit is not installed in this checkout.
- Browser/UI automation and a disposable MySQL database were not available.

## Acceptance checklist

Status labels distinguish source-level evidence from real integration acceptance. `PASS (static/unit)` is not a claim that a live database workflow passed.

| # | Acceptance area | Result | Evidence / limitation |
|---|---|---|---|
| 1 | Admin Reseller CRUD | PASS (static) | `admin_crud_static_test.php` passed all 12 assertions. No DB-backed create/edit was executed. |
| 2 | Reseller status and suspension | PASS (static) | `status_management_static_test.php` passed all 14 assertions. No live login/session transition was executed. |
| 3 | Global settings | PASS (static) | `global_settings_phase31_static_test.php` passed all 15 assertions. No settings were saved. |
| 4 | Individual permission overrides | PASS (static) | `individual_permission_overrides_phase32_static_test.php` passed all 13 assertions, including global/individual precedence checks. No DB write was attempted. |
| 5 | Wallet credit/debit | PASS (static) | `wallet_financial_ledger_phase41_static_test.php` passed all 15 assertions. Transaction locking and ledger atomicity were not exercised against a DB. |
| 6 | Commission calculations | PASS (unit/static) | Commission arithmetic edge cases and Phase 4.2 static checks passed. SQLite-backed accounting tests were skipped because PDO SQLite is unavailable. |
| 7 | Duplicate payment protection | PASS (static only) | Phase 5.1 static checks passed for cross-source transaction IDs and unique provider event claims. Concurrent duplicate submissions were not executed. |
| 8 | Send Money wallet-only flow | PASS (static/unit) | Send Money credit-only tests and bKash Personal parsing tests passed. No actual wallet transaction was created. |
| 9 | Customer data isolation | PASS (static) | Phase 6.1 checks passed, including reseller-scoped customer queries and ownership guards. No multi-account DB fixture was available. |
| 10 | Package access | PASS (unit/static) | Phase 6.2 package controls passed all 33 checks. No package assignment/recharge was executed. |
| 11 | SMS gateway permissions | PASS (static) | Phase 7.1 centralized SMS checks passed all 27 checks. No real SMS was sent and no Android device was contacted. |
| 12 | 2FA enforcement | PASS (static) | Phase 8.1 security checks passed all 14 assertions. TOTP login and forced-policy flows were not exercised end-to-end. |
| 13 | Session revocation | PASS (static) | Profile administration checks passed, including token rotation and revocation guards. No authenticated browser session was revoked. |
| 14 | Audit log integrity | PASS (static) | Phase 8.2 checks passed all 15 assertions. The append-only triggers and insert rollback behavior were not tested in MySQL. |
| 15 | Admin navigation | PASS (static) | Phase 9.1 dashboard/navigation test passed all 15 assertions. Admin theme rendering and click-through navigation were not browser-tested. |
| 16 | Existing PHPNuxBill compatibility | PARTIAL | PHP lint passed for reseller controller and audit/security/settings helpers; broad standalone regressions mostly passed. One legacy PHP static scanner and one JS static assertion failed because their expectations no longer match current source layout/implementation. PHPUnit and DB-backed cases were unavailable. |

## Test execution summary

- All 16 standalone reseller/payment/security test scripts passed.
- Across the 51 PHP test files, 44 standalone scripts passed; 3 PHPUnit-only tests could not run; 3 SQLite-backed tests skipped because the SQLite PDO driver is absent; 1 legacy static scanner failed on stale line ranges.
- `tests/release/static_release_test.js` failed one legacy assertion expecting `where('owner_type', $sourceType)`. Current `Message::findSmsGatewayDevice()` intentionally uses explicit Admin and reseller owner filters, including a separate Admin-gateway fallback; this assertion needs updating to test current behavior.
- `tests/profit/reseller_get_readonly_static_test.php` failed because its hard-coded source line ranges now include POST handlers (e.g. customer status actions, settings/device credential rotation, wallet sender allowlist). The inspected flagged write paths are within explicit POST + CSRF guarded handlers, not GET rendering paths. The scanner's range map is stale and must be refreshed before treating its result as a product defect.
- PHP syntax checks passed for `system/controllers/reseller.php`, `system/autoload/ResellerAudit.php`, `system/autoload/ResellerSecurity.php`, and `system/autoload/ResellerSettings.php`.
- No SQL integration tests, concurrency/race tests, ORM/database compatibility tests, or browser tests were executed.

## Remaining bugs / follow-up findings

1. **Test harness maintenance required (confirmed):** update the line ranges in `tests/profit/reseller_get_readonly_static_test.php` so it scans actual GET-rendering blocks and excludes separately guarded POST handlers.
2. **Test harness maintenance required (confirmed):** update `tests/release/static_release_test.js` to assert the current explicit Admin/reseller owner scoping in `Message::findSmsGatewayDevice()` rather than the obsolete `$sourceType` query form.
3. **No application runtime defect confirmed by this run.** This is not equivalent to proving the absence of runtime defects; database and end-to-end testing remain outstanding.
4. **Deployment blocker:** the Phase 8.2 audit table and append-only triggers have not been verified in a live DB. Audit-dependent sensitive operations are designed to fail closed until the audit schema is present.

## Database changes required

- This audit applied **no** database changes.
- Before deployment, inspect the installed updater history and schema. If not already applied, apply the required reseller migrations in order: `2026.12.19.6` (package controls), `2026.12.19.7` (SMS permissions/outbox/audit), `2026.12.19.8` (security settings/sessions), and `2026.12.19.9` (central reseller audit trail and append-only triggers).
- Verify the audit table plus both triggers (`trg_reseller_audit_no_update`, `trg_reseller_audit_no_delete`) exist after migration. Do not infer success solely from an updater version marker.
- Confirm schema compatibility against the target MySQL/MariaDB version before applying `ADD ... IF NOT EXISTS` and trigger statements.

## Deployment instructions (not performed)

1. Back up the target database and source tree.
2. Deploy the reviewed branch only after the pending test-harness fixes and DB integration acceptance are complete.
3. Confirm the target DB's existing updater history; apply only missing migrations in sequence during an approved maintenance window.
4. Verify the audit table and both triggers directly in the DB catalog, then verify `ResellerAudit::schemaReady()` returns true.
5. Run isolated Admin/reseller CRUD, permission, wallet, duplicate-payment, Send Money, session/2FA and audit-trigger tests using disposable test accounts and known rollback/cleanup procedures.
6. Verify Admin navigation in the target PHPNuxBill theme and inspect PHP, SQL and ORM logs.
7. Do not use real customer balances for acceptance tests. Keep this branch undeployed until the untested DB and browser checks pass.

## Commit

This report is committed as a documentation-only Phase 9.2 acceptance record. It does not include application source changes or claim full live acceptance.
