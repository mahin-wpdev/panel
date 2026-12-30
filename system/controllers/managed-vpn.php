<?php
require_once __DIR__.'/../autoload/ResellerSecurity.php';
require_once __DIR__.'/../autoload/ManagedVpnNetwork.php';
require_once __DIR__.'/../autoload/ManagedVpnCrypto.php';
require_once __DIR__.'/../autoload/ManagedVpnBilling.php';
require_once __DIR__.'/../autoload/ManagedVpnCustomerPurchase.php';
require_once __DIR__.'/../autoload/ManagedVpnConfig.php';

$a=Admin::_info();
$admin=false; $reseller=false; $rid=0; $uid=0; $customer=null;
if($a){
    $admin=in_array($a['user_type'],['Admin','SuperAdmin'],true);
    $reseller=$a['user_type']==='Agent';
    if(!$admin&&!$reseller){http_response_code(403);exit('Forbidden');}
    $uid=(int)$a['id'];
    if($reseller){$rid=ResellerSecurity::resellerIdForUser($uid);if(!$rid){http_response_code(403);exit('Forbidden');}}
}elseif(_auth(false)){
    $customer=User::_info();
    $uid=(int)$customer['id'];
}else{r2(getUrl('login'));}

$db=ORM::get_db();
$msg=''; $err=''; $configToken=''; $configSiteId=0;
$act=(string)($routes[1]??'dashboard');
$actorType=$admin?'admin':($reseller?'reseller':'customer');

