<?php

/** Centralized global and per-reseller feature permissions. */
final class ResellerSettings
{
    private const DEFINITIONS = [
        'reseller_registration' => ['label' => 'Reseller Registration', 'default' => true, 'category' => 'Accounts & Security', 'description' => 'Allow Admin to create or attach new reseller accounts. This does not enable public self-registration.', 'availability' => 'active', 'admin_only' => true],
        'customer_creation' => ['label' => 'Customer Creation', 'default' => true, 'category' => 'Customer Management', 'description' => 'Allow resellers to create customer accounts.', 'availability' => 'active'],
        'customer_edit' => ['label' => 'Customer Edit', 'default' => true, 'category' => 'Customer Management', 'description' => 'Allow resellers to edit basic details of their own customers.', 'availability' => 'active'],
        'customer_delete' => ['label' => 'Customer Delete', 'default' => false, 'category' => 'Customer Management', 'description' => 'Allow reseller customer archive actions. Permanent deletion remains unavailable.', 'availability' => 'active'],
        'package_change' => ['label' => 'Package Change', 'default' => true, 'category' => 'Customer Management', 'description' => 'Allow resellers to apply Admin-assigned packages.', 'availability' => 'active'],
        'customer_recharge' => ['label' => 'Customer Recharge', 'default' => true, 'category' => 'Customer Management', 'description' => 'Allow resellers to recharge customers and extend service expiry.', 'availability' => 'active'],
        'wallet_topup' => ['label' => 'Wallet Top-up', 'default' => true, 'category' => 'Wallet & Payments', 'description' => 'Allow resellers to create wallet top-up requests.', 'availability' => 'active'],
        'send_money' => ['label' => 'Send Money', 'default' => false, 'category' => 'Wallet & Payments', 'description' => 'Allow resellers to transfer funds between their wallet and their own customers’ wallets.', 'availability' => 'active'],
        'payment_gateway' => ['label' => 'Payment Gateway', 'default' => true, 'category' => 'Wallet & Payments', 'description' => 'Allow reseller payment receiver configuration and customer payment intents.', 'availability' => 'active'],
        'sms_management' => ['label' => 'SMS Management', 'default' => true, 'category' => 'Messaging & Devices', 'description' => 'Allow reseller SMS gateway device credential management and SMS queue access.', 'availability' => 'active'],
        'sms_templates' => ['label' => 'SMS Templates', 'default' => true, 'category' => 'Messaging & Devices', 'description' => 'Allow resellers to manage their own SMS and WhatsApp templates.', 'availability' => 'active'],
        'customer_notification' => ['label' => 'Customer Notification', 'default' => true, 'category' => 'Messaging & Devices', 'description' => 'Allow reseller-triggered customer SMS, WhatsApp and email notifications.', 'availability' => 'active'],
        'android_device_name' => ['label' => 'Android Device Name', 'default' => true, 'category' => 'Messaging & Devices', 'description' => 'Allow Admin to set and rename registered Android SMS gateway device display names.', 'availability' => 'active', 'admin_only' => true],
        'two_fa_security' => ['label' => '2FA Security', 'default' => false, 'category' => 'Accounts & Security', 'description' => 'Allow reseller self-service authenticator enrollment and disablement when Admin policy permits.', 'availability' => 'active'],
        'reseller_profile' => ['label' => 'Reseller Profile', 'default' => true, 'category' => 'Accounts & Security', 'description' => 'Allow Admin to edit an existing reseller profile and its linked Agent account details.', 'availability' => 'active', 'admin_only' => true],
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
            $keys[] = ['key' => $key, 'label' => $definition['label'], 'default' => $definition['default'], 'category' => $definition['category'], 'description' => $definition['description'], 'availability' => $definition['availability'], 'admin_only' => !empty($definition['admin_only'])];
        }
        return $keys;
    }

    /** Admin UI groups use the same canonical definitions as server enforcement. */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::keys() as $setting) {
            $groups[$setting['category']][] = $setting;
        }
        $result = [];
        foreach ($groups as $name => $settings) $result[] = ['name' => $name, 'settings' => $settings];
        return $result;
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
                if (array_key_exists($row['setting_key'], self::DEFINITIONS) && empty(self::DEFINITIONS[$row['setting_key']]['admin_only'])) {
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
        $override = $resellerId > 0 && empty($definition['admin_only']) ? self::overrideValue($resellerId, $key) : null;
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
        foreach (self::DEFINITIONS as $key => $definition) {
            if (!empty($definition['admin_only'])) continue;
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

    /** Return the Admin boundary, stored override and final permission for every control. */
    public static function permissionStates(int $resellerId): array
    {
        $globals = self::globalValues();
        $overrides = self::overrideValues($resellerId);
        $states = [];
        foreach (self::DEFINITIONS as $key => $definition) {
            $globalEnabled = (bool)$globals[$key];
            $override = array_key_exists($key, $overrides) ? (bool)$overrides[$key] : null;
            $effective = self::evaluate($globalEnabled, $override, (bool)$definition['default']);
            $states[$key] = [
                'global_enabled' => $globalEnabled,
                'global_state' => $globalEnabled ? 'Allowed' : 'Disabled',
                'override_value' => $override,
                'override_state' => $override === null ? 'Inherited' : ($override ? 'Allowed' : 'Disabled'),
                'effective_enabled' => $effective,
                'effective_state' => $effective ? 'Allowed' : 'Disabled',
                'blocked_by_global' => !$globalEnabled && $override === true,
            ];
        }
        return $states;
    }

    public static function saveGlobal(string $key, bool $enabled, int $updatedBy): void
    {
        self::definition($key);
        if(!class_exists('ResellerAudit'))require_once __DIR__.'/ResellerAudit.php';if(!ResellerAudit::schemaReady())throw new RuntimeException('Reseller audit migration is required before changing permissions.');$db=ORM::get_db();$old=$db->prepare('SELECT enabled FROM tbl_reseller_global_settings WHERE setting_key=?');$old->execute([$key]);$previous=$old->fetchColumn();
        $query = ORM::get_db()->prepare('INSERT INTO tbl_reseller_global_settings (setting_key, enabled, updated_by, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by), updated_at = NOW()');
        $query->execute([$key, $enabled ? 1 : 0, $updatedBy]);
        ResellerAudit::record('permission.global_setting_changed',0,['setting'=>$key,'enabled'=>$previous===false?null:(bool)$previous],['setting'=>$key,'enabled'=>$enabled]);
        self::invalidate();
    }

    public static function saveOverride(int $resellerId, string $key, ?bool $enabled, int $updatedBy): void
    {
        $definition = self::definition($key);
        if (!empty($definition['admin_only'])) throw new RuntimeException('This is an Admin-only global control and cannot be overridden per reseller.');
        if(!class_exists('ResellerAudit'))require_once __DIR__.'/ResellerAudit.php';if(!ResellerAudit::schemaReady())throw new RuntimeException('Reseller audit migration is required before changing permissions.');$db=ORM::get_db();$old=$db->prepare('SELECT enabled FROM tbl_reseller_setting_overrides WHERE reseller_id=? AND setting_key=?');$old->execute([$resellerId,$key]);$previous=$old->fetchColumn();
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
        ResellerAudit::record('permission.reseller_override_changed',$resellerId,['setting'=>$key,'enabled'=>$previous===false?null:(bool)$previous],['setting'=>$key,'enabled'=>$enabled]);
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
