<?php
require_once __DIR__ . '/../autoload/ResellerWallet.php';
require_once __DIR__ . '/../autoload/ResellerCustomerWallet.php';
require_once __DIR__ . '/../autoload/ResellerExpiryExtension.php';
require_once __DIR__ . '/../autoload/ResellerNotificationTemplates.php';
require_once __DIR__.'/../autoload/ProfitSummary.php';
require_once __DIR__.'/../autoload/ResellerAccounting.php';
require_once __DIR__ . '/../autoload/ResellerSettings.php';
require_once __DIR__ . '/../autoload/ResellerTwoFactor.php';
_admin();
$isAdmin=in_array($admin['user_type'],['SuperAdmin','Admin'],true);
$isReseller=$admin['user_type']==='Agent';
$ui->assign('_title',$isReseller?'Reseller Dashboard':'Reseller Management');
$ui->assign('_system_menu','reseller');
$ui->assign('_admin',$admin);
$action=$routes[1] ?? 'list';
if(in_array($action,['payment-overview','payment-all'],true)){
    if(!$isAdmin && !$isReseller)_alert('You do not have permission to view payments.','danger','dashboard');
    require_once __DIR__.'/../autoload/PaymentDashboard.php';
    $paymentProfile=$isReseller?ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one():null;
    if($isReseller && !$paymentProfile)_alert('Your reseller profile is not active. Please contact an administrator.','danger','dashboard');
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

if($action==='settings-policy'){
    if(!$isAdmin)_alert('Only Admin can manage reseller settings permissions.','danger','dashboard');
    $rid=(int)($routes[2]??0);$target=ORM::for_table('tbl_resellers')->find_one($rid);
    if(!$target)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/settings-policy/'.$rid),'e','Invalid or expired request token');
        try{ResellerSettings::savePolicies($rid,(int)$admin['id'],(array)($_POST['settings_policy']??[]));_log('Admin updated settings permissions for reseller #'.$rid);r2(getUrl('reseller/settings-policy/'.$rid),'s','Reseller settings permissions saved.');}
        catch(Throwable $e){r2(getUrl('reseller/settings-policy/'.$rid),'e',$e->getMessage());}
    }
    $ui->assign('target_reseller',$target);$ui->assign('settings_sections',ResellerSettings::sections());
    $ui->assign('settings_policies',ResellerSettings::policies($rid));$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/settings-policy.tpl');return;
}

if($action==='two-factor'){
    if(!$isAdmin)_alert('Only Admin can manage reseller two-factor policy.','danger','dashboard');
    $rid=(int)($routes[2]??0);$target=ORM::for_table('tbl_resellers')->find_one($rid);
    if(!$target)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    $targetUser=(int)$target['user_id'];
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/two-factor/'.$rid),'e','Invalid or expired request token');
        try{
            $mode=(string)_post('policy_mode');
            ResellerTwoFactor::setPolicy($targetUser,(int)$admin['id'],$mode);
            _log('Admin changed reseller #'.$rid.' two-factor policy to '.$mode);
            r2(getUrl('reseller/two-factor/'.$rid),'s','Two-factor policy updated.');
        }catch(Throwable $e){r2(getUrl('reseller/two-factor/'.$rid),'e',$e->getMessage());}
    }
    $ui->assign('target_reseller',$target);$ui->assign('two_factor_enabled',ResellerTwoFactor::isEnabled($targetUser));
    $ui->assign('two_factor_policy',ResellerTwoFactor::policy($targetUser));$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/two-factor-admin.tpl');return;
}

