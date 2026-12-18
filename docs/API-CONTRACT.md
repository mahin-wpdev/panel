# JM SMS Gateway HTTPS API v1

Base URL: https://160.236.59.73/api/sms-gateway/v1/

All requests require a unique per-device Bearer token and HTTPS. New Android builds also send a persistent X-Installation-ID UUID. The first authenticated request binds the UUID to the registered device; later requests must match. Legacy installations remain temporarily compatible until first binding.

## GET handshake
Path: /handshake?device_id=01

Authenticates the device, updates last_seen_at, and returns server time, heartbeat interval (600 seconds), pending outgoing count, incoming message count, allowed_senders, device_owner_type and device_owner_label. Owner fields are server-assigned and read-only to the Android client.

## POST incoming
Path: /incoming

Request JSON contains device_id and messages array with local_id, from, message, received_at. Response: {"success":true,"accepted_local_ids":[123]}.
The server authenticates the device token and installation ID, then resolves Admin/Reseller ownership from the registered device record. Admin-owned devices use Admin auto-recharge; Reseller-owned devices can credit only that assigned reseller's wallet top-ups and customer payment intents. The app cannot submit or override reseller_id. Messages are deduplicated by device/local ID/received timestamp and payment TrxID.

## GET outbox
Path: /outbox?device_id=01&limit=20

Response messages contain id, to and message. The server leases each item to one device for three minutes. Queued messages and expired leases are returned. Failed messages are eligible for retry on a later handshake; uncertain send outcomes are moved to manual_review and require operator reconciliation.

## POST status
Path: /outbox/{id}/status

Request JSON: {"device_id":"01","status":"submitted_to_sim"}.
Allowed statuses: submitted_to_sim, sent, failed, manual_review. submitted_to_sim means Android accepted the send request; it is not a delivery receipt. Confirmed failures can be retried; uncertain outcomes require manual review.

## Security
- Device tokens are hashed at rest.
- Device owner (Admin or one specific active Reseller) is stored server-side and determines SMS routing and incoming payment ownership.
- Installation ID is bound to the registered device on first request; mismatched installations are rejected.
- No PHPNuxBill admin credentials or reseller IDs are embedded in the APK.
- API requires HTTPS; app validates system trust, pins server SPKI and retains hostname verification.

### Shared WhatsApp Gateway ownership

JM Broadband Admin and all Resellers share one central WhatsApp Gateway instance and one linked WhatsApp account/session. The PHPNuxBill server may send `source_type` (`admin` or `reseller`) and `reseller_id` with `/api/send-message`; reseller attribution is accepted only for privileged Admin API keys, requires a positive reseller ID, and is stored with the Gateway message record. Ordinary API keys cannot set reseller ownership. The connected WhatsApp number is global and is not provisioned per reseller.
