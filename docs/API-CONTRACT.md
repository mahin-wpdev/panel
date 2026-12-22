# JM SMS Gateway HTTPS API v1

Base URL: https://160.236.59.73/api/sms-gateway/v1/

All requests require a unique per-device Bearer token and HTTPS. Android builds also send `X-App-Version` and `X-App-Version-Code` so Admin can see the installed client version in Settings → SMS Gateway. New Android builds also send a persistent X-Installation-ID UUID. The first authenticated request binds the UUID to the registered device; later requests must match. Legacy installations remain temporarily compatible until first binding.

## GET handshake
Path: /handshake?device_id=01

Authenticates the device, updates last_seen_at and the validated app version metadata (when supplied), and returns server time, heartbeat interval (600 seconds), pending outgoing count, incoming message count, allowed_senders, device_owner_type and device_owner_label. Owner fields are server-assigned and read-only to the Android client.

## POST incoming
Path: /incoming

Request JSON contains device_id and messages array with local_id, from, message, received_at. Response: {"success":true,"accepted_local_ids":[123]}.
The server authenticates the device token and installation ID, then resolves Admin/Reseller ownership from the registered device record. Admin-owned devices use Admin auto-recharge; Reseller-owned devices can credit only that assigned reseller's wallet top-ups and customer payment intents. The app cannot submit or override reseller_id. Messages are deduplicated by device/local ID/received timestamp and payment TrxID.

## POST manual-payment
Path: /manual-payment

Request JSON: `{ "device_id": "01", "payment_method": "bkash_personal", "message": "<complete provider SMS>" }`.
Supported formats currently include bKash Personal, bKash Merchant and Nagad. The app supplies only the selected provider and pasted SMS; the server supplies the configured sender identity and derives Admin/Reseller ownership from the authenticated device. The endpoint stores an inbox/audit record, uses the same provider-TrxID idempotency checks as automatic SMS ingest, and returns `outcome` (`credited`, `duplicate`, `unverified`, `review`, or `failed`). After a verified customer wallet credit it immediately runs the existing active-package auto-renewal worker. Invalid formats, unknown references and duplicate TrxIDs do not create a second wallet credit.

## GET outbox
Path: /outbox?device_id=01&limit=20

Response messages contain id, to and message. The server leases each item to one device for three minutes. Queued messages and expired leases are returned. Confirmed failed messages are eligible after a ten-minute cooldown while attempts are below five.

## POST status
Path: /outbox/{id}/status

Request JSON: {"device_id":"01","status":"submitted_to_sim"}.
Allowed statuses: submitted_to_sim, sent, failed. submitted_to_sim means Android accepted the send request; it is not a delivery receipt.

## Security
- Device tokens are hashed at rest.
- Device owner (Admin or one specific active Reseller) is stored server-side and determines SMS routing and incoming payment ownership.
- Installation ID is bound to the registered device on first request; mismatched installations are rejected.
- No PHPNuxBill admin credentials or reseller IDs are embedded in the APK.
- API requires HTTPS; app validates system trust, pins server SPKI and retains hostname verification.
