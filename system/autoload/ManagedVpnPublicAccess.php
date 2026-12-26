<?php
/** Per-site public TCP access over wg-mgmt. Never touches wg0. */
final class ManagedVpnPublicAccess
{
    private const CONFIG='/etc/nftables.conf';
    private const EXTERNAL_IF='enp3s0';
    private const WG_GATEWAY='10.201.10.1';
    private const NFT='/usr/sbin/nft';
    private const SERVICES=[
        'winbox'=>['router'=>'router_winbox_port','public'=>'public_winbox_port','enabled'=>'enable_winbox','base'=>31000,'legacy'=>true],
        'ssh'=>['router'=>'router_ssh_port','public'=>'public_ssh_port','enabled'=>'enable_ssh','base'=>32000],
        'api'=>['router'=>'router_api_port','public'=>'public_api_port','enabled'=>'enable_api','base'=>33000],
        'webfig_https'=>['router'=>'router_webfig_https_port','public'=>'public_webfig_https_port','enabled'=>'enable_webfig_https','base'=>34000],
    ];

    public static function enable(PDO $db,int $siteId,string $vpnIp): int
    {
        self::assertRoot(); self::assertVpnIp($vpnIp);
        $q=$db->prepare('SELECT * FROM tbl_managed_vpn_sites WHERE id=?'); $q->execute([$siteId]);
        $site=$q->fetch(PDO::FETCH_ASSOC); if(!$site) throw new RuntimeException('Managed VPN site not found.');
        $ports=[];
        foreach(self::SERVICES as $name=>$spec){
            $enabled=(int)($site[$spec['enabled']]??($name==='winbox'?1:0))===1;
            $routerPort=(int)($site[$spec['router']]??($name==='winbox'?28291:0));
            if($enabled && ($routerPort<1||$routerPort>65535)) throw new RuntimeException(ucfirst($name).' requires a valid MikroTik port.');
            $public=(int)($site[$spec['public']]??0);
            if($public<1){
                $public=$spec['base']+$siteId;
                if($public>60999) throw new RuntimeException('Public port pool exhausted.');
                $check=$db->prepare('SELECT id FROM tbl_managed_vpn_sites WHERE (public_winbox_port=? OR public_ssh_port=? OR public_api_port=? OR public_webfig_https_port=?) AND id<>? LIMIT 1');
                $check->execute([$public,$public,$public,$public,$siteId]); if($check->fetchColumn()) throw new RuntimeException('Public port collision; manual allocation required.');
                $db->prepare('UPDATE tbl_managed_vpn_sites SET '.$spec['public'].'=? WHERE id=?')->execute([$public,$siteId]);
            }
            if($name==='winbox') $db->prepare('UPDATE tbl_managed_vpn_sites SET public_winbox_port=?,router_winbox_port=? WHERE id=?')->execute([$public,$routerPort?:28291,$siteId]);
            $ports[$name]=['enabled'=>$enabled,'router'=>$routerPort,'public'=>$public];
        }
        if((int)($site['public_access_configured']??0)!==1){
            self::removeSiteRules($site);
            return (int)$ports['winbox']['public'];
        }
        $desired=['prerouting'=>[],'postrouting'=>[]];
        foreach($ports as $name=>$p){
            if(!$p['enabled']) continue;
            $desired['prerouting'][]='iifname "'.self::EXTERNAL_IF.'" tcp dport '.$p['public'].' dnat to '.$vpnIp.':'.$p['router'];
            $desired['postrouting'][]='oifname "wg-mgmt" ip daddr '.$vpnIp.' tcp dport '.$p['router'].' snat to '.self::WG_GATEWAY;
        }
        self::removeStaleSiteRules($site,$desired);
        foreach($desired as $chain=>$rules){
            foreach($rules as $rule){
                self::ensurePersistentRule($chain,$rule,$siteId);
                self::ensureLiveRule($chain,$rule);
            }
        }
        return (int)$ports['winbox']['public'];
    }

    public static function disable(array $site): void
    {
        self::assertRoot(); self::removeSiteRules($site);
    }

