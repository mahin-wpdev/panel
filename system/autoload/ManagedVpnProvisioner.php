<?php
/**
 * Idempotent site peer provisioner for the dedicated wg-mgmt interface only.
 * It never reads, changes, or saves wg0.
 */
final class ManagedVpnProvisioner
{
    private const IFACE = 'wg-mgmt';
    private const WG = '/usr/bin/wg';
    private const WG_QUICK = '/usr/bin/wg-quick';
    private const LOCK = '/run/lock/jm-managed-vpn-provision.lock';
    private const ROUTER_ID = 69;

    public static function provisionApprovedSite(int $requestId): array
    {
        if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Provisioning must run from the root CLI worker.');
        }
        $lock = fopen(self::LOCK, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('Another Managed VPN provisioning operation is running.');
        }
        $db = ORM::get_db();
        $siteId = 0;
        $publicKey = '';
        $peerAdded = false;
        $publicWinboxPort = 0;
        try {
            self::assertInterface();
            $db->beginTransaction();
            $q = $db->prepare("SELECT r.*,s.id subscription_id,s.status subscription_status,s.billing_status,s.amount,s.expires_at,COALESCE(NULLIF(s.router_limit,0),p.site_limit) router_limit,p.device_limit,p.validity_days
                FROM tbl_managed_vpn_site_requests r
                JOIN tbl_managed_vpn_subscriptions s ON s.id=COALESCE(NULLIF(r.subscription_id,0),(SELECT s2.id FROM tbl_managed_vpn_subscriptions s2 WHERE s2.customer_id=r.customer_id AND s2.status='active' ORDER BY s2.id DESC LIMIT 1)) AND s.status='active'
                JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id
                WHERE r.id=? AND r.status='approved' AND s.expires_at>NOW()
                LIMIT 1 FOR UPDATE");
            $q->execute([$requestId]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Approved request with an active subscription was not found.');
            if ((float)$row['amount'] > 0 && !in_array($row['billing_status'], ['paid','settled'], true)) {
                throw new RuntimeException('Paid subscription is not settled.');
            }
            if ((float)$row['amount'] === 0.0 && $row['billing_status'] !== 'not_required') {
                throw new RuntimeException('Free pilot billing state is not marked not_required.');
            }
            $q = $db->prepare("SELECT id FROM tbl_managed_vpn_sites WHERE customer_id=? AND subscription_id=? AND lan_cidr=? AND status NOT IN ('revoked','expired','failed') AND provisioning_state NOT IN ('failed','revoked') LIMIT 1");
            $q->execute([(int)$row['customer_id'],(int)$row['subscription_id'],(string)$row['lan_cidr']]);
            if ($existingSite = $q->fetchColumn()) {
                $db->commit();
                return ['site_id'=>(int)$existingSite,'existing'=>true,'state'=>'already_exists'];
            }
            $q = $db->prepare("SELECT COUNT(*) FROM tbl_managed_vpn_sites WHERE subscription_id=? AND status NOT IN ('revoked','expired','failed')");
            $q->execute([(int)$row['subscription_id']]);
            if ((int)$q->fetchColumn() >= (int)$row['router_limit']) throw new RuntimeException('Subscription router entitlement limit reached.');
            $q = $db->prepare("SELECT lan_cidr FROM tbl_managed_vpn_sites WHERE status NOT IN ('revoked','expired','failed')");
            $q->execute();
            $existingCidrs = array_column($q->fetchAll(PDO::FETCH_ASSOC), 'lan_cidr');
            $valid = ManagedVpnNetwork::validateCustomerLan((string)$row['lan_cidr'], $existingCidrs);
            self::assertNoLiveLanOverlap($valid['cidr']);
            $keys = self::generateKeypair();
            $publicKey = $keys['public'];
            $vpnAddress = self::allocateAddress($db);
            $encrypted = ManagedVpnCrypto::encrypt($keys['private']);
            $operationKey = bin2hex(random_bytes(16));
            $q = $db->prepare("INSERT INTO tbl_managed_vpn_sites
                (customer_id,reseller_id,subscription_id,router_id,name,lan_cidr,virtual_cidr,vpn_address,wg_interface,peer_public_key,private_key_ciphertext,private_key_nonce,status,provisioning_state,operation_key,created_by_type,created_by_id)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,'provisioning',?,?,?)");
            $q->execute([
                (int)$row['customer_id'],(int)$row['reseller_id'],(int)$row['subscription_id'],self::ROUTER_ID,
                (string)$row['site_name'],$valid['cidr'],$vpnAddress.'/32',$vpnAddress,self::IFACE,$publicKey,
                $encrypted['ciphertext'],$encrypted['nonce'],'pending',$operationKey,(string)$row['requested_by_type'],(int)$row['requested_by_id']
            ]);
            $siteId = (int)$db->lastInsertId();
            $db->commit();

            $add = self::run([self::WG,'set',self::IFACE,'peer',$publicKey,'allowed-ips',$vpnAddress.'/32,'.$valid['cidr']],15);
            if ($add['code'] !== 0) throw new RuntimeException('wg set failed: '.self::safeError($add['err']));
            $peerAdded = true;
            $save = self::run([self::WG_QUICK,'save',self::IFACE],20);
            if ($save['code'] !== 0) throw new RuntimeException('wg-quick save failed: '.self::safeError($save['err']));
            self::ensureSiteSnat($valid['cidr'],$siteId);
            require_once __DIR__ . '/ManagedVpnPublicAccess.php';
            $publicWinboxPort = ManagedVpnPublicAccess::enable($db, $siteId, $vpnAddress);
            $db->beginTransaction();
            $q = $db->prepare("UPDATE tbl_managed_vpn_sites SET status='active',provisioning_state='provisioned',provisioned_at=NOW(),provisioning_error=NULL,updated_at=NOW() WHERE id=? AND operation_key=? AND provisioning_state='provisioning'");
            $q->execute([$siteId,$operationKey]);
            if ($q->rowCount() !== 1) throw new RuntimeException('Site state changed during provisioning.');
            self::event($db,$siteId,(int)$row['customer_id'],(int)$row['reseller_id'],'peer_provisioned','WireGuard peer provisioned on wg-mgmt; RouterOS import is still pending.');
            $db->commit();
            sodium_memzero($keys['private']);
            return ['site_id'=>$siteId,'vpn_address'=>$vpnAddress,'lan_cidr'=>$valid['cidr'],'public_winbox_port'=>$publicWinboxPort,'public_key'=>$publicKey,'state'=>'provisioned','router_config'=>'pending'];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($siteId > 0) {
                try {
                    require_once __DIR__ . '/ManagedVpnPublicAccess.php';
                    $cleanup = $db->prepare('SELECT * FROM tbl_managed_vpn_sites WHERE id=?');
                    $cleanup->execute([$siteId]);
                    if ($failedSite = $cleanup->fetch(PDO::FETCH_ASSOC)) ManagedVpnPublicAccess::disable($failedSite);
                } catch (Throwable $cleanupError) {
                    error_log('Managed VPN public Winbox rollback failed for site '.$siteId.': '.$cleanupError->getMessage());
                }
            }
            if ($peerAdded && $publicKey !== '') {
                self::run([self::WG,'set',self::IFACE,'peer',$publicKey,'remove'],15);
                self::run([self::WG_QUICK,'save',self::IFACE],20);
            }
            if ($siteId > 0) {
                $q = $db->prepare("UPDATE tbl_managed_vpn_sites SET status='failed',provisioning_state='failed',provisioning_error=?,updated_at=NOW() WHERE id=?");
                $q->execute([substr($e->getMessage(),0,500),$siteId]);
            }
            throw $e;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Activate RouterOS-generated public keys submitted through the one-time API.
     * Runs only in the root worker and touches wg-mgmt only.
     */
    public static function activatePendingRouterKeys(PDO $db): array
    {
        if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Router key activation must run from the root CLI worker.');
        }
        $q = $db->query("SELECT id,customer_id,reseller_id,vpn_address,lan_cidr,peer_public_key,pending_public_key FROM tbl_managed_vpn_sites WHERE wg_interface='wg-mgmt' AND status='active' AND provisioning_state='provisioned' AND pending_public_key IS NOT NULL ORDER BY id ASC LIMIT 20");
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $activated = 0; $failed = 0;
        foreach ($rows as $site) {
            $siteId = (int)$site['id'];
            $oldKey = (string)$site['peer_public_key'];
            $newKey = trim((string)$site['pending_public_key']);
            $vpn = (string)$site['vpn_address'] . '/32';
            $lan = (string)$site['lan_cidr'];
            if (!preg_match('/^[A-Za-z0-9+\\/]{43}=$/D', $newKey)) { $failed++; continue; }
            $remove = self::run([self::WG,'set',self::IFACE,'peer',$oldKey,'remove'],15);
            if ($remove['code'] !== 0 && stripos($remove['err'], 'not found') === false) { $failed++; continue; }
            $add = self::run([self::WG,'set',self::IFACE,'peer',$newKey,'allowed-ips',$vpn.','.$lan],15);
            if ($add['code'] !== 0) {
                self::run([self::WG,'set',self::IFACE,'peer',$oldKey,'allowed-ips',$vpn.','.$lan],15);
                self::run([self::WG_QUICK,'save',self::IFACE],20);
                $failed++; continue;
            }
            $save = self::run([self::WG_QUICK,'save',self::IFACE],20);
            if ($save['code'] !== 0) {
                self::run([self::WG,'set',self::IFACE,'peer',$newKey,'remove'],15);
                self::run([self::WG,'set',self::IFACE,'peer',$oldKey,'allowed-ips',$vpn.','.$lan],15);
                self::run([self::WG_QUICK,'save',self::IFACE],20);
                $failed++; continue;
            }
            try {
                $db->beginTransaction();
                $u = $db->prepare("UPDATE tbl_managed_vpn_sites SET peer_public_key=?,pending_public_key=NULL,updated_at=NOW() WHERE id=? AND pending_public_key=? AND status='active' AND provisioning_state='provisioned'");
                $u->execute([$newKey,$siteId,$newKey]);
                if ($u->rowCount() !== 1) throw new RuntimeException('Pending router key changed before activation commit.');
                self::event($db,$siteId,(int)$site['customer_id'],(int)$site['reseller_id'],'router_peer_activated','MikroTik-generated public key activated on wg-mgmt.');
                $db->commit();
                $activated++;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                self::run([self::WG,'set',self::IFACE,'peer',$newKey,'remove'],15);
                self::run([self::WG,'set',self::IFACE,'peer',$oldKey,'allowed-ips',$vpn.','.$lan],15);
                self::run([self::WG_QUICK,'save',self::IFACE],20);
                $failed++;
                error_log('Managed VPN router peer activation failed for site '.$siteId.': '.self::safeError($e->getMessage()));
            }
        }
        return ['pending'=>count($rows),'activated'=>$activated,'failed'=>$failed];
    }

    /**
     * Restore previously expired peers after an expired subscription is renewed.
     * Root CLI only; strictly limited to wg-mgmt and the stored site identity.
     */
    public static function restoreRenewedSites(PDO $db,int $limit=100): array
    {
        if (PHP_SAPI !== 'cli' || !function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            throw new RuntimeException('Managed VPN peer restoration must run from the root CLI worker.');
        }
        $limit=max(1,min(500,$limit));
        $lock=fopen(self::LOCK,'c');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if(is_resource($lock))fclose($lock);return ['locked'=>true,'checked'=>0,'restored'=>0,'errors'=>0];}
        $stats=['locked'=>false,'checked'=>0,'restored'=>0,'errors'=>0];
        try{
            self::assertInterface();
            $q=$db->query("SELECT s.* FROM tbl_managed_vpn_sites s
                JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id
                WHERE s.wg_interface='wg-mgmt' AND s.status IN ('expired','revoked')
                  AND s.provisioning_state='revoked' AND sub.status='active' AND sub.expires_at>NOW()
                ORDER BY s.id ASC LIMIT ".$limit);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $site){
                $stats['checked']++;$id=(int)$site['id'];$key=(string)$site['peer_public_key'];
                try{
                    if(!preg_match('/^[A-Za-z0-9+\/]{43}=$/D',$key))throw new RuntimeException('Stored peer public key is invalid.');
                    $vpn=(string)$site['vpn_address'];$lan=(string)$site['lan_cidr'];
                    if(!filter_var($vpn,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))throw new RuntimeException('Stored VPN address is invalid.');
                    $present=self::run([self::WG,'show',self::IFACE,'allowed-ips'],10);
                    if($present['code']!==0)throw new RuntimeException('Could not inspect wg-mgmt peers.');
                    $exists=false;$existingAllowed='';
                    foreach(preg_split('/\r?\n/',trim($present['out']))?:[] as $line){$parts=preg_split('/\s+/',trim($line),2);if(count($parts)===2&&$parts[0]===$key){$exists=true;$existingAllowed=str_replace(' ','',trim($parts[1]));break;}}
                    $expectedAllowed=$vpn.'/32,'.$lan;
                    if($exists){
                        if($existingAllowed!==$expectedAllowed)throw new RuntimeException('Existing peer routes differ from the saved site configuration; manual review required.');
                    }else{
                        self::assertNoLiveLanOverlap($lan);
                        $add=self::run([self::WG,'set',self::IFACE,'peer',$key,'allowed-ips',$expectedAllowed],15);
                        if($add['code']!==0)throw new RuntimeException('Could not restore WireGuard peer: '.self::safeError($add['err']));
                        $save=self::run([self::WG_QUICK,'save',self::IFACE],20);
                        if($save['code']!==0){self::run([self::WG,'set',self::IFACE,'peer',$key,'remove'],15);throw new RuntimeException('Could not persist restored WireGuard peer.');}
                    }
                    self::ensureSiteSnat($lan,$id);
                    require_once __DIR__.'/ManagedVpnPublicAccess.php';
                    ManagedVpnPublicAccess::enable($db,$id,$vpn);
                    $db->beginTransaction();
                    $u=$db->prepare("UPDATE tbl_managed_vpn_sites SET status='active',provisioning_state='provisioned',revoked_at=NULL,provisioning_error=NULL,updated_at=NOW() WHERE id=? AND wg_interface='wg-mgmt' AND provisioning_state='revoked' AND EXISTS(SELECT 1 FROM tbl_managed_vpn_subscriptions sub WHERE sub.id=tbl_managed_vpn_sites.subscription_id AND sub.status='active' AND sub.expires_at>NOW())");
                    $u->execute([$id]);
                    if($u->rowCount()!==1)throw new RuntimeException('Site state changed before restoration commit.');
                    self::event($db,$id,(int)$site['customer_id'],(int)$site['reseller_id'],'peer_restored_after_renewal','Previously expired WireGuard peer restored after successful subscription renewal.');
                    $db->commit();$stats['restored']++;
                }catch(Throwable $e){
                    if($db->inTransaction())$db->rollBack();
                    $stats['errors']++;error_log('[Managed VPN peer restore] site #'.$id.': '.$e->getMessage());
                }
            }
        }finally{flock($lock,LOCK_UN);fclose($lock);}
        return $stats;
    }

    private static function ensureSiteSnat(string $lanCidr,int $siteId): void
    {
        $config='/etc/nftables.conf';
        $rule='oifname "wg-mgmt" ip saddr 10.201.0.0/16 ip daddr '.$lanCidr.' snat to 10.201.10.1';
        $contents=@file_get_contents($config);
        if(!is_string($contents) || strpos($contents,'chain postrouting {')===false) throw new RuntimeException('nftables postrouting configuration is unavailable.');
        $backup=$config.'.pre-jm-managed-vpn-site-'.$siteId;
        $changed=false;
        if(strpos($contents,$rule)===false){
            if(!is_file($backup) && !@copy($config,$backup)) throw new RuntimeException('Could not back up nftables configuration.');
            $start=strpos($contents,'chain postrouting {');
            $close=strpos($contents,"\n    }",$start);
            if($close===false) throw new RuntimeException('Could not locate nftables postrouting chain end.');
            $updated=substr_replace($contents,"\n        ".$rule,$close,0);
            if(file_put_contents($config,$updated,LOCK_EX)===false) throw new RuntimeException('Could not persist site SNAT rule.');
            $changed=true;
        }
        $live=self::run(['/usr/sbin/nft','list','chain','ip','nat','postrouting'],10);
        if($live['code']!==0) {
            if($changed && is_file($backup)) @copy($backup,$config);
            throw new RuntimeException('Could not inspect live nftables postrouting rules.');
        }
        if(strpos($live['out'],$rule)===false){
            $add=self::run(['/usr/sbin/nft','add','rule','ip','nat','postrouting','oifname','wg-mgmt','ip','saddr','10.201.0.0/16','ip','daddr',$lanCidr,'snat','to','10.201.10.1'],10);
            if($add['code']!==0){
                if($changed && is_file($backup)) @copy($backup,$config);
                throw new RuntimeException('Could not activate site SNAT rule: '.self::safeError($add['err']));
            }
        }
    }

    private static function assertNoLiveLanOverlap(string $customerCidr): void
    {
        $candidate = ManagedVpnNetwork::parseCidr($customerCidr);
        $live = self::run([self::WG,'show',self::IFACE,'allowed-ips'],10);
        if ($live['code'] !== 0) throw new RuntimeException('Unable to inspect live wg-mgmt routes.');
        foreach (preg_split('/\\r?\\n/',trim($live['out'])) ?: [] as $line) {
            $parts = preg_split('/\\s+/',trim($line),2);
            if (count($parts) !== 2) continue;
            foreach (explode(',', $parts[1]) as $cidr) {
                $cidr = trim($cidr);
                if ($cidr === '') continue;
                $route = ManagedVpnNetwork::parseCidr($cidr);
                if ($candidate['network'] <= $route['broadcast'] && $route['network'] <= $candidate['broadcast']) {
                    throw new RuntimeException('Customer LAN overlaps an existing live wg-mgmt route: '.$cidr);
                }
            }
        }
    }

    private static function allocateAddress(PDO $db): string
    {
        $q = $db->query("SELECT vpn_address FROM tbl_managed_vpn_sites WHERE vpn_address IS NOT NULL");
        $used = array_fill_keys(array_map('strval',array_column($q->fetchAll(PDO::FETCH_ASSOC),'vpn_address')),true);
        $q = self::run([self::WG,'show',self::IFACE,'allowed-ips'],10);
        if ($q['code'] !== 0) throw new RuntimeException('Unable to inspect active wg-mgmt routes.');
        foreach (preg_split('/\r?\n/',trim($q['out'])) ?: [] as $line) {
            $parts=preg_split('/\s+/',trim($line),2);
            if (count($parts)===2) foreach(explode(',',$parts[1]) as $cidr) $used[trim(explode('/',$cidr)[0])]=true;
        }
        for($i=10;$i<=254;$i++){
            $ip='10.201.10.'.$i;
            if(!isset($used[$ip])) return $ip;
        }
        throw new RuntimeException('Managed VPN address pool 10.201.10.0/24 is exhausted.');
    }

    private static function generateKeypair(): array
    {
        $private=self::run([self::WG,'genkey'],10);
        if($private['code']!==0 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/',trim($private['out']))) throw new RuntimeException('Could not generate WireGuard private key.');
        $pub=self::run([self::WG,'pubkey'],10,$private['out']."\n");
        if($pub['code']!==0 || !preg_match('/^[A-Za-z0-9+\/]{43}=$/',trim($pub['out']))) throw new RuntimeException('Could not derive WireGuard public key.');
        return ['private'=>trim($private['out']),'public'=>trim($pub['out'])];
    }

    private static function assertInterface(): void
    {
        $r=self::run([self::WG,'show',self::IFACE],10);
        if($r['code']!==0) throw new RuntimeException('wg-mgmt interface unavailable.');
    }

    private static function event(PDO $db,int $siteId,int $customerId,int $resellerId,string $type,string $details): void
    {
        $q=$db->prepare("INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES(?,?,?,'system',0,?,?)");
        $q->execute([$siteId,$customerId,$resellerId,$type,$details]);
    }

    private static function safeError(string $error): string
    {
        return substr(preg_replace('/[^\w .:\/-]/','',$error) ?? 'command failed',0,180);
    }

    private static function run(array $command,int $timeout,?string $stdin=null): array
    {
        $pipes=[];
        $proc=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/sbin:/usr/bin:/sbin:/bin']);
        if(!is_resource($proc)) return ['code'=>127,'out'=>'','err'=>'process start failed'];
        if($stdin!==null) fwrite($pipes[0],$stdin);
        fclose($pipes[0]); stream_set_blocking($pipes[1],false); stream_set_blocking($pipes[2],false);
        $out='';$err='';$start=time();
        do{$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);$status=proc_get_status($proc);if(!$status['running'])break;if(time()-$start>$timeout){proc_terminate($proc,9);$err.=' timeout';break;}usleep(100000);}while(true);
        $out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        return ['code'=>proc_close($proc),'out'=>trim($out),'err'=>trim($err)];
    }
}
