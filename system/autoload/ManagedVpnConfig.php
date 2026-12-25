<?php
/** RouterOS v7 installer; private key remains on the MikroTik. */
final class ManagedVpnConfig
{
    public static function routerOsCommands(array $site, string $serverPublicKey, string $token, string $registerUrl): string
    {
        $siteId=(int)($site['site_id']??0); $iface='jm-vpn-site-'.$siteId; $port=51821+$siteId;
        $lan=(string)($site['lan_cidr']??''); $vpn=(string)($site['vpn_address']??'');
        if($siteId<1 || $port>65535 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/D',$serverPublicKey)
            || !preg_match('/^[A-Za-z0-9_-]{40,60}$/D',$token)
            || strtolower((string)parse_url($registerUrl,PHP_URL_SCHEME))!=='https'
            || parse_url($registerUrl,PHP_URL_HOST)!=='160.236.59.73'
            || !preg_match('/^10\.201\.10\.(?:[1-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-4])$/D',$vpn)
            || !preg_match('/^(?:10|172\.(?:1[6-9]|2[0-9]|3[01])|192\.168)\.[0-9.]+\/(?:[0-9]|[12][0-9]|3[0-2])$/D',$lan)) {
            throw new InvalidArgumentException('Invalid Managed VPN RouterOS configuration data.');
        }
        $lines=[
            ':if ([:tonum [:pick [/system resource get version] 0 1]] < 7) do={ :error "RouterOS v7 is required for WireGuard" };',
            ':local siteId '.$siteId.';',
            ':local ifaceName "'.$iface.'";',
            ':local ifaceId [/interface wireguard find where name=$ifaceName];',
            ':if ([:len $ifaceId] = 0) do={ /interface wireguard add name=$ifaceName listen-port='.$port.' };',
            ':set ifaceId [/interface wireguard find where name=$ifaceName];',
            ':local clientPub [/interface wireguard get $ifaceId public-key];',
            ':if ([:len $clientPub] != 44) do={ :error "Could not read WireGuard public key" };',
            ':local addrId [/ip address find where interface=$ifaceId and address="'.$vpn.'/32"];',
            ':if ([:len $addrId] = 0) do={ /ip address add address="'.$vpn.'/32" interface=$ifaceId };',
            ':local peerId [/interface wireguard peers find where interface=$ifaceId and public-key="'.$serverPublicKey.'"];',
            ':if ([:len $peerId] = 0) do={ /interface wireguard peers add interface=$ifaceId public-key="'.$serverPublicKey.'" endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s } else={ /interface wireguard peers set $peerId endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s };',
            ':local routeId [/ip route find where dst-address="10.201.10.1/32" and gateway=$ifaceId];',
            ':if ([:len $routeId] = 0) do={ /ip route add dst-address=10.201.10.1/32 gateway=$ifaceId comment="JM Managed VPN site '.$siteId.'" };',
            ':local fwIn [/ip firewall filter find where comment="JM Managed VPN site '.$siteId.' inbound"];',
            ':if ([:len $fwIn] = 0) do={ /ip firewall filter add chain=forward action=accept in-interface=$ifaceId src-address=10.201.10.1 dst-address="'.$lan.'" place-before=0 comment="JM Managed VPN site '.$siteId.' inbound" };',
            ':local fwOut [/ip firewall filter find where comment="JM Managed VPN site '.$siteId.' outbound"];',
            ':if ([:len $fwOut] = 0) do={ /ip firewall filter add chain=forward action=accept out-interface=$ifaceId src-address="'.$lan.'" dst-address=10.201.10.1 place-before=0 comment="JM Managed VPN site '.$siteId.' outbound" };',
            ':local payload ("{\"site_id\":" . $siteId . ",\"token\":\"' . $token . '\",\"public_key\":\"" . $clientPub . "\"}");',
            ':local reg [/tool fetch url="'.$registerUrl.'" http-method=post http-header-field="Content-Type: application/json" http-data=$payload check-certificate=yes output=user as-value];',
            ':local regData ($reg->"data");',
            ':if ([:find $regData "QUEUED"] = nil) do={ :error "Panel registration failed. Generate a fresh command from the panel." };',
            ':put "JM Managed VPN: public key registered. Server activation will complete automatically."'
        ];
        return ":do { ".implode(" ",$lines)." } on-error={ :put \"JM Managed VPN FAILED. Send the complete terminal output to support.\" };";
    }
    public static function cleanupCommands(int $siteId): string
    {
        if($siteId<1) throw new InvalidArgumentException('Invalid Managed VPN site ID.');
        $iface='jm-vpn-site-'.$siteId;
        return implode("\n",[
            ':local ifaceName "'.$iface.'";',
            '/ip firewall filter remove [find where comment="JM Managed VPN site '.$siteId.' inbound"];',
            '/ip firewall filter remove [find where comment="JM Managed VPN site '.$siteId.' outbound"];',
            '/ip route remove [find where dst-address="10.201.10.1/32" and gateway=$ifaceName];',
            '/ip address remove [find where interface=$ifaceName];',
            '/interface wireguard remove [find where name=$ifaceName];'
        ])."\n";
    }
}
