<?php
header("Content-Type: text/plain; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("X-Content-Type-Options: nosniff");
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" || strtolower((string)parse_url(APP_URL, PHP_URL_SCHEME)) !== "https" || ((empty($_SERVER["HTTPS"]) || $_SERVER["HTTPS"] === "off") && strtolower((string)($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "")) !== "https")) { http_response_code(400); echo "REJECTED"; exit; }
$raw = file_get_contents("php://input", false, null, 0, 2049);
$data = json_decode((string)$raw, true);
if (!is_array($data) || strlen((string)$raw) > 2048) { http_response_code(400); echo "REJECTED"; exit; }
$siteId = filter_var($data["site_id"] ?? null, FILTER_VALIDATE_INT);
$token = (string)($data["token"] ?? "");
$publicKey = trim((string)($data["public_key"] ?? ""));
if (!$siteId || $siteId < 1 || !preg_match("/^[A-Za-z0-9_-]{40,60}$/D", $token) || !preg_match("/^[A-Za-z0-9+\\/]{43}=$/D", $publicKey)) { http_response_code(400); echo "REJECTED"; exit; }
$db = ORM::get_db();
try {
    $db->beginTransaction();
    $q = $db->prepare("SELECT t.id token_id,s.id site_id,s.customer_id,s.reseller_id,s.pending_public_key,s.status site_status,s.provisioning_state,sub.status subscription_status,sub.expires_at subscription_expires_at,sub.amount,sub.billing_status FROM tbl_managed_vpn_config_tokens t JOIN tbl_managed_vpn_sites s ON s.id=t.site_id JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id WHERE t.token_hash=? AND t.site_id=? AND t.format='routeros' AND t.used_at IS NULL AND t.expires_at>NOW() FOR UPDATE");
    $q->execute([hash("sha256", $token), $siteId]); $row = $q->fetch(PDO::FETCH_ASSOC);
    $billingOk = $row && (((float)$row["amount"] > 0 && in_array($row["billing_status"], ["paid", "settled"], true)) || ((float)$row["amount"] == 0.0 && $row["billing_status"] === "not_required"));
    if (!$row || !$billingOk || $row["site_status"] !== "active" || $row["provisioning_state"] !== "provisioned" || $row["subscription_status"] !== "active" || strtotime($row["subscription_expires_at"]) <= time() || ($row["pending_public_key"] && !hash_equals((string)$row["pending_public_key"], $publicKey))) { $db->rollBack(); http_response_code(403); echo "REJECTED"; exit; }
    $u = $db->prepare("UPDATE tbl_managed_vpn_sites SET pending_public_key=?,public_access_configured=1,updated_at=NOW() WHERE id=? AND status='active' AND provisioning_state='provisioned'");
    $u->execute([$publicKey, $siteId]);
    $used = $db->prepare("UPDATE tbl_managed_vpn_config_tokens SET used_at=NOW(),used_ip=? WHERE id=? AND used_at IS NULL AND expires_at>NOW()");
    $used->execute([$_SERVER["REMOTE_ADDR"] ?? null, (int)$row["token_id"]]);
    if ($used->rowCount() !== 1) { $db->rollBack(); http_response_code(409); echo "REJECTED"; exit; }
    $event = $db->prepare("INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details,ip_address) VALUES(?,?,?,'router',0,'router_key_registration_queued','RouterOS public key submitted; root worker activation pending',?)");
    $event->execute([$siteId, (int)$row["customer_id"], (int)$row["reseller_id"], $_SERVER["REMOTE_ADDR"] ?? null]);
    $db->commit(); echo "QUEUED";
} catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log("Managed VPN router registration rejected: " . $e->getMessage()); http_response_code(500); echo "ERROR"; }
