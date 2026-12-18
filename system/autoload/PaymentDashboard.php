<?php
/**
 * Read-only payment history built from the Android SMS gateway inbox.
 * $resellerId === null  => Admin view (all devices).
 * $resellerId  = int    => only devices owned by that reseller.
 */
class PaymentDashboard
{
    public static function gatewayKeys(): array
    {
        return ['bkash_personal', 'bkash_merchant', 'nagad', 'rocket'];
    }

    private static function scopeSql(?int $resellerId, array &$params): string
    {
        if ($resellerId === null) {
            return '';
        }
        $params[] = $resellerId;
        return " AND d.owner_type='reseller' AND d.reseller_id=?";
    }

    public static function overview(PDO $db, ?int $resellerId): array
    {
        $params = [];
        $sql = "SELECT i.payment_method AS gateway,
                       COUNT(*) AS received,
                       SUM(i.payment_status='credited') AS credited,
                       SUM(i.payment_status='unverified') AS unverified,
                       SUM(i.payment_status='failed') AS failed,
                       SUM(i.payment_status='duplicate') AS duplicate,
                       MAX(i.created_at) AS last_received_at
                FROM tbl_sms_gateway_inbox i
                JOIN tbl_sms_gateway_devices d ON d.device_id = i.device_id
                WHERE i.payment_method IN ('bkash_personal','bkash_merchant','nagad','rocket')"
             . self::scopeSql($resellerId, $params)
             . " GROUP BY i.payment_method";
        $q = $db->prepare($sql);
        $q->execute($params);
        $rows = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[$r['gateway']] = $r;
        }
        $out = [];
        foreach (self::gatewayKeys() as $g) {
            $out[$g] = $rows[$g] ?? ['gateway' => $g, 'received' => 0, 'credited' => 0,
                'unverified' => 0, 'failed' => 0, 'duplicate' => 0, 'last_received_at' => null];
        }
        return $out;
    }

    public static function history(PDO $db, ?int $resellerId, ?string $gateway, int $limit): array
    {
        $limit = max(1, min(200, $limit));
        $params = [];
        $where = "i.payment_method IN ('bkash_personal','bkash_merchant','nagad','rocket')";
        if ($gateway !== null && in_array($gateway, self::gatewayKeys(), true)) {
            $where = 'i.payment_method = ?';
            $params[] = $gateway;
        }
        $sql = "SELECT i.id, i.payment_method AS gateway, i.transaction_id, i.sender,
                       i.payment_status, i.message_content, i.created_at,
                       d.owner_type, r.name AS reseller_name
                FROM tbl_sms_gateway_inbox i
                JOIN tbl_sms_gateway_devices d ON d.device_id = i.device_id
                LEFT JOIN tbl_resellers r ON r.id = d.reseller_id
                WHERE " . $where . self::scopeSql($resellerId, $params)
             . " ORDER BY i.id DESC LIMIT " . $limit;
        $q = $db->prepare($sql);
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
