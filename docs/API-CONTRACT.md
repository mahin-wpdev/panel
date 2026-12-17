# Mobile API contract

The mobile API keeps its existing JSON response envelopes and data fields.

## Admin manual recharge

POST /mobile-api.php?action=admin-recharge

Required headers:

- Authorization: Bearer <access_token>
- Content-Type: application/json
- Idempotency-Key: <UUID> — required; maximum 64 characters.

The JSON body retains the existing admin recharge fields (customer_id, plan_id,
expected_plan_id, username, payment_verified, and optional
expected_preview_amount). The server derives its internal request reference
from the idempotency key; clients must reuse the same key when retrying the same
operation and use a new UUID for a different recharge.

A repeated key with the same actor and payload returns the stored result. Reusing
the same actor-scoped key with a different payload returns HTTP 409
IDEMPOTENCY_KEY_CONFLICT. An operation left pending after an uncertain failure
is not executed again; the client receives a review-required 409 response.

## Android SMS gateway

GET /sms-gateway-api.php?route=handshake&device_id={device_id}

The authenticated response retains `success`, `server_time`,
`heartbeat_interval_seconds`, `pending_outgoing`, and `incoming_count`.
It may additionally include `allowed_senders`, a list read from the
PHPNuxBill appconfig setting `sms_gateway_allowed_senders`. See
[SMS gateway sender allowlist](SMS-GATEWAY.md) for configuration.


## Installation-bound mobile sessions

The unified login endpoint accepts an optional device_id (or installation_id)
in its JSON body. New sessions store that installation identifier. Once a
session is bound, every authenticated request and refresh must send the same
identifier in the X-Device-ID header (or device_id query parameter for GET
requests). A mismatch returns DEVICE_MISMATCH. A legacy session with no
stored device ID remains compatible and becomes bound on its first refresh
that includes a valid installation identifier.

Installation IDs must be 8-64 characters from A-Z, a-z, digits, dot,
underscore, colon, or hyphen. The Android client should persist one random
installation ID and send it on login, refresh, and all subsequent API calls.

## SMS ownership metadata

Android SMS gateway outbox items include additive source_type (admin or
reseller) and reseller_id fields. The Panel also stores these fields in
message logs. Existing Android clients may ignore the extra fields.
