<?php
/**
 * IPv4 LAN validation for Managed Remote Access VPN.
 * No router changes are performed by this class.
 */
final class ManagedVpnNetwork
{
    private const PRIVATE_RANGES = [
        ['10.0.0.0', 8],
        ['172.16.0.0', 12],
        ['192.168.0.0', 16],
    ];

    /**
     * Validate a canonical private IPv4 network and reject all reserved/overlapping ranges.
     * $existingCidrs should contain only confirmed local/overlay networks.
     */
    public static function validateCustomerLan(string $cidr, array $existingCidrs = []): array
    {
        $network = self::parseCidr($cidr);
        if ($network['prefix'] < 16 || $network['prefix'] > 30) {
            throw new InvalidArgumentException('LAN subnet must be between /16 and /30.');
        }

        $private = false;
        foreach (self::PRIVATE_RANGES as [$base, $prefix]) {
            if (self::contains(self::parseCidr($base . '/' . $prefix), $network)) {
                $private = true;
                break;
            }
        }
        if (!$private) {
            throw new InvalidArgumentException('Customer LAN must use an RFC1918 private IPv4 range.');
        }

        $reserved = [
            '10.10.10.0/24', // Current core-router LAN; never export as a customer site.
            '10.200.0.0/16', // Existing WireGuard management overlay.
            '10.201.0.0/16', // Managed VPN server and test-router overlay.
        ];
        foreach (array_merge($reserved, $existingCidrs) as $other) {
            if (!is_string($other) || trim($other) === '') continue;
            $parsed = self::parseCidr($other);
            if (self::overlaps($network, $parsed)) {
                throw new InvalidArgumentException('LAN subnet overlaps a reserved or already assigned network: ' . $other);
            }
        }

        return [
            'cidr' => $network['canonical'],
            'network' => long2ip($network['network']),
            'broadcast' => long2ip($network['broadcast']),
            'prefix' => $network['prefix'],
            'usable_hosts' => max(0, $network['size'] - 2),
        ];
    }

    public static function parseCidr(string $cidr): array
    {
        $cidr = trim($cidr);
        if (!preg_match('/^((?:\d{1,3}\.){3}\d{1,3})\/(\d{1,2})$/', $cidr, $m)) {
            throw new InvalidArgumentException('Invalid IPv4 CIDR: ' . $cidr);
        }
        $ip = filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
        $prefix = (int)$m[2];
        if ($ip === false || $prefix < 0 || $prefix > 32) {
            throw new InvalidArgumentException('Invalid IPv4 CIDR: ' . $cidr);
        }
        $ipLong = (int)sprintf('%u', ip2long($ip));
        $size = (int)(2 ** (32 - $prefix));
        $mask = $prefix === 0 ? 0 : (int)(0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;
        $network = $ipLong & $mask;
        if ($network !== $ipLong) {
            throw new InvalidArgumentException('Use the canonical network address, e.g. 192.168.88.0/24.');
        }
        return [
            'network' => $network,
            'broadcast' => $network + $size - 1,
            'size' => $size,
            'prefix' => $prefix,
            'canonical' => long2ip($network) . '/' . $prefix,
        ];
    }

    private static function overlaps(array $a, array $b): bool
    {
        return $a['network'] <= $b['broadcast'] && $b['network'] <= $a['broadcast'];
    }

    private static function contains(array $parent, array $child): bool
    {
        return $parent['network'] <= $child['network'] && $parent['broadcast'] >= $child['broadcast'];
    }
}
