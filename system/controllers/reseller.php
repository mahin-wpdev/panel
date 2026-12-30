<?php
require_once __DIR__ . '/../autoload/ResellerWallet.php';
require_once __DIR__ . '/../autoload/ResellerCustomerWallet.php';
require_once __DIR__ . '/../autoload/ResellerExpiryDateEditor.php';
require_once __DIR__ . '/../autoload/ResellerPackageManager.php';
require_once __DIR__ . '/../autoload/ResellerNotificationTemplates.php';
require_once __DIR__ . '/../autoload/ResellerNotificationCenter.php';
require_once __DIR__ . '/../autoload/ResellerSmsManagement.php';
require_once __DIR__.'/../autoload/ProfitSummary.php';
require_once __DIR__.'/../autoload/ResellerAccounting.php';
require_once __DIR__.'/../autoload/ResellerSettings.php';
require_once __DIR__.'/../autoload/ResellerSecurity.php';
require_once __DIR__.'/../autoload/ResellerAudit.php';
_admin();
$GLOBALS['admin']=$admin;

/** Resolve the configured/fallback driver path without invoking a helper that persists inferred device values. */
function reseller_readonly_device_class($plan): string
{
    $deviceClass = trim((string)($plan['device'] ?? ''));
    if ($deviceClass !== '') return $deviceClass;
    if ((int)($plan['is_radius'] ?? 0) === 1) return 'Radius';
    return strtoupper((string)($plan['type'] ?? '')) === 'PPPOE' ? 'MikrotikPppoe' : 'MikrotikHotspot';
}

/** Resolve a customer's live session without conflating account status with router status. */
function reseller_dashboard_live_status($customer, $activeRecharge, int $ttl = 15): string
{
    static $routerChecks = 0;
    $maxRouterChecks = 50;
    $resellerId = (int)($customer['reseller_id'] ?? 0);
    $customerId = (int)($customer['id'] ?? 0);
    $routerId = 0;
    $plan = null;
    if ($activeRecharge) {
        $plan = ORM::for_table('tbl_plans')->find_one((int)$activeRecharge['plan_id']);
        if ($plan) {
            $router = ORM::for_table('tbl_routers')->where('name', (string)$plan['routers'])->find_one();
            $routerId = $router ? (int)$router['id'] : 0;
        }
    }
    $cacheKey = $resellerId . ':' . $routerId . ':' . $customerId;
    $now = time();
    $cache = $_SESSION['reseller_live_status_cache'] ?? [];
    if (!is_array($cache)) $cache = [];
    if (isset($cache[$cacheKey]['checked_at'], $cache[$cacheKey]['status'])
        && ($now - (int)$cache[$cacheKey]['checked_at']) < $ttl) {
        return (string)$cache[$cacheKey]['status'];
    }

    if (!$activeRecharge) {
        // No active service means there is no authoritative router/session to query.
        $status = 'Unknown';
    } elseif ($routerChecks >= $maxRouterChecks) {
        return 'Not checked';
    } else {
        $status = 'Unknown';
        try {
            if ($plan && $routerId > 0) {
                $deviceClass = reseller_readonly_device_class($plan);
                $deviceFile = __DIR__ . '/../devices/' . $deviceClass . '.php';
                if ($deviceFile && is_file($deviceFile) && $deviceClass !== '') {
                    require_once $deviceFile;
                    ini_set('default_socket_timeout', '5');
                    $routerChecks++;
                    $online = (new $deviceClass())->online_customer($customer, $plan['routers']);
                    if ($online === true) $status = 'Online';
                    elseif ($online === false) $status = 'Offline';
                }
            }
        } catch (Throwable $e) {
            $status = 'Unknown';
        }
    }

    foreach ($cache as $key => $entry) {
        if (!isset($entry['checked_at']) || ($now - (int)$entry['checked_at']) >= 60) unset($cache[$key]);
    }
    $cache[$cacheKey] = ['status' => $status, 'checked_at' => $now];
    $_SESSION['reseller_live_status_cache'] = $cache;
    return $status;
}

/** Resolve dashboard live status with one batch query per router where supported. */
function reseller_dashboard_live_statuses($customers, array $activeByCustomer, int $ttl = 15): array
{
    $now = time();
    $cache = $_SESSION['reseller_live_status_cache'] ?? [];
    if (!is_array($cache)) $cache = [];
    $results = [];
    $groups = [];
    foreach ($customers as $customer) {
        $customerId = (int)$customer['id'];
        $resellerId = (int)$customer['reseller_id'];
        $active = $activeByCustomer[$customerId] ?? null;
        if (!$active) { $results[$customerId] = 'Unknown'; continue; }
        $plan = ORM::for_table('tbl_plans')->find_one((int)$active['plan_id']);
        if (!$plan) { $results[$customerId] = 'Unknown'; continue; }
        $router = ORM::for_table('tbl_routers')->where('name', (string)$plan['routers'])->find_one();
        if (!$router) { $results[$customerId] = 'Unknown'; continue; }
        $routerId = (int)$router['id'];
        $key = $resellerId . ':' . $routerId . ':' . $customerId;
        if (isset($cache[$key]['checked_at'], $cache[$key]['status']) && ($now - (int)$cache[$key]['checked_at']) < $ttl) {
            $results[$customerId] = (string)$cache[$key]['status'];
            continue;
        }
        $deviceClass = reseller_readonly_device_class($plan);
        $groupKey = $routerId . ':' . $deviceClass;
        $groups[$groupKey]['router_id'] = $routerId;
        $groups[$groupKey]['router_name'] = (string)$plan['routers'];
        $groups[$groupKey]['device_class'] = $deviceClass;
        $groups[$groupKey]['customers'][] = $customer;
        $groups[$groupKey]['keys'][$customerId] = $key;
    }

    $routerCalls = 0;
    $fallbackChecks = 0;
    foreach ($groups as $group) {
        $statuses = null;
        $deviceFile = __DIR__ . '/../devices/' . $group['device_class'] . '.php';
        if ($routerCalls >= 50) {
            $statuses = array_fill_keys(array_map(static fn($c) => (int)$c['id'], $group['customers']), 'Not checked');
        } elseif ($deviceFile && is_file($deviceFile) && $group['device_class'] !== '') {
            require_once $deviceFile;
            ini_set('default_socket_timeout', '5');
            try {
                $device = new $group['device_class']();
                if (method_exists($device, 'online_customers')) {
                    $routerCalls++;
                    $statuses = $device->online_customers($group['customers'], $group['router_name']);
                } else {
                    $statuses = [];
                    foreach ($group['customers'] as $customer) {
                        if ($routerCalls >= 50 || $fallbackChecks >= 50) { $statuses[(int)$customer['id']] = 'Not checked'; continue; }
                        $routerCalls++; $fallbackChecks++;
                        $value = $device->online_customer($customer, $group['router_name']);
                        $statuses[(int)$customer['id']] = $value === true ? true : ($value === false ? false : null);
                    }
                }
            } catch (Throwable $e) { $statuses = null; }
        }
        foreach ($group['customers'] as $customer) {
            $customerId = (int)$customer['id'];
            $value = is_array($statuses) ? ($statuses[$customerId] ?? null) : null;
            $status = $value === 'Not checked' ? 'Not checked' : ($value === true ? 'Online' : ($value === false ? 'Offline' : 'Unknown'));
            $results[$customerId] = $status;
            if ($status !== 'Not checked') $cache[$group['keys'][$customerId]] = ['status' => $status, 'checked_at' => $now];
        }
    }
    foreach ($cache as $key => $entry) if (!isset($entry['checked_at']) || ($now - (int)$entry['checked_at']) >= 60) unset($cache[$key]);
    $_SESSION['reseller_live_status_cache'] = $cache;
    return $results;
}

/** Fetch real live session status and connection identifiers from the assigned router/RADIUS backend. */
function reseller_customer_session_snapshots($customers, array $activeByCustomer, int $ttl = 15): array
{
    $now = time();
    $cache = $_SESSION['reseller_live_session_cache'] ?? [];
    if (!is_array($cache)) $cache = [];
    $results = [];
    $groups = [];
    foreach ($customers as $customer) {
        $id = (int)$customer['id'];
        $key = (int)($customer['reseller_id'] ?? 0) . ':' . $id;
        if (isset($cache[$key]['checked_at'], $cache[$key]['snapshot']) && ($now - (int)$cache[$key]['checked_at']) < $ttl) {
            $results[$id] = $cache[$key]['snapshot'];
            continue;
        }
        $active = $activeByCustomer[$id] ?? null;
        if (!$active) { $results[$id] = ['status'=>'Unknown','ip_address'=>'','mac_address'=>'']; continue; }
        $plan = ORM::for_table('tbl_plans')->find_one((int)$active['plan_id']);
        if (!$plan) { $results[$id] = ['status'=>'Unknown','ip_address'=>'','mac_address'=>'']; continue; }
        $router = ORM::for_table('tbl_routers')->where('name',(string)$plan['routers'])->find_one();
        if (!$router) { $results[$id] = ['status'=>'Unknown','ip_address'=>'','mac_address'=>'']; continue; }
        $deviceClass = reseller_readonly_device_class($plan);
        $groupKey = (int)$router['id'].':'.$deviceClass;
        $groups[$groupKey]['router_name']=(string)$plan['routers'];
        $groups[$groupKey]['device_class']=$deviceClass;
        $groups[$groupKey]['customers'][]=$customer;
        $groups[$groupKey]['keys'][$id]=$key;
    }
    $calls = 0;
    foreach ($groups as $group) {
        $snapshots = null;
        $deviceFile = __DIR__.'/../devices/'.$group['device_class'].'.php';
        if ($calls < 50 && $group['device_class'] !== '' && is_file($deviceFile)) {
            require_once $deviceFile;
            try {
                ini_set('default_socket_timeout','5');
                $device = new $group['device_class']();
                if (method_exists($device,'customer_session_details')) {
                    $calls++;
                    $snapshots = $device->customer_session_details($group['customers'],$group['router_name']);
                } elseif (method_exists($device,'online_customers')) {
                    $calls++;
                    $online = $device->online_customers($group['customers'],$group['router_name']);
                    if (is_array($online)) {
                        $snapshots=[];
                        foreach ($group['customers'] as $customer) {
                            $value=$online[(int)$customer['id']]??null;
                            $snapshots[(int)$customer['id']]=['online'=>is_bool($value)?$value:null,'ip_address'=>'','mac_address'=>''];
                        }
                    }
                }
            } catch (Throwable $e) { $snapshots=null; }
        }
        foreach ($group['customers'] as $customer) {
            $id=(int)$customer['id'];
            $row=is_array($snapshots)?($snapshots[$id]??null):null;
            $online=is_array($row)&&array_key_exists('online',$row)?$row['online']:null;
            $snapshot=[
                'status'=>$online===true?'Online':($online===false?'Offline':'Unknown'),
                'ip_address'=>is_array($row)?(string)($row['ip_address']??''):'',
                'mac_address'=>is_array($row)?(string)($row['mac_address']??''):'',
            ];
            $results[$id]=$snapshot;
            $cache[$group['keys'][$id]]=['snapshot'=>$snapshot,'checked_at'=>$now];
        }
    }
    foreach ($cache as $key=>$entry) if (!isset($entry['checked_at']) || ($now-(int)$entry['checked_at'])>=60) unset($cache[$key]);
    $_SESSION['reseller_live_session_cache']=$cache;
    return $results;
}

$isAdmin=in_array($admin['user_type'],['SuperAdmin','Admin'],true);
if($isAdmin && in_array($action,['notification-approvals','notification-logs'],true)){
    CustomerEventNotifications::ensureSchema();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/notification-approvals'),'e','Invalid or expired request token.');
        try{$op=(string)_post('notification_action');$id=(int)_post('notification_id');$kind=(string)_post('notification_kind');
            if($kind==='reseller'){if($op==='approve')ResellerNotificationCenter::adminApprove($id,(int)$admin['id']);elseif($op==='reject')ResellerNotificationCenter::adminReject($id,(int)$admin['id']);else throw new RuntimeException('Invalid action.');}
            elseif($op==='approve')CustomerEventNotifications::approve($id,(int)$admin['id']);
            elseif($op==='reject')CustomerEventNotifications::reject($id,(int)$admin['id']);
            else throw new RuntimeException('Invalid action.');
            r2(getUrl('reseller/notification-approvals'),'s',$op==='approve'?'Notification approved and submitted to gateway.':'Notification rejected.');
        }catch(Throwable $e){r2(getUrl('reseller/notification-approvals'),'e',$e->getMessage());}
    }
    $ui->assign('notification_pending',CustomerEventNotifications::pending());
    $ui->assign('reseller_notification_pending',ResellerNotificationCenter::adminPending());
    $ui->assign('reseller_notification_logs',ResellerNotificationCenter::adminHistory());
    $ui->assign('notification_logs',CustomerEventNotifications::logs());
    $ui->assign('notification_csrf',Csrf::generateAndStoreToken());
    $ui->assign('_title',$action==='notification-logs'?'Notification Delivery Logs':'Notification Approvals');
    $ui->display('admin/reseller/notification-approvals.tpl');return;
}
$isReseller=$admin['user_type']==='Agent';
$ui->assign('_title',$isReseller?'Reseller Dashboard':'Reseller Management');
$ui->assign('_system_menu','reseller');
$ui->assign('_admin',$admin);
$action=$routes[1] ?? 'list';
$denyResellerAccess = static function (string $message) use ($ui): void {
    http_response_code(403);
    $ui->assign('_title', 'Access denied');
    $ui->assign('access_denied_message', $message);
    $ui->display('admin/403.tpl');
    exit;
};
if($action==='audit'){
    if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin may view the reseller audit trail.');
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller'),'e','Reseller audit migration is required before opening the Audit Dashboard.');
    $filters=['search'=>trim((string)_req('search','')),'action'=>trim((string)_req('event','')),'actor'=>trim((string)_req('actor','')),'reseller_id'=>(int)_req('reseller_id',0),'from'=>trim((string)_req('from','')),'to'=>trim((string)_req('to',''))];
    foreach(['from','to'] as $field)if($filters[$field]!==''){$d=DateTime::createFromFormat('!Y-m-d',$filters[$field]);if(!$d||$d->format('Y-m-d')!==$filters[$field])r2(getUrl('reseller/audit'),'e','Invalid audit date filter.');}
    if($filters['from']!==''&&$filters['to']!==''&&$filters['from']>$filters['to'])r2(getUrl('reseller/audit'),'e','Audit start date cannot be after end date.');
    $where=[];$params=[];if($filters['search']!==''){$like='%'.$filters['search'].'%';$where[]='(a.action LIKE ? OR a.actor_username LIKE ? OR a.ip_address LIKE ? OR a.previous_value LIKE ? OR a.new_value LIKE ? OR a.meta LIKE ?)';array_push($params,$like,$like,$like,$like,$like,$like);}if($filters['action']!==''){$where[]='a.action LIKE ?';$params[]='%'.$filters['action'].'%';}if($filters['actor']!==''){$where[]='a.actor_username LIKE ?';$params[]='%'.$filters['actor'].'%';}if($filters['reseller_id']>0){$where[]='a.reseller_id=?';$params[]=$filters['reseller_id'];}if($filters['from']!==''){$where[]='a.created_at>=?';$params[]=$filters['from'].' 00:00:00';}if($filters['to']!==''){$where[]='a.created_at<=?';$params[]=$filters['to'].' 23:59:59';}
    $sql='SELECT a.*,r.name reseller_name,u.username reseller_username FROM tbl_reseller_audit_trail a LEFT JOIN tbl_resellers r ON r.id=a.reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY a.id DESC LIMIT 500';$q=ORM::get_db()->prepare($sql);$q->execute($params);$auditRows=$q->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('audit_rows',$auditRows);$ui->assign('audit_filters',$filters);$ui->assign('audit_resellers',ORM::for_table('tbl_resellers')->order_by_asc('name')->find_array());$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/audit.tpl');return;
}
if(in_array($action,['payment-review','payment-approve','payment-reject','payment-reverse','payment-reconcile'],true)){
    require_once __DIR__.'/../autoload/AdminPaymentManagement.php';
    if($action==='payment-reconcile'){
        if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin may reconcile SMS payment receipts.');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token'))||(string)_post('confirm_receipt_reconcile')!=='1')r2(getUrl('reseller/payment-review'),'e','Admin confirmation is required for SMS receipt reconciliation.');
        try{$result=AdminPaymentManagement::reconcileSmsReceipt((int)_post('source_id'),(string)_post('receipt_outcome'),(string)_post('reason'),(int)$admin['id']);_log('Admin SMS receipt reconciliation #'.(int)_post('source_id').' => '.(string)_post('receipt_outcome'));r2(getUrl('reseller/payment-review'),'s',$result['message']);}
        catch(Throwable $e){r2(getUrl('reseller/payment-review'),'e',$e->getMessage());}
    }
    if(in_array($action,['payment-approve','payment-reject','payment-reverse'],true)&&!ResellerAudit::schemaReady())r2(getUrl('reseller/payment-review'),'e','Reseller audit migration is required before processing payments.');
    if(!$isAdmin)$denyResellerAccess('Unified Admin Payment Management is restricted to Admin and SuperAdmin.');
    if(in_array($action,['payment-approve','payment-reject','payment-reverse'],true) && (string)_post('source_type')==='reseller_topup')r2(getUrl('reseller/payment-review'),'e','Reseller wallet top-up requests have been discontinued. Use Admin Wallet Management for manual credits.');
    if($action==='payment-approve'){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token'))||(string)_post('confirm_payment_action')!=='1')r2(getUrl('reseller/payment-review'),'e','Invalid request or missing Admin confirmation.');
        try{$sourceType=(string)_post('source_type');$sourceId=(int)_post('source_id');$beforePayment=ResellerAudit::paymentSnapshot($sourceType,$sourceId);$result=AdminPaymentManagement::approve($sourceType,$sourceId,[
            'gateway'=>(string)_post('gateway'),'transaction_id'=>(string)_post('transaction_id'),'sender_number'=>(string)_post('sender_number'),
            'amount'=>(string)_post('amount'),'reference'=>(string)_post('reference'),'reason'=>(string)_post('reason')],(int)$admin['id']);
            $afterPayment=ResellerAudit::paymentSnapshot($sourceType,$sourceId);ResellerAudit::record('payment.approved',(int)($afterPayment['reseller_id']??$beforePayment['reseller_id']??0),$beforePayment,$afterPayment,['source_type'=>$sourceType,'source_id'=>$sourceId]);
            _log('Admin payment verification source '.(string)_post('source_type').' #'.(int)_post('source_id').' by Admin #'.$admin['id']);
            r2(getUrl('reseller/payment-review'),'s',!empty($result['duplicate'])?'Payment was already processed.':'Payment verified and approved.');
        }catch(Throwable $e){r2(getUrl('reseller/payment-review'),'e',$e->getMessage());}
    }
    if($action==='payment-reject'){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token'))||(string)_post('confirm_payment_reject')!=='1')r2(getUrl('reseller/payment-review'),'e','Invalid request or missing Admin confirmation.');
        try{$sourceType=(string)_post('source_type');$sourceId=(int)_post('source_id');$beforePayment=ResellerAudit::paymentSnapshot($sourceType,$sourceId);AdminPaymentManagement::reject($sourceType,$sourceId,(int)$admin['id'],(string)_post('reason'));$afterPayment=ResellerAudit::paymentSnapshot($sourceType,$sourceId);ResellerAudit::record('payment.rejected',(int)($afterPayment['reseller_id']??$beforePayment['reseller_id']??0),$beforePayment,$afterPayment,['source_type'=>$sourceType,'source_id'=>$sourceId,'reason'=>(string)_post('reason')]);_log('Admin rejected payment '.(string)_post('source_type').' #'.(int)_post('source_id'));r2(getUrl('reseller/payment-review'),'s','Payment rejected. Original financial history was preserved.');}
        catch(Throwable $e){r2(getUrl('reseller/payment-review'),'e',$e->getMessage());}
    }
    if($action==='payment-reverse'){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token'))||(string)_post('confirm_payment_reversal')!=='1')r2(getUrl('reseller/payment-review'),'e','Invalid request or missing Admin reversal confirmation.');
        try{$sourceType=(string)_post('source_type');$sourceId=(int)_post('source_id');$beforePayment=ResellerAudit::paymentSnapshot($sourceType,$sourceId);$result=AdminPaymentManagement::reverse($sourceType,$sourceId,(int)$admin['id'],(string)_post('reason'),(string)_post('operation_key'));if(empty($result['duplicate']))ResellerAudit::record('payment.reversed',(int)($beforePayment['reseller_id']??0),$beforePayment,['reversed'=>true,'adjustment_id'=>$result['adjustment_id']??null],['source_type'=>$sourceType,'source_id'=>$sourceId,'reason'=>(string)_post('reason')]);_log('Admin payment reversal '.(string)_post('source_type').' #'.(int)_post('source_id').' by Admin #'.$admin['id']);r2(getUrl('reseller/payment-review'),'s',!empty($result['duplicate'])?'This payment was already reversed.':'Payment reversal adjustment recorded; original payment retained.');}
        catch(Throwable $e){r2(getUrl('reseller/payment-review'),'e',$e->getMessage());}
    }
    $filters=['from'=>(string)_req('from',''),'to'=>(string)_req('to',''),'reseller_id'=>(int)_req('reseller_id',0),'payment_type'=>(string)_req('payment_type','all'),'search'=>(string)_req('search','')];
    foreach(['from','to'] as $field){if($filters[$field]!==''){$d=DateTime::createFromFormat('!Y-m-d',$filters[$field]);if(!$d||$d->format('Y-m-d')!==$filters[$field])r2(getUrl('reseller/payment-review'),'e','Invalid payment date filter.');}}
    if($filters['from']!==''&&$filters['to']!==''&&$filters['from']>$filters['to'])r2(getUrl('reseller/payment-review'),'e','Payment start date cannot be after end date.');
    $payments=AdminPaymentManagement::listPayments($filters);$resellers=ORM::for_table('tbl_resellers')->table_alias('r')->select_many('r.id','r.name','u.username')->join('tbl_users',['r.user_id','=','u.id'],'u')->order_by_asc('r.name')->find_array();
    $summary=['total'=>count($payments),'pending'=>0,'paid'=>0,'rejected'=>0,'reversed'=>0];foreach($payments as $payment){$status=(string)$payment['status'];if(in_array($status,['pending','review','expired','unverified','processing'],true))$summary['pending']++;elseif(in_array($status,['paid','credited','completed','recharged'],true))$summary['paid']++;elseif(in_array($status,['rejected','failed','cancelled'],true))$summary['rejected']++;elseif($status==='reversed')$summary['reversed']++;}
    $ui->assign('_title','Unified Admin Payment Management');$ui->assign('is_reseller_view',false);$ui->assign('payment_rows',$payments);$ui->assign('payment_filters',$filters);$ui->assign('payment_resellers',$resellers);$ui->assign('payment_summary',$summary);
    $ui->assign('payment_categories',['all'=>'All Payment Types','bkash'=>'bKash','nagad'=>'Nagad','rocket'=>'Rocket','customer_wallet_topup'=>'Customer Wallet Top-up','customer_package_payment'=>'Customer Package Payment','send_money'=>'Send Money','sms_gateway_inbox'=>'SMS Gateway Inbox']);
    $ui->assign('payment_gateways',ResellerWallet::gateways());$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/payment-management.tpl');return;
}

