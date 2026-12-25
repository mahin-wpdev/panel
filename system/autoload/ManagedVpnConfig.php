<?php
/** RouterOS v7 installer; private key remains on the MikroTik. */
final class ManagedVpnConfig
{
    public static function routerOsCommands(array $site, string $serverPublicKey, string $token, string $registerUrl, string $routerUsername, string $routerPassword): string
    {
        $siteId=(int)($site['site_id']??0); $iface='jm-vpn-site-'.$siteId; $port=51821+$siteId;
        $lan=(string)($site['lan_cidr']??''); $vpn=(string)($site['vpn_address']??'');
        $customerId=(int)($site['customer_id']??0);
        if($customerId<1 || !preg_match('/^[A-Za-z0-9_.@+-]{1,32}$/D',$routerUsername) || !preg_match('/^[a-f0-9]{32}$/D',$routerPassword)) throw new InvalidArgumentException('Invalid RouterOS customer credentials.');
        if($siteId<1 || $port>65535 || !preg_match('/^[A-Za-z0-9+\\/]{43}=$/D',$serverPublicKey)
            || !preg_match('/^[A-Za-z0-9_-]{40,60}$/D',$token)
            || strtolower((string)parse_url($registerUrl,PHP_URL_SCHEME))!=='https'
            || parse_url($registerUrl,PHP_URL_HOST)!=='160.236.59.73'
            || !preg_match('/^10\\.201\\.10\\.(?:[1-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-4])$/D',$vpn)
            || !preg_match('/^(?:10|172\\.(?:1[6-9]|2[0-9]|3[01])|192\\.168)\\.[0-9.]+\\/(?:[0-9]|[12][0-9]|3[0-2])$/D',$lan)) {
            throw new InvalidArgumentException('Invalid Managed VPN RouterOS configuration data.');
        }
        $lines=[
            ':if ([:tonum [:pick [/system resource get version] 0 1]] < 7) do={ :error "RouterOS v7 is required for WireGuard" };',
            ':local siteId '.$siteId.';',
            ':local jmUserName "'.$routerUsername.'";',
            ':local jmUserId [/user find where name=$jmUserName];',
            ':if ([:len $jmUserId] = 0) do={ /user add name=$jmUserName group=full password="'.$routerPassword.'" comment="JM Broadband customer #'.$customerId.' site #'.$siteId.'" } else={ :if ([/user get $jmUserId comment] != "JM Broadband customer #'.$customerId.' site #'.$siteId.'") do={ :error "RouterOS username already exists; no account was changed" }; /user set $jmUserId group=full password="'.$routerPassword.'" comment="JM Broadband customer #'.$customerId.' site #'.$siteId.'" };',
            ':local ifaceName "'.$iface.'";',
            ':if ([:len [/interface wireguard find where name=$ifaceName]] = 0) do={ /interface wireguard add name=$ifaceName listen-port='.$port.' };',
            ':local ifaceId [/interface wireguard find where name=$ifaceName];',
            ':local clientPub [/interface wireguard get $ifaceId public-key];',
            ':if ([:len $clientPub] != 44) do={ :error "Could not read WireGuard public key" };',
            ':local addrId [/ip address find where interface=$ifaceId and address="'.$vpn.'/32"];',
            ':if ([:len $addrId] = 0) do={ /ip address add address="'.$vpn.'/32" interface=$ifaceId };',
            ':local peerId [/interface wireguard peers find where interface=$ifaceId and public-key="'.$serverPublicKey.'"];',
            ':if ([:len $peerId] = 0) do={ /interface wireguard peers add interface=$ifaceId public-key="'.$serverPublicKey.'" endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s } else={ /interface wireguard peers set $peerId endpoint-address=160.236.59.73 endpoint-port=51821 allowed-address=10.201.10.1/32 persistent-keepalive=25s };',
            ':local routeId [/ip route find where dst-address="10.201.10.1/32" and gateway=$ifaceName];',
            ':if ([:len $routeId] = 0) do={ /ip route add dst-address=10.201.10.1/32 gateway=$ifaceName comment="JM Managed VPN site '.$siteId.'" };',
            ':local fwIn [/ip firewall filter find where comment="JM Managed VPN site '.$siteId.' inbound"];',
            ':if ([:len $fwIn] = 0) do={ /ip firewall filter add chain=forward action=accept in-interface=$ifaceId src-address=10.201.10.1 dst-address="'.$lan.'" place-before=0 comment="JM Managed VPN site '.$siteId.' inbound" };',
            ':local fwOut [/ip firewall filter find where comment="JM Managed VPN site '.$siteId.' outbound"];',
            ':if ([:len $fwOut] = 0) do={ /ip firewall filter add chain=forward action=accept out-interface=$ifaceId src-address="'.$lan.'" dst-address=10.201.10.1 place-before=0 comment="JM Managed VPN site '.$siteId.' outbound" };',
            ':local payload ("{\\"site_id\\":" . $siteId . ",\\"token\\":\\"'.$token.'\\",\\"public_key\\":\\"" . $clientPub . "\\"}");',
            ':local reg [/tool fetch url="'.$registerUrl.'" http-method=post http-header-field="Content-Type: application/json" http-data=$payload check-certificate=yes output=user as-value];',
            ':local regData ($reg->"data");',
            ':if ([:find $regData "QUEUED"] = nil) do={ :error "Panel registration failed. Generate a fresh command from the panel." };',
            ':put "JM Managed VPN: public key registered. Server activation will complete automatically."'
        ];
        return ":onerror err in={ ".implode(" ",$lines)." } do={ :put \"JM Managed VPN FAILED. Check the preceding RouterOS error.\" };";
    }

    /** Create stable per-customer RouterOS credentials once; the password is stored encrypted. */
    public static function ensureRouterCredentials(PDO $db, int $siteId, string $customerUsername): array
    {
        $username=trim($customerUsername);
        if($siteId<1 || !preg_match('/^[A-Za-z0-9_.@+-]{1,32}$/D',$username)) throw new InvalidArgumentException('Customer username is not valid for a RouterOS account (1–32 letters, numbers, dot, underscore, @, + or -).');
        $started=!$db->inTransaction();
        if($started) $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT customer_id,routeros_username,routeros_password_ciphertext,routeros_password_nonce FROM tbl_managed_vpn_sites WHERE id=? FOR UPDATE');
            $q->execute([$siteId]); $row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row) throw new RuntimeException('VPN router site not found.');
            if(empty($row['routeros_username']) || empty($row['routeros_password_ciphertext']) || empty($row['routeros_password_nonce'])) {
                $password=bin2hex(random_bytes(16));
                $encrypted=ManagedVpnCrypto::encrypt($password);
                $q=$db->prepare('UPDATE tbl_managed_vpn_sites SET routeros_username=?,routeros_password_ciphertext=?,routeros_password_nonce=?,updated_at=NOW() WHERE id=?');
                $q->execute([$username,$encrypted['ciphertext'],$encrypted['nonce'],$siteId]);
            } else {
                $username=(string)$row['routeros_username'];
                $password=ManagedVpnCrypto::decrypt($row['routeros_password_ciphertext'],$row['routeros_password_nonce']);
            }
            if($started) $db->commit();
            return ['username'=>$username,'password'=>$password,'customer_id'=>(int)$row['customer_id']];
        } catch(Throwable $e) {
            if($started && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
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