if($action==='whatsapp-log'){
    if(!$isReseller)_alert('This log is available to resellers. Admins use Logs > Message Log.','danger','dashboard');
    $waProfile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();
    if(!$waProfile)_alert('Your reseller profile is not active. Please contact an administrator.','danger','dashboard');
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

if($action==='sms-history'){
    if(!$isAdmin&&!$isReseller)_alert('You do not have permission to view message history.','danger','dashboard');
    $scopeProfile=$isReseller?ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one():null;
    if($isReseller&&!$scopeProfile)_alert('Your reseller profile is not active.','danger','dashboard');
    $db=ORM::get_db();$where='';$params=[];
    if($isReseller){$where=" WHERE source_type='reseller' AND reseller_id=? AND LOWER(message_type) NOT LIKE '%whatsapp%'";$params[]=(int)$scopeProfile['id'];}
    else{$where=" WHERE LOWER(message_type) NOT LIKE '%whatsapp%'";}
    $q=trim((string)($_GET['q']??''));$status=trim((string)($_GET['status']??''));
    if($q!==''){$where.=" AND (recipient LIKE ? OR message_content LIKE ? OR message_type LIKE ? OR error_message LIKE ?)";array_push($params,"%$q%","%$q%","%$q%","%$q%");}
    if($status!==''&&in_array($status,['sent','success','queued','failed','error','pending'],true)){$where.=" AND LOWER(status)=?";$params[]=$status;}
    $stmt=$db->prepare("SELECT id,message_type,recipient,message_content,status,error_message,sent_at,source_type,reseller_id FROM tbl_message_logs".$where." ORDER BY id DESC LIMIT 250");$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('is_reseller_view',$isReseller);$ui->assign('reseller_screen','sms-history');$ui->assign('profile',$scopeProfile);$ui->assign('sms_logs',$rows);$ui->assign('sms_search',$q);$ui->assign('sms_status',$status);$ui->assign('sms_status_options',['sent','success','queued','failed','error','pending']);
    $ui->display('admin/reseller/sms-history.tpl');return;
}
if($isReseller){
    $profile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();
    if(!$profile)_alert('Your reseller profile is not active. Please contact an administrator.','danger','dashboard');
    if(trim((string)$profile['customer_prefix'])==='' && trim((string)$profile['reseller_code'])!==''){$profile->customer_prefix=preg_replace('/[^a-z0-9_-]/i','',strtolower($profile['reseller_code']));$profile->updated_at=date('Y-m-d H:i:s');$profile->save();}
    if($action==='live-status'){
        $customer=ORM::for_table('tbl_customers')->where('id',(int)($routes[2]??0))->where('reseller_id',$profile['id'])->find_one();
        if(!$customer){http_response_code(404);header('Content-Type: application/json');echo json_encode(['status'=>'Unavailable']);exit;}
        $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$customer['id'])->where('status','on')->order_by_desc('id')->find_one();
        $result='Offline';
        try{
            if($active){$plan=ORM::for_table('tbl_plans')->find_one($active['plan_id']);if($plan){$device=Package::getDevice($plan);if($device&&file_exists($device)){require_once $device;ini_set('default_socket_timeout',5);$result=(new $plan['device'])->online_customer($customer,$plan['routers'])?'Online':'Offline';}}}
        }catch(Throwable $e){$result='Unavailable';}
        header('Content-Type: application/json');echo json_encode(['status'=>$result]);exit;
    }
    if($action==='traffic'){
        $customer=ORM::for_table('tbl_customers')->where('id',(int)($routes[2]??0))->where('reseller_id',$profile['id'])->find_one();
        if(!$customer){http_response_code(404);header('Content-Type: application/json');echo json_encode(['error'=>'Customer not found']);exit;}
        header('Content-Type: application/json');echo json_encode(CustomerTraffic::json($customer));exit;
    }
    if($action==='sms-queue'){
    $db=ORM::get_db();
    $countQuery=$db->prepare("SELECT o.status,COUNT(*) total FROM tbl_sms_gateway_outbox o INNER JOIN tbl_sms_gateway_devices d ON d.device_id=o.device_id WHERE d.owner_type='reseller' AND d.reseller_id=? AND o.status IN ('queued','leased','failed','manual_review') GROUP BY o.status");
    $countQuery->execute([(int)$profile['id']]);$counts=$countQuery->fetchAll(PDO::FETCH_KEY_PAIR);
    $rowQuery=$db->prepare("SELECT o.*,d.owner_type,d.reseller_id,r.name reseller_name
        FROM tbl_sms_gateway_outbox o
        INNER JOIN tbl_sms_gateway_devices d ON d.device_id=o.device_id
        LEFT JOIN tbl_resellers r ON r.id=d.reseller_id
        WHERE d.owner_type='reseller' AND d.reseller_id=? AND o.status IN ('queued','leased','failed','manual_review')
        ORDER BY o.created_at DESC LIMIT 250");
    $rowQuery->execute([(int)$profile['id']]);$rows=$rowQuery->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('queue_counts',$counts);$ui->assign('queue_rows',$rows);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/sms-queue.tpl');return;
}
if($action==='sms-queue-retry'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/sms-queue'),'e','Invalid or expired request token');
    $id=trim((string)_post('id'));
    $q=ORM::get_db()->prepare("UPDATE tbl_sms_gateway_outbox o INNER JOIN tbl_sms_gateway_devices d ON d.device_id=o.device_id SET o.status='queued',o.lease_until=NULL,o.error_message=NULL,o.updated_at=NOW() WHERE o.id=? AND o.status='manual_review' AND d.owner_type='reseller' AND d.reseller_id=?");
    $q->execute([$id,(int)$profile['id']]);
    if($q->rowCount()!==1)r2(getUrl('reseller/sms-queue'),'e','Only a manual-review SMS can be reset for retry.');
    _log('Admin manually requeued uncertain Android SMS operation '.$id);
    r2(getUrl('reseller/sms-queue'),'s','SMS returned to queue. It will be sent on the next device handshake.');
}
if($action==='templates'){
        $ownerId=(int)$profile['id'];
        if(!ResellerSettings::canView($ownerId,'notifications'))r2(getUrl('reseller/settings'),'e','Notification settings are disabled by your administrator.');
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!ResellerSettings::canEdit($ownerId,'notifications'))r2(getUrl('reseller/settings&section=notifications'),'e','Notification settings are read-only or disabled.');
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/templates'),'e','Invalid or expired request token');
            try{$saved=ResellerNotificationTemplates::save($ownerId,(int)$admin['id'],(array)($_POST['templates']??[]),(array)($_POST['template_mode']??[]));ResellerSettings::audit($ownerId,(int)$admin['id'],'reseller','notifications','templates_saved',null,['template_channels_saved'=>$saved]);_log('Reseller #'.$ownerId.' saved '.$saved.' notification template(s)');r2(getUrl('reseller/templates'),'s','Notification templates saved.');}
            catch(Throwable $e){r2(getUrl('reseller/templates'),'e',$e->getMessage());}
        }
        $ui->assign('is_reseller_view',true);$ui->assign('template_keys',ResellerNotificationTemplates::keys());
        $ui->assign('template_values',ResellerNotificationTemplates::listForOwner($ownerId));$ui->assign('template_modes',ResellerNotificationTemplates::modeForOwner($ownerId));$ui->assign('template_channels',['sms'=>'SMS','whatsapp'=>'WhatsApp','email'=>'Email']);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->display('admin/reseller/templates.tpl');return;
    }
    if($action==='settings'){
        $rid=(int)$profile['id'];
        $section=(string)($_GET['section']??'payment');
        if(!isset(ResellerSettings::sections()[$section]))$section='payment';
        if(!ResellerSettings::canView($rid,$section)){
            $fallback=null;foreach(array_keys(ResellerSettings::sections()) as $candidate){if(ResellerSettings::canView($rid,$candidate)){$fallback=$candidate;break;}}
            if($fallback!==null)r2(getUrl('reseller/settings&section='.$fallback),'e','That Settings section is disabled by your administrator.');
            r2(getUrl('reseller/dashboard'),'e','All Settings sections are disabled by your administrator.');
        }
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/settings&section='.$section),'e','Invalid or expired request token');
            try{
                if(_post('settings_action')==='test_sms'){
                    if(!ResellerSettings::canEdit($rid,'sms_gateway'))throw new RuntimeException('SMS Gateway settings are read-only or disabled.');
                    $phone=trim((string)_post('test_phone'));
                    if(!preg_match('/^[0-9+() .-]{8,24}$/',$phone))throw new InvalidArgumentException('Enter a valid test phone number.');
                    $testId=Message::sendSMS($phone,'JM Broadband SMS Gateway test — reseller #'.$rid,['source_type'=>'reseller','reseller_id'=>$rid]);
                    if($testId===false||$testId==='')throw new RuntimeException('SMS test could not be queued or sent. Check device connection and SMS gateway configuration.');
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','sms_gateway','test_sms_requested',null,['result'=>'accepted']);
                    r2(getUrl('reseller/settings&section=sms_gateway'),'s','Test SMS accepted by the configured gateway. Check the device queue/delivery status.');
                }
                if(_post('device_action')!==''){
                    if(!in_array((string)_post('device_action'),['enable','disable'],true))throw new RuntimeException('Invalid device action.');
                    if(!ResellerSettings::canEdit($rid,'sms_gateway'))throw new RuntimeException('SMS Gateway settings are read-only or disabled.');
                    $device=ORM::for_table('tbl_sms_gateway_devices')->where('id',(int)_post('device_id'))->where('owner_type','reseller')->where('reseller_id',$rid)->find_one();
                    if(!$device)throw new RuntimeException('This SMS gateway device is not assigned to your reseller account.');
                    $before=(int)$device['is_enabled'];$enabled=_post('device_action')==='enable'?1:0;$device->is_enabled=$enabled;$device->save();
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','sms_gateway','device_'.($enabled?'enabled':'disabled'),['is_enabled'=>$before],['is_enabled'=>$enabled]);
                    r2(getUrl('reseller/settings&section=sms_gateway'),'s','SMS gateway device status updated.');
                }
                if(_post('rotate_device_id')!==''){
                    if(!ResellerSettings::canEdit($rid,'sms_gateway'))throw new RuntimeException('SMS Gateway settings are read-only or disabled.');
                    $device=ORM::for_table('tbl_sms_gateway_devices')->where('id',(int)_post('rotate_device_id'))->where('owner_type','reseller')->where('reseller_id',$rid)->find_one();
                    if(!$device)throw new RuntimeException('This SMS gateway device is not assigned to your reseller account.');
                    $token=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$device->token_hash=hash('sha256',$token);$device->save();
                    $_SESSION['reseller_sms_issued_credential']=['device_id'=>(string)$device['device_id'],'token'=>$token];
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','sms_gateway','credential_rotated',['device_id'=>(string)$device['device_id']],['credential'=>'rotated']);
                    _log('Reseller #'.$rid.' rotated own Android SMS gateway credential for device '.(string)$device['device_id']);
                    r2(getUrl('reseller/settings&section=sms_gateway'),'s','New device credential issued. Copy the token now; it is shown only once.');
                }
                $settingsAction=(string)_post('settings_action');
                if($settingsAction==='profile'){
                    if(!ResellerSettings::canEdit($rid,'profile'))throw new RuntimeException('Profile settings are read-only or disabled.');
                    $before=['name'=>(string)$profile['name'],'mobile'=>(string)$profile['mobile'],'email'=>(string)$profile['email']];
                    $name=trim((string)_post('name'));$mobile=trim((string)_post('mobile'));$email=trim((string)_post('email'));
                    if($name===''||mb_strlen($name)>45)throw new InvalidArgumentException('Enter a valid display name (maximum 45 characters).');
                    if($mobile!==''&&!preg_match('/^[0-9+() .-]{6,32}$/',$mobile))throw new InvalidArgumentException('Enter a valid mobile number.');
                    if($email!==''&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>128))throw new InvalidArgumentException('Enter a valid email address (maximum 128 characters).');
                    $profile->name=$name;$profile->mobile=$mobile;$profile->email=$email;$profile->updated_at=date('Y-m-d H:i:s');$profile->save();
                    $agent=ORM::for_table('tbl_users')->find_one((int)$profile['user_id']);if($agent){$agent->fullname=$name;$agent->phone=$mobile;$agent->email=$email;$agent->save();}
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','profile','updated',$before,['name'=>$name,'mobile'=>$mobile,'email'=>$email]);
                    r2(getUrl('reseller/settings&section=profile'),'s','Profile settings saved.');
                }elseif($settingsAction==='customer_defaults'){
                    if(!ResellerSettings::canEdit($rid,'customer_defaults'))throw new RuntimeException('Customer Defaults are read-only or disabled.');
                    ResellerSettings::saveDefaults($rid,(int)$admin['id'],$_POST);
                    r2(getUrl('reseller/settings&section=customer_defaults'),'s','Customer defaults saved.');
                }elseif($settingsAction==='two_factor_begin'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='disabled')throw new RuntimeException('Admin has disabled reseller-managed two-factor authentication.');
                    $agent=ORM::for_table('tbl_users')->find_one((int)$admin['id']);
                    if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');
                    $_SESSION['reseller_2fa_setup']=['secret'=>ResellerTwoFactor::generateSecret(),'expires'=>time()+600];
                    r2(getUrl('reseller/settings&section=security'),'s','Scan or enter the secret in your authenticator app, then verify the current code.');
                }elseif($settingsAction==='two_factor_confirm'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='disabled')throw new RuntimeException('Admin has disabled reseller-managed two-factor authentication.');
                    $setup=$_SESSION['reseller_2fa_setup']??null;
                    if(!$setup||empty($setup['secret'])||(int)$setup['expires']<time())throw new RuntimeException('Authenticator setup expired. Start again.');
                    if(!ResellerTwoFactor::verify($setup['secret'],(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');
                    ResellerTwoFactor::enable((int)$admin['id'],$setup['secret']);$_SESSION['aid_2fa_verified_uid']=(int)$admin['id'];unset($_SESSION['reseller_2fa_setup']);
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','security','two_factor_enabled',null,['enabled'=>true]);
                    r2(getUrl('reseller/settings&section=security'),'s','Two-factor authentication enabled.');
                }elseif($settingsAction==='two_factor_disable'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='required')throw new RuntimeException('Admin requires two-factor authentication; contact Admin to disable the policy.');
                    $agent=ORM::for_table('tbl_users')->find_one((int)$admin['id']);
                    if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');
                    $secret=ResellerTwoFactor::secret((int)$admin['id']);
                    if(!$secret||!ResellerTwoFactor::verify($secret,(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');
                    ResellerTwoFactor::disable((int)$admin['id']);unset($_SESSION['aid_2fa_verified_uid']);
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','security','two_factor_disabled',['enabled'=>true],['enabled'=>false]);
                    r2(getUrl('reseller/settings&section=security'),'s','Two-factor authentication disabled.');
                }elseif($settingsAction==='security'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    $current=(string)_post('current_password');$new=(string)_post('new_password');$confirm=(string)_post('confirm_password');
                    $agent=ORM::for_table('tbl_users')->find_one((int)$admin['id']);
                    if(!$agent||!Password::_verify($current,$agent['password']))throw new RuntimeException('Current password is incorrect.');
                    if(!Validator::Length($new,1000,5))throw new InvalidArgumentException('New password must contain at least 6 characters.');
                    if($new!==$confirm)throw new InvalidArgumentException('New password confirmation does not match.');
                    $agent->password=Password::_crypt($new);$agent->save();
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','security','password_changed',null,null);
                    _log('Reseller #'.$rid.' changed own account password');
                    r2(getUrl('reseller/settings&section=security'),'s','Password changed successfully.');
                }else{
                    if(!ResellerSettings::canEdit($rid,'payment'))throw new RuntimeException('Payment settings are read-only or disabled.');
                    $gateway=strtolower(trim((string)_post('gateway')));$enabled=_post('is_enabled')==='1';
                    if(!isset(ResellerWallet::gateways()[$gateway]))throw new RuntimeException('Unsupported gateway.');
                    $oldQ=ORM::get_db()->prepare('SELECT receiver_number,is_enabled FROM tbl_reseller_gateway_configs WHERE reseller_id=? AND gateway=? LIMIT 1');$oldQ->execute([$rid,$gateway]);$oldCfg=$oldQ->fetch(PDO::FETCH_ASSOC)?:null;
                    if($enabled)ResellerWallet::saveGateway($rid,$gateway,(string)_post('receiver_number'),true);
                    else{$q=ORM::get_db()->prepare('UPDATE tbl_reseller_gateway_configs SET is_enabled=0,updated_at=NOW() WHERE reseller_id=? AND gateway=?');$q->execute([$rid,$gateway]);}
                    $oldDigits=$oldCfg?preg_replace('/\D/','',(string)$oldCfg['receiver_number']):'';
                    $newDigits=$enabled?preg_replace('/\D/','',(string)_post('receiver_number')):'';
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','payment','gateway_updated',['gateway'=>$gateway,'enabled'=>$oldCfg?(int)$oldCfg['is_enabled']:0,'receiver_last4'=>$oldDigits!==''?substr($oldDigits,-4):''],['gateway'=>$gateway,'enabled'=>$enabled,'receiver_last4'=>$newDigits!==''?substr($newDigits,-4):'']);
                    _log('Reseller #'.$rid.' updated payment receiver for '.$gateway);
                    r2(getUrl('reseller/settings&section=payment'),'s','Payment receiver account saved.');
                }
            }catch(Throwable $e){r2(getUrl('reseller/settings&section='.$section),'e',$e->getMessage());}
        }
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','settings');$ui->assign('profile',$profile);
        $ui->assign('settings_section',$section);$ui->assign('settings_sections',ResellerSettings::sections());
        $ui->assign('settings_policies',ResellerSettings::policies($rid));$ui->assign('settings_can_edit',array_map(fn($k)=>ResellerSettings::canEdit($rid,$k),array_keys(ResellerSettings::sections())));
        $ui->assign('wallet_gateway_configs',ResellerWallet::getGatewayConfig($rid));
        $smsDevices=ORM::for_table('tbl_sms_gateway_devices')->where('owner_type','reseller')->where('reseller_id',$rid)->find_array();foreach($smsDevices as &$smsDevice){$seen=!empty($smsDevice['last_seen_at'])?strtotime($smsDevice['last_seen_at']):false;$smsDevice['connection_status']=$seen!==false&&$seen>=time()-300?'Connected':($seen!==false?'Offline':'Never connected');}unset($smsDevice);$ui->assign('reseller_sms_devices',$smsDevices);
        $ui->assign('customer_defaults',ResellerSettings::defaults($rid));$ui->assign('settings_audit',ResellerSettings::recentAudit($rid,100));
        $ui->assign('two_factor_enabled',ResellerTwoFactor::isEnabled((int)$admin['id']));$ui->assign('two_factor_policy',ResellerTwoFactor::policy((int)$admin['id']));
        $setupState=$_SESSION['reseller_2fa_setup']??null;if($setupState&&(int)($setupState['expires']??0)<time()){unset($_SESSION['reseller_2fa_setup']);$setupState=null;}
        $ui->assign('two_factor_setup_secret',$setupState['secret']??'');
        $ui->assign('wallet_gateways',ResellerWallet::gateways());$ui->assign('reseller_sms_issued_credential',$_SESSION['reseller_sms_issued_credential']??null);unset($_SESSION['reseller_sms_issued_credential']);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
        $ui->display('admin/reseller/settings.tpl');return;
    }
    if(in_array($action,['wallet-bkash','wallet-nagad','wallet-rocket'],true)){
        $pageMap=['wallet-bkash'=>['title'=>'bKash Payment Dashboard','keys'=>['bkash_personal','bkash_merchant']],'wallet-nagad'=>['title'=>'Nagad Payment Dashboard','keys'=>['nagad']],'wallet-rocket'=>['title'=>'Rocket Payment Dashboard','keys'=>['rocket']]];
        $page=$pageMap[$action];$keys=$page['keys'];$marks=implode(',',array_fill(0,count($keys),'?'));$params=array_merge([(int)$profile['id']],$keys);
        $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN COALESCE(paid_amount,expected_amount,0) ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_customer_payments WHERE reseller_id=? AND gateway IN ($marks) GROUP BY gateway");$q->execute($params);$stats=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$stats[$r['gateway']]=$r;
        $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','credited','success') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','credited','success') THEN amount ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_topup_requests WHERE reseller_id=? AND gateway IN ($marks) GROUP BY gateway");$q->execute($params);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$k=$r['gateway'];foreach(['total_count','success_count','success_amount','pending_count'] as $f)$stats[$k][$f]=($stats[$k][$f]??0)+$r[$f];}
        $q=ORM::get_db()->prepare("SELECT * FROM tbl_reseller_customer_payments WHERE reseller_id=? AND gateway IN ($marks) ORDER BY id DESC LIMIT 100");$q->execute($params);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=ORM::get_db()->prepare("SELECT * FROM tbl_reseller_topup_requests WHERE reseller_id=? AND gateway IN ($marks) ORDER BY id DESC LIMIT 100");$q->execute($params);$topups=$q->fetchAll(PDO::FETCH_ASSOC);
        $receivers=ResellerWallet::getGatewayConfig((int)$profile['id']);$receivers=array_values(array_filter($receivers,fn($r)=>in_array($r['gateway'],$keys,true)));
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen',$action);$ui->assign('profile',$profile);$ui->assign('gateway_title',$page['title']);$ui->assign('gateway_keys',$keys);$ui->assign('gateway_labels',ResellerWallet::gateways());$ui->assign('gateway_stats',$stats);$ui->assign('gateway_receivers',$receivers);$ui->assign('gateway_payments',$payments);$ui->assign('gateway_topups',$topups);$ui->display('admin/reseller/wallet-gateway.tpl');return;
    }
    if($action==='wallet'){
        ResellerWallet::ensureWallet((int)$profile['id']);
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallet'),'e','Invalid or expired request token');
            try{
                $walletAction=(string)_post('wallet_action');
                if($walletAction==='topup'){
                    $topup=ResellerWallet::createTopup($profile,(float)_post('amount'),(string)_post('gateway'));
                    $_SESSION['reseller_wallet_notice']='Top-up request created. Pay the exact amount with the reference shown below.';
                    $_SESSION['reseller_wallet_last_ref']=$topup['ref'];
                }elseif($walletAction==='gateway'){
                    ResellerWallet::saveGateway((int)$profile['id'],(string)_post('gateway'),(string)_post('receiver_number'));
                    $_SESSION['reseller_wallet_notice']='Your merchant receiver has been saved.';
                }elseif($walletAction==='intent'){
                    $intent=ResellerWallet::createCustomerIntent((int)$profile['id'],(int)_post('customer_id'),(int)_post('plan_id'),(string)_post('gateway'));
                    $_SESSION['reseller_wallet_notice']='Customer payment reference created. Give the receiver, amount and reference to the customer.';
                    $_SESSION['reseller_wallet_last_ref']=$intent['ref'];
                }else throw new RuntimeException('Unknown wallet action.');
                r2(getUrl('reseller/wallet'),'s',$_SESSION['reseller_wallet_notice']);
            }catch(Throwable $e){r2(getUrl('reseller/wallet'),'e',$e->getMessage());}
        }
        $wallet=ORM::for_table('tbl_reseller_wallets')->where('reseller_id',(int)$profile['id'])->find_one();
        $gatewayConfigs=ResellerWallet::getGatewayConfig((int)$profile['id']);
        $adminGateways=ORM::for_table('tbl_autopayment_gateway_settings')->order_by_asc('id')->find_array();
        $ledger=ORM::for_table('tbl_reseller_wallet_transactions')->where('reseller_id',(int)$profile['id'])->order_by_desc('id')->limit(50)->find_array();

        $gatewayFilter=strtolower(trim((string)_req('gateway','all')));$paymentsQuery=ORM::for_table('tbl_reseller_customer_payments')->where('reseller_id',(int)$profile['id']);if($gatewayFilter!=='all'&&isset(ResellerWallet::gateways()[$gatewayFilter]))$paymentsQuery->where('gateway',$gatewayFilter);$payments=$paymentsQuery->order_by_desc('id')->limit(100)->find_array();$topupsQuery=ORM::for_table('tbl_reseller_topup_requests')->where('reseller_id',(int)$profile['id']);if($gatewayFilter!=='all'&&isset(ResellerWallet::gateways()[$gatewayFilter]))$topupsQuery->where('gateway',$gatewayFilter);$topups=$topupsQuery->order_by_desc('id')->limit(100)->find_array();
        $ownedCustomers=ORM::for_table('tbl_customers')->where('reseller_id',(int)$profile['id'])->where('approval_status','approved')->order_by_asc('username')->find_many();
        $packageOptions=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('p.id','p.name_plan','p.price','rp.customer_price')
            ->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',(int)$profile['id'])->where('rp.status',1)->where('p.enabled',1)->order_by_asc('p.name_plan')->find_many();
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','wallet');$ui->assign('profile',$profile);
        $ui->assign('wallet',$wallet);$ui->assign('wallet_gateway_configs',$gatewayConfigs);$ui->assign('wallet_admin_gateways',$adminGateways);
        $ui->assign('wallet_ledger',$ledger);$ui->assign('wallet_topups',$topups);$ui->assign('wallet_payments',$payments);$ui->assign('wallet_gateway_filter',$gatewayFilter);$ui->assign('gateway_options',['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket']);$summaryQuery=ORM::get_db()->prepare("SELECT gateway,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN amount ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM (SELECT gateway,status,COALESCE(paid_amount,expected_amount,0) amount FROM tbl_reseller_customer_payments WHERE reseller_id=? UNION ALL SELECT gateway,status,amount FROM tbl_reseller_topup_requests WHERE reseller_id=?) tx GROUP BY gateway");$summaryQuery->execute([(int)$profile['id'],(int)$profile['id']]);$gatewaySummary=[];foreach($summaryQuery->fetchAll(PDO::FETCH_ASSOC) as $row)$gatewaySummary[$row['gateway']]=$row;$ui->assign('gateway_summary',$gatewaySummary);
        $ui->assign('wallet_customers',$ownedCustomers);$ui->assign('wallet_packages',$packageOptions);
        $ui->assign('wallet_gateways',ResellerWallet::gateways());
        $ui->assign('wallet_last_ref',$_SESSION['reseller_wallet_last_ref']??'');unset($_SESSION['reseller_wallet_last_ref']);
        unset($_SESSION['reseller_wallet_notice']);
        $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/wallet.tpl');return;
    }
    /* A reseller can manage only the basic identity/contact data of customers it owns.
       Router, package, recharge, ownership and ONU administration remain admin-only. */
    if($action==='customer-add'){
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customer-add');$ui->assign('profile',$profile);
        $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/dashboard.tpl');return;
    }
