<?php
/** RouterOS v7 installer; private key remains on the MikroTik. */
final class ManagedVpnConfig
{
    public static function routerOsCommands(array $site, string $serverPublicKey, string $token, string $registerUrl, string $routerUsername, string $routerPassword): string
    {
        $siteId=(int)($site['site_id']??0); $iface='jm-vpn-site-'.$siteId; $wgPort=51821+$siteId;
        $lan=(string)($site['lan_cidr']??''); $vpn=(string)($site['vpn_address']??''); $customerId=(int)($site['customer_id']??0);
        if($customerId<1 || !preg_match('/^[A-Za-z0-9_.@+-]{1,32}$/D',$routerUsername) || !preg_match('/^[a-f0-9]{32}$/D',$routerPassword)) throw new InvalidArgumentException('Invalid RouterOS customer credentials.');
        if($siteId<1 || $wgPort>65535 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/D',$serverPublicKey) || !preg_match('/^[A-Za-z0-9_-]{40,60}$/D',$token)
            || strtolower((string)parse_url($registerUrl,PHP_URL_SCHEME))!=='https' || parse_url($registerUrl,PHP_URL_HOST)!=='160.236.59.73'
            || !preg_match('/^10\.201\.10\.(?:[2-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-4])$/D',$vpn)
            || !preg_match('/^(?:10|172\.(?:1[6-9]|2[0-9]|3[01])|192\.168)\.[0-9.]+\/(?:[0-9]|[12][0-9]|3[0-2])$/D',$lan)) throw new InvalidArgumentException('Invalid Managed VPN RouterOS configuration data.');

        $services=[
            'winbox'=>['name'=>'winbox','port'=>(int)($site['router_winbox_port']??28291),'enabled'=>(int)($site['enable_winbox']??1)===1],
            'ssh'=>['name'=>'ssh','port'=>(int)($site['router_ssh_port']??22),'enabled'=>(int)($site['enable_ssh']??0)===1],
            'api'=>['name'=>'api','port'=>(int)($site['router_api_port']??8728),'enabled'=>(int)($site['enable_api']??0)===1],
            'webfig_https'=>['name'=>'www-ssl','port'=>(int)($site['router_webfig_https_port']??443),'enabled'=>(int)($site['enable_webfig_https']??0)===1],
        ];
        foreach($services as $svc){if($svc['enabled']&&($svc['port']<1||$svc['port']>65535))throw new InvalidArgumentException('Enter a valid MikroTik port for every enabled service.');}
        $lines=[
            ':if ([:tonum [:pick [/system resource get version] 0 1]] < 7) do={ :error "RouterOS v7 is required for WireGuard" };',
            ':local siteId '.$siteId.';',
            ':local jmUserName "'.$routerUsername.'";',
            ':local jmUserId [/user find where name=$jmUserName];',
            ':if ([:len $jmUserId] = 0) do={ /user add name=$jmUserName group=full password="'.$routerPassword.'" comment="JM Broadband customer #'.$customerId.' site #'.$siteId.'" } else={ :if ([/user get $jmUserId comment] != "JM Broadband customer #'.$customerId.' site #'.$siteId.'") do={ :error "RouterOS username already exists; no account was changed" }; /user set $jmUserId group=full password="'.$routerPassword.'" comment="JM Broadband customer #'.$customerId.' site #'.$siteId.'" };',
            ':local ifaceName "'.$iface.'";',
            ':if ([:len [/interface wireguard find where name=$ifaceName]] = 0) do={ /interface wireguard add name=$ifaceName listen-port='.$wgPort.' };',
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
            '/ip firewall filter remove [find where comment~"JM Managed VPN site '.$siteId.' service "];',
            '/ip service set [find where name="www" and dynamic=no] disabled=yes;',
        ];
        $lines[]=':local rosVersion [/system resource get version]; :local rosMinor [:tonum [:pick $rosVersion 2 [:find $rosVersion "."]]];';
        foreach($services as $key=>$svc){
            $port=$svc['port']?:($key==='winbox'?28291:($key==='ssh'?22:($key==='api'?8728:443)));
            $enabled=($key==='winbox'||$svc['enabled'])?'no':'yes';
            $servicePath='/ip service set [find where name="'.$svc['name'].'" and dynamic=no] disabled='.$enabled.' port='.$port;
            if($key!=='winbox') {
                // RouterOS 7.24 renamed /ip service address to available-from.
                // Keep backward compatibility for RouterOS 7.0-7.23.
                $lines[]=':if ($rosMinor >= 24) do={ '.$servicePath.' available-from=10.201.10.1/32; } else={ '.$servicePath.' address=10.201.10.1/32; };';
            } else {
                $lines[]=$servicePath.';';
            }
            if($svc['enabled']){
                $comment='JM Managed VPN site '.$siteId.' service '.$key;
                $lines[]='/ip firewall filter add chain=input action=accept in-interface=$ifaceId src-address=10.201.10.1/32 protocol=tcp dst-port='.$port.' place-before=0 comment="'.$comment.'";';
            }
        }
        if($services['webfig_https']['enabled']){
            $ca='jm-vpn-ca-'.$siteId; $cert='jm-vpn-https-'.$siteId;
            $lines[]=':local caName "'.$ca.'"; :local certName "'.$cert.'";';
            $lines[]=':if ([:len [/certificate find where name=$caName]] = 0) do={ /certificate add name=$caName common-name="JM VPN CA '.$siteId.'" days-valid=3650 key-usage=key-cert-sign,crl-sign; /certificate sign $caName; :delay 5s; };';
            $lines[]=':if ([:len [/certificate find where name=$certName]] = 0) do={ /certificate add name=$certName common-name=160.236.59.73 subject-alt-name=IP:160.236.59.73 days-valid=825 key-usage=digital-signature,key-encipherment,tls-server; /certificate sign $certName ca=$caName; :delay 5s; };';
            $lines[]='/ip service set [find where name="www-ssl" and dynamic=no] certificate="'.$cert.'";';
        }
        $lines[]=':local payload ("{\\"site_id\\":" . $siteId . ",\\"token\\":\\"'.$token.'\\",\\"public_key\\":\\"" . $clientPub . "\\"}");';
        $lines[]=':local reg [/tool fetch url="'.$registerUrl.'" http-method=post http-header-field="Content-Type: application/json" http-data=$payload check-certificate=yes output=user as-value];';
        $lines[]=':local regData ($reg->"data");';
        $lines[]=':if ([:find $regData "QUEUED"] = nil) do={ :error "Panel registration failed. Generate a fresh command from the panel." };';
        $lines[]=':put "JM Managed VPN: public access settings applied; public-key registration queued.";';
        $publicPorts=[
            'winbox'=>(int)($site['public_winbox_port']??(31000+$siteId)),
            'ssh'=>(int)($site['public_ssh_port']??(32000+$siteId)),
            'api'=>(int)($site['public_api_port']??(33000+$siteId)),
            'webfig_https'=>(int)($site['public_webfig_https_port']??(34000+$siteId)),
        ];
        $lines[]=':put " ";';
        $lines[]=':put "=== JM Managed VPN Management Details ===";';
        $lines[]=':put "Public host: 160.236.59.73";';
        $lines[]=':put "RouterOS username: '.$routerUsername.'";';
        $lines[]=':put "VPN tunnel address: '.$vpn.'";';
        $lines[]=':put "Router LAN subnet: '.$lan.'";';
        $serviceLabels=['winbox'=>'Winbox','ssh'=>'SSH','api'=>'API','webfig_https'=>'HTTPS WebFig'];
        foreach($serviceLabels as $key=>$label){
            if($services[$key]['enabled']){
                $lines[]=':put "'.$label.': 160.236.59.73:'.$publicPorts[$key].' -> '.$vpn.':'.$services[$key]['port'].' (ON)";';
            }else{
                $lines[]=':put "'.$label.': OFF";';
            }
        }
        $lines[]=':put "Registration status: queued; check the JM Managed VPN dashboard for online status.";';
        return ":onerror err in={ ".implode(' ',$lines)." } do={ :put (\"JM Managed VPN FAILED: \" . \$err); };";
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
            '/ip firewall filter remove [find where comment~"JM Managed VPN site '.$siteId.' service "];',
            '/ip route remove [find where dst-address="10.201.10.1/32" and gateway=$ifaceName];',
            '/ip address remove [find where interface=$ifaceName];',
            '/interface wireguard remove [find where name=$ifaceName and dynamic=no];'
        ])."\n";
    }
}