$writeEvent=function(int $customerId,int $resellerId,string $type,string $details='')use($db,$actorType,$uid){
    $q=$db->prepare('INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details,ip_address) VALUES(0,?,?,?,?,?,?,?)');
    $q->execute([$customerId,$resellerId,$actorType,$uid,$type,$details,$_SERVER['REMOTE_ADDR']??null]);
};

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!Csrf::check(_post('csrf_token'))){http_response_code(400);$err='Invalid CSRF token.';}
    else try{
        if($act==='site-access-save' && ($admin||$customer||$reseller)){
            $siteId=(int)_post('site_id');
            $q=$db->prepare('SELECT id,customer_id,reseller_id,status,provisioning_state FROM tbl_managed_vpn_sites WHERE id=? LIMIT 1');
            $q->execute([$siteId]); $owned=$q->fetch(PDO::FETCH_ASSOC);
            if(!$owned || ($customer && (int)$owned['customer_id']!==$uid) || ($reseller && (int)$owned['reseller_id']!==$rid)) throw new RuntimeException('VPN router site not found for this account.');
            if($owned['status']!=='active'||$owned['provisioning_state']!=='provisioned') throw new RuntimeException('Only active, provisioned router sites can change public access.');
            $defs=[
                'winbox'=>['flag'=>'enable_winbox','field'=>'router_winbox_port','default'=>28291],
                'ssh'=>['flag'=>'enable_ssh','field'=>'router_ssh_port','default'=>22],
                'api'=>['flag'=>'enable_api','field'=>'router_api_port','default'=>8728],
                'webfig_https'=>['flag'=>'enable_webfig_https','field'=>'router_webfig_https_port','default'=>443],
            ];
            $values=[];
            foreach($defs as $key=>$def){
                $enabled=(string)_post('enable_'.$key)==='1';
                $raw=trim((string)_post($def['field']));
                $port=$raw===''?($key==='winbox'?28291:null):filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
                if($raw!==''&&$port===false) throw new InvalidArgumentException('Invalid MikroTik port for '.str_replace('_',' ',$key).'.');
                if($enabled&&$port===null) throw new InvalidArgumentException('Enter the MikroTik-side port before enabling '.str_replace('_',' ',$key).'.');
                $values[$def['flag']]=$enabled?1:0; $values[$def['field']]=$port;
            }
            $values['public_access_configured']=0;
            $sql='UPDATE tbl_managed_vpn_sites SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($values))).',updated_at=NOW() WHERE id=?';
            $q=$db->prepare($sql); $q->execute([...array_values($values),$siteId]);
            $writeEvent((int)$owned['customer_id'],(int)$owned['reseller_id'],'public_access_settings_updated','Site #'.$siteId.' · service settings changed; run newly generated MikroTik commands to apply router-side changes.');
            $msg='Access settings saved. Generate a fresh MikroTik command and run it on the router; public forwarding will reconcile through the secure worker.';
        }elseif($act==='purchase' && $customer){
            $pid=(int)_post('plan_id'); $quantity=filter_var(_post('quantity',1),FILTER_VALIDATE_INT);
            $operationKey=strtolower(trim((string)_post('operation_key')));
            if($quantity===false||$quantity<1||$quantity>20)throw new InvalidArgumentException('Select between 1 and 20 VPN packages.');
            $result=ManagedVpnCustomerPurchase::purchase($uid,$pid,$operationKey,$quantity);
            $msg='VPN purchase successful. Subscription #'.$result['subscription_id'].' · Packages '.$result['quantity'].' · Router slots '.$result['router_limit'].' · Paid ৳'.number_format((float)$result['amount'],2).'.';
        }elseif($act==='purchase' && $reseller){
            $cid=(int)_post('customer_id'); $pid=(int)_post('plan_id'); $operationKey=strtolower(trim((string)_post('operation_key')));
            $result=ManagedVpnBilling::purchaseWithResellerWallet($rid,$cid,$pid,$operationKey);
            $msg='VPN subscription purchased for customer #'.$cid.'. Subscription #'.$result['subscription_id'].' · Reseller wallet debit ৳'.number_format((float)$result['amount'],2).'.';
        }elseif($act==='config-download' || $act==='config-copy'){
            if(!$admin && !$customer && !$reseller) throw new RuntimeException('Customer or reseller login required.');
            if($act==='config-copy' && (string)_post('format')!=='routeros') throw new RuntimeException('Only MikroTik RouterOS commands can be copied here.');
            if(strtolower((string)parse_url(APP_URL,PHP_URL_SCHEME))!=='https' || (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))!=='https') throw new RuntimeException('VPN configuration access requires HTTPS.');
            $raw=trim((string)_post('token'));
            if(!preg_match('/^[A-Za-z0-9_-]{40,60}$/',$raw)) throw new RuntimeException('Invalid or expired download token.');
            $db->beginTransaction();
            $q=$db->prepare("SELECT t.*,t.expires_at token_expires_at,s.name,s.vpn_address,s.lan_cidr,s.reseller_id,s.peer_public_key,s.private_key_ciphertext,s.private_key_nonce,s.routeros_username,s.routeros_password_ciphertext,s.routeros_password_nonce,s.router_winbox_port,s.router_ssh_port,s.router_api_port,s.router_webfig_https_port,s.public_winbox_port,s.public_ssh_port,s.public_api_port,s.public_webfig_https_port,s.enable_winbox,s.enable_ssh,s.enable_api,s.enable_webfig_https,s.status site_status,s.provisioning_state,sub.status subscription_status,sub.expires_at subscription_expires_at FROM tbl_managed_vpn_config_tokens t JOIN tbl_managed_vpn_sites s ON s.id=t.site_id JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id WHERE t.token_hash=? AND (sub.amount=0 AND sub.billing_status='not_required' OR sub.amount>0 AND sub.billing_status IN ('paid','settled')) LIMIT 1 FOR UPDATE");
            $q->execute([hash('sha256',$raw)]); $row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row || $row['used_at']!==null || strtotime($row['token_expires_at'])<=time()) throw new RuntimeException('Download token expired or already used.');
            if($act==='config-copy' && ($row['format']??'')!=='routeros') throw new RuntimeException('This token was not issued for MikroTik RouterOS commands.');
            if($customer && (int)$row['customer_id']!==$uid) throw new RuntimeException('This VPN configuration belongs to another customer.');
            if($reseller && (int)$row['reseller_id']!==$rid) throw new RuntimeException('This VPN configuration belongs to another reseller.');
            if($row['site_status']!=='active' || $row['provisioning_state']!=='provisioned' || $row['subscription_status']!=='active' || strtotime($row['subscription_expires_at'])<=time()) throw new RuntimeException('VPN site or subscription is not active.');
            if(($row['format']??'wireguard')!=='routeros'){
                $u=$db->prepare('UPDATE tbl_managed_vpn_config_tokens SET used_at=NOW(),used_ip=? WHERE id=? AND used_at IS NULL AND expires_at>NOW()');
                $u->execute([$_SERVER['REMOTE_ADDR']??null,(int)$row['id']]);
                if($u->rowCount()!==1) throw new RuntimeException('Download token was already used.');
            }
            $db->commit();
            $private=(($row['format']??'wireguard')==='routeros')?'':ManagedVpnCrypto::decrypt($row['private_key_ciphertext'],$row['private_key_nonce']);
            $serverPublicKey=trim((string)@file_get_contents('/var/lib/jm-managed-vpn/wg-mgmt.pub'));
            if(!preg_match('/^[A-Za-z0-9+\/]{43}=$/',$serverPublicKey)) { sodium_memzero($private); throw new RuntimeException('VPN server public key is unavailable.'); }
            $pub=[$serverPublicKey];
            $siteId=(int)$row['site_id'];
            if(($row['format']??'wireguard')==='routeros'){
                $routerPassword=ManagedVpnCrypto::decrypt($row['routeros_password_ciphertext'],$row['routeros_password_nonce']);
                try {
                $config=ManagedVpnConfig::routerOsCommands([
                    'site_id'=>$siteId,
                    'customer_id'=>(int)$row['customer_id'],
                    'vpn_address'=>(string)$row['vpn_address'],
                    'lan_cidr'=>(string)$row['lan_cidr'],
                    'router_winbox_port'=>(int)$row['router_winbox_port'],
                    'router_ssh_port'=>(int)$row['router_ssh_port'],
                    'router_api_port'=>(int)$row['router_api_port'],
                    'router_webfig_https_port'=>(int)$row['router_webfig_https_port'],
                    'public_winbox_port'=>(int)$row['public_winbox_port'],
                    'public_ssh_port'=>(int)$row['public_ssh_port'],
                    'public_api_port'=>(int)$row['public_api_port'],
                    'public_webfig_https_port'=>(int)$row['public_webfig_https_port'],
                    'enable_winbox'=>(int)$row['enable_winbox'],
                    'enable_ssh'=>(int)$row['enable_ssh'],
                    'enable_api'=>(int)$row['enable_api'],
                    'enable_webfig_https'=>(int)$row['enable_webfig_https']
                ],$pub[0],$raw,APP_URL.'/?_route=managed-vpn-register',(string)$row['routeros_username'],$routerPassword);
                } finally { sodium_memzero($routerPassword); }
            }else{
                $config="[Interface]\nPrivateKey = ".$private."\nAddress = ".$row['vpn_address']."/32\nDNS = 1.1.1.1, 8.8.8.8\n\n[Peer]\nPublicKey = ".$pub[0]."\nEndpoint = 160.236.59.73:51821\nAllowedIPs = 10.201.10.1/32\nPersistentKeepalive = 25\n";
            }
            sodium_memzero($private);
            if(!headers_sent()){
                header('Content-Type: text/plain; charset=utf-8');
                $extension=(($row['format']??'wireguard')==='routeros')?'rsc':'conf';
                if($act==='config-download') header('Content-Disposition: attachment; filename="jm-vpn-site-'.$siteId.'.'.$extension.'"');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache'); header('X-Content-Type-Options: nosniff');
            }
            echo $config; sodium_memzero($config); exit;
        }elseif($act==='key-reveal' && ($admin || $customer)){
            try {
                if(strtolower((string)parse_url(APP_URL,PHP_URL_SCHEME))!=='https' || (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))!=='https') throw new RuntimeException('Private key access requires HTTPS.');
                $siteId=(int)_post('site_id');
                $sql="SELECT s.*,sub.status subscription_status,sub.expires_at subscription_expires_at,sub.billing_status FROM tbl_managed_vpn_sites s JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id WHERE s.id=? AND s.status='active' AND s.provisioning_state='provisioned' AND sub.status='active' AND sub.expires_at>NOW() AND (sub.amount=0 AND sub.billing_status='not_required' OR sub.amount>0 AND sub.billing_status IN ('paid','settled')) LIMIT 1";
                $q=$db->prepare($sql); $q->execute([$siteId]); $site=$q->fetch(PDO::FETCH_ASSOC);
                if(!$site || (!$admin && (int)$site['customer_id']!==$uid)) throw new RuntimeException('Active VPN credentials are not available for this account.');
                $private=ManagedVpnCrypto::decrypt($site['private_key_ciphertext'],$site['private_key_nonce']);
                $writeEvent((int)$site['customer_id'],(int)$site['reseller_id'],'private_key_viewed','Private key revealed by account owner/admin for site #'.$siteId);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache'); header('X-Content-Type-Options: nosniff');
                echo json_encode(['ok'=>true,'private_key'=>$private],JSON_UNESCAPED_SLASHES);
                sodium_memzero($private); exit;
            } catch(Throwable $keyError) {
                http_response_code(400); header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                echo json_encode(['ok'=>false,'error'=>$keyError->getMessage()],JSON_UNESCAPED_SLASHES); exit;
            }
        }elseif($act==='cleanup-copy' && ($admin || $customer)){
            $siteId=(int)_post('site_id');
            $q=$db->prepare("SELECT id,customer_id,status,provisioning_state FROM tbl_managed_vpn_sites WHERE id=? LIMIT 1");
            $q->execute([$siteId]); $site=$q->fetch(PDO::FETCH_ASSOC);
            if(!$site || (!$admin && (int)$site['customer_id']!==$uid) || !in_array($site['provisioning_state'],['revoked','failed'],true)) throw new RuntimeException('Cleanup commands are available only for your expired or revoked VPN site.');
            $commands=ManagedVpnConfig::cleanupCommands($siteId);
            header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
            echo $commands; exit;
        }elseif($act==='site-provision'&&$admin){
            $requestId=(int)_post('request_id');
            $q=$db->prepare("SELECT r.id,r.customer_id FROM tbl_managed_vpn_site_requests r JOIN tbl_managed_vpn_subscriptions sub ON sub.customer_id=r.customer_id AND sub.status='active' AND sub.expires_at>NOW() WHERE r.id=? AND r.status='approved' AND (sub.amount=0 AND sub.billing_status='not_required' OR sub.amount>0 AND sub.billing_status IN ('paid','settled')) ORDER BY sub.id DESC LIMIT 1");
            $q->execute([$requestId]); $approved=$q->fetch(PDO::FETCH_ASSOC);
            if(!$approved) throw new RuntimeException('Approved site request with a valid active subscription was not found.');
            $q=$db->prepare("INSERT INTO tbl_managed_vpn_provision_jobs(request_id,status,created_by) VALUES(?,'pending',?) ON DUPLICATE KEY UPDATE status=IF(status='failed','pending',status),last_error=IF(status='failed',NULL,last_error),finished_at=IF(status='failed',NULL,finished_at),created_by=IF(status='failed',VALUES(created_by),created_by),updated_at=IF(status='failed',NOW(),updated_at)");
            $q->execute([$requestId,$uid]);
            $writeEvent((int)$approved['customer_id'],0,'provision_job_queued','Site request #'.$requestId.' queued for root VPN provision worker.');
            $msg='Provisioning job queued. The secure worker will process it shortly; no private key is shown here.';
        }elseif($act==='config-issue'&&($admin||$customer||$reseller)){
            $siteId=(int)_post('site_id');
            $q=$db->prepare("SELECT s.id,s.customer_id,s.reseller_id,c.username customer_username FROM tbl_managed_vpn_sites s JOIN tbl_customers c ON c.id=s.customer_id JOIN tbl_managed_vpn_subscriptions sub ON sub.id=s.subscription_id WHERE s.id=? AND s.status='active' AND s.provisioning_state='provisioned' AND sub.status='active' AND sub.expires_at>NOW() AND (sub.amount=0 AND sub.billing_status='not_required' OR sub.amount>0 AND sub.billing_status IN ('paid','settled')) LIMIT 1");
            $q->execute([$siteId]); $site=$q->fetch(PDO::FETCH_ASSOC);
            if(!$site || ($customer && (int)$site['customer_id']!==$uid) || ($reseller && (int)$site['reseller_id']!==$rid)) throw new RuntimeException('Active VPN site not found for this account.');
            $format=(string)_post('format');
            if(!in_array($format,['wireguard','routeros'],true)) throw new InvalidArgumentException('Select a supported config format.');
            if($format==='routeros') ManagedVpnConfig::ensureRouterCredentials($db,$siteId,(string)$site['customer_username']);
            $raw=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');
            $db->beginTransaction();
            $db->prepare('UPDATE tbl_managed_vpn_config_tokens SET used_at=NOW() WHERE site_id=? AND used_at IS NULL')->execute([$siteId]);
            $q=$db->prepare('INSERT INTO tbl_managed_vpn_config_tokens(site_id,customer_id,token_hash,format,expires_at,created_ip) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 5 MINUTE),?)');
            $q->execute([$siteId,(int)$site['customer_id'],hash('sha256',$raw),$format,$_SERVER['REMOTE_ADDR']??null]);
            $db->commit(); $configToken=$raw; $configSiteId=$siteId;
            $msg='One-time MikroTik command token created. It expires in 5 minutes and is invalidated after use.';
        }elseif($act==='plan-save'&&$admin){
            $n=trim((string)_post('name')); $p=filter_var(_post('price'),FILTER_VALIDATE_FLOAT);
            $d=filter_var(_post('days'),FILTER_VALIDATE_INT); $sl=filter_var(_post('sites'),FILTER_VALIDATE_INT); $dl=filter_var(_post('devices'),FILTER_VALIDATE_INT);
            if(!$n||mb_strlen($n)>80||$p===false||$p<0||$d<1||$d>3650||$sl<1||$sl>100||$dl<1||$dl>1024)throw new InvalidArgumentException('Invalid plan details.');
            $q=$db->prepare('INSERT INTO tbl_managed_vpn_plans(name,price,validity_days,site_limit,device_limit,enabled) VALUES(?,?,?,?,?,1)');
            $q->execute([$n,$p,$d,$sl,$dl]); $msg='Plan created.';
        }elseif($act==='subscribe'&&($admin||$reseller)){
            $cid=(int)_post('customer_id'); $pid=(int)_post('plan_id');
            $c=ORM::for_table('tbl_customers')->find_one($cid);
            $p=ORM::for_table('tbl_managed_vpn_plans')->where('id',$pid)->where('enabled',1)->find_one();
            if(!$c||!$p||($reseller&&(int)$c['reseller_id']!==$rid))throw new RuntimeException('Customer or plan unavailable.');
            $owner=(int)($c['reseller_id']??0); $st=new DateTimeImmutable(); $ex=$st->modify('+'.(int)$p['validity_days'].' days');
            $q=$db->prepare("INSERT INTO tbl_managed_vpn_subscriptions(customer_id,reseller_id,plan_id,starts_at,expires_at,status,amount,created_by) VALUES(?,?,?,?,?,'pending',?,?)");
            $q->execute([$cid,$owner,$pid,$st->format('Y-m-d H:i:s'),$ex->format('Y-m-d H:i:s'),$p['price'],$uid]);
            $msg='Subscription request created and is pending provisioning.';
        }elseif($act==='subscription-review'&&$admin){
            $id=(int)_post('subscription_id');
            $decision=(string)_post('decision');
            if($decision!=='activate')throw new InvalidArgumentException('Invalid subscription decision.');
            $db->beginTransaction();
            try{
                $q=$db->prepare("SELECT s.*,p.validity_days FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id WHERE s.id=? FOR UPDATE");
                $q->execute([$id]); $sub=$q->fetch(PDO::FETCH_ASSOC);
                if(!$sub || $sub['status']!=='pending')throw new RuntimeException('Pending subscription not found.');
                if((float)$sub['amount']>0)throw new RuntimeException('Paid subscription requires billing approval; no charge was made.');
                $start=new DateTimeImmutable();
                $end=$start->modify('+'.(int)$sub['validity_days'].' days');
                $q=$db->prepare("UPDATE tbl_managed_vpn_subscriptions SET starts_at=?,expires_at=?,status='active',billing_status='not_required',activated_at=NOW(),updated_at=NOW() WHERE id=? AND status='pending'");
                $q->execute([$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$id]);
                if($q->rowCount()!==1)throw new RuntimeException('Subscription state changed; reload and retry.');
                $writeEvent((int)$sub['customer_id'],(int)$sub['reseller_id'],'pilot_subscription_activated','Subscription #'.$id.' · free pilot · no wallet charge');
                $db->commit(); $msg='Free pilot subscription activated for 30 days. No wallet charge was made.';
            }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        }elseif($act==='site-request'){
            $cid=($admin||$reseller)?(int)_post('customer_id'):$uid;
            $name=trim((string)_post('site_name')); $cidr=trim((string)_post('lan_cidr'));
            if($name===''||mb_strlen($name)>100)throw new InvalidArgumentException('Site name is required (maximum 100 characters).');
            $c=ORM::for_table('tbl_customers')->find_one($cid);
            if(!$c||($reseller&&(int)$c['reseller_id']!==$rid)||(!$admin&&!$reseller&&$cid!==$uid))throw new RuntimeException('Customer is not available for this account.');
            $owner=(int)($c['reseller_id']??0);
            $lock=(int)$db->query("SELECT GET_LOCK('jm_managed_vpn_lan_cidr',5)")->fetchColumn();
            if($lock!==1)throw new RuntimeException('Network validation is busy; please retry.');
            try{
                $q=$db->query("SELECT lan_cidr FROM tbl_managed_vpn_sites WHERE status NOT IN ('revoked','expired','failed') AND provisioning_state NOT IN ('failed','revoked') UNION SELECT r.lan_cidr FROM tbl_managed_vpn_site_requests r WHERE r.status IN ('pending','approved') AND NOT EXISTS (SELECT 1 FROM tbl_managed_vpn_sites s WHERE s.customer_id=r.customer_id AND s.lan_cidr=r.lan_cidr)");
                $existing=array_column($q->fetchAll(PDO::FETCH_ASSOC),'lan_cidr');
                $valid=ManagedVpnNetwork::validateCustomerLan($cidr,$existing);
                $subCheck=$db->prepare("SELECT s.id,s.amount,s.billing_status,COALESCE(NULLIF(s.router_limit,0),p.site_limit) router_limit FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id WHERE s.customer_id=? AND s.status='active' AND s.expires_at>NOW() ORDER BY s.id DESC LIMIT 1");
                $subCheck->execute([$cid]); $eligibleSub=$subCheck->fetch(PDO::FETCH_ASSOC);
                if(!$eligibleSub || ((float)$eligibleSub['amount']>0 && !in_array($eligibleSub['billing_status'],['paid','settled'],true)) || ((float)$eligibleSub['amount']===0.0 && $eligibleSub['billing_status']!=='not_required')) throw new RuntimeException('An active, paid VPN subscription is required before creating a router site.');
                $countSites=$db->prepare("SELECT COUNT(*) FROM tbl_managed_vpn_sites WHERE subscription_id=? AND status NOT IN ('revoked','expired','failed') AND provisioning_state NOT IN ('failed','revoked')");
                $countSites->execute([(int)$eligibleSub['id']]); $siteCount=(int)$countSites->fetchColumn();
                $countRequests=$db->prepare("SELECT COUNT(*) FROM tbl_managed_vpn_site_requests r WHERE r.customer_id=? AND (r.subscription_id=? OR r.subscription_id=0) AND r.status IN ('pending','approved') AND NOT EXISTS (SELECT 1 FROM tbl_managed_vpn_sites s WHERE s.customer_id=r.customer_id AND s.lan_cidr=r.lan_cidr)");
                $countRequests->execute([$cid,(int)$eligibleSub['id']]); $requestCount=(int)$countRequests->fetchColumn();
                if($siteCount+$requestCount >= (int)$eligibleSub['router_limit']) throw new RuntimeException('You have used all router slots. Buy another VPN package to add more routers.');
                $autoApprove=($customer && !$admin && !$reseller && $cid===$uid);
                if($autoApprove){
                    $q=$db->prepare("INSERT INTO tbl_managed_vpn_site_requests(customer_id,reseller_id,subscription_id,site_name,lan_cidr,status,requested_by_type,requested_by_id,reviewed_by_type,reviewed_by_id,reviewed_at) VALUES(?,?,?,?,?,'approved',?,?,'system',0,NOW())");
                }else{
                    $q=$db->prepare("INSERT INTO tbl_managed_vpn_site_requests(customer_id,reseller_id,subscription_id,site_name,lan_cidr,status,requested_by_type,requested_by_id) VALUES(?,?,?,?,?,'pending',?,?)");
                }
                $q->execute([$cid,$owner,(int)$eligibleSub['id'],$name,$valid['cidr'],$actorType,$uid]);
                $requestId=(int)$db->lastInsertId();
                if($autoApprove){
                    $job=$db->prepare("INSERT INTO tbl_managed_vpn_provision_jobs(request_id,status,created_by) VALUES(?,'pending',0) ON DUPLICATE KEY UPDATE status=IF(status='failed','pending',status),updated_at=NOW()");
                    $job->execute([$requestId]);
                    $msg='Site accepted. VPN provisioning has been queued automatically.';
                }else{
                    $msg='Site request submitted. Admin approval is required before provisioning.';
                }
                $writeEvent($cid,$owner,'site_request_created','Request #'.$requestId.' · '.$name.' · '.$valid['cidr']);
            }finally{$db->query("SELECT RELEASE_LOCK('jm_managed_vpn_lan_cidr')");}
        }elseif($act==='site-review'&&$admin){
            $id=(int)_post('request_id'); $decision=(string)_post('decision'); $note=trim((string)_post('review_note'));
            if(!in_array($decision,['approved','rejected'],true))throw new InvalidArgumentException('Invalid review decision.');
            $q=$db->prepare("SELECT * FROM tbl_managed_vpn_site_requests WHERE id=? AND status='pending' LIMIT 1");
            $q->execute([$id]); $req=$q->fetch(PDO::FETCH_ASSOC);
            if(!$req)throw new RuntimeException('Pending site request not found.');
            if($decision==='approved'){
                $q=$db->prepare("SELECT lan_cidr FROM tbl_managed_vpn_sites UNION SELECT lan_cidr FROM tbl_managed_vpn_site_requests WHERE status='approved' AND id<>?");
                $q->execute([$id]); $existing=array_column($q->fetchAll(PDO::FETCH_ASSOC),'lan_cidr');
                ManagedVpnNetwork::validateCustomerLan($req['lan_cidr'],$existing);
            }
            $q=$db->prepare("UPDATE tbl_managed_vpn_site_requests SET status=?,reviewed_by_type='admin',reviewed_by_id=?,review_note=?,reviewed_at=NOW(),updated_at=NOW() WHERE id=? AND status='pending'");
            $q->execute([$decision,$uid,$note?:null,$id]);
            if($q->rowCount()!==1)throw new RuntimeException('Request changed; reload and retry.');
            $writeEvent((int)$req['customer_id'],(int)$req['reseller_id'],'site_request_'.$decision,'Request #'.$id.' · '.$req['site_name'].' · '.$req['lan_cidr'].($note?' · '.$note:''));
            $msg='Site request '.$decision.'. Approval does not provision a peer or route.';
        }else{throw new RuntimeException('Action not permitted.');}
    }catch(Throwable $e){
        if($db->inTransaction()) $db->rollBack();
        $err=($e instanceof InvalidArgumentException||$e instanceof RuntimeException)?$e->getMessage():'Operation failed.';
    }
}