if(in_array($action,['customer-suspend','customer-activate','customer-archive'],true)){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customers'),'e','Invalid or expired request token');
    $statusCustomerId=(int)_post('customer_id');
    $statusCustomer=ORM::for_table('tbl_customers')->where('id',$statusCustomerId)->where('reseller_id',$profile['id'])->find_one();
    if(!$statusCustomer)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
    $statusViewUrl=getUrl('reseller/customer-view/').$statusCustomerId;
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
        if($statusActiveRecharge)r2($statusViewUrl,'e','Suspend the customer before archiving.');
        if(round((float)$statusCustomer['balance'],2)!==0.0)r2($statusViewUrl,'e','Customer wallet balance must be zero before archiving.');
        $openInvoices=ORM::for_table('tbl_transactions')->where('username',$statusCustomer['username'])->where_in('status',['Unpaid','Pending','unpaid','pending'])->count();
        if($openInvoices>0)r2($statusViewUrl,'e','Customer has unpaid or pending invoices. Resolve them before archiving.');
        $statusCustomer->status='Inactive';$statusCustomer->archived_at=date('Y-m-d H:i:s');$statusCustomer->save();
        _log('Reseller #'.$profile['id'].' archived customer #'.$statusCustomerId);
        r2(getUrl('reseller/customers'),'s','Customer archived. An Admin can restore it.');
    }
}
    if($action==='customers'){
        $search=trim(_req('search'));$filter=_req('filter','all');$order=_req('order','username');$direction=_req('orderby','asc')==='desc'?'desc':'asc';
        $allowedOrder=['username','fullname','created_at','status'];if(!in_array($order,$allowedOrder,true))$order='username';
        $query=ORM::for_table('tbl_customers')->where('reseller_id',$profile['id'])->where_null('archived_at');
        if($search!==''){$like='%'.$search.'%';$query->where_raw('(username LIKE ? OR fullname LIKE ? OR phonenumber LIKE ? OR email LIKE ?)',[$like,$like,$like,$like]);}
        if($filter!=='all')$query->where('status',$filter);
        $direction==='desc'?$query->order_by_desc($order):$query->order_by_asc($order);
        $customers=Paginator::findMany($query,['search'=>$search],30,'&filter='.urlencode($filter).'&order='.urlencode($order).'&orderby='.$direction);
        // Load packages only for customers in this reseller's current page.
        $customerPackages = [];
        $customerExpiries = [];
        $customerIds = [];
        foreach ($customers as $customer) {
            $customerIds[] = (int)$customer['id'];
        }
        if ($customerIds) {
            $recharges = ORM::for_table('tbl_user_recharges')
                ->where_in('customer_id', $customerIds)
                ->order_by_desc('id')->find_array();
            foreach ($recharges as $recharge) {
                $customerId = (int)$recharge['customer_id'];
                if (!array_key_exists($customerId, $customerExpiries)) {
                    $expiration = (string)$recharge['expiration'];
                    $customerExpiries[$customerId] = $expiration !== '' && $expiration !== '0000-00-00'
                        ? Lang::dateAndTimeFormat($expiration, $recharge['time']) : '—';
                }
                if ($recharge['status'] === 'on') {
                    $customerPackages[$customerId][] = $recharge;
                }
            }
        }
        $ui->assign('customer_packages', $customerPackages);
        $ui->assign('customer_expiries', $customerExpiries);
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customers');$ui->assign('profile',$profile);$ui->assign('d',$customers);$ui->assign('search',$search);$ui->assign('filter',$filter);$ui->assign('order',$order);$ui->assign('orderby',$direction);$ui->assign('statuses',ORM::for_table('tbl_customers')->getEnum('status'));$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/customers.tpl');return;
    }
    if($action==='customer-save'){
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-add'),'e','Invalid or expired request token');
        $base=strtolower(trim(alphanumeric(_post('username'), '_-')));$prefix=strtolower(trim($profile['customer_prefix']?:$profile['reseller_code']));
        if($prefix==='')r2(getUrl('reseller'),'e','Your reseller username suffix is not configured. Please contact an administrator.');
        $username=$base.'.'.$prefix;$fullname=trim(_post('fullname'));$password=trim(_post('password'));
        $msg='';if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,40}$/',$base))$msg.='Username must use 2-41 letters, numbers, underscore or hyphen.<br>';
        if(Validator::Length($fullname,36,1)===false)$msg.='Full name should be between 2 and 35 characters.<br>';
        if(!Validator::Length($password,36,2))$msg.='Password should be between 3 and 35 characters.<br>';
        if(ORM::for_table('tbl_customers')->where('username',$username)->find_one()||ORM::for_table('tbl_customers')->where('pppoe_username',$username)->find_one())$msg.='This reseller username already exists.<br>';
        if($msg!=='')r2(getUrl('reseller/customer-add'),'e',$msg);
        $customer=ORM::for_table('tbl_customers')->create();$customer->username=$username;$customer->pppoe_username=$username;$customer->password=$password;$customer->portal_password_hash=Password::customerHash($password);$customer->pppoe_password=$password;
        $customer->fullname=$fullname;$customer->email=trim(_post('email'));$customer->phonenumber=Lang::phoneFormat(_post('phonenumber'));$customer->address=trim(_post('address'));
        $customer->service_type=in_array(_post('service_type'),['PPPOE','Hotspot','Others'],true)?_post('service_type'):'PPPOE';$customer->account_type='Personal';$customer->status='Inactive';$customer->approval_status=!empty($profile['auto_approve_customers'])?'approved':'pending';$customer->created_by=$admin['id'];$customer->reseller_id=$profile['id'];$customer->save();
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
                if(!empty($profile['allow_whatsapp'])&&isset($_POST['send_whatsapp'])&&!empty($customer['phonenumber'])){Message::sendWhatsapp($customer['phonenumber'],$welcomeWhatsapp,['source_type'=>'reseller','reseller_id'=>(int)$profile['id']]);$sent[]='WhatsApp';}
                if(!empty($profile['allow_sms'])&&isset($_POST['send_sms'])&&!empty($customer['phonenumber'])){Message::sendSMS($customer['phonenumber'],$welcomeSms,['source_type'=>'reseller','reseller_id'=>(int)$profile['id']]);$sent[]='SMS';}
                if(!empty($profile['allow_email'])&&isset($_POST['send_mail'])&&!empty($customer['email'])){Message::sendEmail($customer['email'],'Welcome to '.$config['CompanyName'],$welcomeSms,$customer['email']);$sent[]='Email';}
                if($sent)_log('Welcome message sent via '.implode(', ',$sent).' for reseller customer #'.$customer->id);
            }catch(Throwable $e){_log('Welcome SMS failed for reseller customer #'.$customer->id.': '.$e->getMessage());}
        }
        _log('Reseller #'.$profile->id.' created customer #'.$customer->id);r2(getUrl('reseller/customer-view/').$customer->id,'s','Customer created. Admin controls router and activation; you may apply an Admin-assigned package.');
    }
    if($action==='customer-edit'){
        $customerId=(int)($routes[2]??0);
        $selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customer-edit');$ui->assign('profile',$profile);
        $ui->assign('selected_customer',$selected);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/dashboard.tpl');return;
    }
    if($action==='customer-update'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        $selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller/customers'),'e','Customer was not found or is not assigned to your reseller.');
        $fullname=trim((string)_post('fullname'));$phone=trim((string)_post('phonenumber'));$email=trim((string)_post('email'));$address=trim((string)_post('address'));
        if(Validator::Length($fullname,36,1)===false)r2(getUrl('reseller/customer-edit/').$customerId,'e','Full name must be between 2 and 35 characters.');
        if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))r2(getUrl('reseller/customer-edit/').$customerId,'e','Enter a valid email address.');
        if($phone!==''&&!preg_match('/^[0-9+()\-\s]{7,24}$/',$phone))r2(getUrl('reseller/customer-edit/').$customerId,'e','Enter a valid mobile number.');
        $selected->fullname=$fullname;$selected->phonenumber=Lang::phoneFormat($phone);$selected->email=$email;$selected->address=$address;$selected->save();
        _log('Reseller #'.$profile['id'].' updated basic details for customer #'.$customerId);
        r2(getUrl('reseller/customer-view/').$customerId,'s','Customer details updated.');
    }
    if($action==='customer-recharge'){
        $customerId=(int)_post('customer_id');$planId=(int)_post('plan_id');$operationKey=(string)_post('operation_key');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        $customer=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->where('approval_status','approved')->where_null('archived_at')->find_one();
        if(!$customer)r2(getUrl('reseller/customers'),'e','Customer was not found or is not approved for this reseller.');
        $assignment=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$profile['id'])->where('plan_id',$planId)->where('status',1)->find_one();
        $plan=ORM::for_table('tbl_plans')->where('id',$planId)->where('enabled',1)->find_one();
        if(!$assignment||!$plan)r2(getUrl('reseller/customer-view/').$customerId,'e','This package is not assigned to your reseller.');
        $price=round((float)$plan['price'],2);
        if($price<=0)r2(getUrl('reseller/customer-view/').$customerId,'e','Admin package price is invalid.');
        $tax=0.0;if(($config['enable_tax']??'no')==='yes'){$taxRateSetting=$config['tax_rate']??0;$taxRate=$taxRateSetting==='custom'?(float)($config['custom_tax_rate']??0):(float)$taxRateSetting;$tax=round((float)Package::tax($price,$taxRate),2);}
        $totalCost=round($price+$tax,2);
        if(!preg_match('/^[a-f0-9]{32}$/i',$operationKey))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid operation reference. Refresh and retry.');
        try{
            $invoice=Balance::purchase($customerId,$totalCost,function()use($customer,$plan,$price,$tax,$operationKey,$customerId){
                return Package::rechargeUser($customerId,(string)$plan['routers'],(int)$plan['id'],
                    'Customer Wallet','Reseller Assigned Package',
                    'Reseller #'.(int)$customer['reseller_id'].' applied Admin-assigned package; no reseller commission.',
                    $tax,$price,$operationKey);
            });
            if(!is_string($invoice)||$invoice==='')throw new RuntimeException('Package recharge did not complete.');
            _log('Reseller #'.$profile['id'].' recharged customer #'.$customerId.' with Admin package #'.$planId.' for '.$totalCost.' invoice '.$invoice);
            r2(getUrl('reseller/customer-view/').$customerId,'s','Package activated. Customer wallet charged '.number_format($totalCost,2).'; invoice '.$invoice);
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customer-extend-expiry'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try{
            $result=ResellerExpiryExtension::extend((int)$profile['id'],$customerId,(int)_post('extra_days'),
                (string)_post('operation_key'),(int)$admin['id']);
            r2(getUrl('reseller/customer-view/').$customerId,'s',$result['duplicate']?'This expiry extension was already completed.':'Expiry extended by prorata charge '.number_format($result['amount'],2).'. New expiry: '.$result['expires_at']);
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customer-wallet'){
        $customerId=(int)_post('customer_id');
        if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/customer-view/').$customerId,'e','Invalid or expired request token');
        try{
            $result=ResellerCustomerWallet::adjust((int)$profile['id'],$customerId,(string)_post('operation'),
                (string)_post('amount'),(string)_post('operation_key'),(int)$admin['id']);
            _log('Reseller #'.$profile['id'].' adjusted customer wallet #'.$customerId.' operation '.(string)_post('operation'));
            r2(getUrl('reseller/customer-view/').$customerId,'s',$result['duplicate']?'This wallet operation was already applied.':'Customer and reseller wallets updated. Customer balance: '.number_format($result['customer_balance'],2));
        }catch(Throwable $e){r2(getUrl('reseller/customer-view/').$customerId,'e',$e->getMessage());}
    }
    if($action==='customer-view'){
        $customerId=(int)($routes[2]??_post('customer_id'));$selected=ORM::for_table('tbl_customers')->where('id',$customerId)->where('reseller_id',$profile['id'])->find_one();
        if(!$selected)r2(getUrl('reseller'),'e','Customer was not found or is not assigned to your reseller.');
        $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$selected->id)->where('status','on')->order_by_desc('id')->find_one();
        $onu=ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','olt.name')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where('o.customer_id',$selected->id)->find_one();$transactions=ORM::for_table('tbl_transactions')->where('user_id',$selected->id)->where('owner_reseller_id',$profile['id'])->order_by_desc('id')->limit(20)->find_many();
        $customerDb=ORM::get_db();
        $summaryQ=$customerDb->prepare("SELECT COUNT(*) recharge_count,COALESCE(SUM(CAST(price AS DECIMAL(15,2))),0) lifetime_recharge_total,MAX(recharged_on) last_recharge_date FROM tbl_transactions WHERE user_id=? AND owner_reseller_id=?");
        $summaryQ->execute([(int)$selected->id,(int)$profile['id']]);
        $customerRechargeSummary=$summaryQ->fetch(PDO::FETCH_ASSOC)?:[];
        $lastCustomerTransaction=$transactions?$transactions[0]:null;
        $walletLedgerQ=$customerDb->prepare("SELECT operation,amount,customer_balance_before,customer_balance_after,note,created_at FROM tbl_reseller_customer_wallet_ledger WHERE reseller_id=? AND customer_id=? ORDER BY id DESC LIMIT 10");
        $walletLedgerQ->execute([(int)$profile['id'],(int)$selected->id]);
        $customerWalletLedger=$walletLedgerQ->fetchAll(PDO::FETCH_ASSOC);
        $expiryDaysRemaining=null;$expiryWarning='';
        if($active&&!empty($active['expiration'])){try{$expiryDate=new DateTimeImmutable((string)$active['expiration'].' '.(string)($active['time']??'23:59:59'));$todayDate=new DateTimeImmutable('today');$expiryDaysRemaining=(int)$todayDate->diff($expiryDate->setTime(0,0))->format('%r%a');if($expiryDaysRemaining<0)$expiryWarning='expired';elseif($expiryDaysRemaining<=3)$expiryWarning='critical';elseif($expiryDaysRemaining<=7)$expiryWarning='soon';}catch(Throwable $ignored){}}
        $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','customer-view');$ui->assign('profile',$profile);$ui->assign('selected_customer',$selected);$ui->assign('customer_package',$active);$ui->assign('customer_onu',$onu);$ui->assign('customer_transactions',$transactions);$ui->assign('customer_recharge_summary',$customerRechargeSummary);$ui->assign('last_customer_transaction',$lastCustomerTransaction);$ui->assign('customer_wallet_ledger',$customerWalletLedger);$ui->assign('expiry_days_remaining',$expiryDaysRemaining);$ui->assign('expiry_warning',$expiryWarning);$assignedPackages=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('p.id','p.name_plan','p.price','p.routers','p.validity','p.validity_unit')->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',(int)$profile['id'])->where('rp.status',1)->where('p.enabled',1)->order_by_asc('p.name_plan')->find_array();$ui->assign('reseller_packages',$assignedPackages);$ui->assign('recharge_operation_key',bin2hex(random_bytes(16)));$ui->assign('wallet_operation_key',bin2hex(random_bytes(16)));$ui->assign('expiry_operation_key',bin2hex(random_bytes(16)));$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/dashboard.tpl');return;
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
    $total=count($customers);$online=0;$expiring=0;$ownedIds=[];foreach($customers as $customer){$ownedIds[]=(int)$customer['id'];if($customer['status']==='Active')$online++;$active=ORM::for_table('tbl_user_recharges')->where('customer_id',$customer['id'])->where('status','on')->order_by_desc('id')->find_one();$customer->package_name=$active?$active['namebp']:'No active package';$customer->package_expiry=$active?$active['expiration'].' '.$active['time']:'—';if($active&&!empty($active['expiration'])){$expiry=strtotime((string)$active['expiration']);if($expiry!==false&&$expiry>=strtotime('today')&&$expiry<=strtotime('+7 days'))$expiring++;}}
    $onuTotal=0;$onuOnline=0;$ownedOnus=[];try{if($ownedIds){$onuTotal=ORM::for_table('tbl_onus')->where_in('customer_id',$ownedIds)->count();$onuOnline=ORM::for_table('tbl_onus')->where_in('customer_id',$ownedIds)->where('status','ONLINE')->count();$ownedOnus=ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','c.fullname','c.username','olt.name')->left_outer_join('tbl_customers',['o.customer_id','=','c.id'],'c')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where_in('o.customer_id',$ownedIds)->order_by_desc('o.updated_at')->find_many();}}catch(Throwable $e){$onuTotal=0;$onuOnline=0;$ownedOnus=[];}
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
    $allowedPackages=ORM::for_table('tbl_reseller_packages')->table_alias('rp')->select_many('p.*')->join('tbl_plans',['rp.plan_id','=','p.id'],'p')->where('rp.reseller_id',$profile['id'])->where('p.enabled',1)->order_by_asc('p.name_plan')->find_many();
    $ui->assign('is_reseller_view',true);$ui->assign('reseller_screen','dashboard');$ui->assign('profile',$profile);$ui->assign('owned_customers',$customers);$ui->assign('allowed_packages',$allowedPackages);
    $ui->assign('owned_total',$total);$ui->assign('owned_online',$online);$ui->assign('owned_offline',$total-$online);$ui->assign('owned_expiring',$expiring);$ui->assign('owned_onu_total',$onuTotal);$ui->assign('owned_onu_online',$onuOnline);$ui->assign('owned_onus',$ownedOnus);
    require_once 'system/autoload/ResellerDebt.php';$ui->assign('debt_summary',ResellerDebt::summary(ORM::get_db(),(int)$profile['id']));$ui->assign('debt_history',ORM::for_table('tbl_reseller_debts')->where('reseller_id',$profile['id'])->order_by_desc('id')->limit(20)->find_array());
    $ui->assign('month_sales',$sales);$ui->assign('profit_share',round($legacyEarned-$settled,2));$ui->assign('today_profit',$today);$ui->assign('month_profit',$month);$ui->assign('lifetime_profit',$earned);$ui->assign('total_settled',$settled);$ui->assign('recent_earnings',$earnings);$ui->assign('settlements',$settlements);
    // Dashboard-only wallet snapshot and reseller-scoped activity feed.
    $dashboardWallet=ORM::for_table('tbl_reseller_wallets')->where('reseller_id',(int)$profile['id'])->find_one();
    $walletBalance=$dashboardWallet?(float)$dashboardWallet['balance']:0.0;
    $walletReserved=$dashboardWallet?(float)$dashboardWallet['reserved_balance']:0.0;
    $ui->assign('dashboard_wallet_balance',$walletBalance);
    $ui->assign('dashboard_wallet_reserved',$walletReserved);
    $ui->assign('dashboard_wallet_available',max(0,round($walletBalance-$walletReserved,2)));
    $recentActivity=[];
    try {
        $activityQuery=ORM::get_db()->prepare("SELECT id,customer_id,action,details,created_at FROM tbl_reseller_activity_logs WHERE reseller_id=? ORDER BY id DESC LIMIT 8");
        $activityQuery->execute([(int)$profile['id']]);
        $recentActivity=$activityQuery->fetchAll(PDO::FETCH_ASSOC);
    } catch(Throwable $activityError) { $recentActivity=[]; }
    $ui->assign('reseller_recent_activity',$recentActivity);

    $ui->display('admin/reseller/dashboard.tpl');return;
}
if(!$isAdmin)_alert('You do not have permission to access reseller management.','danger','dashboard');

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
if($action==='templates'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/templates'),'e','Invalid or expired request token');
        try{$saved=ResellerNotificationTemplates::save(0,(int)$admin['id'],(array)($_POST['templates']??[]));ResellerSettings::audit(0,(int)$admin['id'],'admin','notifications','global_templates_saved',null,['template_channels_saved'=>$saved]);_log('Admin saved '.$saved.' global notification template(s)');r2(getUrl('reseller/templates'),'s','Global notification templates saved.');}
        catch(Throwable $e){r2(getUrl('reseller/templates'),'e',$e->getMessage());}
    }
    $ui->assign('is_reseller_view',false);$ui->assign('template_keys',ResellerNotificationTemplates::keys());
    $ui->assign('template_values',ResellerNotificationTemplates::listForOwner(0));$ui->assign('template_channels',['sms'=>'SMS','whatsapp'=>'WhatsApp','email'=>'Email']);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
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
if($action==='wallet-adjust'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    $rid=(int)_post('reseller_id');$amount=(float)_post('amount');$operation=(string)_post('operation');$note=trim((string)_post('note'));
    try{
        if($operation==='credit')ResellerWallet::adminCredit($rid,$amount,(int)$admin['id'],$note);
        elseif($operation==='debit')ResellerWallet::adminDebit($rid,$amount,(int)$admin['id'],$note);
        else throw new RuntimeException('Choose a valid wallet operation.');
        _log('Reseller wallet '.$operation.' #'.$rid.' amount '.$amount.' by admin #'.$admin['id']);
        r2(getUrl('reseller/wallets'),'s',$operation==='credit'?'Deposit credited with configured bonus.':'Wallet deduction recorded without bonus.');
    }catch(Throwable $e){r2(getUrl('reseller/wallets'),'e',$e->getMessage());}
}
if($action==='wallet-bonus'){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/wallets'),'e','Invalid or expired request token');
    $rid=(int)_post('reseller_id');$rate=(float)_post('topup_bonus_percent');
    if($rate<0||$rate>100)r2(getUrl('reseller/wallets'),'e','Bonus rate must be between 0 and 100.');
    $record=ORM::for_table('tbl_resellers')->find_one($rid);if(!$record)r2(getUrl('reseller/wallets'),'e','Reseller not found.');
    $record->topup_bonus_percent=round($rate,2);$record->save();
    _log('Updated reseller wallet bonus rate for reseller #'.$rid.' to '.$rate.'%');
    r2(getUrl('reseller/wallets'),'s','Top-up bonus rate updated. New rate applies to future deposits only.');
}
if(in_array($action,['wallet-bkash','wallet-nagad','wallet-rocket'],true)){
    $pageMap=['wallet-bkash'=>['title'=>'bKash Payment Dashboard','keys'=>['bkash_personal','bkash_merchant']],'wallet-nagad'=>['title'=>'Nagad Payment Dashboard','keys'=>['nagad']],'wallet-rocket'=>['title'=>'Rocket Payment Dashboard','keys'=>['rocket']]];
    $page=$pageMap[$action];$keys=$page['keys'];$marks=implode(',',array_fill(0,count($keys),'?'));
    $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN COALESCE(paid_amount,expected_amount,0) ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_customer_payments WHERE gateway IN ($marks) GROUP BY gateway");$q->execute($keys);$stats=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$stats[$r['gateway']]=$r;
    $q=ORM::get_db()->prepare("SELECT gateway,COUNT(*) total_count,SUM(CASE WHEN status IN ('paid','credited','success') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','credited','success') THEN amount ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM tbl_reseller_topup_requests WHERE gateway IN ($marks) GROUP BY gateway");$q->execute($keys);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$k=$r['gateway'];foreach(['total_count','success_count','success_amount','pending_count'] as $f)$stats[$k][$f]=($stats[$k][$f]??0)+$r[$f];}
    $q=ORM::get_db()->prepare("SELECT p.*,r.name AS reseller_name,c.username AS customer_username FROM tbl_reseller_customer_payments p JOIN tbl_resellers r ON r.id=p.reseller_id JOIN tbl_customers c ON c.id=p.customer_id WHERE p.gateway IN ($marks) ORDER BY p.id DESC LIMIT 100");$q->execute($keys);$payments=$q->fetchAll(PDO::FETCH_ASSOC);
    $q=ORM::get_db()->prepare("SELECT t.*,r.name AS reseller_name,u.username FROM tbl_reseller_topup_requests t JOIN tbl_resellers r ON r.id=t.reseller_id JOIN tbl_users u ON u.id=r.user_id WHERE t.gateway IN ($marks) ORDER BY t.id DESC LIMIT 100");$q->execute($keys);$topups=$q->fetchAll(PDO::FETCH_ASSOC);
    $receivers=ORM::for_table('tbl_autopayment_gateway_settings')->where_in('gateway',$keys)->find_array();
    $ui->assign('is_reseller_view',false);$ui->assign('gateway_title',$page['title']);$ui->assign('gateway_keys',$keys);$ui->assign('gateway_labels',ResellerWallet::gateways());$ui->assign('gateway_stats',$stats);$ui->assign('gateway_receivers',$receivers);$ui->assign('gateway_payments',$payments);$ui->assign('gateway_topups',$topups);$ui->display('admin/reseller/wallet-gateway.tpl');return;
}
if($action==='wallets'){
    $walletRows=ORM::for_table('tbl_reseller_wallets')->raw_query("SELECT w.*,r.name,r.topup_bonus_percent,r.status reseller_status,u.username,
        COALESCE(x.lifetime_topups,0) lifetime_topups,COALESCE(x.lifetime_bonus,0) lifetime_bonus
        FROM tbl_reseller_wallets w JOIN tbl_resellers r ON r.id=w.reseller_id JOIN tbl_users u ON u.id=r.user_id
        LEFT JOIN (SELECT reseller_id,SUM(CASE WHEN type='topup_deposit' AND direction='credit' THEN amount ELSE 0 END) lifetime_topups,
        SUM(CASE WHEN type='topup_bonus' AND direction='credit' THEN amount ELSE 0 END) lifetime_bonus
        FROM tbl_reseller_wallet_transactions GROUP BY reseller_id) x ON x.reseller_id=w.reseller_id ORDER BY r.name")->find_array();
    $gatewayFilter=strtolower(trim((string)_req('gateway','all')));$topupSql="SELECT t.*,r.name AS reseller_name,u.username FROM tbl_reseller_topup_requests t JOIN tbl_resellers r ON r.id=t.reseller_id JOIN tbl_users u ON u.id=r.user_id";$topupParams=[];if($gatewayFilter!=='all'&&isset(ResellerWallet::gateways()[$gatewayFilter])){$topupSql.=' WHERE t.gateway=?';$topupParams[]=$gatewayFilter;}$topupSql.=' ORDER BY t.id DESC LIMIT 100';$q=ORM::get_db()->prepare($topupSql);$q->execute($topupParams);$walletTopups=$q->fetchAll(PDO::FETCH_ASSOC);
    $paymentSql="SELECT p.*,r.name AS reseller_name,c.username AS customer_username FROM tbl_reseller_customer_payments p JOIN tbl_resellers r ON r.id=p.reseller_id JOIN tbl_customers c ON c.id=p.customer_id";$paymentParams=[];if($gatewayFilter!=='all'&&isset(ResellerWallet::gateways()[$gatewayFilter])){$paymentSql.=' WHERE p.gateway=?';$paymentParams[]=$gatewayFilter;}$paymentSql.=' ORDER BY p.id DESC LIMIT 100';$q=ORM::get_db()->prepare($paymentSql);$q->execute($paymentParams);$walletReview=$q->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('admin_wallet_rows',$walletRows);
    $ui->assign('admin_wallet_topups',$walletTopups);$ui->assign('admin_wallet_review',$walletReview);$ui->assign('wallet_gateway_filter',$gatewayFilter);$summaryQuery=ORM::get_db()->query("SELECT gateway,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN 1 ELSE 0 END) success_count,SUM(CASE WHEN status IN ('paid','recharged','credited') THEN amount ELSE 0 END) success_amount,SUM(CASE WHEN status IN ('pending','processing','review') THEN 1 ELSE 0 END) pending_count FROM (SELECT gateway,status,COALESCE(paid_amount,expected_amount,0) amount FROM tbl_reseller_customer_payments UNION ALL SELECT gateway,status,amount FROM tbl_reseller_topup_requests) tx GROUP BY gateway");$gatewaySummary=[];foreach($summaryQuery->fetchAll(PDO::FETCH_ASSOC) as $row)$gatewaySummary[$row['gateway']]=$row;$ui->assign('gateway_summary',$gatewaySummary);$ui->assign('admin_gateway_settings',ORM::for_table('tbl_autopayment_gateway_settings')->order_by_asc('id')->find_array());$ui->assign('gateway_options',['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket']);
    $senderSettings=[];foreach(['bkash_personal','bkash_merchant','nagad','rocket'] as $gw){$senderSettings[$gw]=(string)(ORM::for_table('tbl_appconfig')->where('setting','sms_gateway_'.$gw.'_senders')->find_one()['value']??'');}$ui->assign('admin_sms_senders',$senderSettings);
    $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/wallets.tpl');return;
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

if($action==='settings-audit'){
    if(!$isAdmin)_alert('You do not have permission to view reseller settings audit.','danger','dashboard');
    $auditReseller=ORM::for_table('tbl_resellers')->find_one((int)($routes[2]??0));
    if(!$auditReseller)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    $auditSection=trim((string)_req('section',''));if($auditSection!==''&&!isset(ResellerSettings::sections()[$auditSection]))$auditSection='';
    $auditFrom=trim((string)_req('date_from',''));$auditTo=trim((string)_req('date_to',''));
    if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$auditFrom))$auditFrom='';
    if(!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$auditTo))$auditTo='';
    $auditSearch=trim((string)_req('q',''));$where='a.reseller_id=?';$params=[(int)$auditReseller['id']];
    if($auditSection!==''){$where.=' AND a.section_key=?';$params[]=$auditSection;}
    if($auditFrom!==''){$where.=' AND a.created_at>=?';$params[]=$auditFrom.' 00:00:00';}
    if($auditTo!==''){$where.=' AND a.created_at<=?';$params[]=$auditTo.' 23:59:59';}
    if($auditSearch!==''){$where.=' AND (a.action LIKE ? OR a.section_key LIKE ? OR u.username LIKE ?)';$like='%'.$auditSearch.'%';array_push($params,$like,$like,$like);}
    $auditRows=ORM::get_db()->prepare('SELECT a.*,u.username AS actor_username FROM tbl_reseller_settings_audit a LEFT JOIN tbl_users u ON u.id=a.actor_user_id WHERE '.$where.' ORDER BY a.id DESC LIMIT 250');
    $auditRows->execute($params);
    $ui->assign('audit_reseller',$auditReseller);$ui->assign('settings_audit_admin',$auditRows->fetchAll(PDO::FETCH_ASSOC));
    $ui->assign('audit_section',$auditSection);$ui->assign('audit_from',$auditFrom);$ui->assign('audit_to',$auditTo);$ui->assign('audit_search',$auditSearch);$ui->assign('audit_sections',ResellerSettings::sections());
    $ui->display('admin/reseller/settings-audit.tpl');return;
}


