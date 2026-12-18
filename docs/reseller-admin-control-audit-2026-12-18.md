# Reseller Admin Control — Initial Code Audit

Date: 2026-12-18  
Working branch: `admin-panel`  
Baseline: `master` at `191aff17931d22a80a3b84e86d69b07fad2c1472`

## Existing implementation found

- Admin and Agent reseller views share `system/controllers/reseller.php`; Agent access is separated from the Admin management section.
- Admin can create or edit reseller profiles backed by native PHPNuxBill Agent accounts.
- Existing reseller account states are `active`, `suspended`, and `disabled`; inactive profiles are denied access to the reseller panel.
- Per-reseller settings policies already support `enabled`, `read_only`, and `disabled` for Profile, Payment, SMS Gateway, Android Device, Notifications, Customer Defaults, Security, and Activity Log.
- Existing modules cover reseller customer ownership/approval, package access, wallet credit/debit, top-up bonus, payment dashboards, settlements, SMS templates/queue, 2FA, and settings audit.
- `ResellerSettings::audit()` persists before/after data, actor, IP, user-agent, and timestamp in `tbl_reseller_settings_audit`.

## Gaps against the Admin Control Blueprint

- The current settings policy model is per-reseller only; a global default/permission layer with safe per-reseller overrides is not present in `ResellerSettings`.
- The reseller list needs direct account lifecycle controls, search/filter, and clearer wallet/bonus visibility.
- The Admin overview does not yet expose all requested metrics (suspended count, aggregate wallet balance, pending payments, and today's top-ups).
- Admin-wide security/session controls and a consolidated per-reseller management view need further implementation and verification.
- Payment, SMS, 2FA and customer controls exist in several separate screens and require end-to-end permission and data-scope tests before being treated as complete.

## Changes started on `admin-panel`

- Added reseller list search and status filters.
- Added wallet balance and top-up bonus columns to the reseller list.
- Added Admin-only Suspend/Activate POST action with CSRF validation and audit logging.
- Added direct links to each reseller's settings audit history.
- Added static regression coverage for the new management controls.

## Safety constraints

- This branch is based on the current `master` snapshot; do not rewrite or force-push `master`.
- No production VPS files or live database rows are changed by this work.
- Do not apply SQL migrations or deploy to the live panel without a separate review and explicit deployment step.
- Preserve wallet/payment/customer records; account removal must be soft/blocked when financial history exists.