if(in_array($action,['payment-overview','payment-all'],true)){
    if(!$isAdmin && !$isReseller)$denyResellerAccess('You do not have permission to view payments.');
    require_once __DIR__.'/../autoload/PaymentDashboard.php';
    $paymentProfile=$isReseller?ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one():null;
    if($isReseller && !$paymentProfile)$denyResellerAccess('Your reseller profile is not active. Please contact an administrator.');
    $paymentScope=$isAdmin?null:(int)$paymentProfile['id'];
    $paymentFilter=(string)($_GET['gateway']??'');
    $ui->assign('is_reseller_view',$isReseller);
    $ui->assign('reseller_screen',$action);
    $ui->assign('profile',$paymentProfile);
    $ui->assign('payment_overview',PaymentDashboard::overview(ORM::get_db(),$paymentScope));
    $ui->assign('payment_rows',PaymentDashboard::history(ORM::get_db(),$paymentScope,$paymentFilter!==''?$paymentFilter:null,$action==='payment-all'?100:20));
    $ui->assign('payment_gateways',ResellerWallet::gateways());
    $ui->assign('payment_filter',$paymentFilter);
    $ui->display('admin/reseller/payment-overview.tpl');return;
}

if($action==='security-management'){
    if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin may manage reseller security.');
    $securityReady=ResellerSecurity::schemaReady();
    $securityRows=[];
    if($securityReady){
        $q=ORM::get_db()->query("SELECT r.id reseller_id,r.name reseller_name,r.status reseller_status,u.username,u.status account_status,COALESCE(ss.two_fa_policy,'optional') two_fa_policy,COALESCE(sc.enabled,0) two_fa_enabled,COALESCE(ss.ip_restriction_enabled,0) ip_restriction_enabled,COALESCE(ss.account_locked,0) account_locked,COALESCE(ss.failed_login_count,0) failed_login_count,ss.lock_until FROM tbl_resellers r JOIN tbl_users u ON u.id=r.user_id LEFT JOIN tbl_reseller_security_settings ss ON ss.reseller_id=r.id LEFT JOIN tbl_reseller_security_credentials sc ON sc.reseller_id=r.id WHERE u.user_type='Agent' ORDER BY r.name");
        $securityRows=$q->fetchAll(PDO::FETCH_ASSOC);
    }else{
        $securityRows=ORM::for_table('tbl_resellers')->table_alias('r')->select_many('r.id','r.name','r.status')->select('u.username')->select('u.status','account_status')->join('tbl_users',['r.user_id','=','u.id'],'u')->where('u.user_type','Agent')->order_by_asc('r.name')->find_array();
    }
    $ui->assign('security_management_ready',$securityReady);$ui->assign('security_management_rows',$securityRows);
    $ui->display('admin/reseller/security-management.tpl');return;
}

if($action==='whatsapp-log'){
    if(!$isReseller)$denyResellerAccess('This log is available to resellers. Admins use Logs > Message Log.');
    $waProfile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();
    if(!$waProfile)$denyResellerAccess('Your reseller profile is not active. Please contact an administrator.');
    $waRows=ORM::for_table('tbl_message_logs')
        ->where('source_type','reseller')
        ->where('reseller_id',(int)$waProfile['id'])
        ->where_like('message_type','%WhatsApp%')
        ->order_by_desc('id')->limit(100)->find_array();
    $ui->assign('is_reseller_view',true);
    $ui->assign('reseller_screen','whatsapp-log');
    $ui->assign('profile',$waProfile);
    $ui->assign('wa_logs',$waRows);
    $ui->display('admin/reseller/whatsapp-log.tpl');return;
}

if($action==='sms-history'&&$isAdmin){
    $db=ORM::get_db();$search=trim((string)_req('q'));$status=strtolower(trim((string)_req('status','all')));$source=strtolower(trim((string)_req('source','all')));$resellerFilter=(int)_req('reseller_id',0);
    $where=["LOWER(m.message_type) LIKE '%sms%'"];$params=[];
    if($status!=='all'&&in_array($status,['sent','success','queued','failed','error','pending','delivered'],true)){$where[]='LOWER(m.status)=?';$params[]=$status;}
    if($source!=='all'&&in_array($source,['admin','reseller'],true)){$where[]='m.source_type=?';$params[]=$source;}
    if($resellerFilter>0){$where[]='m.reseller_id=?';$params[]=$resellerFilter;}
    if($search!==''){$where[]='(m.recipient LIKE ? OR m.message_content LIKE ? OR m.message_type LIKE ? OR m.error_message LIKE ?)';array_push($params,'%'.$search.'%','%'.$search.'%','%'.$search.'%','%'.$search.'%');}
    $sqlWhere=$where?' WHERE '.implode(' AND ',$where):'';
    $query=$db->prepare("SELECT m.id,m.message_type,m.recipient,m.message_content,m.status,m.error_message,m.sent_at,m.source_type,m.reseller_id,r.name reseller_name,u.username reseller_username FROM tbl_message_logs m LEFT JOIN tbl_resellers r ON r.id=m.reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id".$sqlWhere." ORDER BY m.id DESC LIMIT 500");$query->execute($params);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
    $summaryQuery=$db->prepare("SELECT COUNT(*) total_count,SUM(LOWER(status) IN ('sent','success','delivered')) sent_count,SUM(LOWER(status) IN ('failed','error')) failed_count,SUM(LOWER(status) IN ('queued','pending')) pending_count FROM tbl_message_logs m".$sqlWhere);$summaryQuery->execute($params);$summary=$summaryQuery->fetch(PDO::FETCH_ASSOC)?:[];
    $ui->assign('sms_admin_rows',$rows);$ui->assign('sms_admin_summary',$summary);$ui->assign('sms_admin_search',$search);$ui->assign('sms_admin_status',$status);$ui->assign('sms_admin_source',$source);$ui->assign('sms_admin_reseller',$resellerFilter);$ui->assign('sms_admin_resellers',ORM::for_table('tbl_resellers')->order_by_asc('name')->find_array());
    $ui->display('admin/reseller/sms-history-admin.tpl');return;
}

if($action==='customer-admin-wallet'){
    if(!$isAdmin)r2(getUrl('dashboard'),'e','Only Admin may adjust customer wallets.');
    $customerId=(int)_post('customer_id');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-admin-view/').$customerId,'e','Invalid or expired request token.');
    try{
        $result=ResellerCustomerWallet::adminAdjust($customerId,(string)_post('operation'),(string)_post('amount'),(int)$admin['id'],(string)_post('note'),(string)_post('operation_key'));
        _log('Admin #'.(int)$admin['id'].' adjusted customer wallet #'.$customerId.' operation '.(string)_post('operation'));
        r2(getUrl('reseller/customer-admin-view/').$customerId,'s',$result['duplicate']?'This wallet adjustment was already applied.':'Customer wallet updated. New balance: '.number_format($result['balance'],2));
    }catch(Throwable $e){r2(getUrl('reseller/customer-admin-view/').$customerId,'e',$e->getMessage());}
}
if($action==='customer-auto-renewal'){
    $customerId=(int)_post('customer_id');
    $returnUrl=getUrl('reseller/customer-admin-view/').$customerId;
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2($returnUrl,'e','Invalid or expired request token.');
    $renewal=(string)_post('auto_renewal');
    if(!in_array($renewal,['0','1'],true))r2($returnUrl,'e','Invalid auto renewal setting.');
    $customer=ORM::for_table('tbl_customers')->find_one($customerId);
    if(!$customer)r2(getUrl('reseller/ownership'),'e','Customer not found.');
    if($isReseller){
        $owner=ORM::for_table('tbl_resellers')->where('user_id',(int)$admin['id'])->where('status','active')->find_one();
        if(!$owner||(int)$customer['reseller_id']!==(int)$owner['id'])r2(getUrl('reseller/customers'),'e','You may only change auto renewal for your own customers.');
        $returnUrl=getUrl('reseller/customer-view/').$customerId;
    }elseif(!$isAdmin){
        $denyResellerAccess('You do not have permission to change customer auto renewal.');
    }
    $customer->auto_renewal=(int)$renewal;$customer->save();
    _log(($isAdmin?'Admin':'Reseller').' #'.(int)$admin['id'].' set auto renewal='.$renewal.' for customer #'.$customerId);
    r2($returnUrl,'s',$renewal==='1'?'Auto Renewal enabled.':'Auto Renewal disabled.');
}
if($action==='customer-admin-view'){
    if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin may view all-customer details.');
    $customerId=(int)($routes[2]??0);$selected=ORM::for_table('tbl_customers')->find_one($customerId);
    if(!$selected)r2(getUrl('reseller/ownership'),'e','Customer was not found.');
    $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$customerId)->where('status','on')->order_by_desc('id')->find_one();
    $liveSnapshot=reseller_customer_session_snapshots([$selected],$active?[$customerId=>$active->as_array()]:[])[$customerId]??['status'=>'Unknown','ip_address'=>'','mac_address'=>''];
    $reseller=$selected['reseller_id']?ORM::for_table('tbl_resellers')->find_one((int)$selected['reseller_id']):null;
    $onu=ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','olt.name')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where('o.customer_id',$customerId)->find_one();
    $db=ORM::get_db();$summaryQuery=$db->prepare("SELECT COUNT(*) recharge_count,COALESCE(SUM(CAST(price AS DECIMAL(15,2))),0) lifetime_recharge_total FROM tbl_transactions WHERE user_id=? AND type IN ('Hotspot','PPPOE')");$summaryQuery->execute([$customerId]);$summary=$summaryQuery->fetch(PDO::FETCH_ASSOC)?:['recharge_count'=>0,'lifetime_recharge_total'=>0];
    $transactions=ORM::for_table('tbl_transactions')->where('user_id',$customerId)->where_in('type',['Hotspot','PPPOE'])->order_by_desc('id')->limit(50)->find_array();
    $walletLedger=[];if((int)$selected['reseller_id']>0){$q=$db->prepare('SELECT created_at,operation,amount,customer_balance_before,customer_balance_after,note FROM tbl_reseller_customer_wallet_ledger WHERE customer_id=? ORDER BY id DESC LIMIT 50');$q->execute([$customerId]);$walletLedger=$q->fetchAll(PDO::FETCH_ASSOC);}
    $expiryWarning='none';$expiryDaysRemaining=null;if($active){$expiryTimestamp=strtotime(trim((string)$active['expiration'].' '.(string)($active['time']??'00:00:00')));if($expiryTimestamp!==false){$expiryDaysRemaining=(int)floor(($expiryTimestamp-time())/86400);$expiryWarning=$expiryDaysRemaining<0?'expired':($expiryDaysRemaining<=2?'critical':($expiryDaysRemaining<=7?'soon':'ok'));}}
    $ui->assign('admin_customer',$selected);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->assign('admin_wallet_credit_key',bin2hex(random_bytes(16)));$ui->assign('admin_wallet_debit_key',bin2hex(random_bytes(16)));ResellerCustomerWallet::ensureAdminLedger($db);$adminWalletAdjustments=$db->prepare('SELECT * FROM tbl_customer_wallet_adjustments WHERE customer_id=? ORDER BY id DESC LIMIT 50');$adminWalletAdjustments->execute([$customerId]);$ui->assign('admin_customer_wallet_adjustments',$adminWalletAdjustments->fetchAll(PDO::FETCH_ASSOC));$ui->assign('admin_customer_reseller',$reseller);$ui->assign('admin_customer_package',$active);$ui->assign('admin_customer_live',$liveSnapshot);$ui->assign('admin_customer_onu',$onu);$ui->assign('admin_customer_summary',$summary);$ui->assign('admin_customer_transactions',$transactions);$ui->assign('admin_customer_wallet_ledger',$walletLedger);$ui->assign('admin_customer_expiry_warning',$expiryWarning);$ui->assign('admin_customer_expiry_days',$expiryDaysRemaining);
    $ui->display('admin/reseller/admin-customer-view.tpl');return;
}