    public static function reconcileAll(PDO $db,int $limit=200): array
    {
        self::assertRoot(); $limit=max(1,min(1000,$limit));
        $q=$db->query("SELECT s.* FROM tbl_managed_vpn_sites s JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id WHERE s.wg_interface='wg-mgmt' ORDER BY s.id ASC LIMIT ".$limit);
        $stats=['checked'=>0,'enabled'=>0,'disabled'=>0,'errors'=>0];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $site){
            $stats['checked']++;
            try{
                if($site['status']==='active' && $site['provisioning_state']==='provisioned'){
                    $active=$db->prepare("SELECT 1 FROM tbl_managed_vpn_subscriptions WHERE id=? AND status='active' AND expires_at>NOW() LIMIT 1");
                    $active->execute([(int)$site['subscription_id']]);
                    if($active->fetchColumn()) { self::enable($db,(int)$site['id'],(string)$site['vpn_address']); $stats['enabled']++; }
                    else { self::disable($site); $stats['disabled']++; }
                } else { self::disable($site); $stats['disabled']++; }
            }catch(Throwable $e){$stats['errors']++;error_log('[JM Managed VPN public access] site '.(int)$site['id'].': '.$e->getMessage());}
        }
        return $stats;
    }

    private static function removeStaleSiteRules(array $site,array $desired): void
    {
        $vpn=(string)($site['vpn_address']??''); $id=(int)($site['id']??0);
        if($id<1||!filter_var($vpn,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) return;
        $contents=@file_get_contents(self::CONFIG);
        if(is_string($contents)){
            $lines=preg_split('/\r?\n/',$contents); $kept=[]; $changed=false;
            foreach($lines as $line){
                $chain=null;
                if(strpos($line,'iifname "'.self::EXTERNAL_IF.'" tcp dport ')!==false&&strpos($line,'dnat to '.$vpn.':')!==false)$chain='prerouting';
                if(strpos($line,'oifname "wg-mgmt" ip daddr '.$vpn.' tcp dport ')!==false&&strpos($line,'snat to '.self::WG_GATEWAY)!==false)$chain='postrouting';
                if($chain!==null&&!in_array(trim($line),$desired[$chain]??[],true)){$changed=true;continue;}
                $kept[]=$line;
            }
            if($changed){self::backupConfig($id,'stale');$old=$contents;$updated=implode("\n",$kept);if(file_put_contents(self::CONFIG,$updated,LOCK_EX)===false)throw new RuntimeException('Could not remove stale persistent access rules.');self::validateConfig($old);}
        }
        foreach(['prerouting','postrouting'] as $chain){
            $listed=self::run([self::NFT,'-a','list','chain','ip','nat',$chain]);
            if($listed['code']!==0)throw new RuntimeException('Could not inspect live nftables '.$chain.'.');
            foreach(preg_split('/\r?\n/',$listed['out'])?:[] as $line){
                $matches=$chain==='prerouting'?(strpos($line,'iifname "'.self::EXTERNAL_IF.'" tcp dport ')!==false&&strpos($line,'dnat to '.$vpn.':')!==false):(strpos($line,'oifname "wg-mgmt" ip daddr '.$vpn.' tcp dport ')!==false&&strpos($line,'snat to '.self::WG_GATEWAY)!==false);
                $keep=false;foreach($desired[$chain]??[] as $rule){if(strpos($line,$rule)!==false){$keep=true;break;}}
                if($matches&&!$keep&&preg_match('/# handle ([0-9]+)$/',$line,$m)){$del=self::run([self::NFT,'delete','rule','ip','nat',$chain,'handle',$m[1]]);if($del['code']!==0)throw new RuntimeException('Could not remove stale live access rule.');}
            }
        }
    }

    private static function removeSiteRules(array $site): void
    {
        $vpn=(string)($site['vpn_address']??''); $id=(int)($site['id']??0);
        if($id<1||!filter_var($vpn,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) return;
        $contents=@file_get_contents(self::CONFIG);
        if(is_string($contents)){
            $lines=preg_split('/\r?\n/',$contents); $kept=[]; $changed=false;
            foreach($lines as $line){
                $isDnat=strpos($line,'iifname "'.self::EXTERNAL_IF.'" tcp dport ')!==false && strpos($line,'dnat to '.$vpn.':')!==false;
                $isSnat=strpos($line,'oifname "wg-mgmt" ip daddr '.$vpn.' tcp dport ')!==false && strpos($line,'snat to '.self::WG_GATEWAY)!==false;
                if($isDnat||$isSnat){$changed=true;continue;} $kept[]=$line;
            }
            if($changed){
                self::backupConfig($id,'reconcile');
                $updated=implode("\n",$kept);
                if(file_put_contents(self::CONFIG,$updated,LOCK_EX)===false) throw new RuntimeException('Could not remove old site nftables rules.');
                self::validateConfig($contents);
            }
        }
        foreach(['prerouting','postrouting'] as $chain){
            $listed=self::run([self::NFT,'-a','list','chain','ip','nat',$chain]);
            if($listed['code']!==0) throw new RuntimeException('Could not inspect live nftables '.$chain.'.');
            foreach(preg_split('/\r?\n/',$listed['out'])?:[] as $line){
                $isDnat=$chain==='prerouting'&&strpos($line,'iifname "'.self::EXTERNAL_IF.'" tcp dport ')!==false&&strpos($line,'dnat to '.$vpn.':')!==false;
                $isSnat=$chain==='postrouting'&&strpos($line,'oifname "wg-mgmt" ip daddr '.$vpn.' tcp dport ')!==false&&strpos($line,'snat to '.self::WG_GATEWAY)!==false;
                if(($isDnat||$isSnat)&&preg_match('/# handle ([0-9]+)$/',$line,$m)){
                    $del=self::run([self::NFT,'delete','rule','ip','nat',$chain,'handle',$m[1]]);
                    if($del['code']!==0) throw new RuntimeException('Could not remove stale live nftables rule.');
                }
            }
        }
    }

    private static function removeRule(string $chain,string $rule,int $id): void
    {
        $contents=@file_get_contents(self::CONFIG);
        if(is_string($contents)&&strpos($contents,$rule)!==false){
            self::backupConfig($id,'remove');
            $updated=str_replace("        ".$rule."\n",'',$contents);
            if(file_put_contents(self::CONFIG,$updated,LOCK_EX)===false) throw new RuntimeException('Could not update persistent nftables configuration.');
            self::validateConfig($contents);
        }
        $listed=self::run([self::NFT,'-a','list','chain','ip','nat',$chain]);
        if($listed['code']!==0) throw new RuntimeException('Could not inspect live nftables '.$chain.'.');
            foreach(preg_split('/\r?\n/',$listed['out'])?:[] as $line){
                if(($isDnat||$isSnat)&&preg_match('/# handle ([0-9]+)$/',$line,$m)){
                $del=self::run([self::NFT,'delete','rule','ip','nat',$chain,'handle',$m[1]]);
                if($del['code']!==0) throw new RuntimeException('Could not remove stale nftables rule.');
            }
        }
    }

    private static function ensurePersistentRule(string $chain,string $rule,int $id): void
    {
        $contents=@file_get_contents(self::CONFIG);
        if(!is_string($contents)||strpos($contents,'chain '.$chain.' {')===false) throw new RuntimeException('nftables '.$chain.' chain unavailable.');
        if(strpos($contents,$rule)!==false) return;
        self::backupConfig($id,'add');
        $start=strpos($contents,'chain '.$chain.' {'); $close=strpos($contents,"\n    }",$start);
        if($close===false) throw new RuntimeException('Could not locate nftables chain boundary.');
        $updated=substr_replace($contents,"\n        ".$rule,$close,0);
        if(file_put_contents(self::CONFIG,$updated,LOCK_EX)===false) throw new RuntimeException('Could not persist nftables rule.');
        self::validateConfig($contents);
    }
    private static function backupConfig(int $id,string $action): void
    {
        $backup=self::CONFIG.'.pre-jm-multiservice-'.$action.'-'.$id.'-'.date('YmdHis');
        if(!@copy(self::CONFIG,$backup)) throw new RuntimeException('Could not back up nftables configuration.');
    }
    private static function validateConfig(string $old): void
    {
        $r=self::run([self::NFT,'-c','-f',self::CONFIG]);
        if($r['code']!==0){file_put_contents(self::CONFIG,$old,LOCK_EX);throw new RuntimeException('nftables validation failed: '.substr($r['err'],0,180));}
    }
    private static function ensureLiveRule(string $chain,string $rule): void
    {
        $listed=self::run([self::NFT,'list','chain','ip','nat',$chain]);
        if($listed['code']!==0) throw new RuntimeException('Could not inspect live nftables.');
        if(strpos($listed['out'],$rule)!==false) return;
        $parts=preg_split('/\s+/',$rule); $r=self::run(array_merge([self::NFT,'add','rule','ip','nat',$chain],$parts));
        if($r['code']!==0) throw new RuntimeException('Could not activate nftables rule: '.substr($r['err'],0,180));
    }
    private static function assertVpnIp(string $ip): void
    { if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)||!preg_match('/^10\.201\.10\.(?:[2-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-4])$/',$ip)) throw new RuntimeException('Invalid wg-mgmt site address.'); }
    private static function assertRoot(): void
    { if(PHP_SAPI!=='cli'||!function_exists('posix_geteuid')||posix_geteuid()!==0) throw new RuntimeException('Public access changes require the root CLI worker.'); }
    private static function run(array $cmd): array
    {
        $pipes=[];$p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/sbin:/usr/bin:/sbin:/bin']);
        if(!is_resource($p)) return ['code'=>127,'out'=>'','err'=>'process start failed']; fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return ['code'=>proc_close($p),'out'=>trim($out),'err'=>trim($err)];
    }
}
