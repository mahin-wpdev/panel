<?php
require_once __DIR__.'/../autoload/ResellerSecurity.php';
require_once __DIR__.'/../autoload/ManagedVpnNetwork.php';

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
$msg=''; $err='';
$act=(string)($routes[1]??'dashboard');
$actorType=$admin?'admin':($reseller?'reseller':'customer');

$writeEvent=function(int $customerId,int $resellerId,string $type,string $details='')use($db,$actorType,$uid){
    $q=$db->prepare('INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details,ip_address) VALUES(0,?,?,?,?,?,?,?)');
    $q->execute([$customerId,$resellerId,$actorType,$uid,$type,$details,$_SERVER['REMOTE_ADDR']??null]);
};

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!Csrf::check(_post('csrf_token'))){http_response_code(400);$err='Invalid CSRF token.';}
    else try{
        if($act==='plan-save'&&$admin){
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
                $q=$db->query("SELECT lan_cidr FROM tbl_managed_vpn_sites UNION SELECT lan_cidr FROM tbl_managed_vpn_site_requests WHERE status IN ('pending','approved')");
                $existing=array_column($q->fetchAll(PDO::FETCH_ASSOC),'lan_cidr');
                $valid=ManagedVpnNetwork::validateCustomerLan($cidr,$existing);
                $q=$db->prepare("INSERT INTO tbl_managed_vpn_site_requests(customer_id,reseller_id,site_name,lan_cidr,status,requested_by_type,requested_by_id) VALUES(?,?,?,?,'pending',?,?)");
                $q->execute([$cid,$owner,$name,$valid['cidr'],$actorType,$uid]);
                $requestId=(int)$db->lastInsertId();
                $writeEvent($cid,$owner,'site_request_created','Request #'.$requestId.' · '.$name.' · '.$valid['cidr']);
                $msg='Site request submitted. Admin approval is required; no route, peer or charge has been created.';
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
        $err=($e instanceof InvalidArgumentException||$e instanceof RuntimeException)?$e->getMessage():'Operation failed.';
    }
}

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
$sql='SELECT s.*,p.name plan_name,c.username customer_username FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id JOIN tbl_customers c ON c.id=s.customer_id'.($subWhere?' WHERE '.implode(' AND ',$subWhere):'').' ORDER BY s.id DESC LIMIT 200';
$q=$db->prepare($sql);$q->execute($subArgs);$subs=$q->fetchAll(PDO::FETCH_ASSOC);
$sql='SELECT s.*,c.username customer_username FROM tbl_managed_vpn_sites s JOIN tbl_customers c ON c.id=s.customer_id'.($siteWhere?' WHERE '.implode(' AND ',$siteWhere):'').' ORDER BY s.id DESC LIMIT 200';
$q=$db->prepare($sql);$q->execute($siteArgs);$sites=$q->fetchAll(PDO::FETCH_ASSOC);
$sql='SELECT r.*,c.username customer_username FROM tbl_managed_vpn_site_requests r JOIN tbl_customers c ON c.id=r.customer_id'.($reqWhere?' WHERE '.implode(' AND ',$reqWhere):'').' ORDER BY r.id DESC LIMIT 200';
$q=$db->prepare($sql);$q->execute($reqArgs);$siteRequests=$q->fetchAll(PDO::FETCH_ASSOC);
$plans=ORM::for_table('tbl_managed_vpn_plans')->where('enabled',1)->order_by_asc('price')->find_array();
$customers=$admin?ORM::for_table('tbl_customers')->order_by_asc('username')->limit(500)->find_array():($reseller?ORM::for_table('tbl_customers')->where('reseller_id',$rid)->order_by_asc('username')->limit(500)->find_array():[]);
$ui->assign('_admin',$a?:[]);$ui->assign('_user',$customer);$ui->assign('_title','Managed Remote Access VPN');$ui->assign('_system_menu','managed-vpn');
$ui->assign('mv_admin',$admin);$ui->assign('mv_reseller',$reseller);$ui->assign('mv_msg',$msg);$ui->assign('mv_err',$err);
$ui->assign('mv_subs',$subs);$ui->assign('mv_sites',$sites);$ui->assign('mv_site_requests',$siteRequests);$ui->assign('mv_plans',$plans);$ui->assign('mv_customers',$customers);$ui->assign('mv_customer_id',$uid);
$ui->assign('mv_csrf',Csrf::generateAndStoreToken());$ui->display('admin/vpn/managed.tpl');