if($isReseller){
    $profile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();
    if(!$profile)$denyResellerAccess('Your reseller profile is not active. Please contact an administrator.');
    $ui->assign('reseller_can_customer_create',ResellerSettings::effective((int)$profile['id'],'customer_creation'));
    $ui->assign('reseller_can_customer_edit',ResellerSettings::effective((int)$profile['id'],'customer_edit'));$ui->assign('reseller_can_customer_create',ResellerSettings::effective((int)$profile['id'],'customer_creation'));
    $ui->assign('reseller_can_customer_delete',ResellerSettings::effective((int)$profile['id'],'customer_delete'));
    $ui->assign('reseller_can_customer_recharge',ResellerSettings::effective((int)$profile['id'],'customer_recharge'));
    $ui->assign('reseller_can_package_change',ResellerSettings::effective((int)$profile['id'],'package_change'));
    $ui->assign('reseller_can_send_money',ResellerSettings::effective((int)$profile['id'],'send_money'));
    if($action==='customer-sync'){
        $customerId=(int)($routes[2]??0);
        $customer=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',(int)$profile['id'])->find_one();
        if(!$customer)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
        if(!Csrf::check((string)_req('token')))r2(getUrl('reseller/customers'),'e','Invalid or expired CSRF token.');
        $activeRows=ORM::for_table('tbl_user_recharges')->where('customer_id',$customerId)->where('status','on')->order_by_desc('id')->find_many();
        if(!$activeRows)r2(getUrl('reseller/customers'),'e','Cannot sync: customer has no active package.');
        $synced=[];
        try{
            foreach($activeRows as $recharge){
                $plan=ORM::for_table('tbl_plans')->find_one((int)$recharge['plan_id']); if(!$plan)continue;
                $devicePath=Package::getDevice($plan);
                if($_app_stage!=='demo'){
                    if(!is_file($devicePath))throw new RuntimeException('Device driver not found for '.$recharge['routers']);
                    require_once $devicePath; $deviceClass=(string)$plan['device'];
                    if($deviceClass===''||!class_exists($deviceClass))throw new RuntimeException('Device driver class is unavailable.');
                    $device=new $deviceClass();
                    if(method_exists($device,'sync_customer'))$device->sync_customer($customer,$plan);else $device->add_customer($customer,$plan);
                }
                $synced[]=(string)$recharge['routers'];
            }
            if(!$synced)throw new RuntimeException('No valid active package/router was found.');
            _log('Reseller #'.$profile['id'].' synced customer #'.$customerId.' to '.implode(', ',$synced));
            r2(getUrl('reseller/customers'),'s','Customer sync successful: '.implode(', ',$synced));
        }catch(Throwable $e){r2(getUrl('reseller/customers'),'e','Sync failed: '.$e->getMessage());}
    }
    if($action==='notifications'){
        ResellerNotificationCenter::ensureSchema();
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/notifications'),'e','Invalid or expired request token');
            if(_post('notification_action')==='read'){
                ResellerNotificationCenter::markRead((int)$profile['id'],(int)_post('notification_id'));
                r2(getUrl('reseller/notifications'),'s','Notification marked as read.');
            }
            r2(getUrl('reseller/notifications'),'e','Invalid notification action.');
        }
        $items=ResellerNotificationCenter::inbox((int)$profile['id']);
        $unread=0;foreach($items as $item)if(empty($item['read_at']))$unread++;
        $ui->assign('notification_inbox',$items);$ui->assign('notification_unread',$unread);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->assign('_title','Reseller Notifications');$ui->display('admin/reseller/notification-inbox.tpl');return;
    }

    // Preserve the legacy suffix in this request only; GET must never write profile data.
    if(trim((string)$profile['customer_prefix'])==='' && trim((string)$profile['reseller_code'])!==''){
        $profile->customer_prefix=preg_replace('/[^a-z0-9_-]/i','',strtolower($profile['reseller_code']));
    }
    if($action==='security'){
        if($_SERVER['REQUEST_METHOD']==='POST'&&!ResellerAudit::schemaReady())r2(getUrl('reseller/security'),'e','Reseller audit migration is required before changing security settings.');
        if(!ResellerSecurity::schemaReady())r2(getUrl('reseller'),'e','Reseller security database migration is required before using Account Security.');
        $rid=(int)$profile['id'];$uid=(int)$admin['id'];$security=ResellerSecurity::config($rid);
        $selfAllowed=ResellerSettings::effective($rid,'two_fa_security') && (int)$security['allow_self_service']===1 && $security['two_fa_policy']==='optional';
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/security'),'e','Invalid or expired request token');
            try{$op=(string)_post('security_action');
                if(in_array($op,['two_factor_begin','two_factor_confirm','two_factor_disable'],true)&&!$selfAllowed)throw new RuntimeException('Admin has not permitted self-service two-factor management.');
                if($op==='two_factor_begin'){$agent=ORM::for_table('tbl_users')->find_one($uid);if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');$_SESSION['reseller_security_2fa_setup']=['secret'=>ResellerSecurity::generateSecret(),'expires'=>time()+600];r2(getUrl('reseller/security'),'s','Add the secret to your authenticator app, then verify the code.');}
                elseif($op==='two_factor_confirm'){$pending=$_SESSION['reseller_security_2fa_setup']??null;if(!$pending||empty($pending['secret'])||(int)$pending['expires']<time())throw new RuntimeException('Authenticator setup expired. Start again.');if(!ResellerSecurity::verify((string)$pending['secret'],(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');ResellerSecurity::enable($uid,(string)$pending['secret']);unset($_SESSION['reseller_security_2fa_setup']);session_regenerate_id(true);$_SESSION['aid']=$uid;$_SESSION['aid_2fa_verified_uid']=$uid;Admin::setCookie($uid);r2(getUrl('reseller/security'),'s','Two-factor authentication enabled.');}
                elseif($op==='two_factor_disable'){$agent=ORM::for_table('tbl_users')->find_one($uid);if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');$secret=ResellerSecurity::secret($uid);if(!$secret||!ResellerSecurity::verify($secret,(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');ResellerSecurity::disable($uid);unset($_SESSION['aid_2fa_verified_uid']);r2(getUrl('logout'),'s','Two-factor authentication disabled. Please sign in again.');}
                elseif($op==='password_change'){$agent=ORM::for_table('tbl_users')->find_one($uid);if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');$new=(string)_post('new_password');$confirm=(string)_post('confirm_password');if(strlen($new)<12||strlen($new)>4096||!hash_equals($new,$confirm))throw new RuntimeException('New passwords must match and contain at least 12 characters.');$agent->password=Password::_crypt($new);$agent->save();ResellerSecurity::revokeSessions($uid,'password_changed');ResellerSecurity::audit($rid,'reseller',$uid,'password_changed',['password_changed'=>true]);r2(getUrl('logout'),'s','Password changed. Please sign in again.');}
                elseif($op==='revoke_sessions'){ResellerSecurity::revokeSessions($uid,'reseller_self_revoked');ResellerSecurity::audit($rid,'reseller',$uid,'self_session_revoke',[]);r2(getUrl('logout'),'s','All login sessions revoked. Please sign in again.');}
                else throw new RuntimeException('Unknown security action.');
            }catch(Throwable $e){r2(getUrl('reseller/security'),'e',$e->getMessage());}
        }
        $db=ORM::get_db();$q=$db->prepare('SELECT id,event_type,ip_address,user_agent,details,created_at FROM tbl_reseller_login_events WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$q->execute([$rid]);$loginEvents=$q->fetchAll(PDO::FETCH_ASSOC);$q=$db->prepare('SELECT id,ip_address,user_agent,created_at,last_seen_at,revoked_at,revoke_reason FROM tbl_reseller_login_sessions WHERE reseller_id=? ORDER BY id DESC LIMIT 50');$q->execute([$rid]);$sessions=$q->fetchAll(PDO::FETCH_ASSOC);$q=$db->prepare('SELECT id,actor_type,actor_id,event_type,details,ip_address,created_at FROM tbl_reseller_security_audit WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$q->execute([$rid]);$securityAudit=$q->fetchAll(PDO::FETCH_ASSOC);
        $setup=$_SESSION['reseller_security_2fa_setup']??null;if($setup&&(int)($setup['expires']??0)<time()){unset($_SESSION['reseller_security_2fa_setup']);$setup=null;}
        $ui->assign('security_config',$security);$ui->assign('security_policy',$security['two_fa_policy']);$ui->assign('security_2fa_enabled',ResellerSecurity::isEnabled($uid));$ui->assign('security_self_allowed',$selfAllowed);$ui->assign('security_setup_secret',$setup['secret']??'');$ui->assign('security_login_events',$loginEvents);$ui->assign('security_sessions',$sessions);$ui->assign('security_audit',$securityAudit);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/security.tpl');return;
    }
    if($action==='live-status'){
        $customer=ORM::for_table('tbl_customers')->where('id',(int)($routes[2]??0))->where('reseller_id',$profile['id'])->find_one();
        if(!$customer){http_response_code(404);header('Content-Type: application/json');echo json_encode(['status'=>'Unknown']);exit;}
        $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$customer['id'])->where('status','on')->order_by_desc('id')->find_one();
        $result=reseller_dashboard_live_status($customer,$active);
        header('Content-Type: application/json');echo json_encode(['status'=>$result]);exit;
    }
    if($action==='traffic'){
        $customer=ORM::for_table('tbl_customers')->where('id',(int)($routes[2]??0))->where('reseller_id',$profile['id'])->find_one();
        if(!$customer){http_response_code(404);header('Content-Type: application/json');echo json_encode(['error'=>'Customer not found']);exit;}
        header('Content-Type: application/json');echo json_encode(CustomerTraffic::json($customer));exit;
    }
    if($action==='sms-queue'){
    try{ResellerSettings::assertAllowed((int)$profile['id'],'sms_management');}catch(Throwable $e){r2(getUrl('reseller'),'e',$e->getMessage());}
    $db=ORM::get_db();
    $countQuery=$db->prepare("SELECT o.status,COUNT(*) total FROM tbl_sms_gateway_outbox o WHERE o.source_type='reseller' AND o.reseller_id=? AND o.status IN ('queued','leased','failed','manual_review') GROUP BY o.status");
    $countQuery->execute([(int)$profile['id']]);$counts=$countQuery->fetchAll(PDO::FETCH_KEY_PAIR);
    $rowQuery=$db->prepare("SELECT o.*,d.owner_type,d.label AS device_label,r.name reseller_name
        FROM tbl_sms_gateway_outbox o
        LEFT JOIN tbl_sms_gateway_devices d ON d.device_id=o.device_id
        LEFT JOIN tbl_resellers r ON r.id=o.reseller_id
        WHERE o.source_type='reseller' AND o.reseller_id=? AND o.status IN ('queued','leased','failed','manual_review')
        ORDER BY o.created_at DESC LIMIT 250");
    $rowQuery->execute([(int)$profile['id']]);$rows=$rowQuery->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('queue_counts',$counts);$ui->assign('queue_rows',$rows);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/sms-queue.tpl');return;
}
if($action==='sms-history'){
    try{ResellerSettings::assertAllowed((int)$profile['id'],'sms_management');}catch(Throwable $e){r2(getUrl('reseller'),'e',$e->getMessage());}
    $rows=ORM::for_table('tbl_message_logs')->where('source_type','reseller')->where('reseller_id',(int)$profile['id'])->order_by_desc('id')->limit(250)->find_array();
    $ui->assign('sms_history_rows',$rows);$ui->display('admin/reseller/sms-history.tpl');return;
}
if($action==='sms-test'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/settings'),'e','Invalid or expired request token');
    try{
        ResellerSettings::assertAllowed((int)$profile['id'],'sms_management');
        ResellerSettings::assertAllowed((int)$profile['id'],'customer_notification');
        $smsPermission=ResellerSmsManagement::config((int)$profile['id']);
        if(empty($smsPermission['allow_test_sms']))throw new RuntimeException('Admin has not enabled test SMS for this reseller.');
        $phone=trim((string)($profile['mobile']??''));
        if($phone===''||!preg_match('/^[0-9+() .-]{8,24}$/D',$phone))throw new RuntimeException('Your reseller mobile number is missing or invalid. Ask Admin to update it.');
        $token=(string)_post('csrf_token');
        $result=Message::sendSMS($phone,'PHPNuxBill reseller SMS gateway test',['source_type'=>'reseller','reseller_id'=>(int)$profile['id'],'idempotency_key'=>'reseller-test-'.(int)$profile['id'].'-'.$token]);
        ResellerSmsManagement::audit('sms.reseller_test_sent','reseller',(int)$admin['id'],(int)$profile['id'],['recipient'=>$phone,'result'=>$result===false?'failed':'queued_or_sent']);
        if($result===false)throw new RuntimeException('Test SMS failed. Check your enabled gateway device or ask Admin to permit global fallback.');
        r2(getUrl('reseller/settings'),'s','Test SMS submitted to your registered mobile. Reference: '.(string)$result);
    }catch(Throwable $e){r2(getUrl('reseller/settings'),'e',$e->getMessage());}
}
if($action==='sms-queue-retry'){
    try{ResellerSettings::assertAllowed((int)$profile['id'],'sms_management');}catch(Throwable $e){r2(getUrl('reseller/sms-queue'),'e',$e->getMessage());}
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/sms-queue'),'e','Invalid or expired request token');
    $id=trim((string)_post('id'));
    $q=ORM::get_db()->prepare("UPDATE tbl_sms_gateway_outbox o SET o.status='queued',o.lease_until=NULL,o.error_message=NULL,o.updated_at=NOW() WHERE o.id=? AND o.status='manual_review' AND o.source_type='reseller' AND o.reseller_id=?");
    $q->execute([$id,(int)$profile['id']]);
    if($q->rowCount()!==1)r2(getUrl('reseller/sms-queue'),'e','Only a manual-review SMS can be reset for retry.');
    ResellerSmsManagement::audit('sms.outbox.manual_retry','reseller',(int)$admin['id'],(int)$profile['id'],['outbox_id'=>$id]);
    _log('Reseller manually requeued uncertain Android SMS operation '.$id);
    r2(getUrl('reseller/sms-queue'),'s','SMS returned to queue. It will be sent on the next device handshake.');
}
if($action==='templates'){
        try{ResellerSettings::assertAllowed((int)$profile['id'],'sms_management');ResellerSettings::assertAllowed((int)$profile['id'],'sms_templates');}catch(Throwable $e){r2(getUrl('reseller'),'e',$e->getMessage());}
        $ownerId=(int)$profile['id'];
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/templates'),'e','Invalid or expired request token');
            try{ResellerSettings::assertAllowed((int)$profile['id'], 'sms_management');ResellerSettings::assertAllowed((int)$profile['id'], 'sms_templates');$saved=ResellerNotificationTemplates::save($ownerId,(int)$admin['id'],(array)($_POST['templates']??[]),(array)($_POST['channels']??[]));_log('Reseller #'.$ownerId.' saved '.$saved.' notification template(s)');r2(getUrl('reseller/templates'),'s','Notification templates saved.');}
            catch(Throwable $e){r2(getUrl('reseller/templates'),'e',$e->getMessage());}
        }
        $ui->assign('is_reseller_view',true);$allTemplateKeys=ResellerNotificationTemplates::keys();$allowedTemplateKeys=ResellerSmsManagement::allowedTemplateKeys($ownerId);$ui->assign('template_keys',array_filter($allTemplateKeys,fn($label,$key)=>isset($allowedTemplateKeys[$key]),ARRAY_FILTER_USE_BOTH));
        $ui->assign('template_values',ResellerNotificationTemplates::listForOwner($ownerId));$ui->assign('channel_settings',ResellerNotificationTemplates::channelSettingsForOwner($ownerId));$ui->assign('admin_channel_settings',ResellerNotificationTemplates::channelSettingsForOwner(0));$ui->assign('template_channels',['sms'=>'SMS','whatsapp'=>'WhatsApp']);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->display('admin/reseller/templates.tpl');return;
    }
    if($action==='settings'){
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/settings'),'e','Invalid or expired request token');
            try{
                if(_post('rotate_device_id')!==''){
                    ResellerSettings::assertAllowed((int)$profile['id'], 'sms_management');
                    if(empty(ResellerSmsManagement::config((int)$profile['id'])['allow_own_gateway']))throw new RuntimeException('Admin has disabled your own SMS gateway device access.');
                    $device=ORM::for_table('tbl_sms_gateway_devices')->where('id',(int)_post('rotate_device_id'))->where('owner_type','reseller')->where('reseller_id',(int)$profile['id'])->find_one();
                    if(!$device)throw new RuntimeException('This SMS gateway device is not assigned to your reseller account.');
                    $token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$device->token_hash=hash('sha256',$token);$device->save();
                    $_SESSION['reseller_sms_issued_credential']=['device_id'=>(string)$device['device_id'],'token'=>$token];
                    ResellerSmsManagement::audit('sms.device.credential.rotated','reseller',(int)$admin['id'],(int)$profile['id'],['device_id'=>(string)$device['device_id']]);
                    _log('Reseller #'.(int)$profile['id'].' rotated own Android SMS gateway credential for device '.(string)$device['device_id']);
                    r2(getUrl('reseller/settings'),'s','New device credential issued. Copy the token now; it is shown only once.');
                }
                ResellerSettings::assertAllowed((int)$profile['id'], 'payment_gateway');
                ResellerWallet::saveGateway((int)$profile['id'],(string)_post('gateway'),(string)_post('receiver_number'));
                _log('Reseller #'.(int)$profile['id'].' updated payment receiver for '.(string)_post('gateway'));
                r2(getUrl('reseller/settings'),'s','Payment receiver account saved.');
            }catch(Throwable $e){r2(getUrl('reseller/settings'),'e',$e->getMessage());}
        }
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','settings');$ui->assign('profile',$profile);
        $ui->assign('wallet_gateway_configs',ResellerWallet::getGatewayConfig((int)$profile['id']));
        $smsPermission=ResellerSmsManagement::config((int)$profile['id']);$ui->assign('reseller_sms_permissions',$smsPermission);$ui->assign('reseller_sms_devices',!empty($smsPermission['allow_own_gateway'])?ORM::for_table('tbl_sms_gateway_devices')->where('owner_type','reseller')->where('reseller_id',(int)$profile['id'])->find_array():[]);
        $ui->assign('wallet_gateways',ResellerWallet::gateways());$issuedSmsCredential=!empty($smsPermission['allow_own_gateway'])?($_SESSION['reseller_sms_issued_credential']??null):null;unset($_SESSION['reseller_sms_issued_credential']);$ui->assign('reseller_sms_issued_credential',$issuedSmsCredential);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->display('admin/reseller/settings.tpl');return;
    }
    if(in_array($action,['wallet-bkash','wallet-nagad','wallet-rocket'],true)){
        try{ResellerSettings::assertAllowed((int)$profile['id'],'payment_gateway');}catch(Throwable $e){r2(getUrl('reseller/wallet'),'e',$e->getMessage());}
        $pageMap=['wallet-bkash'=>['title'=>'bKash Payment Dashboard','keys'=>['bkash_personal','bkash_merchant']],'wallet-nagad'=>['title'=>'Nagad Payment Dashboard','keys'=>['nagad']],'wallet-rocket'=>['title'=>'Rocket Payment Dashboard','keys'=>['rocket']]];
        $page=$pageMap[$action];$keys=$page['keys'];$marks=implode(',',array_fill(0,count($keys),'?'));$params=array_merge([(int)$profile['id']],$keys);
        $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN COALESCE(paid_amount,expected_amount,0) ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_customer_payments WHERE reseller_id=? AND gateway IN ($marks) GROUP BY gateway");$q->execute($params);$stats=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$stats[$r['gateway']]=$r;
        $q=ORM::get_db()->prepare("SELECT * FROM tbl_reseller_customer_payments WHERE reseller_id=? AND gateway IN ($marks) ORDER BY id DESC LIMIT 100");$q->execute($params);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
        $receivers=ResellerWallet::getGatewayConfig((int)$profile['id']);$receivers=array_values(array_filter($receivers,fn($r)=>in_array($r['gateway'],$keys,true)));
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen',$action);$ui->assign('profile',$profile);$ui->assign('gateway_title',$page['title']);$ui->assign('gateway_keys',$keys);$ui->assign('gateway_labels',ResellerWallet::gateways());$ui->assign('gateway_stats',$stats);$ui->assign('gateway_receivers',$receivers);$ui->assign('gateway_payments',$payments);$ui->display('admin/reseller/wallet-gateway.tpl');return;
    }
    if($action==='wallet'){
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallet'),'e','Invalid or expired request token');
            try{
                $walletAction=(string)_post('wallet_action');
                if(in_array($walletAction,['topup','intent'],true))throw new RuntimeException('Reseller wallet top-ups are credited automatically from the Admin SMS gateway after the exact payment reference is received; manual top-up requests are disabled.');
                elseif($walletAction==='gateway'){
                    ResellerSettings::assertAllowed((int)$profile['id'], 'payment_gateway');
                    ResellerWallet::saveGateway((int)$profile['id'],(string)_post('gateway'),(string)_post('receiver_number'));
                    $_SESSION['reseller_wallet_notice']='Your merchant receiver has been saved.';
                }else throw new RuntimeException('Unknown wallet action.');
                r2(getUrl('reseller/wallet'),'s',$_SESSION['reseller_wallet_notice']);
            }catch(Throwable $e){r2(getUrl('reseller/wallet'),'e',$e->getMessage());}
        }
        $wallet=ORM::for_table('tbl_reseller_wallets')->where('reseller_id',(int)$profile['id'])->find_one();
        // A missing wallet is displayed as zero-balance; creation belongs to a write operation.
        if(!$wallet)$wallet=['balance'=>0.0,'reserved_balance'=>0.0,'status'=>'active'];
        $walletSection = (string)($routes[2] ?? "overview");
        if($walletSection==="topups")$walletSection="transactions";
        if (!in_array($walletSection, ["overview", "add-funds", "transactions"], true)) $walletSection = "overview";
        $walletTitles = ["overview" => "Wallet Overview", "add-funds" => "Add Funds", "transactions" => "Wallet Transactions"];
        $adminGateways=[];$ledger=[];$gatewaySummary=[];
        if ($walletSection === "overview") {
            $summaryQuery=ORM::get_db()->prepare("SELECT gateway,COUNT(*) success_count,SUM(COALESCE(paid_amount,expected_amount,0)) success_amount,0 pending_count FROM tbl_reseller_customer_payments WHERE reseller_id=? AND status IN ('paid','recharged','credited') GROUP BY gateway");$summaryQuery->execute([(int)$profile['id']]);
            foreach($summaryQuery->fetchAll(PDO::FETCH_ASSOC) as $row)$gatewaySummary[$row['gateway']]=$row;
        } elseif ($walletSection === "add-funds") {
            $adminGateways=ORM::for_table("tbl_autopayment_gateway_settings")->where("is_enabled",1)->where_not_null("receiver_number")->where_not_equal("receiver_number","")->order_by_asc("id")->find_array();
        } elseif ($walletSection === "transactions") {
            $ledger=ORM::for_table("tbl_reseller_wallet_transactions")->where("reseller_id",(int)$profile["id"])->order_by_desc("id")->limit(100)->find_array();
        }
        $ui->assign("is_reseller_view",true);$ui->assign("reseller_screen","wallet");$ui->assign("profile",$profile);
        $ui->assign("wallet",$wallet);$ui->assign("wallet_admin_gateways",$adminGateways);$walletRefName=preg_replace("/[^a-z0-9]/i","",(string)($profile["name"]??""));$walletPaymentReference=strtolower($walletRefName).".reseller";$ui->assign("wallet_payment_reference",$walletPaymentReference);
        $instructionRow=ORM::for_table('tbl_appconfig')->where('setting','jm_expired_portal_payment_note')->find_one();$paymentInstruction=$instructionRow?(string)$instructionRow['value']:'';$ui->assign('wallet_payment_instruction',$paymentInstruction);
        $ui->assign("wallet_ledger",$ledger);
        $ui->assign("gateway_options",["bkash_personal"=>"bKash Personal","bkash_merchant"=>"bKash Merchant","nagad"=>"Nagad","rocket"=>"Rocket"]);$ui->assign("gateway_summary",$gatewaySummary);

        unset($_SESSION["reseller_wallet_last_ref"]);unset($_SESSION["reseller_wallet_notice"]);
        $ui->assign("wallet_section",$walletSection);$ui->assign("wallet_page_title",$walletTitles[$walletSection]);


        $ui->assign("wallet_available_balance",max(0,(float)$wallet["balance"]-(float)$wallet["reserved_balance"]));
                $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/wallet.tpl');return;
    }
    /* A reseller can manage only the basic identity/contact data of customers it owns.
       Router, package, recharge, ownership and ONU administration remain admin-only. */
    if($action==='customer-add'){
        try{ResellerSettings::assertAllowed((int)$profile['id'],'customer_creation');}catch(Throwable $e){r2(getUrl('reseller/customers'),'e',$e->getMessage());}
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customer-add');$ui->assign('profile',$profile);
        $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/dashboard.tpl');return;
    }
if(in_array($action,['customer-suspend','customer-activate','customer-archive'],true)){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customers'),'e','Invalid or expired request token');
    $statusCustomerId=(int)_post('customer_id');
    $statusCustomer=ORM::for_table('tbl_customers')->where('id',$statusCustomerId)->where('reseller_id',$profile['id'])->find_one();
    if(!$statusCustomer)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
    $statusViewUrl=getUrl('reseller/customer-view/').$statusCustomerId;
    if(in_array($action,['customer-suspend','customer-activate'],true)){try{ResellerSettings::assertAllowed((int)$profile['id'],'customer_edit');}catch(Throwable $e){r2($statusViewUrl,'e',$e->getMessage());}}
    $statusActiveRecharge=ORM::for_table('tbl_user_recharges')->where('customer_id',$statusCustomerId)->where('status','on')->find_one();
    if($action==='customer-suspend'){
        if($statusActiveRecharge){
            $statusPlan=ORM::for_table('tbl_plans')->find_one($statusActiveRecharge['plan_id']);
            if($statusPlan){
                try{
                    $statusDevice=Package::getDevice($statusPlan);
                    if(!$statusDevice||!file_exists($statusDevice))throw new RuntimeException('Router driver not found.');
                    require_once $statusDevice;
                    (new $statusPlan['device'])->remove_customer($statusCustomer,$statusPlan);
                }catch(Throwable $e){
                    r2($statusViewUrl,'e','Suspend aborted: the router could not disconnect the customer, so the account is unchanged. '.$e->getMessage());
                }
            }
            $statusActiveRecharge->status='off';$statusActiveRecharge->expiration=date('Y-m-d');$statusActiveRecharge->time=date('H:i:s');$statusActiveRecharge->save();
        }
        $statusCustomer->status='Inactive';$statusCustomer->save();
        _log('Reseller #'.$profile['id'].' suspended customer #'.$statusCustomerId);
        r2($statusViewUrl,'s','Customer suspended and disconnected from the router.');
    }
    if($action==='customer-activate'){
        if($statusCustomer['archived_at'])r2($statusViewUrl,'e','Archived customers cannot be activated by a reseller.');
        $statusCustomer->status='Active';$statusCustomer->save();
        _log('Reseller #'.$profile['id'].' activated customer #'.$statusCustomerId);
        r2($statusViewUrl,'s','Customer activated. Service resumes only after an Admin-assigned package is applied.');
    }
    if($action==='customer-archive'){
        if(!ResellerAudit::schemaReady())r2(getUrl('reseller/customers'),'e','Reseller audit migration is required before deleting customers.');
        $customerBefore=ResellerAudit::snapshot('tbl_customers','id',$statusCustomerId,['id','username','fullname','status','approval_status','balance','reseller_id','archived_at']);
        try{ResellerSettings::assertAllowed((int)$profile['id'],'customer_delete');}catch(Throwable $e){r2($statusViewUrl,'e',$e->getMessage());}
        if($statusActiveRecharge)r2($statusViewUrl,'e','Suspend the customer before archiving.');
        if(round((float)$statusCustomer['balance'],2)!==0.0)r2($statusViewUrl,'e','Customer wallet balance must be zero before archiving.');
        $openInvoices=ORM::for_table('tbl_transactions')->where('username',$statusCustomer['username'])->where_in('status',['Unpaid','Pending','unpaid','pending'])->count();
        if($openInvoices>0)r2($statusViewUrl,'e','Customer has unpaid or pending invoices. Resolve them before archiving.');
        $statusCustomer->status='Inactive';$statusCustomer->archived_at=date('Y-m-d H:i:s');$statusCustomer->save();
        ResellerAudit::record('customer.deleted',(int)$profile['id'],$customerBefore,ResellerAudit::snapshot('tbl_customers','id',$statusCustomerId,['id','username','fullname','status','approval_status','balance','reseller_id','archived_at']),['customer_id'=>$statusCustomerId]);
        _log('Reseller #'.$profile['id'].' archived customer #'.$statusCustomerId);
        r2(getUrl('reseller/customers'),'s','Customer archived. An Admin can restore it.');
    }
}
    if($action==='customer-save'){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-add'),'e','Invalid or expired request token');
        try {
            ResellerSettings::assertAllowed((int)$profile['id'], 'customer_creation');
            if (isset($_POST['send_whatsapp']) || isset($_POST['send_sms']) || isset($_POST['send_mail'])) {
                ResellerSettings::assertAllowed((int)$profile['id'], 'customer_notification');
            }
        } catch (Throwable $e) { r2(getUrl('reseller/customer-add'), 'e', $e->getMessage()); }
        $base=strtolower(trim(alphanumeric(_post('username'), '_-')));$prefix=strtolower(trim($profile['customer_prefix']?:$profile['reseller_code']));
        if($prefix==='')r2(getUrl('reseller'),'e','Your reseller username suffix is not configured. Please contact an administrator.');
        $username=$base.'.'.$prefix;$fullname=trim(_post('fullname'));$password=trim(_post('password'));
        $msg='';if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,40}$/',$base))$msg.='Username must use 2-41 letters, numbers, underscore or hyphen.<br>';
        if(Validator::Length($fullname,36,1)===false)$msg.='Full name should be between 2 and 35 characters.<br>';
        if(strlen($password)<12||strlen($password)>35)$msg.='Password should be between 12 and 35 characters.<br>';
        if(ORM::for_table('tbl_customers')->where('username',$username)->find_one()||ORM::for_table('tbl_customers')->where('pppoe_username',$username)->find_one())$msg.='This reseller username already exists.<br>';
        if($msg!=='')r2(getUrl('reseller/customer-add'),'e',$msg);
        $customer=ORM::for_table('tbl_customers')->create();$customer->username=$username;$customer->pppoe_username=$username;$customer->password=$password;$customer->portal_password_hash=Password::customerHash($password);$customer->pppoe_password=$password;
        $customer->fullname=$fullname;$customer->email=trim(_post('email'));$customer->phonenumber=Lang::phoneFormat(_post('phonenumber'));$customer->address=trim(_post('address'));
        $customer->service_type=in_array(_post('service_type'),['PPPOE','Hotspot','Others'],true)?_post('service_type'):'PPPOE';$customer->account_type='Personal';$customer->auto_renewal=isset($_POST['auto_renewal'])?1:0;$customer->status='Inactive';$customer->approval_status=!empty($profile['auto_approve_customers'])?'approved':'pending';$customer->created_by=$admin['id'];$customer->reseller_id=$profile['id'];$customer->save();
        /* Follow the core customer-create welcome SMS flow.  It is enabled by
           default in the reseller form, but the reseller may deliberately
           untick it before submitting. */
        if(isset($_POST['send_whatsapp'])||isset($_POST['send_sms'])||isset($_POST['send_mail'])){
            try{
                $welcomeSms=Lang::getNotifText('welcome_message',(int)$profile['id'],'sms');
                $welcomeWhatsapp=Lang::getNotifText('welcome_message',(int)$profile['id'],'whatsapp');
                $welcomeSms=str_replace(['[[company]]','[[name]]','[[username]]','[[password]]','[[url]]'],[$config['CompanyName'],$customer['fullname'],$customer['username'],$customer['password'],APP_URL.'/?_route=login'],$welcomeSms);
                $welcomeWhatsapp=str_replace(['[[company]]','[[name]]','[[username]]','[[password]]','[[url]]'],[$config['CompanyName'],$customer['fullname'],$customer['username'],$customer['password'],APP_URL.'/?_route=login'],$welcomeWhatsapp);
                $sent=[];
                if(!empty($profile['allow_whatsapp'])&&isset($_POST['send_whatsapp'])&&!empty($customer['phonenumber'])){ResellerSettings::assertAllowed((int)$profile['id'], 'customer_notification');Message::sendWhatsapp($customer['phonenumber'],$welcomeWhatsapp,['source_type'=>'reseller','reseller_id'=>(int)$profile['id']]);$sent[]='WhatsApp';}
                if(!empty($profile['allow_sms'])&&isset($_POST['send_sms'])&&!empty($customer['phonenumber'])){ResellerSettings::assertAllowed((int)$profile['id'], 'customer_notification');Message::sendSMS($customer['phonenumber'],$welcomeSms,['source_type'=>'reseller','reseller_id'=>(int)$profile['id']]);$sent[]='SMS';}
                if(!empty($profile['allow_email'])&&isset($_POST['send_mail'])&&!empty($customer['email'])){ResellerSettings::assertAllowed((int)$profile['id'], 'customer_notification');Message::sendEmail($customer['email'],'Welcome to '.$config['CompanyName'],$welcomeSms,null,['source_type'=>'reseller','reseller_id'=>(int)$profile['id']]);$sent[]='Email';}
                if($sent)_log('Welcome message sent via '.implode(', ',$sent).' for reseller customer #'.$customer->id);
            }catch(Throwable $e){_log('Welcome SMS failed for reseller customer #'.$customer->id.': '.$e->getMessage());}
        }
        _log('Reseller #'.$profile->id.' created customer #'.$customer->id);r2(getUrl('reseller/customer-view/').$customer->id,'s','Customer created. Admin controls router and activation; you may apply an Admin-assigned package.');
    }
    if($action==='customer-edit'){
        try{ResellerSettings::assertAllowed((int)$profile['id'],'customer_edit');}catch(Throwable $e){r2(getUrl('reseller/customers'),'e',$e->getMessage());}
        $customerId=(int)($routes[2]??0);
        $selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customer-edit');$ui->assign('profile',$profile);
        $ui->assign('selected_customer',$selected);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/dashboard.tpl');return;
    }
    if($action==='customer-update'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try { ResellerSettings::assertAllowed((int)$profile['id'], 'customer_edit'); } catch (Throwable $e) { r2(getUrl('reseller/customer-view/').$customerId, 'e', $e->getMessage()); }
        $selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
        $fullname=trim((string)_post('fullname'));$phone=trim((string)_post('phonenumber'));$email=trim((string)_post('email'));$address=trim((string)_post('address'));
        if(Validator::Length($fullname,36,1)===false)r2(getUrl('reseller/customer-edit/').$customerId,'e','Full name must be between 2 and 35 characters.');
        if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))r2(getUrl('reseller/customer-edit/').$customerId,'e','Enter a valid email address.');
        if($phone!==''&&!preg_match('/^[0-9+()\-\s]{7,24}$/',$phone))r2(getUrl('reseller/customer-edit/').$customerId,'e','Enter a valid mobile number.');
        $selected->fullname=$fullname;$selected->phonenumber=Lang::phoneFormat($phone);$selected->email=$email;$selected->address=$address;$selected->auto_renewal=isset($_POST["auto_renewal"])?1:0;$selected->save();
        _log('Reseller #'.$profile['id'].' updated basic details for customer #'.$customerId);
        r2(getUrl('reseller/customer-view/').$customerId,'s','Customer details updated.');
    }
    if($action==='customer-recharge'){
        $customerId=(int)_post('customer_id');$planId=(int)_post('plan_id');$operationKey=(string)_post('operation_key');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try { ResellerSettings::assertAllowed((int)$profile['id'], 'customer_recharge'); ResellerSettings::assertAllowed((int)$profile['id'], 'package_change'); } catch (Throwable $e) { r2(getUrl('reseller/customer-view/').$customerId, 'e', $e->getMessage()); }
        $customer=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->where('approval_status','approved')->where_null('archived_at')->find_one();
        if(!$customer)r2(getUrl('reseller/customers'),'e','Customer was not found or is not approved for this reseller.');
        $assignmentRecord=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$profile['id'])->where('plan_id',$planId)->where('status',1)->find_one();
        $plan=ORM::for_table('tbl_plans')->where('id',$planId)->where('enabled',1)->find_one();
        if(!$assignmentRecord||!$plan)r2(getUrl('reseller/customer-view/').$customerId,'e','This package is not assigned to your reseller.');
        $assignment=$assignmentRecord->as_array();
        try{$price=ResellerPackageManager::validatePrice($assignment['customer_price']);}catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e','Admin-defined reseller package price is invalid.');}
        $activeRecharge=ORM::for_table('tbl_user_recharges')->where('customer_id',$customerId)->where('status','on')->order_by_desc('id')->find_one();
        $currentAssignment=$activeRecharge?ORM::for_table('tbl_reseller_packages')->where('reseller_id',(int)$profile['id'])->where('plan_id',(int)$activeRecharge['plan_id'])->find_one():null;
        try{$expiryOverride=ResellerPackageManager::assertRechargeAllowed($assignment,$activeRecharge?$activeRecharge->as_array():null,$planId,$currentAssignment?$currentAssignment->as_array():null);}catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
        $tax=0.0;if(($config['enable_tax']??'no')==='yes'){$taxRateSetting=$config['tax_rate']??0;$taxRate=$taxRateSetting==='custom'?(float)($config['custom_tax_rate']??0):(float)$taxRateSetting;$tax=round((float)Package::tax((float)$price,$taxRate),2);}
        $totalCost=round((float)$price+$tax,2);
        if(!preg_match('/^[a-f0-9]{32}$/i',$operationKey))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid operation reference. Refresh and retry.');
        try{
            $invoice=Balance::purchase($customerId,$totalCost,function()use($customer,$plan,$price,$tax,$operationKey,$customerId,$expiryOverride){
                return Package::rechargeUser($customerId,(string)$plan['routers'],(int)$plan['id'],
                    'Customer Wallet','Reseller Assigned Package',
                    'Paid from customer wallet; reseller wallet was charged when funds were added; no package commission.',
                    $tax,(float)$price,$operationKey,false,null,$expiryOverride);
            });
            if(!is_string($invoice)||$invoice==='')throw new RuntimeException('Customer wallet has insufficient balance or package recharge did not complete.');
            try{ResellerPackageManager::auditCustomerChange((int)$profile['id'],$customerId,(int)$admin['id'],$activeRecharge?$activeRecharge->as_array():null,$plan->as_array(),$price,$invoice,$expiryOverride);}catch(Throwable $auditError){_log('Package change audit write failed for customer #'.$customerId.': '.$auditError->getMessage());}
            _log('Reseller #'.$profile['id'].' recharged customer #'.$customerId.' with Admin package #'.$planId.' for '.$totalCost.' invoice '.$invoice);
            r2(getUrl('reseller/customer-view/').$customerId,'s','Package activated. Customer wallet charged '.number_format($totalCost,2).'; reseller wallet unchanged; invoice '.$invoice);
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customer-set-expiry'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try { ResellerSettings::assertAllowed((int)$profile['id'], 'customer_recharge'); } catch (Throwable $e) { r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage()); }
        try{
            $result=ResellerExpiryDateEditor::set((int)$profile['id'],$customerId,(string)_post('expiry_date'),
                (string)_post('operation_key'),(int)$admin['id']);
            $message=$result['direction']==='debit'?'Expiry date updated. Reseller wallet charged '.number_format($result['amount'],2).'.':
                ($result['direction']==='credit'?'Expiry date reduced. '.number_format($result['amount'],2).' refunded to reseller wallet.':'Expiry date is unchanged.');
            r2(getUrl('reseller/customer-view/').$customerId,'s',$message.' New expiry: '.$result['expires_at']);
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customer-wallet'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try{
            ResellerSettings::assertAllowed((int)$profile['id'], 'send_money');
            $result=ResellerCustomerWallet::adjust((int)$profile['id'],$customerId,(string)_post('operation'),
                (string)_post('amount'),(string)_post('operation_key'),(int)$admin['id']);
            _log('Reseller #'.$profile['id'].' adjusted customer wallet #'.$customerId.' operation '.(string)_post('operation'));
            r2(getUrl('reseller/customer-view/').$customerId,'s',$result['duplicate']?'This wallet operation was already applied.':'Customer and reseller wallets updated. Customer balance: '.number_format($result['customer_balance'],2));
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customers'){
        $search=trim((string)_req('search'));$packageFilter=(int)_req('package',0);$liveFilter=(string)_req('live','all');$statusFilter=(string)_req('filter','all');
        if(!in_array($liveFilter,['all','Online','Offline','Unknown'],true))$liveFilter='all';
        $query=ORM::for_table('tbl_customers')->where('reseller_id',(int)$profile['id'])->where_null('archived_at');if(in_array($statusFilter,['Active','Inactive','Disabled'],true))$query->where('status',$statusFilter);
        if($search!==''){$like='%'.$search.'%';$query->where_raw('(username LIKE ? OR fullname LIKE ? OR phonenumber LIKE ? OR pppoe_username LIKE ? OR email LIKE ? OR address LIKE ?)',[$like,$like,$like,$like,$like,$like]);}
        $customers=$query->order_by_desc('id')->find_many();$ids=[];foreach($customers as $c)$ids[]=(int)$c['id'];
        $activeByCustomer=[];$lastPackageByCustomer=[];
        if($ids){
            $activeRows=ORM::for_table('tbl_user_recharges')->where_in('customer_id',$ids)->where('status','on')->order_by_desc('id')->find_array();
            foreach($activeRows as $row)if(!isset($activeByCustomer[(int)$row['customer_id']]))$activeByCustomer[(int)$row['customer_id']]=$row;
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $latestQuery=ORM::get_db()->prepare("SELECT r.* FROM tbl_user_recharges r INNER JOIN (SELECT customer_id,MAX(id) AS latest_id FROM tbl_user_recharges WHERE customer_id IN ($marks) GROUP BY customer_id) latest ON latest.latest_id=r.id");
            $latestQuery->execute($ids);
            foreach($latestQuery->fetchAll(PDO::FETCH_ASSOC) as $row)$lastPackageByCustomer[(int)$row['customer_id']]=$row;
        }
        $resellerAssignedPrices=[];$assignedPriceRows=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('rp.plan_id','rp.customer_price')->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',(int)$profile['id'])->where('rp.status',1)->where('p.enabled',1)->find_array();
        foreach($assignedPriceRows as $assignedPriceRow)$resellerAssignedPrices[(int)$assignedPriceRow['plan_id']]=(string)$assignedPriceRow['customer_price'];
        $snapshots=reseller_customer_session_snapshots($customers,$activeByCustomer);$rows=[];
        foreach($customers as $customer){
            $id=(int)$customer['id'];$active=$activeByCustomer[$id]??null;$lastPackage=$lastPackageByCustomer[$id]??null;$displayPackage=$active??$lastPackage;
            $planId=$displayPackage?(int)$displayPackage['plan_id']:0;
            if($packageFilter===-1&&$planId!==0)continue;if($packageFilter>0&&$planId!==$packageFilter)continue;
            $snapshot=$snapshots[$id]??['status'=>'Unknown','ip_address'=>'','mac_address'=>''];if($liveFilter!=='all'&&$snapshot['status']!==$liveFilter)continue;
            $customer->live_status=$snapshot['status'];$customer->live_ip=$snapshot['ip_address'];$customer->live_mac=$snapshot['mac_address'];
            $customer->package_name=$displayPackage?(string)$displayPackage['namebp']:'No active package';
            $expiry=$displayPackage?(string)$displayPackage['expiration']:'';
            $customer->package_expiry=$displayPackage&&$expiry!==''&&$expiry!=='0000-00-00'?trim($expiry.' '.(string)$displayPackage['time']):'—';
            $customer->current_plan_id=($displayPackage&&isset($resellerAssignedPrices[(int)$displayPackage['plan_id']]))?(int)$displayPackage['plan_id']:0;
            $customer->current_package_price=$customer->current_plan_id>0?$resellerAssignedPrices[$customer->current_plan_id]:'';
            $customer->recharge_operation_key=bin2hex(random_bytes(16));$customer->reseller_name=(string)$profile['name'];$rows[]=$customer;
        }
        $page=max(1,(int)_req('p',1));$perPage=30;$total=count($rows);$pageCount=max(1,(int)ceil($total/$perPage));if($page>$pageCount)$page=$pageCount;$rows=array_slice($rows,($page-1)*$perPage,$perPage);
        $packageOptions=[-1=>'No active package'];foreach($activeByCustomer as $active){$packageId=(int)$active['plan_id'];$packageName=trim((string)$active['namebp']);if($packageId>0&&$packageName!=="" )$packageOptions[$packageId]=$packageName;}asort($packageOptions,SORT_NATURAL|SORT_FLAG_CASE);
        $packages=[];foreach($packageOptions as $id=>$name)$packages[]=['id'=>$id,'name_plan'=>$name];
        // Shared Admin customer list template; the query above is restricted to this reseller's customers.
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_customer_view',true);$ui->assign('customer_list_title','My Customers');$ui->assign('customer_list_url',Text::url('reseller/customers'));
        $ui->assign('reseller_screen','customers');$ui->assign('profile',$profile);$ui->assign('d',$rows);$ui->assign('statuses',['Active','Inactive','Disabled']);$ui->assign('filter',$statusFilter);$ui->assign('reseller_own_customer_list',true);$ui->assign('search',$search);
        $ui->assign('order','username');$ui->assign('order_pos',0);$ui->assign('orderby','asc');$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->assign('reseller_list_page',$page);$ui->assign('reseller_list_pages',$pageCount);$ui->assign('reseller_list_total',$total);
        $ui->assign('reseller_can_customer_edit',ResellerSettings::effective((int)$profile['id'],'customer_edit'));
        $ui->assign('reseller_can_customer_recharge',ResellerSettings::effective((int)$profile['id'],'customer_recharge'));
        $ui->assign('reseller_can_package_change',ResellerSettings::effective((int)$profile['id'],'package_change'));
        $ui->display('admin/customers/list.tpl');return;
    }
    if($action==='customer-view'){
        $customerId=(int)($routes[2]??_post('customer_id'));$selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller'),'e','Customer was not found or is not assigned to your reseller.');
        $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$selected->id)->where('status','on')->order_by_desc('id')->find_one();
        $lastPackageRecharge=ORM::for_table('tbl_user_recharges')->where('customer_id',$selected->id)->order_by_desc('id')->find_one();
        $preferredResellerPlanId=$active?(int)$active['plan_id']:($lastPackageRecharge?(int)$lastPackageRecharge['plan_id']:0);
        $liveSnapshot=reseller_customer_session_snapshots([$selected],$active?[(int)$selected['id']=>$active]:[])[(int)$selected['id']]??['status'=>'Unknown','ip_address'=>'','mac_address'=>''];
        $onu=ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','olt.name')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where('o.customer_id',$selected->id)->find_one();$transactions=ORM::for_table('tbl_transactions')->where('user_id',$selected->id)->where('owner_reseller_id',$profile['id'])->order_by_desc('id')->limit(20)->find_many();
        $customerDb=ORM::get_db();$summaryQuery=$customerDb->prepare("SELECT COUNT(*) recharge_count,COALESCE(SUM(CAST(price AS DECIMAL(15,2))),0) lifetime_recharge_total FROM tbl_transactions WHERE user_id=? AND owner_reseller_id=? AND type IN ('Hotspot','PPPOE')");$summaryQuery->execute([(int)$selected['id'],(int)$profile['id']]);$customerRechargeSummary=$summaryQuery->fetch(PDO::FETCH_ASSOC)?:['recharge_count'=>0,'lifetime_recharge_total'=>0];
        $lastRechargeQuery=$customerDb->prepare("SELECT recharged_on,recharged_time,price,method,plan_name FROM tbl_transactions WHERE user_id=? AND owner_reseller_id=? AND type IN ('Hotspot','PPPOE') ORDER BY id DESC LIMIT 1");$lastRechargeQuery->execute([(int)$selected['id'],(int)$profile['id']]);$lastCustomerTransaction=$lastRechargeQuery->fetch(PDO::FETCH_ASSOC)?:null;
        $walletLedgerQuery=$customerDb->prepare('SELECT created_at,operation,amount,customer_balance_before,customer_balance_after,note FROM tbl_reseller_customer_wallet_ledger WHERE reseller_id=? AND customer_id=? ORDER BY id DESC LIMIT 50');$walletLedgerQuery->execute([(int)$profile['id'],(int)$selected['id']]);$customerWalletLedger=$walletLedgerQuery->fetchAll(PDO::FETCH_ASSOC);
        $assignedPackages=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('p.id','p.name_plan','p.price','p.routers','p.validity','p.validity_unit','rp.customer_price','rp.allow_package_change','rp.expiry_policy')->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',(int)$profile['id'])->where('rp.status',1)->where('p.enabled',1)->order_by_asc('p.name_plan')->find_array();
        $ui->assign('reseller_packages',$assignedPackages);
        $ui->assign('preferred_reseller_plan_id',$preferredResellerPlanId);
        $ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->assign('allow_customer_wallet_transfer',ResellerSettings::effective((int)$profile['id'],'send_money'));
        $ui->assign('reseller_can_customer_recharge',ResellerSettings::effective((int)$profile['id'],'customer_recharge'));
        $ui->assign('reseller_can_package_change',ResellerSettings::effective((int)$profile['id'],'package_change'));
        $ui->assign('recharge_operation_key',bin2hex(random_bytes(16)));
        $ui->assign('wallet_operation_key',bin2hex(random_bytes(16)));
        $ui->assign('wallet_debit_operation_key',bin2hex(random_bytes(16)));
        $ui->assign('expiry_date_operation_key',bin2hex(random_bytes(16)));
        $ui->assign('expiry_min_date',strtolower(date('d-M-Y',strtotime('+1 day'))));
        $activeExpiry=$active?strtotime((string)$active['expiration']):false;
        $ui->assign('current_expiry_date',strtolower(date('d-M-Y',($activeExpiry!==false&&$activeExpiry>time())?$activeExpiry:strtotime('+1 day'))));
        $expiryWarning='none';$expiryDaysRemaining=null;if($active){$expiryTimestamp=strtotime(trim((string)$active['expiration'].' '.(string)($active['time']??'00:00:00')));if($expiryTimestamp!==false){$expiryDaysRemaining=(int)floor(($expiryTimestamp-time())/86400);$expiryWarning=$expiryDaysRemaining<0?'expired':($expiryDaysRemaining<=2?'critical':($expiryDaysRemaining<=7?'soon':'ok'));}}
        $ui->assign('customer_recharge_summary',$customerRechargeSummary);$ui->assign('last_customer_transaction',$lastCustomerTransaction);$ui->assign('customer_wallet_ledger',$customerWalletLedger);$ui->assign('expiry_warning',$expiryWarning);$ui->assign('expiry_days_remaining',$expiryDaysRemaining);
        // Shared Admin customer profile presentation; all records above are scoped to the authenticated reseller.
        $ui->assign('is_reseller_view',true);$ui->assign('admin_customer',$selected);$ui->assign('admin_customer_reseller',$profile);$ui->assign('admin_customer_live',$liveSnapshot);
        $ui->assign('admin_customer_package',$active?:$lastPackageRecharge);$ui->assign('admin_customer_onu',$onu);$ui->assign('admin_customer_transactions',$transactions);$ui->assign('admin_customer_wallet_ledger',$customerWalletLedger);
        $ui->assign('admin_customer_summary',$customerRechargeSummary);$ui->assign('admin_customer_expiry_warning',$expiryWarning);$ui->assign('admin_customer_expiry_days',$expiryDaysRemaining);
        $ui->display('admin/reseller/admin-customer-view.tpl');return;
    }
    if($action==='invoice'){
        $transaction=ORM::for_table('tbl_transactions')->table_alias('t')->select_many('t.*')->where('t.id',(int)($routes[2]??0))->where('t.owner_reseller_id',$profile['id'])->find_one();
        if(!$transaction)r2(getUrl('reseller'),'e','Invoice was not found or does not belong to your reseller.');
        Package::createInvoice($transaction);
        $ui->assign('is_reseller_view',true);$ui->assign('profile',$profile);$ui->assign('invoice_transaction',$transaction);$ui->display('admin/reseller/invoice.tpl');return;
    }
    if($action==='report'){
        $from=preg_match('/^\d{4}-\d{2}-\d{2}$/',_req('from'))?_req('from'):date('Y-m-01');$to=preg_match('/^\d{4}-\d{2}-\d{2}$/',_req('to'))?_req('to'):date('Y-m-d');
        $q=ORM::get_db()->prepare("SELECT w.*,t.gateway,t.ref_code,t.amount AS deposit,t.bonus_percent FROM tbl_reseller_wallet_transactions w LEFT JOIN tbl_reseller_topup_requests t ON w.reference_id=t.id WHERE w.reseller_id=? AND w.type='topup_bonus' AND w.direction='credit' AND w.created_at>=? AND w.created_at<=? ORDER BY w.id DESC");$q->execute([(int)$profile['id'],$from.' 00:00:00',$to.' 23:59:59']);$reportRows=$q->fetchAll(PDO::FETCH_ASSOC);
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','report');$ui->assign('profile',$profile);$ui->assign('report_rows',$reportRows);$ui->assign('report_from',$from);$ui->assign('report_to',$to);$ui->display('admin/reseller/dashboard.tpl');return;
    }
    if($_SERVER['REQUEST_METHOD']==='POST')r2(getUrl('reseller'),'e','Reseller accounts cannot change customer ownership.');
    $customers=ORM::for_table('tbl_customers')->where('reseller_id',$profile['id'])->where_null('archived_at')->order_by_desc('id')->find_many();
    $total=count($customers);$online=0;$offline=0;$unknown=0;$notChecked=0;$expiring=0;$ownedIds=[];$activeByCustomer=[];
    foreach($customers as $customer)$ownedIds[]=(int)$customer['id'];
    if($ownedIds){
        $activeRows=ORM::for_table('tbl_user_recharges')->where_in('customer_id',$ownedIds)->where('status','on')->order_by_desc('id')->find_array();
        foreach($activeRows as $row)if(!isset($activeByCustomer[(int)$row['customer_id']]))$activeByCustomer[(int)$row['customer_id']]=$row;
    }
    $liveStatuses=reseller_dashboard_live_statuses($customers,$activeByCustomer);
    foreach($customers as $customer){
        $active=$activeByCustomer[(int)$customer['id']]??null;
        $customer->live_status=$liveStatuses[(int)$customer['id']]??'Unknown';
        if($customer->live_status==='Online')$online++;elseif($customer->live_status==='Offline')$offline++;elseif($customer->live_status==='Not checked')$notChecked++;else $unknown++;
        $customer->package_name=$active?$active['namebp']:'No active package';$customer->package_expiry=$active?$active['expiration'].' '.$active['time']:'—';
        if($active&&!empty($active['expiration'])){$expiry=strtotime((string)$active['expiration']);if($expiry!==false&&$expiry>=strtotime('today')&&$expiry<=strtotime('+7 days'))$expiring++;}
    }
    $onuTotal=0;$onuOnline=0;$ownedOnus=[];try{if($ownedIds){$onuTotal=ORM::for_table('tbl_onus')->where_in('customer_id',$ownedIds)->count();$onuOnline=ORM::for_table('tbl_onus')->where_in('customer_id',$ownedIds)->where('status','ONLINE')->count();$ownedOnus=ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','c.fullname','c.username','olt.name')->left_outer_join('tbl_customers',['o.customer_id','=','c.id'],'c')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where_in('o.customer_id',$ownedIds)->order_by_desc('o.updated_at')->find_many();}}catch(Throwable $e){$onuTotal=0;$onuOnline=0;$ownedOnus=[];}
    // Live infrastructure presence scoped to this reseller's assigned services.
    $infrastructureStatuses=[];$routerNames=[];
    foreach($activeByCustomer as $activeRow){$plan=ORM::for_table('tbl_plans')->find_one((int)($activeRow['plan_id']??0));$routerName=trim((string)($plan['routers']??''));if($routerName!=='')$routerNames[$routerName]=true;}
    foreach(array_keys($routerNames) as $routerName){$router=ORM::for_table('tbl_routers')->where('name',$routerName)->find_one();if($router)$infrastructureStatuses[]=['name'=>(string)$router['name'],'type'=>'MikroTik','status'=>((string)($router['status']??'')==='Online'?'Online':(((string)($router['status']??'')==='Offline')?'Offline':'Unknown')),'last_seen'=>(string)($router['last_seen']??'')];}
    // Show configured OLT connection status directly; do not depend on an ONU being assigned to a reseller customer.
    foreach(ORM::for_table('tbl_olts')->order_by_asc('id')->find_many() as $olt){$oltStatus=strtolower(trim((string)$olt['status']));$oltStatus=$oltStatus==='online'?'Online':($oltStatus==='offline'?'Offline':'Unknown');$infrastructureStatuses[]=['name'=>(string)$olt['name'],'type'=>'OLT','status'=>$oltStatus,'last_seen'=>(string)($olt['last_sync_at']??$olt['updated_at']??'')];}
    try{$smsDevice=Message::findSmsGatewayDevice('reseller',(int)$profile['id']);if($smsDevice){$heartbeatWindow=max(180,(int)($config['sms_gateway_heartbeat_minutes']??2)*120);$seen=!empty($smsDevice['last_seen_at'])?strtotime((string)$smsDevice['last_seen_at']):false;$smsOnline=(int)$smsDevice['is_enabled']===1&&$seen!==false&&(time()-$seen)>=-60&&(time()-$seen)<=$heartbeatWindow;$infrastructureStatuses[]=['name'=>trim((string)$smsDevice['label'])?:'JM SMS Gateway','type'=>'JM SMS Gateway','status'=>!(int)$smsDevice['is_enabled']?'Disabled':($smsOnline?'Online':(empty($smsDevice['last_seen_at'])?'Never connected':'Offline')),'last_seen'=>(string)($smsDevice['last_seen_at']??'')];}else{$infrastructureStatuses[]=['name'=>'JM SMS Gateway','type'=>'JM SMS Gateway','status'=>'Not assigned / unavailable','last_seen'=>''];}}catch(Throwable $e){$infrastructureStatuses[]=['name'=>'JM SMS Gateway','type'=>'JM SMS Gateway','status'=>'Unavailable','last_seen'=>''];}
    $resetDay=max(1,min(31,(int)($config['reset_day']??1)));$sales=ResellerAccounting::sales(ORM::get_db(),(int)$profile['id'],ProfitSummary::periodStart(date('Y-m-d'),$resetDay),date('Y-m-d'));
    $q=ORM::get_db()->prepare("SELECT w.*,t.gateway,t.ref_code,t.amount AS deposit,t.bonus_percent FROM tbl_reseller_wallet_transactions w LEFT JOIN tbl_reseller_topup_requests t ON w.reference_id=t.id WHERE w.reseller_id=? AND w.type='topup_bonus' AND w.direction='credit' ORDER BY w.id DESC LIMIT 20");$q->execute([(int)$profile['id']]);$earnings=$q->fetchAll(PDO::FETCH_ASSOC);
    require_once 'system/autoload/ResellerAccounting.php';$legacyEarned=ResellerAccounting::earned(ORM::get_db(),(int)$profile['id']);$settled=ResellerAccounting::settled(ORM::get_db(),(int)$profile['id']);
    $bonusQuery=ORM::get_db()->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND type='topup_bonus' AND direction='credit'");
    $bonusQuery->execute([(int)$profile['id']]);$earned=(float)$bonusQuery->fetchColumn();
    $bonusQuery=ORM::get_db()->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND type='topup_bonus' AND direction='credit' AND DATE(created_at)=CURDATE()");
    $bonusQuery->execute([(int)$profile['id']]);$today=(float)$bonusQuery->fetchColumn();
    $resetDay=max(1,min(31,(int)($config['reset_day']??1)));$periodStart=ProfitSummary::periodStart(date('Y-m-d'),$resetDay);
    $bonusQuery=ORM::get_db()->prepare("SELECT COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND type='topup_bonus' AND direction='credit' AND created_at>=? AND created_at<=NOW()");
    $bonusQuery->execute([(int)$profile['id'],$periodStart.' 00:00:00']);$month=(float)$bonusQuery->fetchColumn();
    $settlements=ORM::for_table('tbl_reseller_settlements')->where('reseller_id',$profile['id'])->order_by_desc('id')->limit(20)->find_array();
    $allowedPackages=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('p.*')->select('rp.customer_price','customer_price')->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',$profile['id'])->where('rp.status',1)->where('p.enabled',1)->order_by_asc('p.name_plan')->find_many();
    $walletRow=ORM::for_table('tbl_reseller_wallets')->where('reseller_id',(int)$profile['id'])->find_one();if(!$walletRow)$walletRow=['balance'=>0.0,'reserved_balance'=>0.0,'status'=>'active'];$ui->assign('reseller_wallet',$walletRow);$walletNet=(float)$walletRow['balance']-(float)$walletRow['reserved_balance'];$dueLimit=(float)($profile['due_limit']??0);$ui->assign('reseller_wallet_available',max(0,$walletNet));$ui->assign('reseller_due_limit',$dueLimit);$ui->assign('reseller_due_used',max(0,-$walletNet));$ui->assign('reseller_credit_available',max(0,$walletNet+$dueLimit));
    $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','dashboard');$ui->assign('profile',$profile);$ui->assign('owned_customers',$customers);$ui->assign('allowed_packages',$allowedPackages);
    $ui->assign('infrastructure_statuses',$infrastructureStatuses);
    $ui->assign('owned_total',$total);$ui->assign('owned_online',$online);$ui->assign('owned_offline',$offline);$ui->assign('owned_unknown',$unknown);$ui->assign('owned_not_checked',$notChecked);$ui->assign('owned_expiring',$expiring);$ui->assign('owned_onu_total',$onuTotal);$ui->assign('owned_onu_online',$onuOnline);$ui->assign('owned_onus',$ownedOnus);
    require_once 'system/autoload/ResellerDebt.php';$ui->assign('debt_summary',ResellerDebt::summary(ORM::get_db(),(int)$profile['id']));$ui->assign('debt_history',ORM::for_table('tbl_reseller_debts')->where('reseller_id',$profile['id'])->order_by_desc('id')->limit(20)->find_array());
    $ui->assign('month_sales',$sales);$ui->assign('profit_share',round($legacyEarned-$settled,2));$ui->assign('today_profit',$today);$ui->assign('month_profit',$month);$ui->assign('lifetime_profit',$earned);$ui->assign('total_settled',$settled);$ui->assign('recent_earnings',$earnings);$ui->assign('settlements',$settlements);
    $ui->display('admin/reseller/dashboard.tpl');return;
}
if(!$isAdmin)$denyResellerAccess('You do not have permission to access reseller management.');

if ($action === 'settings-overrides') {
    if (!$isAdmin) $denyResellerAccess('Only Admin or SuperAdmin can manage reseller permissions.');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) r2(getUrl('reseller/resellers'), 'e', 'Invalid or expired request token.');
    $resellerId = (int)_post('reseller_id');
    $overrideProfile = ORM::for_table('tbl_resellers')->find_one($resellerId);
    if (!$overrideProfile) r2(getUrl('reseller/resellers'), 'e', 'Reseller was not found.');
    $overrideUserId = (int)$overrideProfile['user_id'];
    try {
        $settingsDb = ORM::get_db();
        $settingsDb->beginTransaction();
        $submittedOverrides = $_POST['overrides'] ?? [];
        if (!is_array($submittedOverrides)) throw new InvalidArgumentException('Invalid reseller override payload.');
        $resellerOverrideDefinitions = array_values(array_filter(ResellerSettings::keys(), static fn(array $setting): bool => empty($setting['admin_only'])));
        $knownOverrideKeys = array_column($resellerOverrideDefinitions, 'key');
        foreach (array_keys($submittedOverrides) as $submittedKey) {
            if (!in_array((string)$submittedKey, $knownOverrideKeys, true) || !is_scalar($submittedOverrides[$submittedKey])) {
                throw new InvalidArgumentException('Invalid reseller override setting.');
            }
        }
        $missingOverrideKeys = array_diff($knownOverrideKeys, array_map('strval', array_keys($submittedOverrides)));
        if ($missingOverrideKeys) throw new InvalidArgumentException('Submit all 12 reseller permission controls; Admin-only global controls cannot be overridden per reseller.');
        $beforeOverrides = ResellerSettings::overrideValues($resellerId);
        $beforePermissionStates = ResellerSettings::permissionStates($resellerId);
        $changes = [];
        foreach ($resellerOverrideDefinitions as $setting) {
            $key = $setting['key'];
            $state = (string)($submittedOverrides[$key] ?? 'inherit');
            if (!in_array($state, ['inherit', 'on', 'off'], true)) throw new InvalidArgumentException('Invalid override state for ' . $key);
            $newValue = $state === 'inherit' ? null : ($state === 'on');
            $oldValue = $beforeOverrides[$key] ?? null;
            if ($oldValue !== $newValue) {
                $changes[$key] = ['old' => $oldValue, 'new' => $newValue];
                ResellerSettings::saveOverride($resellerId, $key, $newValue, (int)$admin['id']);
            }
        }
        if ($changes) {
            $afterPermissionStates = ResellerSettings::permissionStates($resellerId);
            foreach ($changes as $key => &$change) {
                $change['global_enabled'] = $afterPermissionStates[$key]['global_enabled'];
                $change['effective_old'] = $beforePermissionStates[$key]['effective_state'];
                $change['effective_new'] = $afterPermissionStates[$key]['effective_state'];
                $change['blocked_by_global'] = $afterPermissionStates[$key]['blocked_by_global'];
            }
            unset($change);
            $audit = $settingsDb->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?,?,?,NOW())');
            $audit->execute([$resellerId, (int)$admin['id'], 'reseller.settings.overrides.updated', json_encode(['admin_username'=>(string)$admin['username'],'admin_id'=>(int)$admin['id'],'timestamp'=>date('Y-m-d H:i:s'),'ip'=>(string)($_SERVER['REMOTE_ADDR']??'Unknown'),'changes'=>$changes], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
        }
        $settingsDb->commit();
        ResellerSettings::invalidate();
        r2(getUrl('reseller/resellers/').$overrideUserId, 's', 'Reseller permissions saved.');
    } catch (Throwable $e) {
        if (isset($settingsDb) && $settingsDb->inTransaction()) $settingsDb->rollBack();
        ResellerSettings::invalidate();
        r2(getUrl('reseller/resellers/').$overrideUserId, 'e', $e->getMessage());
    }
}

if($action==='queue-monitor'){
    $qmDb=ORM::get_db();
    $qmCounts=function(string $sql) use ($qmDb){$rows=[];foreach($qmDb->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r){$rows[$r['status']]=(int)$r['n'];}return $rows;};
    $qmRecharge=$qmCounts("SELECT status, COUNT(*) n FROM tbl_recharge_provisioning_outbox GROUP BY status");
    $qmSms=$qmCounts("SELECT status, COUNT(*) n FROM tbl_sms_gateway_outbox GROUP BY status");
    $qmInbox=$qmCounts("SELECT payment_status status, COUNT(*) n FROM tbl_sms_gateway_inbox GROUP BY payment_status");
    $qmExpiry=$qmCounts("SELECT status, COUNT(*) n FROM tbl_reseller_expiry_extension_operations GROUP BY status");
    $qmReview=$qmDb->query("SELECT operation_key, customer_id, status, last_error, updated_at FROM tbl_recharge_provisioning_outbox WHERE status IN ('manual_review','provisioning','provisioned') ORDER BY updated_at DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('is_reseller_view',false);
    $ui->assign('qm_recharge',$qmRecharge);$ui->assign('qm_sms',$qmSms);$ui->assign('qm_inbox',$qmInbox);$ui->assign('qm_expiry',$qmExpiry);$ui->assign('qm_review',$qmReview);
    $ui->display('admin/reseller/queue-monitor.tpl');return;
}
if($action==='notifications'){
    ResellerNotificationCenter::ensureSchema();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/notifications'),'e','Invalid or expired request token');
        try{
            if(_post('notification_action')==='send'){
                $count=ResellerNotificationCenter::sendManual((array)($_POST['reseller_ids']??[]),(string)_post('message'),(array)($_POST['channels']??[]),(int)$admin['id']);
                _log('Admin sent reseller notification to '.$count.' reseller(s)');
                r2(getUrl('reseller/notifications'),'s','Notification submitted for '.$count.' reseller(s). Check delivery history for channel status.');
            }
            if(_post('notification_action')==='rules'){
                ResellerNotificationCenter::saveRules((array)($_POST['rules']??[]),(int)$admin['id']);
                _log('Admin updated automatic reseller notification rules');
                r2(getUrl('reseller/notifications'),'s','Automatic notification rules saved.');
            }
            throw new RuntimeException('Invalid notification action.');
        }catch(Throwable $e){r2(getUrl('reseller/notifications'),'e',$e->getMessage());}
    }
    $resellers=ORM::for_table('tbl_resellers')->where_in('status',['active','suspended'])->order_by_asc('name')->find_array();
    $history=ORM::get_db()->query('SELECT n.*,r.name FROM tbl_reseller_notifications n LEFT JOIN tbl_resellers r ON r.id=n.reseller_id ORDER BY n.id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('notification_resellers',$resellers);$ui->assign('notification_events',ResellerNotificationCenter::events());$ui->assign('notification_rules',ResellerNotificationCenter::rules());$ui->assign('notification_history',$history);
    $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->assign('_title','Reseller Notifications');$ui->display('admin/reseller/notifications.tpl');return;
}
if($action==='templates'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/templates'),'e','Invalid or expired request token');
        try{$saved=ResellerNotificationTemplates::save(0,(int)$admin['id'],(array)($_POST['templates']??[]),(array)($_POST['channels']??[]));_log('Admin saved '.$saved.' global notification template(s)');r2(getUrl('reseller/templates'),'s','Global notification templates saved.');}
        catch(Throwable $e){r2(getUrl('reseller/templates'),'e',$e->getMessage());}
    }
    $ui->assign('is_reseller_view',false);$ui->assign('template_keys',ResellerNotificationTemplates::keys());
    $ui->assign('template_values',ResellerNotificationTemplates::listForOwner(0));$ui->assign('channel_settings',ResellerNotificationTemplates::channelSettingsForOwner(0));$ui->assign('template_channels',['sms'=>'SMS','whatsapp'=>'WhatsApp']);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/templates.tpl');return;
}
if($action==='wallet-admin-gateway'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    $gateway=strtolower(trim((string)_post('gateway')));$receiver=trim((string)_post('receiver_number'));
    if(!isset(ResellerWallet::gateways()[$gateway])||!preg_match('/^[0-9+\-\s]{8,24}$/',$receiver))r2(getUrl('reseller/wallets'),'e','Enter a valid gateway and receiver number.');
    $q=ORM::for_table('tbl_autopayment_gateway_settings')->where('gateway',$gateway)->find_one();
    if(!$q)r2(getUrl('reseller/wallets'),'e','Gateway configuration row is missing.');
    $q->receiver_number=$receiver;$q->is_enabled=isset($_POST['is_enabled'])?1:0;$q->save();
    _log('Admin updated payment receiver for '.$gateway);
    r2(getUrl('reseller/wallets'),'s','Admin payment receiver saved.');
}
if($action==='wallet-sms-senders'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    foreach(['bkash_personal','bkash_merchant','nagad','rocket'] as $gateway){
        $raw=trim((string)_post($gateway.'_senders'));
        $items=preg_split('/[,;\r\n]+/',$raw)?:[];$clean=[];
        foreach($items as $sender){$sender=trim($sender);if($sender!==''&&strlen($sender)<=64&&preg_match('/^[A-Za-z0-9+._ -]+$/',$sender))$clean[]=$sender;}
        $key='sms_gateway_'.$gateway.'_senders';$value=implode(',',array_values(array_unique($clean)));
        $row=ORM::for_table('tbl_appconfig')->where('setting',$key)->find_one();
        if(!$row){$row=ORM::for_table('tbl_appconfig')->create();$row->setting=$key;}
        $row->value=$value;$row->save();
    }
    _log('Admin updated Android SMS payment sender allowlists');
    r2(getUrl('reseller/wallets'),'s','SMS sender allowlists saved. Empty sender list means automatic credit is disabled for that gateway.');
}
if($action==='wallet-commission-settings'){
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller/wallets'),'e','Reseller audit migration is required before changing commission settings.');
    if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin or SuperAdmin can change commission settings.');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    if((string)_post('confirm_commission_settings')!=='1')r2(getUrl('reseller/wallets'),'e','Confirm the commission setting change.');
    try{$beforeEnabled=ResellerCommission::enabled();$newEnabled=(string)_post('commission_enabled')==='1';ResellerCommission::setEnabled($newEnabled,(int)$admin['id']);ResellerAudit::record('commission.global_setting_changed',0,['enabled'=>$beforeEnabled],['enabled'=>$newEnabled]);_log('Reseller wallet top-up commission '.((string)_post('commission_enabled')==='1'?'enabled':'disabled').' by Admin #'.$admin['id']);r2(getUrl('reseller/wallets'),'s','Reseller wallet top-up commission setting saved.');}
    catch(Throwable $e){r2(getUrl('reseller/wallets'),'e',$e->getMessage());}
}
if($action==='wallet-commission-adjust'){
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller/wallets'),'e','Reseller audit migration is required before adjusting commission.');
    if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin or SuperAdmin can adjust reseller commission.');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    if((string)_post('confirm_commission_adjustment')!=='1')r2(getUrl('reseller/wallets'),'e','Confirm this commission adjustment.');
    try{$rid=(int)_post('reseller_id');$beforeCommission=ResellerAudit::commissionSnapshot($rid);$result=ResellerCommission::adjust($rid,trim((string)_post('amount')),(int)$admin['id'],trim((string)_post('note')),(string)_post('operation_key'));$afterCommission=ResellerAudit::commissionSnapshot($rid);if(empty($result['duplicate']))ResellerAudit::record('commission.adjusted',$rid,$beforeCommission,$afterCommission,['amount'=>$result['amount']??(string)_post('amount'),'note'=>(string)_post('note')]);_log('Reseller commission adjustment #'.(int)_post('reseller_id').' '.$result['amount'].' by Admin #'.$admin['id']);r2(getUrl('reseller/wallets'),'s',!empty($result['duplicate'])?'Commission adjustment was already recorded.':'Commission adjustment recorded in the canonical profit ledger.');}
    catch(Throwable $e){r2(getUrl('reseller/wallets'),'e',$e->getMessage());}
}
if($action==='wallet-adjust'){
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller/wallets'),'e','Reseller audit migration is required before wallet operations.');
    if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin or SuperAdmin can manage reseller wallets.');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    if((string)_post('confirm_financial_action')!=='1')r2(getUrl('reseller/wallets'),'e','Confirm this financial operation before submitting.');
    $rid=(int)_post('reseller_id');$amount=trim((string)_post('amount'));$operation=(string)_post('operation');$note=trim((string)_post('note'));$operationKey=(string)_post('operation_key');
    if($note==='')r2(getUrl('reseller/wallets'),'e','A reason/reference note is required for every manual wallet operation.');
    try{
        $beforeWallet=ResellerAudit::snapshot('tbl_reseller_wallets','reseller_id',$rid,['reseller_id','balance','reserved_balance','status']);
        if($operation==='credit')$result=ResellerWallet::adminCredit($rid,$amount,(int)$admin['id'],$note,$operationKey);
        elseif($operation==='debit')$result=ResellerWallet::adminDebit($rid,$amount,(int)$admin['id'],$note,$operationKey);
        elseif($operation==='adjustment')$result=ResellerWallet::adminAdjust($rid,$amount,(int)$admin['id'],$note,$operationKey);
        else throw new RuntimeException('Choose a valid wallet operation.');
        $afterWallet=ResellerAudit::snapshot('tbl_reseller_wallets','reseller_id',$rid,['reseller_id','balance','reserved_balance','status']);if(empty($result['duplicate']))ResellerAudit::record('wallet.'.($operation==='adjustment'?'adjustment':($operation==='debit'?'debit':'credit')),$rid,$beforeWallet,$afterWallet,['note'=>$note,'operation'=>$operation]);
        _log('Reseller wallet '.$operation.' #'.$rid.' amount '.$amount.' by admin #'.$admin['id']);
        $message=!empty($result['duplicate'])?'This wallet request was already processed. Current balance: '.number_format((float)$result['balance'],2):'Wallet '.$operation.' completed. Current balance: '.number_format((float)$result['balance'],2);
        r2(getUrl('reseller/wallets'),'s',$message);
    }catch(Throwable $e){r2(getUrl('reseller/wallets'),'e',$e->getMessage());}
}
if($action==='wallet-status'){
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller/wallets'),'e','Reseller audit migration is required before changing wallet status.');
    if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin or SuperAdmin can freeze reseller wallets.');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    if((string)_post('confirm_wallet_status')!=='1')r2(getUrl('reseller/wallets'),'e','Confirm the wallet freeze/unfreeze action.');
    $rid=(int)_post('reseller_id');$status=(string)_post('status');$note=trim((string)_post('note'));if($note==='')r2(getUrl('reseller/wallets'),'e','A reason is required to freeze or unfreeze a wallet.');
    try{$beforeStatus=ResellerAudit::snapshot('tbl_reseller_wallets','reseller_id',$rid,['reseller_id','balance','reserved_balance','status']);$result=ResellerWallet::adminSetWalletStatus($rid,$status,(int)$admin['id'],$note);$afterStatus=ResellerAudit::snapshot('tbl_reseller_wallets','reseller_id',$rid,['reseller_id','balance','reserved_balance','status']);if(empty($result['duplicate']))ResellerAudit::record('wallet.status_changed',$rid,$beforeStatus,$afterStatus,['note'=>$note]);r2(getUrl('reseller/wallets'),'s',!empty($result['duplicate'])?'Wallet already has this status.':'Wallet status updated: '.$status.'.');}
    catch(Throwable $e){r2(getUrl('reseller/wallets'),'e',$e->getMessage());}
}
if($action==='wallet-bonus'){
    if(!ResellerAudit::schemaReady())r2(getUrl('reseller/wallets'),'e','Reseller audit migration is required before changing commission rates.');
    if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin or SuperAdmin can change reseller commission rates.');
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    $rid=(int)_post('reseller_id');$rate=(float)_post('topup_bonus_percent');
    if($rate<0||$rate>100)r2(getUrl('reseller/wallets'),'e','Bonus rate must be between 0 and 100.');
    $record=ORM::for_table('tbl_resellers')->find_one($rid);if(!$record)r2(getUrl('reseller/wallets'),'e','Reseller not found.');$beforeRate=['topup_bonus_percent'=>$record['topup_bonus_percent']];
    $record->topup_bonus_percent=round($rate,2);$record->save();
    ResellerAudit::record('commission.rate_changed',$rid,$beforeRate,['topup_bonus_percent'=>$record['topup_bonus_percent']]);
    _log('Updated reseller wallet bonus rate for reseller #'.$rid.' to '.$rate.'%');
    r2(getUrl('reseller/wallets'),'s','Top-up bonus rate updated. New rate applies to future deposits only.');
}
if(in_array($action,['wallet-bkash','wallet-nagad','wallet-rocket'],true)){
    $pageMap=['wallet-bkash'=>['title'=>'bKash Payment Dashboard','keys'=>['bkash_personal','bkash_merchant']],'wallet-nagad'=>['title'=>'Nagad Payment Dashboard','keys'=>['nagad']],'wallet-rocket'=>['title'=>'Rocket Payment Dashboard','keys'=>['rocket']]];
    $page=$pageMap[$action];$keys=$page['keys'];$marks=implode(',',array_fill(0,count($keys),'?'));
    $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN COALESCE(paid_amount,expected_amount,0) ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_customer_payments WHERE gateway IN ($marks) GROUP BY gateway");$q->execute($keys);$stats=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$stats[$r['gateway']]=$r;
    $q=ORM::get_db()->prepare("SELECT p.*,r.name AS reseller_name,c.username AS customer_username FROM tbl_reseller_customer_payments p JOIN tbl_resellers r ON r.id=p.reseller_id JOIN tbl_customers c ON c.id=p.customer_id WHERE p.gateway IN ($marks) ORDER BY p.id DESC LIMIT 100");$q->execute($keys);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
    $receivers=ORM::for_table('tbl_autopayment_gateway_settings')->where_in('gateway',$keys)->find_array();
    $ui->assign('is_reseller_view',false);$ui->assign('gateway_title',$page['title']);$ui->assign('gateway_keys',$keys);$ui->assign('gateway_labels',ResellerWallet::gateways());$ui->assign('gateway_stats',$stats);$ui->assign('gateway_receivers',$receivers);$ui->assign('gateway_payments',$payments);$ui->display('admin/reseller/wallet-gateway.tpl');return;
}
if($action==='wallets'){
    if (!$isAdmin) $denyResellerAccess("Only Admin and SuperAdmin may access reseller wallet administration.");
    // Wallet & Commission uses explicit page routes under reseller/wallets/<page>.
    $walletPage=strtolower(trim((string)($routes[2]??'overview')));
    $walletPages=['overview','resellers','transactions','commission-settings','commission-reports','payment-gateways'];
    if(!in_array($walletPage,$walletPages,true))$walletPage='overview';
    $walletPageTitles=['overview'=>'Wallet Overview','resellers'=>'Reseller Wallets','transactions'=>'All Transactions','commission-settings'=>'Commission Settings','commission-reports'=>'Commission Reports','payment-gateways'=>'Payment Gateways'];
    $ui->assign('_title',$walletPageTitles[$walletPage].' - Wallet & Commission');
    $ui->assign('wallet_page',$walletPage);$ui->assign('wallet_page_title',$walletPageTitles[$walletPage]);
    $walletRows=ORM::for_table('tbl_reseller_wallets')->raw_query("SELECT w.*,r.name,r.topup_bonus_percent,r.due_limit,r.status reseller_status,u.username FROM tbl_reseller_wallets w JOIN tbl_resellers r ON r.id=w.reseller_id JOIN tbl_users u ON u.id=r.user_id ORDER BY r.name")->find_array();
    $walletOperationKeys=[];$walletBalanceTotal=0.0;$walletReservedTotal=0.0;foreach($walletRows as $walletRow){$walletOperationKeys[(int)$walletRow['reseller_id']]=bin2hex(random_bytes(16));$walletBalanceTotal+=(float)$walletRow['balance'];$walletReservedTotal+=(float)$walletRow['reserved_balance'];}
    $ui->assign('wallet_reseller_count',count($walletRows));$ui->assign('wallet_balance_total',$walletBalanceTotal);$ui->assign('wallet_reserved_total',$walletReservedTotal);
    $ui->assign('wallet_overview',['wallet_count'=>count($walletRows),'total_balance'=>$walletBalanceTotal,'reserved_balance'=>$walletReservedTotal]);
    $statementFrom=(string)_req('from',date('Y-m-01'));$statementTo=(string)_req('to',date('Y-m-d'));$statementReseller=(int)_req('reseller_id',0);
    foreach(['from'=>$statementFrom,'to'=>$statementTo] as $field=>$dateValue){$parsed=DateTime::createFromFormat('!Y-m-d',$dateValue);if(!$parsed||$parsed->format('Y-m-d')!==$dateValue)r2(getUrl('reseller/wallets'),'e','Invalid financial statement date range.');}
    if($statementFrom>$statementTo)r2(getUrl('reseller/wallets'),'e','Statement start date must not be after end date.');
    $statementWhere='l.created_at>=? AND l.created_at<DATE_ADD(?,INTERVAL 1 DAY)';$statementParams=[$statementFrom,$statementTo];
    if($statementReseller>0){$statementWhere.=' AND l.reseller_id=?';$statementParams[]=$statementReseller;}
    $statementSql="SELECT l.*,r.name reseller_name,u.username,actor.username actor_username FROM tbl_reseller_wallet_transactions l LEFT JOIN tbl_resellers r ON r.id=l.reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id LEFT JOIN tbl_users actor ON actor.id=l.admin_id WHERE $statementWhere ORDER BY l.id DESC LIMIT 500";
    $statementQuery=ORM::get_db()->prepare($statementSql);$statementQuery->execute($statementParams);$walletLedger=$statementQuery->fetchAll(PDO::FETCH_ASSOC);
    if((string)_get('export','')==='csv'){
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="reseller-wallet-statement-'.$statementFrom.'-'.$statementTo.'.csv"');
        $output=fopen('php://output','w');fputcsv($output,['Date','Reseller','Username','Type','Direction','Amount','Balance Before','Balance After','Reference Type','Reference ID','Idempotency Reference','Admin Actor','Note']);
        foreach($walletLedger as $line)fputcsv($output,[$line['created_at'],$line['reseller_name'],$line['username'],$line['type'],$line['direction'],$line['amount'],$line['balance_before'],$line['balance_after'],$line['reference_type'],$line['reference_id'],$line['idempotency_key'],$line['actor_username'],$line['note']]);
        fclose($output);exit;
    }
    $statementTotalsSql="SELECT COUNT(*) transaction_count,COALESCE(SUM(CASE WHEN l.direction='credit' THEN l.amount ELSE 0 END),0) total_credit,COALESCE(SUM(CASE WHEN l.direction='debit' THEN l.amount ELSE 0 END),0) total_debit FROM tbl_reseller_wallet_transactions l WHERE $statementWhere";
    $statementTotalsQuery=ORM::get_db()->prepare($statementTotalsSql);$statementTotalsQuery->execute($statementParams);$statementTotals=$statementTotalsQuery->fetch(PDO::FETCH_ASSOC)?:['transaction_count'=>0,'total_credit'=>0,'total_debit'=>0];
    $gatewayFilter=strtolower(trim((string)_req('gateway','all')));$walletTopups=[];
    $paymentSql="SELECT p.*,r.name AS reseller_name,c.username AS customer_username FROM tbl_reseller_customer_payments p JOIN tbl_resellers r ON r.id=p.reseller_id JOIN tbl_customers c ON c.id=p.customer_id";$paymentParams=[];if($gatewayFilter!=='all'&&isset(ResellerWallet::gateways()[$gatewayFilter])){$paymentSql.=' WHERE p.gateway=?';$paymentParams[]=$gatewayFilter;}$paymentSql.=' ORDER BY p.id DESC LIMIT 100';$q=ORM::get_db()->prepare($paymentSql);$q->execute($paymentParams);$walletReview=$q->fetchAll(PDO::FETCH_ASSOC);
    $commissionFrom=(string)_req('commission_from',date('Y-m-01'));$commissionTo=(string)_req('commission_to',date('Y-m-d'));$commissionReseller=(int)_req('commission_reseller',0);
    foreach(['commission_from'=>$commissionFrom,'commission_to'=>$commissionTo] as $field=>$dateValue){$parsed=DateTime::createFromFormat('!Y-m-d',$dateValue);if(!$parsed||$parsed->format('Y-m-d')!==$dateValue)r2(getUrl('reseller/wallets'),'e','Invalid commission report date range.');}
    if($commissionFrom>$commissionTo)r2(getUrl('reseller/wallets'),'e','Commission report start date must not be after end date.');
    $commissionWhere="pe.status='earned' AND pe.event_type IN ('wallet_topup_commission','admin_commission_adjustment') AND pe.effective_on>=? AND pe.effective_on<=?";$commissionParams=[$commissionFrom,$commissionTo];
    if($commissionReseller>0){$commissionWhere.=' AND pe.owner_reseller_id=?';$commissionParams[]=$commissionReseller;}
    $commissionSql="SELECT pe.*,r.name reseller_name,u.username reseller_username,actor.username actor_username FROM tbl_profit_events pe LEFT JOIN tbl_resellers r ON r.id=pe.owner_reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id LEFT JOIN tbl_users actor ON actor.id=pe.actor_id WHERE $commissionWhere ORDER BY pe.id DESC LIMIT 500";
    $commissionQuery=ORM::get_db()->prepare($commissionSql);$commissionQuery->execute($commissionParams);$commissionEvents=$commissionQuery->fetchAll(PDO::FETCH_ASSOC);
    $commissionResellerSql="SELECT pe.owner_reseller_id reseller_id,r.name reseller_name,u.username,COALESCE(SUM(CASE WHEN pe.event_type='wallet_topup_commission' THEN pe.reseller_income ELSE 0 END),0) topup_commission,COALESCE(SUM(CASE WHEN pe.event_type='admin_commission_adjustment' THEN pe.reseller_income ELSE 0 END),0) adjustments,COALESCE(SUM(pe.reseller_income),0) net_commission FROM tbl_profit_events pe LEFT JOIN tbl_resellers r ON r.id=pe.owner_reseller_id LEFT JOIN tbl_users u ON u.id=r.user_id WHERE $commissionWhere GROUP BY pe.owner_reseller_id,r.name,u.username ORDER BY net_commission DESC";
    $commissionResellerQuery=ORM::get_db()->prepare($commissionResellerSql);$commissionResellerQuery->execute($commissionParams);$commissionByReseller=$commissionResellerQuery->fetchAll(PDO::FETCH_ASSOC);
    $commissionDateSql="SELECT pe.effective_on,COALESCE(SUM(CASE WHEN pe.event_type='wallet_topup_commission' THEN pe.reseller_income ELSE 0 END),0) topup_commission,COALESCE(SUM(CASE WHEN pe.event_type='admin_commission_adjustment' THEN pe.reseller_income ELSE 0 END),0) adjustments,COALESCE(SUM(pe.reseller_income),0) net_commission FROM tbl_profit_events pe WHERE $commissionWhere GROUP BY pe.effective_on ORDER BY pe.effective_on DESC";
    $commissionDateQuery=ORM::get_db()->prepare($commissionDateSql);$commissionDateQuery->execute($commissionParams);$commissionByDate=$commissionDateQuery->fetchAll(PDO::FETCH_ASSOC);
    $commissionTotalsQuery=ORM::get_db()->prepare("SELECT COUNT(*) event_count,COALESCE(SUM(CASE WHEN event_type='wallet_topup_commission' THEN reseller_income ELSE 0 END),0) wallet_topup_profit,COALESCE(SUM(CASE WHEN event_type='admin_commission_adjustment' THEN reseller_income ELSE 0 END),0) adjustments,COALESCE(SUM(reseller_income),0) net_commission FROM tbl_profit_events pe WHERE $commissionWhere");$commissionTotalsQuery->execute($commissionParams);$commissionTotals=$commissionTotalsQuery->fetch(PDO::FETCH_ASSOC)?:[];
    if((string)_get('commission_export','')==='csv'){
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="reseller-commission-'.$commissionFrom.'-'.$commissionTo.'.csv"');$out=fopen('php://output','w');
        fputcsv($out,['Date','Event Type','Reseller','Username','Amount','Top-up Amount','Rate','Reference','Admin Actor','Note']);foreach($commissionEvents as $ev)fputcsv($out,[$ev['effective_on'],$ev['event_type'],$ev['reseller_name'],$ev['reseller_username'],$ev['reseller_income'],$ev['recharge_amount'],$ev['profit_value'],$ev['source_type'].' #'.$ev['source_id'],$ev['actor_username'],$ev['note']]);fclose($out);exit;
    }
    $commissionOperationKeys=[];foreach($walletRows as $commissionWalletRow)$commissionOperationKeys[(int)$commissionWalletRow['reseller_id']]=bin2hex(random_bytes(16));$ui->assign('commission_enabled',ResellerCommission::enabled());$ui->assign('commission_operation_keys',$commissionOperationKeys);
    $ui->assign('commission_from',$commissionFrom);$ui->assign('commission_to',$commissionTo);$ui->assign('commission_reseller',$commissionReseller);$ui->assign('commission_events',$commissionEvents);$ui->assign('commission_by_reseller',$commissionByReseller);$ui->assign('commission_by_date',$commissionByDate);$ui->assign('commission_totals',$commissionTotals);
    $ui->assign('admin_wallet_rows',$walletRows);$ui->assign('admin_wallet_ledger',$walletLedger);$ui->assign('wallet_operation_keys',$walletOperationKeys);
    $ui->assign('wallet_statement_from',$statementFrom);$ui->assign('wallet_statement_to',$statementTo);$ui->assign('wallet_statement_reseller',$statementReseller);$ui->assign('wallet_statement_totals',$statementTotals);
    $ui->assign('admin_wallet_review',$walletReview);$ui->assign('wallet_gateway_filter',$gatewayFilter);$summaryQuery=ORM::get_db()->query("SELECT gateway,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN amount ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM (SELECT gateway,status,COALESCE(paid_amount,expected_amount,0) amount FROM tbl_reseller_customer_payments) tx GROUP BY gateway");$gatewaySummary=[];foreach($summaryQuery->fetchAll(PDO::FETCH_ASSOC) as $row)$gatewaySummary[$row['gateway']]=$row;$ui->assign('gateway_summary',$gatewaySummary);$ui->assign('admin_gateway_settings',ORM::for_table('tbl_autopayment_gateway_settings')->order_by_asc('id')->find_array());$ui->assign('gateway_options',['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket']);
    $senderSettings=[];foreach(['bkash_personal','bkash_merchant','nagad','rocket'] as $gw){$senderSettings[$gw]=(string)(ORM::for_table('tbl_appconfig')->where('setting','sms_gateway_'.$gw.'_senders')->find_one()['value']??'');}$ui->assign('admin_sms_senders',$senderSettings);
    $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/wallets.tpl');return;
}



if($action==='profile'){
    if(!$isAdmin)$denyResellerAccess('Only Admin can view reseller profiles.');
    $resellerId=(int)($routes[2]??0);if($resellerId<1)r2(getUrl('reseller/resellers'),'e','Choose a valid reseller.');
    $db=ORM::get_db();$q=$db->prepare("SELECT r.*,u.username,u.fullname,u.phone account_phone,u.email account_email,u.city,u.subdistrict,u.ward,u.status user_status,u.creationdate,u.last_login,u.id user_id,(SELECT COUNT(*) FROM tbl_customers c WHERE c.reseller_id=r.id) total_customers FROM tbl_resellers r INNER JOIN tbl_users u ON u.id=r.user_id WHERE r.id=? AND u.user_type='Agent'");$q->execute([$resellerId]);$profile=$q->fetch(PDO::FETCH_ASSOC);
    if(!$profile)r2(getUrl('reseller/resellers'),'e','Reseller profile was not found.');
    $walletQuery=$db->prepare('SELECT balance,reserved_balance,status FROM tbl_reseller_wallets WHERE reseller_id=? LIMIT 1');$walletQuery->execute([$resellerId]);$wallet=$walletQuery->fetch(PDO::FETCH_ASSOC)?:['balance'=>0,'reserved_balance'=>0,'status'=>'not-created'];
    $ledgerQuery=$db->prepare('SELECT id,type,direction,amount,balance_before,balance_after,reference_type,reference_id,note,admin_id,created_at FROM tbl_reseller_wallet_transactions WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$ledgerQuery->execute([$resellerId]);$transactions=$ledgerQuery->fetchAll(PDO::FETCH_ASSOC);
    $loginQuery=$db->prepare("SELECT id,date,type,description,ip FROM tbl_logs WHERE type='Agent' AND description LIKE '%Login%' AND (userid=? OR (userid=0 AND description LIKE ?)) ORDER BY id DESC LIMIT 100");$loginQuery->execute([(int)$profile['user_id'],'%'.(string)$profile['username'].'%']);$loginActivity=$loginQuery->fetchAll(PDO::FETCH_ASSOC);
    $securityConfig=ResellerSecurity::config($resellerId);$securityEvents=[];$securityAudit=[];$securitySessions=[];
    if(ResellerSecurity::schemaReady()){$q=$db->prepare('SELECT id,event_type,ip_address,user_agent,details,created_at FROM tbl_reseller_login_events WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$q->execute([$resellerId]);$securityEvents=$q->fetchAll(PDO::FETCH_ASSOC);$q=$db->prepare('SELECT id,actor_type,actor_id,event_type,details,ip_address,created_at FROM tbl_reseller_security_audit WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$q->execute([$resellerId]);$securityAudit=$q->fetchAll(PDO::FETCH_ASSOC);$q=$db->prepare('SELECT id,ip_address,user_agent,created_at,last_seen_at,revoked_at,revoke_reason FROM tbl_reseller_login_sessions WHERE reseller_id=? ORDER BY id DESC LIMIT 50');$q->execute([$resellerId]);$securitySessions=$q->fetchAll(PDO::FETCH_ASSOC);}

    $auditQuery=$db->prepare('SELECT id,user_id,action,details,created_at FROM tbl_reseller_activity_logs WHERE reseller_id=? ORDER BY id DESC LIMIT 100');$auditQuery->execute([$resellerId]);$auditRows=$auditQuery->fetchAll(PDO::FETCH_ASSOC);
    $profile['address']=implode(', ',array_filter(array_map('trim',[(string)$profile['ward'],(string)$profile['subdistrict'],(string)$profile['city']])));
    $ui->assign('profile',$profile);$ui->assign('wallet',$wallet);$ui->assign('transactions',$transactions);$ui->assign('login_activity',$loginActivity);$ui->assign('profile_audit',$auditRows);$ui->assign('security_config',$securityConfig);$ui->assign('security_2fa_enabled',ResellerSecurity::isEnabled((int)$profile['user_id']));$ui->assign('security_events',$securityEvents);$ui->assign('security_audit',$securityAudit);$ui->assign('security_sessions',$securitySessions);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/profile.tpl');return;
}

if($action==='customers'){
    $resellerId=(int)($routes[2]??0);
    $selectedReseller=ORM::for_table('tbl_resellers')->find_one($resellerId);
    if(!$selectedReseller)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    $_SESSION['admin_customer_scope_reseller']=$resellerId;
    $search=trim(_req('search'));
    $filter=_req('filter','all');
    $order=_req('order','username');
    $direction=strtolower(_req('orderby','asc'))==='desc'?'desc':'asc';
    $allowedOrders=['username','fullname','created_at','balance','status'];
    if(!in_array($order,$allowedOrders,true)&&$order!=='lastname')$order='username';
    $approval=_req('approval','all');
    $query=ORM::for_table('tbl_customers')->where('reseller_id',$resellerId);
    if($filter!=='all')$query->where('status',$filter);
    if(in_array($approval,['pending','approved','rejected'],true))$query->where('approval_status',$approval);
    if($search!==''){
        $like='%'.$search.'%';
        $query->where_raw('(username LIKE ? OR fullname LIKE ? OR address LIKE ? OR phonenumber LIKE ? OR email LIKE ?)',[$like,$like,$like,$like,$like]);
    }
    if($order==='lastname')$query->order_by_expr("SUBSTR(fullname, INSTR(fullname, ' ')) $direction");
    elseif($direction==='desc')$query->order_by_desc($order);else $query->order_by_asc($order);
    if(_post('export','')==='csv'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customers/').$resellerId,'e','Invalid or expired request token');
        header('Content-Type: text/csv');header('Content-Disposition: attachment;filename="reseller_'.$resellerId.'_customers_'.date('Y-m-d_H_i').'.csv"');
        $fp=fopen('php://output','wb');fputcsv($fp,['id','username','fullname','address','phone','email','balance','service_type']);
        foreach($query->find_many() as $c)fputcsv($fp,[$c['id'],$c['username'],$c['fullname'],str_replace("\n",' ',$c['address']),$c['phonenumber'],$c['email'],$c['balance'],$c['service_type']]);
        fclose($fp);exit;
    }
    $append='&order='.urlencode($order).'&filter='.urlencode($filter).'&orderby='.urlencode($direction).'&approval='.urlencode($approval);
    $rows=Paginator::findMany($query,['search'=>$search],30,$append);
    $ui->assign('d',$rows);$ui->assign('statuses',ORM::for_table('tbl_customers')->getEnum('status'));
    $ui->assign('filter',$filter);$ui->assign('search',$search);$ui->assign('order',$order);
    $positions=['username'=>0,'fullname'=>1,'lastname'=>1,'created_at'=>8,'balance'=>3,'status'=>7];
    $ui->assign('order_pos',$positions[$order]??0);$ui->assign('orderby',$direction);
    $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->assign('customer_list_title',$selectedReseller['name'].' - Customers');
    $ui->assign('customer_list_url',Text::url('reseller/customers/').$resellerId);$ui->assign('reseller_customer_view',true);$ui->assign('approval_filter',$approval);
    $ui->assign('selected_reseller',$selectedReseller);$ui->display('admin/customers/list.tpl');return;
}

if($action==='packages' && $_SERVER['REQUEST_METHOD']!=='POST'){
    if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin can manage reseller package access and pricing.');
    $selectedResellerId=(int)_req('reseller_id',0);
    $selectedReseller=$selectedResellerId?ORM::for_table('tbl_resellers')->find_one($selectedResellerId):null;
    $packageRows=[];
    if($selectedReseller){
        $q=ORM::get_db()->prepare('SELECT p.id,p.name_plan,p.price,p.enabled,p.validity,p.validity_unit,p.type,rp.id assignment_id,rp.customer_price,rp.status assignment_status,rp.allow_package_change,rp.expiry_policy FROM tbl_plans p LEFT JOIN tbl_reseller_packages rp ON rp.plan_id=p.id AND rp.reseller_id=? ORDER BY p.name_plan,p.id');
        $q->execute([$selectedResellerId]);$packageRows=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    $ui->assign('package_resellers',ORM::for_table('tbl_resellers')->order_by_asc('name')->find_array());
    $ui->assign('package_selected_reseller',$selectedReseller);$ui->assign('package_selected_reseller_id',$selectedResellerId);
    $ui->assign('package_rows',$packageRows);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/packages.tpl');return;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller'),'e','Invalid or expired request token');
    if(in_array($action,['profile-password-reset','profile-revoke-sessions','profile-archive','profile-security-update'],true)){
        if(!ResellerAudit::schemaReady())r2(getUrl('reseller/resellers'),'e','Reseller audit migration is required before administering reseller accounts.');
        if(!$isAdmin)$denyResellerAccess('Only Admin can administer reseller accounts.');
        $targetId=(int)_post('reseller_id');if($targetId<1)r2(getUrl('reseller/resellers'),'e','Invalid reseller account.');$db=ORM::get_db();
        try{$db->beginTransaction();$lock=$db->prepare("SELECT r.id,r.user_id,r.status,u.username,u.user_type,u.status user_status FROM tbl_resellers r INNER JOIN tbl_users u ON u.id=r.user_id WHERE r.id=? FOR UPDATE");$lock->execute([$targetId]);$target=$lock->fetch(PDO::FETCH_ASSOC);
            if(!$target||$target['user_type']!=='Agent')throw new RuntimeException('Only a linked Agent reseller account can be administered.');
            if($action==='profile-archive'&&$target['status']==='disabled')throw new RuntimeException('This reseller account is already archived.');
            if((int)$target['user_id']===(int)$admin['id'])throw new RuntimeException('You cannot administer your own account from this page.');
            $auditBefore=ResellerAudit::snapshot('tbl_resellers','id',$targetId,['id','user_id','name','reseller_code','status']);$actionName=$action==='profile-password-reset'?'password_reset':($action==='profile-revoke-sessions'?'sessions_revoked':($action==='profile-security-update'?'security_updated':'archived'));
            $details=['admin_username'=>(string)$admin['username'],'admin_id'=>(int)$admin['id'],'timestamp'=>date('Y-m-d H:i:s'),'ip'=>(string)($_SERVER['REMOTE_ADDR']??'Unknown')];
            if($action==='profile-password-reset'){$newPassword=(string)_post('new_password');if(strlen($newPassword)<12||strlen($newPassword)>4096)throw new RuntimeException('Password must be at least 12 characters.');$update=$db->prepare("UPDATE tbl_users SET password=? WHERE id=? AND user_type='Agent'");$update->execute([Password::_crypt($newPassword),(int)$target['user_id']]);ResellerSecurity::revokeSessions((int)$target['user_id'],'admin_password_reset');ResellerSecurity::audit($targetId,'admin',(int)$admin['id'],'password_reset',['password_changed'=>true]);$details['password_changed']=true;}
            elseif($action==='profile-revoke-sessions'){ResellerSecurity::revokeSessions((int)$target['user_id'],'admin_revoked');ResellerSecurity::audit($targetId,'admin',(int)$admin['id'],'sessions_revoked',['reason'=>'admin_revoked']);$details['revoked']=true;}
            elseif($action==='profile-security-update'){$securityAction=(string)_post('security_action');if($securityAction==='policy'){ResellerSecurity::setPolicy($targetId,(int)$admin['id'],(string)_post('two_fa_policy'),(bool)_post('allow_self_service'));$details['two_fa_policy']=(string)_post('two_fa_policy');$details['allow_self_service']=(bool)_post('allow_self_service');}elseif($securityAction==='ip'){ResellerSecurity::setIpRules($targetId,(int)$admin['id'],(bool)_post('ip_restriction_enabled'),(string)_post('allowed_ips'));$details['ip_restriction_updated']=true;}elseif($securityAction==='lock'){ResellerSecurity::setLock($targetId,(int)$admin['id'],true,(string)_post('lock_reason'),(string)_post('lock_until')!==''?str_replace('T',' ',(string)_post('lock_until')).':00':null);$details['account_locked']=true;}elseif($securityAction==='unlock'){ResellerSecurity::setLock($targetId,(int)$admin['id'],false,'',null);$details['account_locked']=false;}else throw new RuntimeException('Unknown security action.');}
            else{$customerCountQuery=$db->prepare('SELECT COUNT(*) FROM tbl_customers WHERE reseller_id=?');$customerCountQuery->execute([$targetId]);$details['archive_only']=true;$details['customer_count']=(int)$customerCountQuery->fetchColumn();$financialTables=['tbl_reseller_wallet_transactions','tbl_reseller_customer_wallet_ledger','tbl_reseller_earnings','tbl_reseller_settlements','tbl_reseller_customer_payments','tbl_reseller_topup_requests'];$details['financial_record_counts']=[];foreach($financialTables as $table){try{$check=$db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE reseller_id=?");$check->execute([$targetId]);$details['financial_record_counts'][$table]=(int)$check->fetchColumn();}catch(Throwable $missingTable){$details['financial_record_counts'][$table]='not_available';}}$db->prepare("UPDATE tbl_resellers SET status='disabled',updated_at=NOW() WHERE id=?")->execute([$targetId]);$db->prepare("UPDATE tbl_users SET status='Inactive',login_token=? WHERE id=? AND user_type='Agent'")->execute([hash('sha1',random_bytes(32)),(int)$target['user_id']]);ResellerSecurity::revokeSessions((int)$target['user_id'],'account_archived');ResellerSecurity::audit($targetId,'admin',(int)$admin['id'],'account_archived',['archived'=>true]);}
            $audit=$db->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?,?,?,NOW())');$audit->execute([$targetId,(int)$admin['id'],'reseller.admin.'.$actionName,json_encode($details,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);$auditAfter=ResellerAudit::snapshot('tbl_resellers','id',$targetId,['id','user_id','name','reseller_code','status']);ResellerAudit::record('reseller.'.$actionName,$targetId,$action==='profile-password-reset'?['password_changed'=>false]:$auditBefore,$action==='profile-password-reset'?['password_changed'=>true]:$auditAfter,['admin_action'=>$actionName]);$db->commit();
            _log('Admin '.$actionName.' reseller account '.$target['username'].' (#'.$targetId.')',$admin['user_type'],$admin['id']);$message=$action==='profile-password-reset'?'Password reset successfully. Existing login sessions were revoked.':($action==='profile-revoke-sessions'?'All reseller login sessions were revoked.':($action==='profile-security-update'?'Reseller security settings updated and affected sessions revoked.':'Reseller account archived. Customer ownership and all financial records were preserved.'));r2(getUrl('reseller/profile/').$targetId,'s',$message);
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();_log('Reseller admin action rejected for #'.$targetId.': '.$e->getMessage(),$admin['user_type'],$admin['id']);r2(getUrl('reseller/profile/').$targetId,'e',$e->getMessage());}
    }
    if($action==='status'){
        if(!ResellerAudit::schemaReady())r2(getUrl('reseller/resellers'),'e','Reseller audit migration is required before changing reseller status.');
        if(!$isAdmin)r2(getUrl('reseller'),'e','Only Admin can change reseller account status.');
        $targetId=(int)_post('reseller_id');
        $operation=(string)_post('status_action');
        if($targetId<1||!in_array($operation,['activate','deactivate','suspend','unsuspend'],true))r2(getUrl('reseller/resellers'),'e','Invalid reseller status request.');
        $db=ORM::get_db();
        try{
            $db->beginTransaction();
            $lock=$db->prepare('SELECT r.id,r.user_id,r.status,u.username,u.user_type,u.status AS user_status FROM tbl_resellers r INNER JOIN tbl_users u ON u.id=r.user_id WHERE r.id=? FOR UPDATE');
            $lock->execute([$targetId]);$target=$lock->fetch(PDO::FETCH_ASSOC);
            if(!$target||$target['user_type']!=='Agent')throw new RuntimeException('Only a linked Agent reseller account can be changed.');
            if((int)$target['user_id']===(int)$admin['id'])throw new RuntimeException('You cannot change the status of your own administrator account.');
            $previousStatus=(string)$target['status'];
            if(!in_array($previousStatus,['active','disabled','suspended'],true))throw new RuntimeException('The current reseller status is invalid.');
            if($previousStatus==='suspended'&&$operation!=='unsuspend')throw new RuntimeException('Use Unsuspend before activating or deactivating a suspended reseller.');
            if($operation==='activate')$newStatus='active';
            elseif($operation==='deactivate')$newStatus='disabled';
            elseif($operation==='suspend')$newStatus='suspended';
            else{
                if($previousStatus!=='suspended')throw new RuntimeException('Only a suspended reseller can be unsuspended.');
                $history=$db->prepare("SELECT details FROM tbl_reseller_activity_logs WHERE reseller_id=? AND action='reseller.status.suspended' ORDER BY id DESC LIMIT 1");
                $history->execute([$targetId]);$suspension=$history->fetchColumn();$suspensionDetails=is_string($suspension)?json_decode($suspension,true):[];
                $restored=(string)($suspensionDetails['previous_status']??'active');
                $newStatus=in_array($restored,['active','disabled'],true)?$restored:'active';
            }
            if($newStatus===$previousStatus){$db->rollBack();r2(getUrl('reseller/resellers'),'i','Reseller already has that status.');}
            $userStatusAfter=$newStatus==='active'?'Active':'Inactive';
            $updateProfile=$db->prepare('UPDATE tbl_resellers SET status=?,updated_at=NOW() WHERE id=?');$updateProfile->execute([$newStatus,$targetId]);
            $updateUser=$db->prepare("UPDATE tbl_users SET status=? WHERE id=? AND user_type='Agent'");$updateUser->execute([$userStatusAfter,(int)$target['user_id']]);
            if($updateUser->rowCount()===0 && $target['user_status']!==$userStatusAfter)throw new RuntimeException('The Agent account status could not be updated.');
            $remote=(string)($_SERVER['REMOTE_ADDR']??'');
            $trustedProxyIps=array_filter(array_map('trim',explode(',',(string)getenv('TRUSTED_PROXY_IPS'))));
            if(in_array($remote,$trustedProxyIps,true)&&!empty($_SERVER['HTTP_CF_CONNECTING_IP']))$remote=trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
            elseif(in_array($remote,$trustedProxyIps,true)&&!empty($_SERVER['HTTP_X_FORWARDED_FOR']))$remote=trim(explode(',',(string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if($remote===''||filter_var($remote,FILTER_VALIDATE_IP)===false)$remote='Unknown';
            $auditDetails=json_encode(['previous_status'=>$previousStatus,'new_status'=>$newStatus,'admin_username'=>(string)$admin['username'],'admin_id'=>(int)$admin['id'],'ip'=>$remote,'timestamp'=>date('Y-m-d H:i:s'),'user_status_before'=>(string)$target['user_status'],'user_status_after'=>$userStatusAfter],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            $audit=$db->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?,?,?,NOW())');
            $audit->execute([$targetId,(int)$admin['id'],'reseller.status.'.$operation,$auditDetails]);
            ResellerAudit::record('reseller.status.'.$operation,$targetId,['status'=>$previousStatus,'user_status'=>$target['user_status']],['status'=>$newStatus,'user_status'=>$userStatusAfter]);
            $db->commit();
            _log('['.$admin['username'].'] '.$operation.' reseller '.$target['username'].' ('.$previousStatus.' -> '.$newStatus.')',$admin['user_type'],$admin['id']);
            $statusLabels=['active'=>'Active','disabled'=>'Inactive','suspended'=>'Suspended'];
            r2(getUrl('reseller/resellers'),'s','Reseller status changed from '.$statusLabels[$previousStatus].' to '.$statusLabels[$newStatus].'.');
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            _log('Reseller status change rejected for profile #'.$targetId.': '.$e->getMessage(),$admin['user_type'],$admin['id']);
            r2(getUrl('reseller/resellers'),'e',$e->getMessage());
        }
    }
    if($action==='approve-customer'){
        $customer=ORM::for_table('tbl_customers')->find_one((int)_post('customer_id'));
        if(!$customer||empty($customer['reseller_id']))r2(getUrl('reseller/resellers'),'e','Reseller customer was not found.');
        $customer->approval_status='approved';$customer->save();
        _log('Admin approved reseller customer #'.$customer->id);
        r2(getUrl('reseller/customers/').$customer['reseller_id'].'&approval=pending','s','Customer approved successfully.');
    }
    if($action==='save'){
        if(!ResellerAudit::schemaReady())r2(getUrl('reseller/resellers'),'e','Reseller audit migration is required before creating or editing resellers.');
        $mode=($_POST['account_mode']??'existing')==='new'?'new':'existing';
        $editProfileId=(int)_post('reseller_id');
        try{ResellerSettings::assertAllowed(0,($mode==='new'||$editProfileId===0)?'reseller_registration':'reseller_profile');}catch(Throwable $e){r2(getUrl('reseller/resellers'),'e',$e->getMessage());}
        $username=trim((string)_post('username'));
        $fullname=trim((string)_post('fullname'));
        $accountEmail=strtolower(trim((string)_post('account_email')));
        $accountPhone=trim((string)_post('account_phone'));
        $accountUsername=trim((string)_post('account_username'));
        $accountFullname=trim((string)_post('account_fullname'));
        $profileName=trim((string)_post('name'));
        $resellerCode=strtolower(trim((string)_post('reseller_code')));
        $customerPrefix=strtolower(trim((string)_post('customer_prefix')));
        $profileMobile=trim((string)_post('mobile'));
        $profileEmail=strtolower(trim((string)_post('email')));
        $notes=trim((string)_post('notes'));
        $dueLimitText=trim((string)_post('due_limit','0'));
        $dueLimit=filter_var($dueLimitText,FILTER_VALIDATE_FLOAT);
        $message='';

        if($mode==='new'){
            $password=(string)_post('password');
            if(!Validator::Length($username,45,2))$message.='Username should be between 3 and 45 characters.<br>';
            if(!preg_match('/^[A-Za-z0-9_.-]+$/',$username))$message.='Username may contain only letters, numbers, dots, underscores and hyphens.<br>';
            if(!Validator::Length($fullname,45,2))$message.='Full name should be between 3 and 45 characters.<br>';
            if(!Validator::Length($password,1000,5))$message.='Password should be at least 6 characters.<br>';
            if(ORM::for_table('tbl_users')->where('username',$username)->find_one())$message.='This username is already in use.<br>';
            if($accountEmail!==''&&!filter_var($accountEmail,FILTER_VALIDATE_EMAIL))$message.='Enter a valid account email address.<br>';
            if($accountEmail!==''&&ORM::for_table('tbl_users')->where('email',$accountEmail)->find_one())$message.='This email address is already in use.<br>';
            if($accountPhone!==''&&!preg_match('/^[0-9+()\-\s]{7,32}$/',$accountPhone))$message.='Enter a valid account phone number.<br>';
            if($accountPhone!==''&&ORM::for_table('tbl_users')->where('phone',$accountPhone)->find_one())$message.='This phone number is already in use.<br>';
        }else{
            $user=ORM::for_table('tbl_users')->find_one((int)_post('user_id'));
            if(!$user||$user['user_type']!=='Agent')$message.='Select a valid Agent account for this reseller.<br>';
            elseif((int)$user['id']===(int)$admin['id'])$message.='You cannot assign your own administrator account as a reseller.<br>';
            elseif($user['status']!=='Active'&&$editProfileId===0)$message.='The selected Agent account is inactive. Activate it before assigning a new reseller profile.<br>';
            if(isset($user)&&$user){
                if($accountUsername==='')$accountUsername=(string)$user['username'];
                if($accountFullname==='')$accountFullname=(string)$user['fullname'];
                if($accountEmail==='')$accountEmail=(string)$user['email'];
                if($accountPhone==='')$accountPhone=(string)$user['phone'];
                if(!Validator::Length($accountUsername,45,2)||!preg_match('/^[A-Za-z0-9_.-]+$/',$accountUsername))$message.='Username should be 3 to 45 characters and use only letters, numbers, dots, underscores or hyphens.<br>';
                if(!Validator::Length($accountFullname,45,2))$message.='Full name should be between 3 and 45 characters.<br>';
                $sameUsername=ORM::for_table('tbl_users')->where('username',$accountUsername)->find_one();
                if($sameUsername&&(int)$sameUsername['id']!==(int)$user['id'])$message.='This username is already in use.<br>';
                if($accountEmail!==''&&!filter_var($accountEmail,FILTER_VALIDATE_EMAIL))$message.='Enter a valid account email address.<br>';
                $sameEmail=$accountEmail!==''?ORM::for_table('tbl_users')->where('email',$accountEmail)->find_one():null;
                if($sameEmail&&(int)$sameEmail['id']!==(int)$user['id'])$message.='This email address is already in use.<br>';
                if($accountPhone!==''&&!preg_match('/^[0-9+()\-\s]{7,32}$/',$accountPhone))$message.='Enter a valid account phone number.<br>';
                $samePhone=$accountPhone!==''?ORM::for_table('tbl_users')->where('phone',$accountPhone)->find_one():null;
                if($samePhone&&(int)$samePhone['id']!==(int)$user['id'])$message.='This phone number is already in use.<br>';
            }
        }
        if(strlen($profileName)>120)$message.='Reseller name must be at most 120 characters.<br>';
        if($resellerCode===''&&$mode==='new')$resellerCode=strtolower($username);
        if($resellerCode===''&&$mode==='existing'&&isset($user)&&$user)$resellerCode=strtolower((string)$user['username']);
        if($resellerCode===''||strlen($resellerCode)>64||!preg_match('/^[a-z0-9_-]+$/',$resellerCode))$message.='Reseller code must be 1 to 64 letters, numbers, underscores or hyphens.<br>';
        if($customerPrefix==='')$customerPrefix=$resellerCode;
        if(strlen($customerPrefix)>64||!preg_match('/^[a-z0-9_-]+$/',$customerPrefix))$message.='Customer suffix must be 1 to 64 letters, numbers, underscores or hyphens.<br>';
        if($profileMobile!==''&&!preg_match('/^[0-9+()\-\s]{7,32}$/',$profileMobile))$message.='Enter a valid profile mobile number.<br>';
        if($profileEmail!==''&&(!filter_var($profileEmail,FILTER_VALIDATE_EMAIL)||strlen($profileEmail)>128))$message.='Enter a valid profile email address (maximum 128 characters).<br>';
        if($profileEmail!==''){
            $profileEmailOwner=ORM::for_table('tbl_users')->where('email',$profileEmail)->find_one();
            if($profileEmailOwner&&(!isset($user)||!$user||(int)$profileEmailOwner['id']!==(int)$user['id']))$message.='This profile email is already assigned to another account.<br>';
            $profileEmailRecord=ORM::for_table('tbl_resellers')->where('email',$profileEmail)->find_one();
            if($profileEmailRecord&&(!$editProfileId||(int)$profileEmailRecord['id']!==$editProfileId))$message.='This profile email is already used by another reseller.<br>';
        }
        if($profileMobile!==''){
            $profilePhoneOwner=ORM::for_table('tbl_users')->where('phone',$profileMobile)->find_one();
            if($profilePhoneOwner&&(!isset($user)||!$user||(int)$profilePhoneOwner['id']!==(int)$user['id']))$message.='This profile mobile is already assigned to another account.<br>';
            $profilePhoneRecord=ORM::for_table('tbl_resellers')->where('mobile',$profileMobile)->find_one();
            if($profilePhoneRecord&&(!$editProfileId||(int)$profilePhoneRecord['id']!==$editProfileId))$message.='This profile mobile is already used by another reseller.<br>';
        }
        if(isset($_POST['topup_bonus_percent'])){$bonusRate=filter_var($_POST['topup_bonus_percent'],FILTER_VALIDATE_FLOAT);if($bonusRate===false||$bonusRate<0||$bonusRate>100)$message.='Top-up bonus must be between 0 and 100 percent.<br>';}
        if($dueLimit===false||$dueLimit<0||$dueLimit>10000000)$message.='Due limit must be between ৳0 and ৳10,000,000.<br>';

        if($mode==='existing'&&isset($user)&&$user){
            $existingForUser=ORM::for_table('tbl_resellers')->where('user_id',$user['id'])->find_one();
            if($editProfileId>0&&(!$existingForUser||(int)$existingForUser['id']!==$editProfileId))$message.='The reseller profile changed or no longer belongs to this Agent. Reload the form.<br>';
            if($editProfileId===0&&$existingForUser)$message.='This Agent already has a reseller profile. Use Configure to edit it.<br>';
        }elseif($editProfileId>0){$message.='An existing reseller profile must remain linked to its original Agent account.<br>';}

        $duplicateCode=ORM::for_table('tbl_resellers')->where('reseller_code',$resellerCode)->find_one();
        if($duplicateCode&&(!$editProfileId||(int)$duplicateCode['id']!==$editProfileId))$message.='This reseller code is already in use.<br>';
        if($message!=='')r2(getUrl('reseller/resellers'.($editProfileId?'/'.(int)_post('user_id'):'') ),'e',$message);

        $db=ORM::get_db();
        try{
            $db->beginTransaction();
            $userBefore=[];
            if($mode==='existing')foreach(['username','fullname','email','phone'] as $field)$userBefore[$field]=$user[$field];
            if($mode==='new'){
                $user=ORM::for_table('tbl_users')->create();
                $user->username=$username;$user->fullname=$fullname;$user->password=Password::_crypt($password);
                $user->user_type='Agent';$user->root=0;$user->phone=$accountPhone;$user->email=$accountEmail;
                $user->city=trim((string)_post('city'));$user->subdistrict=trim((string)_post('subdistrict'));$user->ward=trim((string)_post('ward'));
                $user->status='Active';$user->creationdate=date('Y-m-d H:i:s');$user->save();
            }else{
                // Update only ordinary Agent identity fields; role, root ownership and status are immutable here.
                $user->username=$accountUsername;$user->fullname=$accountFullname;$user->email=$accountEmail;$user->phone=$accountPhone;$user->save();
            }
            $record=ORM::for_table('tbl_resellers')->where('user_id',$user['id'])->find_one();
            $isNewProfile=!$record;
            $before=[];
            if($record){foreach(['name','reseller_code','customer_prefix','mobile','email','status','topup_bonus_percent','due_limit','auto_approve_customers','allow_sms','allow_whatsapp','allow_email','daily_report_enabled','notes'] as $field)$before[$field]=$record[$field];}
            if(!$record){$record=ORM::for_table('tbl_resellers')->create();$record->user_id=$user['id'];$record->created_at=date('Y-m-d H:i:s');$record->topup_bonus_percent=0;}
            $record->reseller_code=$resellerCode;$record->customer_prefix=$customerPrefix;$record->name=$profileName!==''?$profileName:$user['fullname'];
            $record->mobile=$profileMobile!==''?$profileMobile:$user['phone'];$record->email=$profileEmail!==''?$profileEmail:$user['email'];
            // Reseller package-recharge profit remains disabled; top-up bonus is separate.
            $record->profit_percentage=0;
            if(isset($_POST['topup_bonus_percent']))$record->topup_bonus_percent=round((float)$bonusRate,2);
            $record->due_limit=round((float)$dueLimit,2);
            if($isNewProfile)$record->status='active';
            $record->auto_approve_customers=isset($_POST['auto_approve_customers'])?1:0;
            $record->allow_sms=isset($_POST['allow_sms'])?1:0;$record->allow_whatsapp=isset($_POST['allow_whatsapp'])?1:0;$record->allow_email=isset($_POST['allow_email'])?1:0;$record->daily_report_enabled=isset($_POST['daily_report_enabled'])?1:0;
            $record->notes=$notes;$record->updated_at=date('Y-m-d H:i:s');$record->save();
            if($isNewProfile){
                foreach(array_unique(array_filter(array_map('intval',(array)($_POST['package_ids']??[])))) as $packageId){
                    $package=ORM::for_table('tbl_plans')->where('id',$packageId)->where('enabled',1)->find_one();
                    if($package){$allow=ORM::for_table('tbl_reseller_packages')->create();$allow->reseller_id=$record->id;$allow->plan_id=$package->id;$allow->customer_price=(float)$package['price'];$allow->base_cost=(float)$package['price'];$allow->profit_type='percentage';$allow->profit_value=0;$allow->status=1;$allow->created_at=date('Y-m-d H:i:s');$allow->updated_at=date('Y-m-d H:i:s');$allow->save();}
                }
            }
            $after=[];foreach(['name','reseller_code','customer_prefix','mobile','email','status','topup_bonus_percent','due_limit','auto_approve_customers','allow_sms','allow_whatsapp','allow_email','daily_report_enabled','notes'] as $field)$after[$field]=$record[$field];
            $changed=[];foreach($after as $field=>$value){if(!array_key_exists($field,$before)|| (string)$before[$field] !== (string)$value)$changed[]=$field;}
            foreach(['username','fullname','email','phone'] as $field){if(!array_key_exists($field,$userBefore)||(string)$userBefore[$field] !== (string)$user[$field])$changed[]='account_'.$field;}
            $changed=array_values(array_unique($changed));
            $auditAction=$isNewProfile?'reseller.created':'reseller.updated';
            ResellerAudit::record($auditAction,(int)$record->id,['reseller'=>$before,'account'=>$userBefore],['reseller'=>$after,'account'=>array_intersect_key($user->as_array(),array_flip(['username','fullname','email','phone']))],['changed_fields'=>$changed]);
            $auditDetails=json_encode(['username'=>(string)$user['username'],'changed_fields'=>$changed],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            $audit=$db->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?,?,?,NOW())');
            $audit->execute([(int)$record->id,(int)$admin['id'],$auditAction,$auditDetails]);
            $db->commit();
            _log('['.$admin['username'].']: '.$auditAction.' for Agent '.$user['username'],$admin['user_type'],$admin['id']);
            r2(getUrl('reseller/resellers/').$user['id'],'s',$isNewProfile?'Reseller account created successfully.':'Reseller changes saved successfully.');
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            _log('Reseller save failed for admin #'.(int)$admin['id'].': '.$e->getMessage());
            r2(getUrl('reseller/resellers'.($editProfileId?'/'.(int)_post('user_id'):'') ),'e','Unable to save the reseller account. Check the submitted details and try again.');
        }
    }
    if($action==='assign'||$action==='unassign'){
        $customer=ORM::for_table('tbl_customers')->find_one((int)_post('customer_id'));if(!$customer)r2(getUrl('reseller'),'e','Customer was not found.');
        if($action==='unassign'){$old=(int)$customer->reseller_id;$customer->reseller_id=null;$customer->save();_log('Customer #'.$customer->id.' removed from reseller #'.$old);r2(getUrl('reseller'),'s','Customer is now unassigned.');}
        $record=ORM::for_table('tbl_resellers')->find_one((int)_post('reseller_id'));if(!$record||$record['status']!=='active')r2(getUrl('reseller'),'e','Choose an active reseller.');
        $customer->reseller_id=$record['id'];$customer->save();_log('Customer #'.$customer->id.' assigned reseller #'.$record->id);r2(getUrl('reseller'),'s','Customer assigned.');
    }
    if($action==='bulk-assign'){
        $record=ORM::for_table('tbl_resellers')->find_one((int)_post('reseller_id'));$customerIds=array_unique(array_filter(array_map('intval',(array)($_POST['customer_ids']??[]))));
        if(!$record||$record['status']!=='active'||!$customerIds)r2(getUrl('reseller'),'e','Select an active reseller and at least one customer.');
        $updated=0;foreach($customerIds as $customerId){$customer=ORM::for_table('tbl_customers')->find_one($customerId);if($customer){$customer->reseller_id=$record['id'];$customer->save();$updated++;}}
        _log('Bulk assigned '.$updated.' customers to reseller #'.$record->id);r2(getUrl('reseller'),'s',$updated.' customer(s) assigned to '.$record['name'].'.');
    }
    if($action==='ownership-bulk'){
        $customerIds=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['customer_ids']??[])),static fn($id)=>$id>0)));
        $operation=(string)_post('operation');$targetId=(int)_post('reseller_id');
        if(!$customerIds)r2(getUrl('reseller/ownership'),'e','Select at least one customer.');
        if(count($customerIds)>500)r2(getUrl('reseller/ownership'),'e','Transfer at most 500 customers per request.');
        if(!in_array($operation,['assign','unassign'],true))r2(getUrl('reseller/ownership'),'e','Invalid ownership operation.');
        $target=null;if($operation==='assign'){$target=ORM::for_table('tbl_resellers')->where('id',$targetId)->where('status','active')->find_one();if(!$target)r2(getUrl('reseller/ownership'),'e','Choose an active reseller.');}
        $db=ORM::get_db();$updated=0;$changes=[];
        try{
            $db->beginTransaction();$lock=$db->prepare('SELECT id,reseller_id FROM tbl_customers WHERE id=? FOR UPDATE');$update=$db->prepare('UPDATE tbl_customers SET reseller_id=? WHERE id=?');
            foreach($customerIds as $customerId){$lock->execute([$customerId]);$current=$lock->fetch(PDO::FETCH_ASSOC);if(!$current)continue;$newOwner=$operation==='unassign'?null:$targetId;if((int)($current['reseller_id']??0)===(int)($newOwner??0))continue;$update->execute([$newOwner,$customerId]);$changes[]=['customer_id'=>$customerId,'from_reseller_id'=>$current['reseller_id']===null?null:(int)$current['reseller_id'],'to_reseller_id'=>$newOwner];$updated++;}
            if($changes){$audit=$db->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?,?,?,NOW())');$audit->execute([$operation==='assign'?$targetId:null,(int)$admin['id'],'customer.ownership.bulk_transfer',json_encode(['operation'=>$operation,'changed_count'=>$updated,'changes'=>$changes],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);}
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();_log('Customer ownership transfer failed: '.$e->getMessage());r2(getUrl('reseller/ownership'),'e','Customer ownership transfer failed; no changes were saved.');}
        _log('Admin #'.(int)$admin['id'].' ownership '.$operation.' updated '.$updated.' customer(s)');r2(getUrl('reseller/ownership'),'s',$updated.' customer(s) transferred successfully.');
    }
    if($action==='ownership-approve'){
        $customer=ORM::for_table('tbl_customers')->find_one((int)_post('customer_id'));
        if(!$customer||empty($customer['reseller_id']))r2(getUrl('reseller/ownership'),'e','Reseller customer was not found.');
        $customer->approval_status='approved';$customer->save();_log('Admin approved reseller customer #'.$customer->id);
        r2(getUrl('reseller/ownership'),'s','Customer approved successfully.');
    }
    if($action==='settle'||$action==='balance-change'){
        require_once 'system/autoload/ResellerBalance.php';
        try{
            $operation=$action==='settle'?'payment':(string)_post('operation');
            ResellerBalance::apply(ORM::get_db(),(int)_post('reseller_id'),(int)$admin['id'],$operation,trim((string)_post('amount')),trim(_post('payment_method')),trim(_post('reference')),trim(_post('note')),(int)_post('settlement_id'),(string)_post('operation_key'));
            _log('Reseller balance '.$operation.' for reseller #'.(int)_post('reseller_id').' by admin #'.$admin['id']);
        }catch(InvalidArgumentException $e){r2(getUrl('reseller/settlements'),'e',$e->getMessage());}
        catch(Throwable $e){_log('Reseller balance update failed: '.$e->getMessage());r2(getUrl('reseller/settlements'),'e','Unable to save the change. Please retry.');}
        r2(getUrl('reseller/settlements'),'s','Balance change recorded.');
    }
    if($action==='packages'){
        if(!ResellerAudit::schemaReady())r2(getUrl('reseller/packages'),'e','Reseller audit migration is required before changing package assignments.');
        if(!$isAdmin)$denyResellerAccess('Only Admin and SuperAdmin can manage reseller package access and pricing.');
        try{
            $resellerId=(int)_post('reseller_id');$beforePackages=ResellerAudit::packageSnapshot($resellerId);
            $changed=ResellerPackageManager::saveAdminAssignments($resellerId,(array)($_POST['package_settings']??[]),(int)$admin['id']);
            $afterPackages=ResellerAudit::packageSnapshot($resellerId);ResellerAudit::record('package.assignments.changed',$resellerId,$beforePackages,$afterPackages,['changed_count'=>$changed]);
            _log('Admin #'.(int)$admin['id'].' updated reseller package settings for reseller #'.$resellerId);
            r2(getUrl('reseller/packages').'&reseller_id='.$resellerId,'s',$changed.' package setting(s) saved. Existing assignments and customer subscriptions were preserved.');
        }catch(Throwable $e){r2(getUrl('reseller/packages').'&reseller_id='.(int)_post('reseller_id'),'e',$e->getMessage());}
    }
}
$sql="SELECT r.*,u.username,u.fullname,COUNT(c.id) customer_count,COALESCE(SUM(c.status='Active'),0) active_count,COALESCE(SUM(c.approval_status='pending'),0) pending_count,0 month_sales FROM tbl_resellers r LEFT JOIN tbl_users u ON u.id=r.user_id LEFT JOIN tbl_customers c ON c.reseller_id=r.id GROUP BY r.id ORDER BY r.name";
$resellers=ORM::for_table('tbl_resellers')->raw_query($sql)->find_array();
$walletBalances=[];
try{foreach(ORM::get_db()->query('SELECT reseller_id,COALESCE(SUM(balance),0) balance FROM tbl_reseller_wallets GROUP BY reseller_id')->fetchAll(PDO::FETCH_ASSOC) as $v)$walletBalances[(int)$v['reseller_id']]=(float)$v['balance'];}catch(Throwable $e){}
foreach($resellers as &$record){$earned=ResellerAccounting::earned(ORM::get_db(),(int)$record['id']);$settled=ResellerAccounting::settled(ORM::get_db(),(int)$record['id']);$record['profit_share']=round($earned-$settled,2);$record['month_sales']=ResellerAccounting::sales(ORM::get_db(),(int)$record['id'],ProfitSummary::periodStart(date('Y-m-d'),max(1,min(31,(int)($config['reset_day']??1)))),date('Y-m-d'));require_once 'system/autoload/ResellerDebt.php';$record['isp_debt']=ResellerDebt::outstanding(ORM::get_db(),(int)$record['id']);$record['lifetime_earnings']=$earned;$record['total_settled']=$settled;$record['wallet_balance']=$walletBalances[(int)$record['id']]??0.0;$record['total_commission']=$earned;$record['offline_count']=$record['customer_count']-$record['active_count'];}unset($record);
$dashTotal=count($resellers);$dashActive=0;$dashCustomers=0;$dashActiveCustomers=0;$dashPending=0;$dashMonthSales=0;$dashProfitDue=0;foreach($resellers as $rr){if($rr['status']==='active')$dashActive++;$dashCustomers+=(int)$rr['customer_count'];$dashActiveCustomers+=(int)$rr['active_count'];$dashPending+=(int)$rr['pending_count'];$dashMonthSales+=(float)$rr['month_sales'];$dashProfitDue+=(float)$rr['profit_share'];}
$ui->assign('dash_total_resellers',$dashTotal);$ui->assign('dash_active_resellers',$dashActive);$ui->assign('dash_total_customers',$dashCustomers);$ui->assign('dash_active_customers',$dashActiveCustomers);$ui->assign('dash_pending_customers',$dashPending);$ui->assign('dash_month_sales',$dashMonthSales);$ui->assign('dash_profit_due',$dashProfitDue);$ui->assign('dash_active_percent',$dashCustomers>0?round($dashActiveCustomers/$dashCustomers*100):0);
$dashDb=ORM::get_db();$dashTotalCustomers=(int)$dashDb->query('SELECT COUNT(*) FROM tbl_customers')->fetchColumn();$dashSuspended=(int)$dashDb->query("SELECT COUNT(*) FROM tbl_resellers WHERE status='suspended'")->fetchColumn();$dashWallet=(float)$dashDb->query('SELECT COALESCE(SUM(balance),0) FROM tbl_reseller_wallets')->fetchColumn();$dashCommission=ResellerAccounting::earned($dashDb);
$dashPendingPayments=0;try{$dashPendingPayments=(int)$dashDb->query("SELECT COUNT(*) FROM (SELECT id FROM tbl_reseller_customer_payments WHERE status IN ('pending','processing','review') UNION ALL SELECT p.id FROM tbl_payment_gateway p INNER JOIN tbl_customers c ON c.id=p.user_id OR (p.user_id=0 AND c.username=p.username) WHERE p.status=1 AND c.reseller_id IS NOT NULL) pending_rows")->fetchColumn();}catch(Throwable $e){}
$dashTodayRecharge=['count'=>0,'amount'=>0.0];try{$today=date('Y-m-d');$legacyToday=$dashDb->prepare("SELECT COUNT(*) FROM tbl_transactions t WHERE t.owner_snapshot_saved=1 AND t.owner_reseller_id>0 AND t.type IN ('Hotspot','PPPOE') AND NOT EXISTS(SELECT 1 FROM tbl_profit_events pe WHERE pe.recharge_id=t.id) AND t.recharged_on=?");$legacyToday->execute([$today]);$eventToday=$dashDb->prepare("SELECT COUNT(*) FROM tbl_profit_events WHERE status='earned' AND event_type='package_recharge' AND owner_reseller_id IS NOT NULL AND effective_on=?");$eventToday->execute([$today]);$dashTodayRecharge['count']=(int)$legacyToday->fetchColumn()+(int)$eventToday->fetchColumn();$dashTodayRecharge['amount']=ResellerAccounting::sales($dashDb,null,$today,$today);}catch(Throwable $e){}
$dashOnline=0;try{$dashOnline=(int)$dashDb->query("SELECT COUNT(DISTINCT reseller_id) FROM tbl_reseller_login_sessions WHERE revoked_at IS NULL AND last_seen_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)")->fetchColumn();}catch(Throwable $e){}
$ui->assign('dash_total_customers',$dashTotalCustomers);$ui->assign('dash_reseller_customers',$dashCustomers);$ui->assign('dash_suspended_resellers',$dashSuspended);$ui->assign('dash_online_resellers',$dashOnline);$ui->assign('dash_total_wallet',$dashWallet);$ui->assign('dash_total_commission',$dashCommission);$ui->assign('dash_pending_payments',$dashPendingPayments);$ui->assign('dash_today_recharge_count',(int)$dashTodayRecharge['count']);$ui->assign('dash_today_recharge_amount',(float)$dashTodayRecharge['amount']);
if($action==='ownership'){
    $search=trim(_req('search'));$owner=_req('owner','all');$accountStatus=_req('status','all');$approval=_req('approval','all');$liveFilter=(string)_req('live','all');$packageFilter=(int)_req('package',0);
    if(!in_array($liveFilter,['all','Online','Offline','Unknown'],true))$liveFilter='all';
    $query=ORM::for_table('tbl_customers')->table_alias('c')->select('c.*')->select('r.name','reseller_name')->left_outer_join('tbl_resellers',['c.reseller_id','=','r.id'],'r');
    if($owner==='main')$query->where_null('c.reseller_id');elseif($owner==='reseller')$query->where_not_null('c.reseller_id');elseif(ctype_digit((string)$owner))$query->where('c.reseller_id',(int)$owner);
    if($accountStatus!=='all')$query->where('c.status',$accountStatus);if($approval!=='all')$query->where('c.approval_status',$approval);
    if($search!==''){$like='%'.$search.'%';$query->where_raw('(c.username LIKE ? OR c.fullname LIKE ? OR c.phonenumber LIKE ? OR c.pppoe_username LIKE ? OR c.email LIKE ? OR c.address LIKE ?)',[$like,$like,$like,$like,$like,$like]);}
    $rows=$query->order_by_desc('c.id')->find_many();$customerIds=[];foreach($rows as $row)$customerIds[]=(int)$row['id'];
    $activeByCustomer=[];if($customerIds){$activeRows=ORM::for_table('tbl_user_recharges')->where_in('customer_id',$customerIds)->where('status','on')->order_by_desc('id')->find_array();foreach($activeRows as $active)if(!isset($activeByCustomer[(int)$active['customer_id']]))$activeByCustomer[(int)$active['customer_id']]=$active;}
    $snapshots=reseller_customer_session_snapshots($rows,$activeByCustomer);$filtered=[];$packageOptions=[-1=>'No active package'];
    foreach($rows as $row){$id=(int)$row['id'];$active=$activeByCustomer[$id]??null;$planId=$active?(int)$active['plan_id']:0;if($active)$packageOptions[$planId]=(string)$active['namebp'];if($packageFilter===-1&&$planId!==0)continue;if($packageFilter>0&&$planId!==$packageFilter)continue;$snapshot=$snapshots[$id]??['status'=>'Unknown','ip_address'=>'','mac_address'=>''];if($liveFilter!=='all'&&$snapshot['status']!==$liveFilter)continue;$row->live_status=$snapshot['status'];$row->live_ip=$snapshot['ip_address'];$row->live_mac=$snapshot['mac_address'];$row->active_package=$active?(string)$active['namebp']:'No active package';$expiry=$active?(string)$active['expiration']:'';$row->package_expiry=$active&&$expiry!==''&&$expiry!=='0000-00-00'?trim($expiry.' '.(string)$active['time']):'';$filtered[]=$row;}
    asort($packageOptions,SORT_NATURAL|SORT_FLAG_CASE);$page=max(1,(int)_req('p',1));$perPage=30;$totalFiltered=count($filtered);$pageCount=max(1,(int)ceil($totalFiltered/$perPage));if($page>$pageCount)$page=$pageCount;$filtered=array_slice($filtered,($page-1)*$perPage,$perPage);
    $mainCount=ORM::for_table('tbl_customers')->where_null('reseller_id')->count();$resellerCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->count();$pendingCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->where('approval_status','pending')->count();$activeCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->where('status','Active')->count();
    $ui->assign('ownership_rows',$filtered);$ui->assign('ownership_search',$search);$ui->assign('ownership_owner',$owner);$ui->assign('ownership_status',$accountStatus);$ui->assign('ownership_live',$liveFilter);$ui->assign('ownership_package',$packageFilter);$ui->assign('ownership_package_options',$packageOptions);$ui->assign('ownership_page',$page);$ui->assign('ownership_pages',$pageCount);$ui->assign('ownership_total',$totalFiltered);$ui->assign('ownership_page_url',Text::url('reseller/ownership').'&search='.urlencode($search).'&owner='.urlencode($owner).'&status='.urlencode($accountStatus).'&approval='.urlencode($approval).'&live='.urlencode($liveFilter).'&package='.$packageFilter);$ui->assign('ownership_approval',$approval);$ui->assign('ownership_main_count',$mainCount);$ui->assign('ownership_reseller_count',$resellerCount);$ui->assign('ownership_pending_count',$pendingCount);$ui->assign('ownership_active_count',$activeCount);$ui->assign('statuses',ORM::for_table('tbl_customers')->getEnum('status'));$ui->assign('resellers',$resellers);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/ownership.tpl');return;
}
$adminSections=['dashboard','resellers','ownership','packages','earnings','settlements','activity'];$adminSection=in_array($action,$adminSections,true)?$action:'dashboard';
$activity=[];try{$activity=ORM::for_table('tbl_reseller_activity_logs')->order_by_desc('id')->limit(100)->find_many();}catch(Throwable $e){}
$selectedAgent=null;$selectedProfile=null;$resellerForm=false;
if($action==='resellers'&&isset($routes[2])&&($routes[2]==='add'||ctype_digit((string)$routes[2]))){$resellerForm=true;if(ctype_digit((string)$routes[2])){$selectedAgent=ORM::for_table('tbl_users')->where('user_type','Agent')->find_one((int)$routes[2]);if($selectedAgent)$selectedProfile=ORM::for_table('tbl_resellers')->where('user_id',$selectedAgent['id'])->find_one();}}
require_once 'system/autoload/ResellerDebt.php';$ui->assign('debt_summary',ResellerDebt::summary(ORM::get_db()));
$ui->assign('debt_history',ORM::for_table('tbl_reseller_debts')->order_by_desc('id')->limit(100)->find_array());
require_once 'system/autoload/ResellerBalanceHistory.php';
$ui->assign('balance_history',ResellerBalanceHistory::recent(ORM::get_db()));
$ui->assign('reversal_options',ORM::for_table('tbl_reseller_settlements')->where('entry_type','payment')->where_gt('amount',0)->where_raw('NOT EXISTS (SELECT 1 FROM tbl_reseller_settlements reversal WHERE reversal.reversal_of=tbl_reseller_settlements.id)')->order_by_desc('id')->find_array());
$ui->assign('operation_key',bin2hex(random_bytes(16)));
$ui->assign('reseller_form',$resellerForm);$ui->assign('admin_reseller_registration_enabled',ResellerSettings::effective(0,'reseller_registration'));$ui->assign('admin_reseller_profile_enabled',ResellerSettings::effective(0,'reseller_profile'));
$ui->assign('is_reseller_view',false);$ui->assign('admin_section',$adminSection);$ui->assign('activity_logs',$activity);$ui->assign('resellers',$resellers);$ui->assign('agents',ORM::for_table('tbl_users')->where('user_type','Agent')->order_by_asc('fullname')->find_many());$ui->assign('plans',ORM::for_table('tbl_plans')->where('enabled',1)->order_by_asc('name_plan')->find_many());$ui->assign('customers',ORM::for_table('tbl_customers')->order_by_asc('fullname')->find_many());$ui->assign('selected_agent',$selectedAgent);$ui->assign('selected_profile',$selectedProfile);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
if ($selectedProfile) { $overrideValues = ResellerSettings::overrideValues((int)$selectedProfile['id']); $overrideStates = []; foreach (ResellerSettings::keys() as $setting) { $key = $setting['key']; $overrideStates[$key] = !array_key_exists($key, $overrideValues) ? 'inherit' : ($overrideValues[$key] ? 'on' : 'off'); } $ui->assign('reseller_setting_keys', ResellerSettings::keys()); $ui->assign('reseller_setting_overrides', $overrideValues); $ui->assign('reseller_setting_override_states', $overrideStates); $ui->assign('reseller_setting_effective', ResellerSettings::effectiveValues((int)$selectedProfile['id'])); $ui->assign('reseller_setting_permission_states', ResellerSettings::permissionStates((int)$selectedProfile['id'])); }
if($action==='resellers'){$resellerStatusFilter=(string)_req('status','all');if($resellerStatusFilter==='suspended')$resellers=array_values(array_filter($resellers,static fn($row)=>strtolower((string)$row['status'])==='suspended'));$ui->assign('resellers',$resellers);$ui->assign('reseller_status_filter',$resellerStatusFilter);$ui->display('admin/reseller/users.tpl');return;}
if($action==='settlements'){$ui->display('admin/reseller/settlements.tpl');return;}
$ui->display('admin/reseller/dashboard.tpl');
