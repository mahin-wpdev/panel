<?php
/**
 * Builds copy-ready RouterOS v7 commands for one Managed VPN site.
 * Strings are assembled with single-quoted PHP literals so RouterOS variables
 * such as $ifaceName remain literal and cannot be interpolated by PHP.
 */
final class ManagedVpnConfig
{
    public static function routerOsCommands(array $site, string $privateKey, string $serverPublicKey): string
    {
        $siteId = (int)$site['site_id'];
        $iface = 'jm-vpn-site-' . $siteId;
        $port = 51821 + $siteId;
        $lan = (string)$site['lan_cidr'];
        $vpn = (string)$site['vpn_address'] . '/32';
        if ($siteId < 1 || $port > 65535 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/D', $privateKey) || !preg_match('/^[A-Za-z0-9+\/]{43}=$/D', $serverPublicKey)) {
            throw new InvalidArgumentException('Invalid Managed VPN RouterOS configuration data.');
        }
        $lines = [
            ':if ([:tonum [:pick [/system resource get version] 0 1]] < 7) do={ :error "RouterOS v7 is required for WireGuard" };',
            ':local ifaceName "' . $iface . '";',
            ':local ifaceId [/interface wireguard find where name=$ifaceName];',
            ':if ([:len $ifaceId] = 0) do={ /interface wireguard add name=$ifaceName listen-port=' . $port . ' private-key="' . $privateKey . '" } else={ /interface wireguard set $ifaceId listen-port=' . $port . ' private-key="' . $privateKey . '" };',
            ':local addrId [/ip address find where interface=$ifaceName and address="' . $vpn . '"];',
            ':if ([:len $addrId] = 0) do={ /ip address add address="' . $vpn . '" interface=$ifaceName };',
            ':local peerId [/interface wireguard peers find where interface=$ifaceName and public-key="' . $serverPublicKey . '"];',
            ':if ([:len $peerId] = 0) do={ /interface wireguard peers add interface=$ifaceName public-key="' . $serverPublicKey . '" endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s } else={ /interface wireguard peers set $peerId endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s };',
            ':local routeId [/ip route find where dst-address="10.201.10.1/32" and gateway=$ifaceName];',
            ':if ([:len $routeId] = 0) do={ /ip route add dst-address=10.201.10.1/32 gateway=$ifaceName };',
            ':local fwIn [/ip firewall filter find where comment="JM Managed VPN site ' . $siteId . ' inbound"];',
            ':if ([:len $fwIn] = 0) do={ /ip firewall filter add chain=forward action=accept in-interface=$ifaceName src-address=10.201.10.1 dst-address="' . $lan . '" place-before=0 comment="JM Managed VPN site ' . $siteId . ' inbound" } else={ /ip firewall filter set $fwIn in-interface=$ifaceName src-address=10.201.10.1 dst-address="' . $lan . '" };',
            ':local fwOut [/ip firewall filter find where comment="JM Managed VPN site ' . $siteId . ' outbound"];',
            ':if ([:len $fwOut] = 0) do={ /ip firewall filter add chain=forward action=accept out-interface=$ifaceName src-address="' . $lan . '" dst-address=10.201.10.1 place-before=0 comment="JM Managed VPN site ' . $siteId . ' outbound" } else={ /ip firewall filter set $fwOut out-interface=$ifaceName src-address="' . $lan . '" dst-address=10.201.10.1 };'
        ];
        return implode("\n", $lines) . "\n";
    }

    public static function cleanupCommands(int $siteId): string
    {
        if ($siteId < 1) throw new InvalidArgumentException('Invalid VPN site ID.');
        $iface = 'jm-vpn-site-' . $siteId;
        $lines = [
            ':local ifaceName "' . $iface . '";',
            '/ip firewall filter remove [find where comment="JM Managed VPN site ' . $siteId . ' inbound"];',
            '/ip firewall filter remove [find where comment="JM Managed VPN site ' . $siteId . ' outbound"];',
            '/ip route remove [find where dst-address="10.201.10.1/32" and gateway=$ifaceName];',
            '/ip address remove [find where interface=$ifaceName];',
            '/interface wireguard remove [find where name=$ifaceName];'
        ];
        return implode("\n", $lines) . "\n";
    }
}
