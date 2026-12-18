<?php

/** Centralized global and per-reseller feature permissions. */
final class ResellerSettings
{
    private const DEFINITIONS = [
        'reseller_registration' => ['label' => 'Reseller Registration (reserved: self-signup not built)', 'default' => true],
        'customer_creation' => ['label' => 'Customer Creation', 'default' => true],
        'customer_edit' => ['label' => 'Customer Edit', 'default' => true],
        'customer_delete' => ['label' => 'Customer Delete', 'default' => false],
        'package_change' => ['label' => 'Package Change', 'default' => true],
        'customer_recharge' => ['label' => 'Customer Recharge', 'default' => true],
        'wallet_topup' => ['label' => 'Wallet Top-up', 'default' => true],
        'send_money' => ['label' => 'Send Money', 'default' => false],
        'payment_gateway' => ['label' => 'Payment Gateway', 'default' => true],
        'sms_management' => ['label' => 'SMS Management', 'default' => true],
        'sms_templates' => ['label' => 'SMS Templates', 'default' => true],
        'customer_notification' => ['label' => 'Customer Notification', 'default' => true],
        'android_device_name' => ['label' => 'Android Device Name', 'default' => true],
        'two_fa_security' => ['label' => '2FA Security', 'default' => false],
        'reseller_profile' => ['label' => 'Reseller Profile', 'default' => true],
    ];

    private static array $globalCache = [];
    private static array $overrideCache = [];
    private static array $effectiveCache = [];
    private static bool $globalLoaded = false;
    private static array $overrideLoaded = [];

    public static function keys(): array
    {
        $keys = [];
        foreach (self::DEFINITIONS as $key => $definition) {
            $keys[] = ['key' => $key, 'label' => $definition['label'], 'default' => $definition['default']];
        }
        return $keys;
    }

    private static function definition(string $key): array
    {
        if (!array_key_exists($key, self::DEFINITIONS)) {
            throw new InvalidArgumentException('Unknown reseller setting: ' . $key);
        }
        return self::DEFINITIONS[$key];
    }

    /** Pure D5 precedence function; global OFF always wins. */
    public static function evaluate(?bool $global, ?bool $override, bool $default): bool
    {
        $globalEnabled = $global ?? $default;
        if (!$globalEnabled) {
            return false;
        }
        return $override ?? $globalEnabled;
    }

    private static function loadGlobalSettings(): void
    {
        if (self::$globalLoaded) return;
        foreach (self::DEFINITIONS as $key => $_definition) self::$globalCache[$key] = null;
        $query = ORM::get_db()->query('SELECT setting_key, enabled FROM tbl_reseller_global_settings');
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (array_key_exists($row['setting_key'], self::DEFINITIONS)) {
                self::$globalCache[$row['setting_key']] = (int)$row['enabled'] === 1;
            }
        }
        self::$globalLoaded = true;
    }

    private static function globalValue(string $key): ?bool
    {
        self::definition($key);
        self::loadGlobalSettings();
        return self::$globalCache[$key];
    }

    private static function loadOverrides(int $resellerId): void
    {
        if (isset(self::$overrideLoaded[$resellerId])) return;
        foreach (self::DEFINITIONS as $key => $_definition) self::$overrideCache[$resellerId . ':' . $key] = null;
        if ($resellerId > 0) {
            $query = ORM::get_db()->prepare('SELECT setting_key, enabled FROM tbl_reseller_setting_overrides WHERE reseller_id = ?');
            $query->execute([$resellerId]);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (array_key_exists($row['setting_key'], self::DEFINITIONS)) {
                    self::$overrideCache[$resellerId . ':' . $row['setting_key']] = (int)$row['enabled'] === 1;
                }
            }
        }
        self::$overrideLoaded[$resellerId] = true;
    }

    private static function overrideValue(int $resellerId, string $key): ?bool
    {
        self::definition($key);
        self::loadOverrides($resellerId);
        return self::$overrideCache[$resellerId . ':' . $key];
    }

    public static function effective(int $resellerId, string $key): bool
    {
        $definition = self::definition($key);
        $cacheKey = $resellerId . ':' . $key;
        if (array_key_exists($cacheKey, self::$effectiveCache)) {
            return self::$effectiveCache[$cacheKey];
        }
        $global = self::globalValue($key);
        $globalEnabled = $global ?? (bool)$definition['default'];
        // Do not even read an override when Admin has globally disabled the key.
        if (!$globalEnabled) {
            return self::$effectiveCache[$cacheKey] = false;
        }
        $override = $resellerId > 0 ? self::overrideValue($resellerId, $key) : null;
        return self::$effectiveCache[$cacheKey] = self::evaluate($global, $override, (bool)$definition['default']);
    }

    public static function assertAllowed(int $resellerId, string $key): void
    {
        $definition = self::definition($key);
        if (!self::effective($resellerId, $key)) {
            throw new RuntimeException($definition['label'] . ($resellerId === 0 ? ' is disabled by Admin globally.' : ' is disabled by Admin for this reseller account.'));
        }
    }

    public static function globalValues(): array
    {
        $values = [];
        foreach (self::DEFINITIONS as $key => $definition) {
            $values[$key] = self::globalValue($key) ?? (bool)$definition['default'];
        }
        return $values;
    }

    public static function overrideValues(int $resellerId): array
    {
        self::loadOverrides($resellerId);
        $values = [];
        foreach (self::DEFINITIONS as $key => $_definition) {
            $value = self::$overrideCache[$resellerId . ':' . $key];
            if ($value !== null) $values[$key] = $value;
        }
        return $values;
    }

    public static function effectiveValues(int $resellerId): array
    {
        $values = [];
        foreach (self::DEFINITIONS as $key => $_definition) {
            $values[$key] = self::effective($resellerId, $key);
        }
        return $values;
    }

    public static function saveGlobal(string $key, bool $enabled, int $updatedBy): void
    {
        self::definition($key);
        $query = ORM::get_db()->prepare('INSERT INTO tbl_reseller_global_settings (setting_key, enabled, updated_by, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by), updated_at = NOW()');
        $query->execute([$key, $enabled ? 1 : 0, $updatedBy]);
        self::invalidate();
    }

    public static function saveOverride(int $resellerId, string $key, ?bool $enabled, int $updatedBy): void
    {
        self::definition($key);
        if ($resellerId <= 0) {
            throw new InvalidArgumentException('A valid reseller is required for a setting override.');
        }
        if ($enabled === null) {
            $query = ORM::get_db()->prepare('DELETE FROM tbl_reseller_setting_overrides WHERE reseller_id = ? AND setting_key = ?');
            $query->execute([$resellerId, $key]);
        } else {
            $query = ORM::get_db()->prepare('INSERT INTO tbl_reseller_setting_overrides (reseller_id, setting_key, enabled, updated_by, updated_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by), updated_at = NOW()');
            $query->execute([$resellerId, $key, $enabled ? 1 : 0, $updatedBy]);
        }
        self::invalidate();
    }

    public static function invalidate(): void
    {
        self::$globalCache = [];
        self::$overrideCache = [];
        self::$effectiveCache = [];
        self::$globalLoaded = false;
        self::$overrideLoaded = [];
    }
}