if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller'),'e','Invalid or expired request token');
    if($action==='approve-customer'){
        $customer=ORM::for_table('tbl_customers')->find_one((int)_post('customer_id'));
        if(!$customer||empty($customer['reseller_id']))r2(getUrl('reseller/resellers'),'e','Reseller customer was not found.');
        $customer->approval_status='approved';$customer->save();
        _log('Admin approved reseller customer #'.$customer->id);
        r2(getUrl('reseller/customers/').$customer['reseller_id'].'&approval=pending','s','Customer approved successfully.');
    }
    if($action==='save'){
        /* A reseller is always backed by PHPNuxBill's native Agent user.  An
           administrator may select an existing Agent or create one here using
           the same validation and password hashing used by Settings > Users. */
        $mode=($_POST['account_mode']??'existing')==='new'?'new':'existing';
        $user=null;
        if($mode==='new'){
            $username=trim(_post('username'));
            $fullname=trim(_post('fullname'));
            $password=(string)_post('password');
            $message='';
            if(!Validator::Length($username,45,2))$message.='Username should be between 3 to 45 characters.<br>';
            if(!Validator::Length($fullname,45,2))$message.='Full name should be between 3 to 45 characters.<br>';
            if(!Validator::Length($password,1000,5))$message.='Password should be minimum 6 characters.<br>';
            if(ORM::for_table('tbl_users')->where('username',$username)->find_one())$message.='This username is already in use.<br>';
            if($message!=='')r2(getUrl('reseller/resellers'),'e',$message);
            $user=ORM::for_table('tbl_users')->create();
            $user->username=$username;
            $user->fullname=$fullname;
            $user->password=Password::_crypt($password);
            $user->user_type='Agent';
            $user->phone=trim(_post('phone'));
            $user->email=trim(_post('email'));
            $user->city=trim(_post('city'));
            $user->subdistrict=trim(_post('subdistrict'));
            $user->ward=trim(_post('ward'));
            $user->status='Active';
            $user->creationdate=date('Y-m-d H:i:s');
            $user->save();
            _log('['.$admin['username'].']: Created Agent '.$username.' for reseller management',$admin['user_type'],$admin['id']);
        }else{
            $user=ORM::for_table('tbl_users')->find_one((int)_post('user_id'));
            if(!$user||$user['user_type']!=='Agent')r2(getUrl('reseller/resellers'),'e','Select a valid Agent account for this reseller.');
        }
        $record=ORM::for_table('tbl_resellers')->where('user_id',$user['id'])->find_one();
        $isNewProfile=!$record;
        if(!$record){$record=ORM::for_table('tbl_resellers')->create();$record->user_id=$user['id'];$record->created_at=date('Y-m-d H:i:s');}
        $record->reseller_code=trim(_post('reseller_code'))?:strtolower($user['username']);$record->customer_prefix=preg_replace('/[^a-z0-9_-]/i','',trim(_post('customer_prefix'))?:$record->reseller_code);$record->name=trim(_post('name'))?:$user['fullname'];
        if($record->customer_prefix==='')r2(getUrl('reseller/resellers'),'e','Customer username suffix may contain only letters, numbers, underscore or hyphen.');
        $record->mobile=trim(_post('mobile'))?:$user['phone'];$record->email=trim(_post('email'))?:$user['email'];$record->profit_percentage=0;if(isset($_POST['topup_bonus_percent'])){$bonusRate=(float)_post('topup_bonus_percent');if($bonusRate<0||$bonusRate>100)r2(getUrl('reseller/resellers'),'e','Top-up bonus must be between 0 and 100 percent.');$record->topup_bonus_percent=round($bonusRate,2);}
        $record->status=in_array(_post('status'),['active','suspended','disabled'],true)?_post('status'):'active';$record->auto_approve_customers=isset($_POST['auto_approve_customers'])?1:0;$record->allow_sms=isset($_POST['allow_sms'])?1:0;$record->allow_whatsapp=isset($_POST['allow_whatsapp'])?1:0;$record->allow_email=isset($_POST['allow_email'])?1:0;$record->notes=trim(_post('notes'));$record->updated_at=date('Y-m-d H:i:s');$record->save();
        // Package permissions and prices are maintained in the Packages screen.
        // The profile form can seed initial package access, but must never reset
        // existing per-package pricing or commission rules during a profile edit.
        if($isNewProfile){foreach(array_unique(array_map('intval',(array)($_POST['package_ids']??[]))) as $packageId){$package=ORM::for_table('tbl_plans')->where('id',$packageId)->where('enabled',1)->find_one();if($package){$allow=ORM::for_table('tbl_reseller_packages')->create();$allow->reseller_id=$record->id;$allow->plan_id=$package->id;$allow->customer_price=(float)$package['price'];$allow->base_cost=(float)$package['price'];$allow->profit_type='percentage';$allow->profit_value=0;$allow->status=1;$allow->created_at=date('Y-m-d H:i:s');$allow->updated_at=date('Y-m-d H:i:s');$allow->save();}}}
        _log('Reseller saved #'.$record->id);r2(getUrl('reseller/resellers/').$user['id'],'s','Reseller profile saved.');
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
        $customerIds=array_unique(array_filter(array_map('intval',(array)($_POST['customer_ids']??[]))));
        $operation=_post('operation');$targetId=(int)_post('reseller_id');
        if(!$customerIds)r2(getUrl('reseller/ownership'),'e','Select at least one customer.');
        if(!in_array($operation,['assign','unassign'],true))r2(getUrl('reseller/ownership'),'e','Invalid ownership operation.');
        $target=null;if($operation==='assign'){$target=ORM::for_table('tbl_resellers')->where('id',$targetId)->where('status','active')->find_one();if(!$target)r2(getUrl('reseller/ownership'),'e','Choose an active reseller.');}
        $updated=0;foreach($customerIds as $customerId){$customer=ORM::for_table('tbl_customers')->find_one($customerId);if(!$customer)continue;$customer->reseller_id=$operation==='unassign'?null:$targetId;$customer->save();$updated++;}
        _log('Ownership bulk '.$operation.' updated '.$updated.' customer(s)');r2(getUrl('reseller/ownership'),'s',$updated.' customer(s) updated successfully.');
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
        $record=ORM::for_table('tbl_resellers')->find_one((int)_post('reseller_id'));if(!$record)r2(getUrl('reseller'),'e','Reseller was not found.');
        // Admin controls the only valid price. Legacy reseller margin fields are neutralized.
        ORM::for_table('tbl_reseller_packages')->where('reseller_id',$record['id'])->delete_many();foreach((array)($_POST['package_ids']??[]) as $packageId){$package=ORM::for_table('tbl_plans')->where('id',(int)$packageId)->where('enabled',1)->find_one();if($package){$allow=ORM::for_table('tbl_reseller_packages')->create();$allow->reseller_id=$record->id;$allow->plan_id=$package->id;$allow->customer_price=(float)$package['price'];$allow->base_cost=(float)$package['price'];$allow->profit_type='percentage';$allow->profit_value=0;$allow->status=1;$allow->created_at=date('Y-m-d H:i:s');$allow->updated_at=date('Y-m-d H:i:s');$allow->save();}}
        _log('Reseller package permissions updated #'.$record->id);r2(getUrl('reseller'),'s','Allowed packages updated.');
    }
}
$sql="SELECT r.*,u.username,u.fullname,COUNT(c.id) customer_count,COALESCE(SUM(c.status='Active'),0) active_count,COALESCE(SUM(c.approval_status='pending'),0) pending_count,0 month_sales FROM tbl_resellers r LEFT JOIN tbl_users u ON u.id=r.user_id LEFT JOIN tbl_customers c ON c.reseller_id=r.id GROUP BY r.id ORDER BY r.name";
$resellers=ORM::for_table('tbl_resellers')->raw_query($sql)->find_array();foreach($resellers as &$record){$earned=ResellerAccounting::earned(ORM::get_db(),(int)$record['id']);$settled=ResellerAccounting::settled(ORM::get_db(),(int)$record['id']);$record['profit_share']=round($earned-$settled,2);$record['month_sales']=ResellerAccounting::sales(ORM::get_db(),(int)$record['id'],ProfitSummary::periodStart(date('Y-m-d'),max(1,min(31,(int)($config['reset_day']??1)))),date('Y-m-d'));require_once 'system/autoload/ResellerDebt.php';$record['isp_debt']=ResellerDebt::outstanding(ORM::get_db(),(int)$record['id']);$record['lifetime_earnings']=$earned;$record['total_settled']=$settled;$record['offline_count']=$record['customer_count']-$record['active_count'];}unset($record);
$dashTotal=count($resellers);$dashActive=0;$dashCustomers=0;$dashActiveCustomers=0;$dashPending=0;$dashMonthSales=0;$dashProfitDue=0;foreach($resellers as $rr){if($rr['status']==='active')$dashActive++;$dashCustomers+=(int)$rr['customer_count'];$dashActiveCustomers+=(int)$rr['active_count'];$dashPending+=(int)$rr['pending_count'];$dashMonthSales+=(float)$rr['month_sales'];$dashProfitDue+=(float)$rr['profit_share'];}
$ui->assign('dash_total_resellers',$dashTotal);$ui->assign('dash_active_resellers',$dashActive);$ui->assign('dash_total_customers',$dashCustomers);$ui->assign('dash_active_customers',$dashActiveCustomers);$ui->assign('dash_pending_customers',$dashPending);$ui->assign('dash_month_sales',$dashMonthSales);$ui->assign('dash_profit_due',$dashProfitDue);$ui->assign('dash_active_percent',$dashCustomers>0?round($dashActiveCustomers/$dashCustomers*100):0);
if($action==='ownership'){
    $search=trim(_req('search'));$owner=_req('owner','all');$status=_req('status','all');$approval=_req('approval','all');
    $query=ORM::for_table('tbl_customers')->table_alias('c')->select('c.*')->select('r.name','reseller_name')->select('r.status','reseller_status')->left_outer_join('tbl_resellers',['c.reseller_id','=','r.id'],'r');
    if($owner==='main')$query->where_null('c.reseller_id');elseif($owner==='reseller')$query->where_not_null('c.reseller_id');elseif(ctype_digit((string)$owner))$query->where('c.reseller_id',(int)$owner);
    if($status!=='all')$query->where('c.status',$status);if($approval!=='all')$query->where('c.approval_status',$approval);
    if($search!==''){$like='%'.$search.'%';$query->where_raw('(c.username LIKE ? OR c.fullname LIKE ? OR c.phonenumber LIKE ? OR c.pppoe_username LIKE ?)',[$like,$like,$like,$like]);}
    $rows=$query->order_by_desc('c.id')->find_many();
    foreach($rows as $row){$active=ORM::for_table('tbl_user_recharges')->where('customer_id',$row['id'])->where('status','on')->order_by_desc('id')->find_one();$row->active_package=$active?$active['namebp']:'No active package';$row->package_expiry=$active?$active['expiration'].' '.$active['time']:'';}
    $mainCount=ORM::for_table('tbl_customers')->where_null('reseller_id')->count();$resellerCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->count();$pendingCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->where('approval_status','pending')->count();$activeCount=ORM::for_table('tbl_customers')->where_not_null('reseller_id')->where('status','Active')->count();
    $ui->assign('ownership_rows',$rows);$ui->assign('ownership_search',$search);$ui->assign('ownership_owner',$owner);$ui->assign('ownership_status',$status);$ui->assign('ownership_approval',$approval);$ui->assign('ownership_main_count',$mainCount);$ui->assign('ownership_reseller_count',$resellerCount);$ui->assign('ownership_pending_count',$pendingCount);$ui->assign('ownership_active_count',$activeCount);$ui->assign('statuses',ORM::for_table('tbl_customers')->getEnum('status'));$ui->assign('resellers',$resellers);$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/reseller/ownership.tpl');return;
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
$ui->assign('reseller_form',$resellerForm);
$ui->assign('is_reseller_view',false);$ui->assign('admin_section',$adminSection);$ui->assign('activity_logs',$activity);$ui->assign('resellers',$resellers);$ui->assign('agents',ORM::for_table('tbl_users')->where('user_type','Agent')->order_by_asc('fullname')->find_many());$ui->assign('plans',ORM::for_table('tbl_plans')->where('enabled',1)->order_by_asc('name_plan')->find_many());$ui->assign('customers',ORM::for_table('tbl_customers')->order_by_asc('fullname')->find_many());$ui->assign('selected_agent',$selectedAgent);$ui->assign('selected_profile',$selectedProfile);$ui->assign('csrf_token',Csrf::generateAndStoreToken());
if($action==='resellers'){$ui->display('admin/reseller/users.tpl');return;}
if($action==='settlements'){$ui->display('admin/reseller/settlements.tpl');return;}
$ui->display('admin/reseller/dashboard.tpl');