$customerPages = ['dashboard','routers','remote-access','configuration','credentials','subscription','activity'];
$managementPages = ['dashboard','routers','configuration','plans','customers','site-requests','subscriptions','payments'];
$allowedPages = $customer ? $customerPages : $managementPages;
$mvPage = $configToken ? 'configuration' : (in_array($act, $allowedPages, true) ? $act : 'dashboard');

$subWhere=[]; $subArgs=[]; $siteWhere=[]; $siteArgs=[]; $reqWhere=[]; $reqArgs=[];
if($reseller){
    $subWhere[]='s.reseller_id=?';$subArgs[]=$rid;
    $siteWhere[]='s.reseller_id=?';$siteArgs[]=$rid;
    $reqWhere[]='r.reseller_id=?';$reqArgs[]=$rid;
}elseif(!$a){
    $subWhere[]='s.customer_id=?';$subArgs[]=$uid;
    $siteWhere[]='s.customer_id=?';$siteArgs[]=$uid;
    $reqWhere[]='r.customer_id=?';$reqArgs[]=$uid;
}
$subs=[];$sites=[];$siteRequests=[];$payments=[];$plans=[];$customers=[];
if(!$customer){
    $sql='SELECT s.*,p.name plan_name,c.username customer_username FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id JOIN tbl_customers c ON c.id=s.customer_id'.($subWhere?' WHERE '.implode(' AND ',$subWhere):'').' ORDER BY s.id DESC LIMIT 200';
    $q=$db->prepare($sql);$q->execute($subArgs);$subs=$q->fetchAll(PDO::FETCH_ASSOC);
}
$needSites=!$customer || in_array($mvPage,['dashboard','routers','remote-access','configuration','credentials'],true);
if($needSites){
    $sql="SELECT s.*,CASE WHEN s.last_handshake>=DATE_SUB(NOW(),INTERVAL 10 MINUTE) THEN 'online' ELSE 'offline' END tunnel_status,c.username customer_username FROM tbl_managed_vpn_sites s JOIN tbl_customers c ON c.id=s.customer_id".($siteWhere?' WHERE '.implode(' AND ',$siteWhere):'').' ORDER BY s.id DESC LIMIT 200';
    $q=$db->prepare($sql);$q->execute($siteArgs);$sites=$q->fetchAll(PDO::FETCH_ASSOC);
}
if(!$customer || $mvPage==='routers'){
    $sql="SELECT r.*,c.username customer_username,(SELECT j.status FROM tbl_managed_vpn_provision_jobs j WHERE j.request_id=r.id LIMIT 1) provision_job_status,(SELECT s.provisioning_state FROM tbl_managed_vpn_sites s WHERE s.customer_id=r.customer_id AND s.lan_cidr=r.lan_cidr ORDER BY s.id DESC LIMIT 1) provision_state FROM tbl_managed_vpn_site_requests r JOIN tbl_customers c ON c.id=r.customer_id".($reqWhere?' WHERE '.implode(' AND ',$reqWhere):'').' ORDER BY r.id DESC LIMIT 200';
    $q=$db->prepare($sql);$q->execute($reqArgs);$siteRequests=$q->fetchAll(PDO::FETCH_ASSOC);
}
if(!$customer){
    $paymentWhere=[];$paymentArgs=[];
    if($reseller){$paymentWhere[]='p.reseller_id=?';$paymentArgs[]=$rid;}elseif(!$admin){$paymentWhere[]='p.customer_id=?';$paymentArgs[]=$uid;}
    $sql="SELECT p.*,c.username customer_username,pl.name plan_name FROM tbl_managed_vpn_payments p JOIN tbl_customers c ON c.id=p.customer_id JOIN tbl_managed_vpn_plans pl ON pl.id=p.plan_id".($paymentWhere?' WHERE '.implode(' AND ',$paymentWhere):'').' ORDER BY p.id DESC LIMIT 100';
    $q=$db->prepare($sql);$q->execute($paymentArgs);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
}
if($customer && $mvPage==='subscription')$plans=ORM::for_table('tbl_managed_vpn_plans')->where('enabled',1)->where_gt('price',0)->order_by_asc('price')->find_array();
elseif(!$customer)$plans=ORM::for_table('tbl_managed_vpn_plans')->where('enabled',1)->order_by_asc('price')->find_array();
if($admin)$customers=ORM::for_table('tbl_customers')->order_by_asc('username')->limit(500)->find_array();
elseif($reseller)$customers=ORM::for_table('tbl_customers')->where('reseller_id',$rid)->order_by_asc('username')->limit(500)->find_array();
if ($customer && $mvPage === 'activity') {
    $q=$db->prepare('SELECT event_type,details,created_at FROM tbl_managed_vpn_events WHERE customer_id=? ORDER BY id DESC LIMIT 100');
    $q->execute([$uid]); $mvEvents=$q->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('mv_events',$mvEvents);
}
$mvAjax=!empty($_SERVER['HTTP_X_MV_AJAX']) && $_SERVER['HTTP_X_MV_AJAX']==='1';
$ui->assign('mv_ajax',$mvAjax);
$ui->assign('mv_page',$mvPage);
$ui->assign('_admin',$a?:[]);$ui->assign('_user',$customer);$ui->assign('_title','Managed Remote Access VPN');$ui->assign('_system_menu','managed-vpn');
$ui->assign('mv_admin',$admin);$ui->assign('mv_reseller',$reseller);$ui->assign('mv_msg',$msg);$ui->assign('mv_err',$err);
$ui->assign('mv_config_token',$configToken);$ui->assign('mv_config_site_id',$configSiteId);$ui->assign('mv_payments',$payments);$ui->assign('mv_subs',$subs);$ui->assign('mv_sites',$sites);$ui->assign('mv_site_requests',$siteRequests);$ui->assign('mv_plans',$plans);$ui->assign('mv_customers',$customers);$ui->assign('mv_customer_id',$uid);
$ui->assign('mv_csrf',Csrf::generateAndStoreToken());
$ui->assign('mv_operation_key',bin2hex(random_bytes(16)));
if($reseller){
    $q=$db->prepare("SELECT balance,reserved_balance FROM tbl_reseller_wallets WHERE reseller_id=? LIMIT 1");
    $q->execute([$rid]); $wallet=$q->fetch(PDO::FETCH_ASSOC)?:['balance'=>0,'reserved_balance'=>0];
    $ui->assign('mv_wallet_balance',(float)$wallet['balance']);
    $ui->assign('mv_wallet_reserved',(float)$wallet['reserved_balance']);
    $ui->assign('mv_wallet_available',max(0,(float)$wallet['balance']-(float)$wallet['reserved_balance']));
}
if($customer){
    $customerSub=null;$customerPayments=[];$canCreateSite=false;
    $paymentGateways=[];
    if($mvPage==='subscription'){
        $gatewayQuery=$db->query("SELECT gateway,display_name,receiver_number FROM tbl_autopayment_gateway_settings WHERE is_enabled=1 AND TRIM(receiver_number)<>'' ORDER BY FIELD(gateway,'bkash_personal','bkash_merchant','nagad','rocket')");
        $paymentGateways=$gatewayQuery->fetchAll(PDO::FETCH_ASSOC);
    }
    $ui->assign('mv_payment_gateways',$paymentGateways);
    $ui->assign('mv_payment_reference',(string)($customer['username']??''));
    if(in_array($mvPage,['dashboard','subscription','routers'],true)){
        $q=$db->prepare("SELECT s.*,p.name plan_name,COALESCE(NULLIF(s.router_limit,0),p.site_limit) router_limit FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id WHERE s.customer_id=? ORDER BY s.id DESC LIMIT 1");
        $q->execute([$uid]); $customerSub=$q->fetch(PDO::FETCH_ASSOC)?:null;
    }
    if($mvPage==='routers' && $customerSub && $customerSub['status']==='active' && strtotime($customerSub['expires_at'])>time()){
        $countSites=$db->prepare("SELECT COUNT(*) FROM tbl_managed_vpn_sites WHERE subscription_id=? AND status NOT IN ('revoked','expired','failed') AND provisioning_state NOT IN ('failed','revoked')");
        $countSites->execute([(int)$customerSub['id']]); $siteCount=(int)$countSites->fetchColumn();
        $countRequests=$db->prepare("SELECT COUNT(*) FROM tbl_managed_vpn_site_requests r WHERE r.customer_id=? AND (r.subscription_id=? OR r.subscription_id=0) AND r.status IN ('pending','approved') AND NOT EXISTS (SELECT 1 FROM tbl_managed_vpn_sites s WHERE s.customer_id=r.customer_id AND s.lan_cidr=r.lan_cidr)");
        $countRequests->execute([$uid,(int)$customerSub['id']]); $requestCount=(int)$countRequests->fetchColumn();
        $canCreateSite=($siteCount+$requestCount)<(int)$customerSub['router_limit'];
    }
    if($mvPage==='subscription'){
        $q=$db->prepare("SELECT id,plan_id,subscription_id,amount,quantity,payment_method,status,created_at FROM tbl_managed_vpn_payments WHERE customer_id=? ORDER BY id DESC LIMIT 20");
        $q->execute([$uid]); $customerPayments=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    $ui->assign('mv_can_create_site',$canCreateSite);
    $ui->assign('mv_customer_sub',$customerSub);
    $ui->assign('mv_customer_payments',$customerPayments);
    $ui->display('customer/managed-vpn.tpl');
    exit;
}
$ui->display('admin/vpn/managed.tpl');
