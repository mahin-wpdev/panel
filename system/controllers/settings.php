<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/
_admin();
$GLOBALS['admin']=$admin;
require_once __DIR__ . '/../autoload/ResellerAudit.php';
require_once __DIR__ . '/../autoload/ResellerSettings.php';
require_once __DIR__ . '/../autoload/ResellerSmsManagement.php';
require_once __DIR__ . '/../autoload/ResellerNotificationTemplates.php';
$ui->assign('_title', Lang::T('Settings'));
$ui->assign('_system_menu', 'settings');

$action = $routes['1'];
$ui->assign('_admin', $admin);

switch ($action) {
    case 'docs':
        $d = ORM::for_table('tbl_appconfig')->where('setting', 'docs_clicked')->find_one();
        if ($d) {
            $d->value = 'yes';
            $d->save();
        } else {
            $d = ORM::for_table('tbl_appconfig')->create();
            $d->setting = 'docs_clicked';
            $d->value = 'yes';
            $d->save();
        }
        r2(APP_URL . '/docs');
        break;
    case 'devices':
        $files = scandir($DEVICE_PATH);
        $devices = [];
        foreach ($files as $file) {
            $ext = pathinfo($file, PATHINFO_EXTENSION);
            if ($ext == 'php') {
                $dev = pathinfo($file, PATHINFO_FILENAME);
                require_once $DEVICE_PATH . DIRECTORY_SEPARATOR . $file;
                $dvc = new $dev;
                if (method_exists($dvc, 'description')) {
                    $arr = $dvc->description();
                    $arr['file'] = $dev;
                    $devices[] = $arr;
                } else {
                    $devices[] = [
                        'title' => $dev,
                        'description' => '',
                        'author' => 'unknown',
                        'url' => [],
                        'file' => $dev
                    ];
                }
            }
        }
        $ui->assign('devices', $devices);
        $ui->display('admin/settings/devices.tpl');
        break;
    case 'sms-gateway':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) _alert('You do not have permission to access this page', 'danger', 'dashboard');
        $config['sms_gateway_heartbeat_minutes'] = max(1, min(1440, (int)($config['sms_gateway_heartbeat_minutes'] ?? 10)));
        $smsGatewaySection = (string)_get('section', 'overview');
        $smsGatewaySections = ['overview', 'devices', 'policies', 'resellers', 'api', 'diagnostics'];
        if (!in_array($smsGatewaySection, $smsGatewaySections, true)) $smsGatewaySection = 'overview';
        $ui->assign('sms_gateway_section', $smsGatewaySection);
        // Keep the Android app endpoint aligned with the documented, live API route.
        $smsGatewayApiBaseUrl = rtrim((string)APP_URL, '/') . '/api/sms-gateway/v1';
        $ui->assign('sms_gateway_api_base_url', $smsGatewayApiBaseUrl);
        $ui->assign('_c', $config);
        $ui->assign('sms_gateway_heartbeat_options', [1, 2, 5, 10, 15, 30, 60, 120, 360, 720, 1440]);
        $ui->assign('sms_global_enabled',ResellerSmsManagement::globalEnabled());
        $ui->assign('sms_global_reseller_access',ResellerSmsManagement::globalResellerAccessEnabled());
        $ui->assign('admin_android_device_name_enabled',ResellerSettings::effective(0,'android_device_name'));
        $smsResellerId=(int)_get('reseller_id',0);
        $smsReseller=$smsResellerId?ORM::for_table('tbl_resellers')->where('id',$smsResellerId)->find_one():null;
        $ui->assign('sms_permission_resellers',ORM::for_table('tbl_resellers')->order_by_asc('name')->find_array());
        $ui->assign('sms_permission_reseller_id',$smsResellerId);
        $ui->assign('sms_permission_reseller',$smsReseller?$smsReseller->as_array():null);
        $ui->assign('sms_reseller_permissions',$smsReseller?ResellerSmsManagement::config($smsResellerId):['use_global_gateway'=>0,'allow_own_gateway'=>1,'allow_test_sms'=>0]);
        $smsTemplatePermissions=[];
        if($smsReseller){foreach(array_keys(ResellerNotificationTemplates::keys()) as $templateKey)$smsTemplatePermissions[$templateKey]=ResellerSmsManagement::templateAllowed($smsResellerId,$templateKey);}
        $ui->assign('sms_template_permissions',$smsTemplatePermissions);
        $ui->assign('sms_template_keys',ResellerNotificationTemplates::keys());

        // A device is Online only when its authenticated heartbeat is recent.
        // Allow two heartbeat intervals (minimum three minutes) for Android/MIUI scheduling delays.
        $smsGatewayDevices = ORM::for_table('tbl_sms_gateway_devices')->where_null('deleted_at')->order_by_asc('id')->find_array();
        $heartbeatWindowSeconds = max(180, (int)$config['sms_gateway_heartbeat_minutes'] * 120);
        $db = ORM::get_db();
        $presenceQuery = $db->prepare(
            'SELECT CASE WHEN is_enabled=1 AND last_seen_at IS NOT NULL
                AND TIMESTAMPDIFF(SECOND,last_seen_at,NOW()) BETWEEN -60 AND ?
                THEN 1 ELSE 0 END AS is_online
             FROM tbl_sms_gateway_devices WHERE id=? LIMIT 1'
        );
        $queueQuery = $db->prepare(
            "SELECT SUM(status IN ('queued','leased')) AS pending_outgoing,
                    SUM(status='failed') AS failed_outgoing
             FROM tbl_sms_gateway_outbox WHERE device_id=?"
        );
        $incomingQuery = $db->prepare('SELECT COUNT(*) FROM tbl_sms_gateway_inbox WHERE device_id=?');
        $smsGatewayOnlineCount = 0;
        $smsGatewayOfflineCount = 0;
        $smsGatewayDisabledCount = 0;
        foreach ($smsGatewayDevices as &$gatewayDevice) {
            $presenceQuery->execute([$heartbeatWindowSeconds, (int)$gatewayDevice['id']]);
            $gatewayDevice['is_online'] = (int)$presenceQuery->fetchColumn() === 1;
            if (!(int)$gatewayDevice['is_enabled']) {
                $gatewayDevice['status_label'] = 'Disabled';
                $gatewayDevice['status_class'] = 'default';
                $smsGatewayDisabledCount++;
            } elseif ($gatewayDevice['is_online']) {
                $gatewayDevice['status_label'] = 'Online';
                $gatewayDevice['status_class'] = 'success';
                $smsGatewayOnlineCount++;
            } elseif (empty($gatewayDevice['last_seen_at'])) {
                $gatewayDevice['status_label'] = 'Never connected';
                $gatewayDevice['status_class'] = 'warning';
                $smsGatewayOfflineCount++;
            } else {
                $gatewayDevice['status_label'] = 'Offline';
                $gatewayDevice['status_class'] = 'danger';
                $smsGatewayOfflineCount++;
            }

            $gatewayDevice['pending_outgoing'] = 0;
            $gatewayDevice['failed_outgoing'] = 0;
            $gatewayDevice['incoming_count'] = 0;
            $queueQuery->execute([(string)$gatewayDevice['device_id']]);
            $queueCounts = $queueQuery->fetch(PDO::FETCH_ASSOC) ?: [];
            $gatewayDevice['pending_outgoing'] = (int)($queueCounts['pending_outgoing'] ?? 0);
            $gatewayDevice['failed_outgoing'] = (int)($queueCounts['failed_outgoing'] ?? 0);
            $incomingQuery->execute([(string)$gatewayDevice['device_id']]);
            $gatewayDevice['incoming_count'] = (int)$incomingQuery->fetchColumn();
        }
        unset($gatewayDevice);

        $ui->assign('sms_gateway_devices', $smsGatewayDevices);
        $ui->assign('sms_gateway_online_count', $smsGatewayOnlineCount);
        $ui->assign('sms_gateway_offline_count', $smsGatewayOfflineCount);
        $ui->assign('sms_gateway_disabled_count', $smsGatewayDisabledCount);
        $ui->assign('sms_gateway_status_window_minutes', (int)ceil($heartbeatWindowSeconds / 60));
        $smsGatewayResellers=ORM::for_table('tbl_resellers')->where('status','active')->order_by_asc('name')->find_array();
        $resellerDeviceStatus=ORM::get_db()->prepare("SELECT label,device_id,is_enabled,last_seen_at,TIMESTAMPDIFF(SECOND,last_seen_at,NOW()) age_seconds FROM tbl_sms_gateway_devices WHERE owner_type='reseller' AND reseller_id=? AND deleted_at IS NULL ORDER BY last_seen_at DESC LIMIT 1");
        foreach($smsGatewayResellers as &$smsResellerRow){
            $resellerDeviceStatus->execute([(int)$smsResellerRow['id']]);$smsDevice=$resellerDeviceStatus->fetch(PDO::FETCH_ASSOC)?:[];
            $age=(int)($smsDevice['age_seconds']??PHP_INT_MAX);$window=max(180,(int)$config['sms_gateway_heartbeat_minutes']*120);
            $smsResellerRow['sms_device_label']=$smsDevice['label']??'No SIM assigned';
            $smsResellerRow['sms_device_status']=empty($smsDevice)?'No SIM':(!(int)$smsDevice['is_enabled']?'Disabled':($age<=$window&&$age>=-60?'Online':'Offline'));
        }
        unset($smsResellerRow);
        $ui->assign('sms_gateway_resellers',$smsGatewayResellers);
        $issued = $_SESSION['sms_gateway_issued_credential'] ?? null; unset($_SESSION['sms_gateway_issued_credential']);
        $ui->assign('sms_gateway_issued_credential', $issued);
        $ui->assign('csrf_token', Csrf::generateAndStoreToken());
        $ui->display('admin/settings/sms-gateway.tpl');
        break;

    case 'sms-gateway-post':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) _alert('You do not have permission to access this page', 'danger', 'dashboard');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) r2(getUrl('settings/sms-gateway'), 'e', 'Invalid or expired request token.');
        $smsGatewayReturnSection = (string)($_POST['sms_gateway_return_section'] ?? 'overview');
        if (!in_array($smsGatewayReturnSection, ['overview','devices','policies','resellers','api','diagnostics'], true)) $smsGatewayReturnSection = 'overview';
        $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=' . $smsGatewayReturnSection;
        if(!ResellerAudit::schemaReady())r2($smsGatewayReturnUrl,'e','Reseller audit migration is required before changing SMS permissions.');
        try {
            if(isset($_POST['save_sms_global_controls'])){
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=policies';
                $beforeGlobal=['global_enabled'=>ResellerSmsManagement::globalEnabled(),'reseller_global_access'=>ResellerSmsManagement::globalResellerAccessEnabled()];$globalEnabled=(string)($_POST['sms_gateway_global_enabled']??'0')==='1';
                $resellerGlobal=(string)($_POST['sms_gateway_allow_reseller_global']??'0')==='1';
                ResellerSmsManagement::saveAppConfig('sms_gateway_global_enabled',$globalEnabled?'1':'0');
                ResellerSmsManagement::saveAppConfig('sms_gateway_allow_reseller_global',$resellerGlobal?'1':'0');
                ResellerSmsManagement::audit('sms.global_controls.updated','admin',(int)$admin['id'],null,['global_enabled'=>$globalEnabled,'reseller_global_access'=>$resellerGlobal]);ResellerAudit::record('permission.sms_global_changed',0,$beforeGlobal,['global_enabled'=>$globalEnabled,'reseller_global_access'=>$resellerGlobal]);
                _log('Admin updated global SMS gateway controls');
                r2($smsGatewayReturnUrl,'s','Global SMS gateway controls saved.');
            }
            if(isset($_POST['save_sms_reseller_controls'])){
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=resellers';
                $resellerId=(int)($_POST['reseller_id']??0);
                $reseller=ORM::for_table('tbl_resellers')->where('id',$resellerId)->find_one();
                if(!$reseller)throw new RuntimeException('Select a valid reseller.');
                $beforePermissions=ResellerSmsManagement::config($resellerId);$beforeTemplateStates=[];foreach(array_keys(ResellerNotificationTemplates::keys()) as $templateKey)$beforeTemplateStates[$templateKey]=ResellerSmsManagement::templateAllowed($resellerId,$templateKey);$permissions=['use_global_gateway'=>(int)($_POST['use_global_gateway']??0)===1?1:0,'allow_own_gateway'=>(int)($_POST['allow_own_gateway']??0)===1?1:0,'allow_test_sms'=>(int)($_POST['allow_test_sms']??0)===1?1:0];
                $db=ORM::get_db();$db->beginTransaction();
                try{
                    $save=$db->prepare('INSERT INTO tbl_reseller_sms_permissions(reseller_id,use_global_gateway,allow_own_gateway,allow_test_sms,updated_by,updated_at) VALUES(?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE use_global_gateway=VALUES(use_global_gateway),allow_own_gateway=VALUES(allow_own_gateway),allow_test_sms=VALUES(allow_test_sms),updated_by=VALUES(updated_by),updated_at=NOW()');
                    $save->execute([$resellerId,$permissions['use_global_gateway'],$permissions['allow_own_gateway'],$permissions['allow_test_sms'],(int)$admin['id']]);
                    $templateSave=$db->prepare('INSERT INTO tbl_reseller_sms_template_permissions(reseller_id,template_key,allowed,updated_by,updated_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE allowed=VALUES(allowed),updated_by=VALUES(updated_by),updated_at=NOW()');
                    $templateStates=[];
                    foreach(array_keys(ResellerNotificationTemplates::keys()) as $key){$allowed=(string)($_POST['template_permissions'][$key]??'0')==='1'?1:0;$templateSave->execute([$resellerId,$key,$allowed,(int)$admin['id']]);$templateStates[$key]=(bool)$allowed;}
                    ResellerSmsManagement::audit('sms.reseller_permissions.updated','admin',(int)$admin['id'],$resellerId,['permissions'=>$permissions,'templates'=>$templateStates]);ResellerAudit::record('permission.reseller_sms_changed',$resellerId,['permissions'=>$beforePermissions,'templates'=>$beforeTemplateStates],['permissions'=>$permissions,'templates'=>$templateStates]);
                    $db->commit();
                }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
                _log('Admin updated SMS gateway and template permissions for reseller #'.$resellerId);
                r2($smsGatewayReturnUrl.'&reseller_id='.$resellerId,'s','Reseller SMS permissions saved.');
            }
            if(isset($_POST['send_sms_test'])){
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=diagnostics';
                $phone=trim((string)($_POST['test_sms_phone']??''));
                if(!preg_match('/^[0-9+() .-]{8,24}$/D',$phone))throw new RuntimeException('Enter a valid test phone number.');
                $key='admin-test-'.(int)$admin['id'].'-'.bin2hex(random_bytes(12));
                $result=Message::sendSMS($phone,'PHPNuxBill Admin SMS gateway test',['source_type'=>'admin','idempotency_key'=>$key]);
                ResellerSmsManagement::audit('sms.admin_test_sent','admin',(int)$admin['id'],null,['recipient'=>$phone,'result'=>$result===false?'failed':'queued_or_sent']);
                if($result===false)throw new RuntimeException('Test SMS could not be queued or sent. Check global gateway settings and device status.');
                r2($smsGatewayReturnUrl,'s','Test SMS submitted. Result ID: '.(string)$result);
            }
            if(isset($_POST['send_reseller_sms_test'])){
                $smsGatewayReturnUrl=getUrl('settings/sms-gateway').'&section=diagnostics';
                $resellerId=(int)($_POST['test_reseller_id']??0);$phone=trim((string)($_POST['test_reseller_phone']??''));
                $reseller=ORM::for_table('tbl_resellers')->where('id',$resellerId)->where('status','active')->find_one();
                if(!$reseller)throw new RuntimeException('Select an active reseller.');
                if(!preg_match('/^[0-9+() .-]{8,24}$/D',$phone))throw new RuntimeException('Enter a valid test phone number.');
                if(!ResellerSmsManagement::globalEnabled())throw new RuntimeException('SMS sending is globally disabled by Admin.');
                $permissions=ResellerSmsManagement::config($resellerId);
                if(empty($permissions['allow_test_sms']))throw new RuntimeException('Admin has not enabled test SMS for this reseller.');
                if(empty($permissions['allow_own_gateway']))throw new RuntimeException('This reseller is not allowed to use its own SIM gateway.');
                ResellerSettings::assertAllowed($resellerId,'sms_management');ResellerSettings::assertAllowed($resellerId,'customer_notification');
                $device=ORM::for_table('tbl_sms_gateway_devices')->where('owner_type','reseller')->where('reseller_id',$resellerId)->where('is_enabled',1)->where_null('deleted_at')->order_by_desc('last_seen_at')->find_one();
                if(!$device)throw new RuntimeException('No enabled SIM gateway is assigned to this reseller.');
                $window=max(180,(int)($config['sms_gateway_heartbeat_minutes']??10)*120);
                $presence=ORM::get_db()->prepare('SELECT TIMESTAMPDIFF(SECOND,last_seen_at,NOW()) FROM tbl_sms_gateway_devices WHERE id=?');$presence->execute([(int)$device['id']]);$age=$presence->fetchColumn();
                if($age===false||$age===null||(int)$age>$window||(int)$age < -60)throw new RuntimeException('Reseller SIM is offline. Last heartbeat: '.(string)($device['last_seen_at']??'Never').'. Bring the Android app online and retry.');
                $key='admin-reseller-test-'.$resellerId.'-'.bin2hex(random_bytes(12));$body='JM Broadband test SMS from Admin via '.$reseller['name'].' SIM. '.date('d-M-Y H:i');
                $result=Message::sendSMS($phone,$body,['source_type'=>'reseller','reseller_id'=>$resellerId,'idempotency_key'=>$key]);
                ResellerSmsManagement::audit('sms.admin_reseller_test_sent','admin',(int)$admin['id'],$resellerId,['recipient'=>$phone,'device_id'=>(string)$device['device_id'],'result'=>$result===false?'failed':'queued']);
                if($result===false||$result==='')throw new RuntimeException('Test SMS could not be queued. Review the Message Center and SMS Audit Log.');
                r2($smsGatewayReturnUrl,'s','Test SMS queued through '.$reseller['name'].' SIM. Outbox ID: '.(string)$result);
            }
            if (isset($_POST['create_sms_device_credential']) || isset($_POST['rotate_sms_device_credential'])) {
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=devices';
                $rawId = trim((string)($_POST['new_sms_device_id'] ?? '')); $label = trim((string)($_POST['new_sms_device_label'] ?? ''));
                $deviceNameEnabled = ResellerSettings::effective(0,'android_device_name');
                if (isset($_POST['create_sms_device_credential']) && !$deviceNameEnabled) $label = 'JM SMS Gateway';
                if (isset($_POST['rotate_sms_device_credential'])) {
                    $device = ORM::for_table('tbl_sms_gateway_devices')->where_null('deleted_at')->find_one((int)$_POST['rotate_sms_device_credential']);
                    if (!$device) throw new RuntimeException('SMS gateway device was not found.');
                    $deviceId = (string)$device['device_id'];
                } else {
                    if ($label === '') throw new RuntimeException('Enter a device label.');
                    if ($rawId === '') $rawId = 'JM-' . strtoupper(bin2hex(random_bytes(6)));
                    if (!preg_match('/^[A-Za-z0-9._:-]{8,64}$/D', $rawId)) throw new RuntimeException('Device ID must be 8–64 characters.');
                    if (ORM::for_table('tbl_sms_gateway_devices')->where('device_id', $rawId)->find_one()) throw new RuntimeException('That device ID already exists.');
                    $device = ORM::for_table('tbl_sms_gateway_devices')->create(); $device->device_id = $rawId; $device->label = mb_substr($label, 0, 120);
                    $device->owner_type = 'admin'; $device->reseller_id = null; $device->installation_id = null; $device->is_enabled = 1;
                }
                $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); $device->token_hash = hash('sha256', $token); $device->save();
                $_SESSION['sms_gateway_issued_credential'] = ['device_id' => $deviceId ?? $rawId, 'token' => $token];
                $credentialEvent=isset($_POST['rotate_sms_device_credential'])?'sms.device.credential.rotated':'sms.device.credential.created';
                ResellerSmsManagement::audit($credentialEvent,'admin',(int)$admin['id'],null,['device_id'=>$deviceId??$rawId]);
                _log((isset($_POST['rotate_sms_device_credential']) ? 'Rotated' : 'Created') . ' Android SMS gateway credential for device ' . ($deviceId ?? $rawId));
                r2($smsGatewayReturnUrl, 's', 'Device credential issued. Copy the token now; it is shown only once.');
            }
            if (isset($_POST['remove_sms_device'])) {
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=devices';
                $deviceId = filter_var($_POST['remove_sms_device'], FILTER_VALIDATE_INT);
                if (!$deviceId) throw new RuntimeException('Select a valid device to remove.');
                $db = ORM::get_db();
                $db->beginTransaction();
                try {
                    $lock = $db->prepare('SELECT * FROM tbl_sms_gateway_devices WHERE id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
                    $lock->execute([(int)$deviceId]);
                    $deviceRow = $lock->fetch(PDO::FETCH_ASSOC);
                    if (!$deviceRow) throw new RuntimeException('Device not found or already removed.');
                    $pending = $db->prepare("SELECT COUNT(*) FROM tbl_sms_gateway_outbox WHERE device_id=? AND status IN ('queued','leased')");
                    $pending->execute([(string)$deviceRow['device_id']]);
                    if ((int)$pending->fetchColumn() > 0) throw new RuntimeException('This device still has queued SMS. Wait for delivery or resolve the queue before removing it.');
                    $open = $db->prepare("SELECT COUNT(*) FROM tbl_sms_gateway_inbox WHERE device_id=? AND payment_status IN ('pending','unverified','processing','review')");
                    $open->execute([(string)$deviceRow['device_id']]);
                    $receipts = $db->prepare("SELECT COUNT(*) FROM tbl_mobile_payment_receipts WHERE device_id=? AND status IN ('processing','review')");
                    $receipts->execute([(string)$deviceRow['device_id']]);
                    if ((int)$open->fetchColumn() + (int)$receipts->fetchColumn() > 0) throw new RuntimeException('This device has SMS payment records awaiting review. Resolve them before removal.');
                    $remove = $db->prepare('UPDATE tbl_sms_gateway_devices SET is_enabled=0,token_hash=?,deleted_at=NOW(),updated_at=NOW() WHERE id=? AND deleted_at IS NULL');
                    $remove->execute([hash('sha256', random_bytes(32)), (int)$deviceId]);
                    $rid = !empty($deviceRow['reseller_id']) ? (int)$deviceRow['reseller_id'] : null;
                    ResellerSmsManagement::audit('sms.device.removed','admin',(int)$admin['id'],$rid,['device_id'=>(string)$deviceRow['device_id'],'label'=>(string)$deviceRow['label']]);
                    ResellerAudit::record('sms.device.removed',$rid ?: 0,['device_id'=>(string)$deviceRow['device_id'],'label'=>(string)$deviceRow['label']],['removed'=>true]);
                    $db->commit();
                } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
                _log('Admin removed Android SMS gateway device ' . (string)$deviceRow['device_id']);
                r2($smsGatewayReturnUrl,'s','Device removed. Its SMS history and payment audit records have been retained.');
            }

            if (isset($_POST['save_sms_device_names'])) {
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=devices';
                ResellerSettings::assertAllowed(0,'android_device_name');
                $labels=(array)($_POST['sms_device_label']??[]);if(!$labels)throw new RuntimeException('No Android device names were submitted.');
                $db=ORM::get_db();$db->beginTransaction();$changed=0;
                try{
                    foreach($labels as $rawDeviceId=>$rawLabel){
                        $deviceId=filter_var($rawDeviceId,FILTER_VALIDATE_INT);if(!$deviceId)continue;
                        $label=trim((string)$rawLabel);if($label===''||mb_strlen($label)>120)throw new RuntimeException('Device names must contain 1 to 120 characters.');
                        $device=ORM::for_table('tbl_sms_gateway_devices')->where_null('deleted_at')->find_one($deviceId);if(!$device)continue;
                        $before=(string)$device['label'];if($before===$label)continue;
                        $device->label=$label;$device->save();$changed++;
                        ResellerSmsManagement::audit('sms.device.label.updated','admin',(int)$admin['id'],null,['device_id'=>(string)$device['device_id'],'label_before'=>$before,'label_after'=>$label]);
                        ResellerAudit::record('sms.device.label.updated',0,['device_id'=>(string)$device['device_id'],'label'=>$before],['device_id'=>(string)$device['device_id'],'label'=>$label]);
                    }
                    $db->commit();
                }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
                r2($smsGatewayReturnUrl,'s',$changed.' Android device name(s) updated.');
            }
            if (isset($_POST['save_sms_device_owners'])) {
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=devices';
                foreach ((array)($_POST['sms_device_owner'] ?? []) as $rawDeviceId => $owner) {
                    $deviceId = filter_var($rawDeviceId, FILTER_VALIDATE_INT); if (!$deviceId || !is_string($owner)) continue;
                    $device = ORM::for_table('tbl_sms_gateway_devices')->where_null('deleted_at')->find_one($deviceId); if (!$device) continue;
                    if ($owner === 'admin') { $device->owner_type = 'admin'; $device->reseller_id = null; }
                    elseif (preg_match('/^reseller:([1-9][0-9]*)$/', $owner, $m)) {
                        $reseller = ORM::for_table('tbl_resellers')->where('id', (int)$m[1])->where('status', 'active')->find_one();
                        if (!$reseller) throw new RuntimeException('Selected reseller is not active.');
                        $device->owner_type = 'reseller'; $device->reseller_id = (int)$reseller['id'];
                    } else throw new RuntimeException('Invalid device owner selection.');
                    if (!empty($_POST['reset_sms_device_installation'][$deviceId])) $device->installation_id = null;
                    $device->save();
                }
                ResellerSmsManagement::audit('sms.device.ownership.updated','admin',(int)$admin['id'],null,['device_owners'=>array_map('strval',(array)($_POST['sms_device_owner']??[]))]);
                _log('Admin saved Android SMS gateway device ownership assignments');
                r2($smsGatewayReturnUrl, 's', 'Android device ownership saved.');
            }
            if (isset($_POST['save_sms_gateway_heartbeat'])) {
                $smsGatewayReturnUrl = getUrl('settings/sms-gateway') . '&section=policies';
                $minutes = filter_var($_POST['sms_gateway_heartbeat_minutes'] ?? null, FILTER_VALIDATE_INT);
                if ($minutes === false || $minutes < 1 || $minutes > 1440) throw new RuntimeException('Heartbeat must be between 1 and 1440 minutes.');
                $setting = ORM::for_table('tbl_appconfig')->where('setting', 'sms_gateway_heartbeat_minutes')->find_one();
                if (!$setting) $setting = ORM::for_table('tbl_appconfig')->create();
                $setting->setting = 'sms_gateway_heartbeat_minutes'; $setting->value = (string)$minutes; $setting->save();
                ResellerSmsManagement::audit('sms.gateway.heartbeat.updated','admin',(int)$admin['id'],null,['minutes'=>$minutes]);
                _log('Admin changed Android SMS gateway heartbeat interval to ' . $minutes . ' minutes');
                r2($smsGatewayReturnUrl, 's', 'SMS gateway heartbeat interval saved.');
            }
        } catch (Throwable $e) { r2($smsGatewayReturnUrl, 'e', $e->getMessage()); }
        r2($smsGatewayReturnUrl);
        break;

    case 'app':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }

        if (!empty(_get('testWa'))) {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/app'), 'e', 'You cannot perform this action in Demo mode');
            }
            $result = Message::sendWhatsapp(_get('testWa'), 'PHPNuxBill Test Whatsapp');
            r2(getUrl('settings/app'), 's', 'Test Whatsapp has been send<br>Result: ' . $result);
        }
        if (!empty(_get('testSms'))) {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/app'), 'e', 'You cannot perform this action in Demo mode');
            }
            $result = Message::sendSMS(_get('testSms'), 'PHPNuxBill Test SMS');
            r2(getUrl('settings/app'), 's', 'Test SMS has been send<br>Result: ' . $result);
        }
        if (!empty(_get('testEmail'))) {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/app'), 'e', 'You cannot perform this action in Demo mode');
            }
            Message::sendEmail(_get('testEmail'), 'PHPNuxBill Test Email', 'PHPNuxBill Test Email Body');
            r2(getUrl('settings/app'), 's', 'Test Email has been send');
        }
        if (!empty(_get('testTg'))) {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/app'), 'e', 'You cannot perform this action in Demo mode');
            }
            $result = Message::sendTelegram('PHPNuxBill Test Telegram');
            r2(getUrl('settings/app'), 's', 'Test Telegram has been send<br>Result: ' . $result);
        }

        $UPLOAD_URL_PATH = str_replace($root_path, '', $UPLOAD_PATH);
        if (file_exists($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo.png')) {
            $logo = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'logo.png?' . time();
        } else {
            $logo = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'logo.default.png';
        }
        $ui->assign('logo', $logo);

        if (!empty($config['login_page_logo']) && file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_logo'])) {
            $login_logo = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_logo'];
        } elseif (file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'login-logo.png')) {
            $login_logo = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'login-logo.png';
        } else {
            $login_logo = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'login-logo.default.png';
        }

        if (!empty($config['login_page_wallpaper']) && file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_wallpaper'])) {
            $wallpaper = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_wallpaper'];
        } elseif (file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'wallpaper.png')) {
            $wallpaper = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'wallpaper.png';
        } else {
            $wallpaper = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'wallpaper.default.png';
        }

        if (!empty($config['login_page_favicon']) && file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_favicon'])) {
            $favicon = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . $config['login_page_favicon'];
        } elseif (file_exists($UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'favicon.png')) {
            $favicon = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'favicon.png';
        } else {
            $favicon = $UPLOAD_URL_PATH . DIRECTORY_SEPARATOR . 'favicon.default.png';
        }

        $ui->assign('login_logo', $login_logo);
        $ui->assign('wallpaper', $wallpaper);
        $ui->assign('favicon', $favicon);

        $themes = [];
        $files = scandir('ui/themes/');
        foreach ($files as $file) {
            if (is_dir('ui/themes/' . $file) && !in_array($file, ['.', '..'])) {
                $themes[] = $file;
            }
        }

        $template_files = glob('ui/ui/customer/login-custom-*.tpl');
        $templates = [];

        foreach ($template_files as $file) {
            $parts = explode('-', basename($file, '.tpl'));
            $template_identifier = $parts[2] ?? 'unknown';
            $templates[] = [
                'filename' => basename($file),
                'value' => $template_identifier,
                'name' => str_replace('_', ' ', ucfirst($template_identifier))
            ];
        }

        $r = ORM::for_table('tbl_routers')->find_many();
        $ui->assign('r', $r);
        $php = rtrim((string)PHP_BINDIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'php';
        if (!is_executable($php)) { $php = 'php'; }
        if (empty($config['api_key'])) {
            $config['api_key'] = sha1(uniqid(rand(), true));
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'api_key')->find_one();
            if ($d) {
                $d->value = $config['api_key'];
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'api_key';
                $d->value = $config['api_key'];
                $d->save();
            }
        }
        if (empty($config['mikrotik_sms_command'])) {
            $config['mikrotik_sms_command'] = "/tool sms send";
        }
        $ui->assign('template_files', $templates);
        $ui->assign('_c', $config);
        $ui->assign('php', $php);
        $ui->assign('dir', str_replace('controllers', '', __DIR__));
        $ui->assign('themes', $themes);
        run_hook('view_app_settings'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/settings/app.tpl');
        break;

    case 'app-post':

        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/app'), 'e', 'You cannot perform this action in Demo mode');
        }

        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $csrf_token = _post('csrf_token');

        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/app'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $company = _post('CompanyName');
        $custom_tax_rate = filter_var(_post('custom_tax_rate'), FILTER_SANITIZE_SPECIAL_CHARS);
        if (preg_match('/[^0-9.]/', $custom_tax_rate)) {
            r2(getUrl('settings/app'), 'e', 'Special characters are not allowed in tax rate');
            die();
        }
        run_hook('save_settings'); #HOOK
        if (!empty($_FILES['logo']['name'])) {
            if (function_exists('imagecreatetruecolor')) {
                if (file_exists($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo.png'))
                    unlink($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo.png');
                File::resizeCropImage($_FILES['logo']['tmp_name'], $UPLOAD_PATH . DIRECTORY_SEPARATOR . 'logo.png', 1078, 200, 100);
                if (file_exists($_FILES['logo']['tmp_name']))
                    unlink($_FILES['logo']['tmp_name']);
            } else {
                r2(getUrl('settings/app'), 'e', 'PHP GD is not installed');
            }
        }
        if ($_POST['general'] && $company == '') {
            r2(getUrl('settings/app'), 'e', Lang::T('All field is required'));
        } else {
            if ($radius_enable) {
                try {
                    require_once $DEVICE_PATH . DIRECTORY_SEPARATOR . "Radius.php";
                    (new Radius())->getTableNas()->find_many();
                } catch (Exception $e) {
                    $ui->assign('csrf_token', Csrf::generateAndStoreToken());
                    $ui->assign("error_title", "RADIUS Error");
                    $ui->assign("error_message", "Radius table not found.<br><br>" .
                        $e->getMessage() .
                        "<br><br>Download <a href=\"https://raw.githubusercontent.com/hotspotbilling/phpnuxbill/Development/install/radius.sql\">here</a> or <a href=\"https://raw.githubusercontent.com/hotspotbilling/phpnuxbill/master/install/radius.sql\">here</a> and import it to database.<br><br>Check config.php for radius connection details");
                    $ui->display('admin/error.tpl');
                    die();
                }
            }
            // Save all settings including tax system
            $_POST['man_fields_email'] = isset($_POST['man_fields_email']) ? 'yes' : 'no';
            $_POST['man_fields_fname'] = isset($_POST['man_fields_fname']) ? 'yes' : 'no';
            $_POST['man_fields_address'] = isset($_POST['man_fields_address']) ? 'yes' : 'no';
            $_POST['man_fields_custom'] = isset($_POST['man_fields_custom']) ? 'yes' : 'no';
            $enable_session_timeout = isset($_POST['enable_session_timeout']) ? 1 : 0;
            $_POST['enable_session_timeout'] = $enable_session_timeout;
            $_POST['notification_reminder_1day'] = isset($_POST['notification_reminder_1day']) ? 'yes' : 'no';
            $_POST['notification_reminder_3days'] = isset($_POST['notification_reminder_3days']) ? 'yes' : 'no';
            $_POST['notification_reminder_7days'] = isset($_POST['notification_reminder_7days']) ? 'yes' : 'no';

            // hide dashboard
            $_POST['hide_mrc'] = _post('hide_mrc', 'no');
            $_POST['hide_tms'] = _post('hide_tms', 'no');
            $_POST['hide_al'] = _post('hide_al', 'no');
            $_POST['hide_uet'] = _post('hide_uet', 'no');
            $_POST['hide_vs'] = _post('hide_vs', 'no');
            $_POST['hide_pg'] = _post('hide_pg', 'no');
            $_POST['hide_aui'] = _post('hide_aui', 'no');

            // Login page post
            $login_page_title = _post('login_page_head');
            $login_page_description = _post('login_page_description');
            $login_Page_template = _post('login_Page_template');
            $login_page_type = _post('login_page_type');
            $csrf_token = _post('csrf_token');

            if (!Csrf::check($csrf_token)) {
                r2(getUrl('settings/app'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
            }

            if ($login_page_type == 'custom' && (empty($login_Page_template) || empty($login_page_title) || empty($login_page_description))) {
                r2(getUrl('settings/app'), 'e', 'Please fill all required fields');
                return;
            }

            if (strlen($login_page_title) > 25) {
                r2(getUrl('settings/app'), 'e', 'Login page title must not exceed 25 characters');
                return;
            }
            if (strlen($login_page_description) > 100) {
                r2(getUrl('settings/app'), 'e', 'Login page description must not exceed 50 characters');
                return;
            }

            $image_paths = [];
            $allowed_types = ['image/jpeg', 'image/png'];

            if ($_FILES['login_page_favicon']['name'] != '') {
                $favicon_type = $_FILES['login_page_favicon']['type'];
                if (in_array($favicon_type, $allowed_types) && preg_match('/\.(jpg|jpeg|png)$/i', $_FILES['login_page_favicon']['name'])) {
                    $extension = pathinfo($_FILES['login_page_favicon']['name'], PATHINFO_EXTENSION);
                    $favicon_path = $UPLOAD_PATH . DIRECTORY_SEPARATOR . uniqid('favicon_') . '.' . $extension;
                    File::resizeCropImage($_FILES['login_page_favicon']['tmp_name'], $favicon_path, 16, 16, 100);
                    $_POST['login_page_favicon'] = basename($favicon_path); // Save dynamic file name
                    if (file_exists($_FILES['login_page_favicon']['tmp_name']))
                        unlink($_FILES['login_page_favicon']['tmp_name']);
                } else {
                    r2(getUrl('settings/app'), 'e', 'Favicon must be a JPG, JPEG, or PNG image.');
                }
            }

            if ($_FILES['login_page_wallpaper']['name'] != '') {
                $wallpaper_type = $_FILES['login_page_wallpaper']['type'];
                if (in_array($wallpaper_type, $allowed_types) && preg_match('/\.(jpg|jpeg|png)$/i', $_FILES['login_page_wallpaper']['name'])) {
                    $extension = pathinfo($_FILES['login_page_wallpaper']['name'], PATHINFO_EXTENSION);
                    $wallpaper_path = $UPLOAD_PATH . DIRECTORY_SEPARATOR . uniqid('wallpaper_') . '.' . $extension;
                    File::resizeCropImage($_FILES['login_page_wallpaper']['tmp_name'], $wallpaper_path, 1920, 1080, 100);
                    $_POST['login_page_wallpaper'] = basename($wallpaper_path); // Save dynamic file name
                    if (file_exists($_FILES['login_page_wallpaper']['tmp_name']))
                        unlink($_FILES['login_page_wallpaper']['tmp_name']);
                } else {
                    r2(getUrl('settings/app'), 'e', 'Wallpaper must be a JPG, JPEG, or PNG image.');
                }
            }

            if ($_FILES['login_page_logo']['name'] != '') {
                $logo_type = $_FILES['login_page_logo']['type'];
                if (in_array($logo_type, $allowed_types) && preg_match('/\.(jpg|jpeg|png)$/i', $_FILES['login_page_logo']['name'])) {
                    $extension = pathinfo($_FILES['login_page_logo']['name'], PATHINFO_EXTENSION);
                    $logo_path = $UPLOAD_PATH . DIRECTORY_SEPARATOR . uniqid('logo_') . '.' . $extension;
                    File::resizeCropImage($_FILES['login_page_logo']['tmp_name'], $logo_path, 300, 60, 100);
                    $_POST['login_page_logo'] = basename($logo_path); // Save dynamic file name
                    if (file_exists($_FILES['login_page_logo']['tmp_name']))
                        unlink($_FILES['login_page_logo']['tmp_name']);
                } else {
                    r2(getUrl('settings/app'), 'e', 'Logo must be a JPG, JPEG, or PNG image.');
                }
            }
            foreach ($_POST as $key => $value) {
                $d = ORM::for_table('tbl_appconfig')->where('setting', $key)->find_one();
                if ($d) {
                    $d->value = $value;
                    $d->save();
                } else {
                    $d = ORM::for_table('tbl_appconfig')->create();
                    $d->setting = $key;
                    $d->value = $value;
                    $d->save();
                }
            }
            _log('[' . $admin['username'] . ']: ' . Lang::T('Settings Saved Successfully'), $admin['user_type'], $admin['id']);

            r2(getUrl('settings/app'), 's', Lang::T('Settings Saved Successfully'));
        }
        break;

    case 'localisation':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $folders = [];
        $files = scandir('system/lan/');
        foreach ($files as $file) {
            if (is_file('system/lan/' . $file) && !in_array($file, ['index.html', 'country.json', '.DS_Store'])) {
                $file = str_replace(".json", "", $file);
                $folders[$file] = '';
            }
        }
        $ui->assign('lani', $folders);
        $lans = Lang::getIsoLang();
        foreach ($lans as $lan => $val) {
            if (isset($folders[$lan])) {
                unset($lans[$lan]);
            }
        }
        $ui->assign('lan', $lans);
        $timezonelist = Timezone::timezoneList();
        $ui->assign('tlist', $timezonelist);
        $ui->assign('xjq', ' $("#tzone").select2(); ');
        run_hook('view_localisation'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/settings/localisation.tpl');
        break;

    case 'localisation-post':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/localisation'), 'e', 'You cannot perform this action in Demo mode');
        }
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/localisation'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $tzone = _post('tzone');
        $date_format = _post('date_format');
        $country_code_phone = _post('country_code_phone');
        $lan = _post('lan');
        run_hook('save_localisation'); #HOOK
        if ($tzone == '' or $date_format == '' or $lan == '') {
            r2(getUrl('settings/localisation'), 'e', Lang::T('All field is required'));
        } else {
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'timezone')->find_one();
            $d->value = $tzone;
            $d->save();

            $d = ORM::for_table('tbl_appconfig')->where('setting', 'date_format')->find_one();
            $d->value = $date_format;
            $d->save();

            $dec_point = $_POST['dec_point'];
            if (strlen($dec_point) == '1') {
                $d = ORM::for_table('tbl_appconfig')->where('setting', 'dec_point')->find_one();
                $d->value = $dec_point;
                $d->save();
            }

            $thousands_sep = $_POST['thousands_sep'];
            if (strlen($thousands_sep) == '1') {
                $d = ORM::for_table('tbl_appconfig')->where('setting', 'thousands_sep')->find_one();
                $d->value = $thousands_sep;
                $d->save();
            }

            $d = ORM::for_table('tbl_appconfig')->where('setting', 'country_code_phone')->find_one();
            if ($d) {
                $d->value = $country_code_phone;
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'country_code_phone';
                $d->value = $country_code_phone;
                $d->save();
            }

            $d = ORM::for_table('tbl_appconfig')->where('setting', 'radius_plan')->find_one();
            if ($d) {
                $d->value = _post('radius_plan');
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'radius_plan';
                $d->value = _post('radius_plan');
                $d->save();
            }
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'hotspot_plan')->find_one();
            if ($d) {
                $d->value = _post('hotspot_plan');
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'hotspot_plan';
                $d->value = _post('hotspot_plan');
                $d->save();
            }
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'pppoe_plan')->find_one();
            if ($d) {
                $d->value = _post('pppoe_plan');
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'pppoe_plan';
                $d->value = _post('pppoe_plan');
                $d->save();
            }
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'vpn_plan')->find_one();
            if ($d) {
                $d->value = _post('vpn_plan');
                $d->save();
            } else {
                $d = ORM::for_table('tbl_appconfig')->create();
                $d->setting = 'vpn_plan';
                $d->value = _post('vpn_plan');
                $d->save();
            }

            $currency_code = $_POST['currency_code'];
            $d = ORM::for_table('tbl_appconfig')->where('setting', 'currency_code')->find_one();
            $d->value = $currency_code;
            $d->save();

            $d = ORM::for_table('tbl_appconfig')->where('setting', 'language')->find_one();
            $d->value = $lan;
            $d->save();
            _log('[' . $admin['username'] . ']: ' . 'Settings Saved Successfully', $admin['user_type'], $admin['id']);
            r2(getUrl('settings/localisation'), 's', 'Settings Saved Successfully');
        }
        break;

    case 'users':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $search = _req('search');
        if ($search != '') {
            if ($admin['user_type'] == 'SuperAdmin') {
                $query = ORM::for_table('tbl_users')
                    ->where_like('username', '%' . $search . '%')
                    ->order_by_asc('id');
                $d = Paginator::findMany($query, ['search' => $search]);
            } else if ($admin['user_type'] == 'Admin') {
                $query = ORM::for_table('tbl_users')
                    ->where_like('username', '%' . $search . '%')->where_any_is([
                            ['user_type' => 'Report'],
                            ['user_type' => 'Agent'],
                            ['user_type' => 'Sales'],
                            ['id' => $admin['id']]
                        ])->order_by_asc('id');
                $d = Paginator::findMany($query, ['search' => $search]);
            } else {
                $query = ORM::for_table('tbl_users')
                    ->where_like('username', '%' . $search . '%')
                    ->where_any_is([
                        ['id' => $admin['id']],
                        ['root' => $admin['id']]
                    ])->order_by_asc('id');
                $d = Paginator::findMany($query, ['search' => $search]);
            }
        } else {
            if ($admin['user_type'] == 'SuperAdmin') {
                $query = ORM::for_table('tbl_users')->order_by_asc('id');
                $d = Paginator::findMany($query);
            } else if ($admin['user_type'] == 'Admin') {
                $query = ORM::for_table('tbl_users')->where_any_is([
                    ['user_type' => 'Report'],
                    ['user_type' => 'Agent'],
                    ['user_type' => 'Sales'],
                    ['id' => $admin['id']]
                ])->order_by_asc('id');
                $d = Paginator::findMany($query);
            } else {
                $query = ORM::for_table('tbl_users')
                    ->where_any_is([
                        ['id' => $admin['id']],
                        ['root' => $admin['id']]
                    ])->order_by_asc('id');
                $d = Paginator::findMany($query);
            }
        }
        $admins = [];
        foreach ($d as $k) {
            if (!empty($k['root'])) {
                $admins[] = $k['root'];
            }
        }
        if (count($admins) > 0) {
            $adms = ORM::for_table('tbl_users')->where_in('id', $admins)->findArray();
            unset($admins);
            foreach ($adms as $adm) {
                $admins[$adm['id']] = $adm['fullname'];
            }
        }
        $ui->assign('admins', $admins);
        $ui->assign('d', $d);
        $ui->assign('search', $search);
        run_hook('view_list_admin'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/admin/list.tpl');
        break;

    case 'users-add':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->assign('_title', Lang::T('Add User'));
        $ui->assign('agents', ORM::for_table('tbl_users')->where('user_type', 'Agent')->find_many());
        $ui->display('admin/admin/add.tpl');
        break;
    case 'users-view':
        $ui->assign('_title', Lang::T('Edit User'));
        $id = $routes['2'];
        if (empty($id)) {
            $id = $admin['id'];
        }
        //allow see himself
        if ($admin['id'] == $id) {
            $d = ORM::for_table('tbl_users')->where('id', $id)->find_array()[0];
        } else {
            if (in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
                // Super Admin can see anyone
                $d = ORM::for_table('tbl_users')->where('id', $id)->find_array()[0];
            } else if ($admin['user_type'] == 'Agent') {
                // Agent can see Sales
                $d = ORM::for_table('tbl_users')->where('root', $admin['id'])->where('user_type', 'Sales')->find_one($id);
            }
        }
        if ($d) {
            run_hook('view_edit_admin'); #HOOK
            if ($d['user_type'] == 'Sales') {
                $ui->assign('agent', ORM::for_table('tbl_users')->where('id', $d['root'])->find_array()[0]);
            }
            $ui->assign('d', $d);
            $ui->assign('_title', $d['username']);
            $csrf_token = Csrf::generateAndStoreToken();
            $ui->assign('csrf_token', $csrf_token);
            $ui->display('admin/admin/view.tpl');
        } else {
            r2(getUrl('settings/users'), 'e', Lang::T('Account Not Found'));
        }
        break;
    case 'users-edit':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $ui->assign('_title', Lang::T('Edit User'));
        $id = $routes['2'];
        if (empty($id)) {
            $id = $admin['id'];
        }
        if ($admin['id'] == $id) {
            $d = ORM::for_table('tbl_users')->find_one($id);
        } else {
            if ($admin['user_type'] == 'SuperAdmin') {
                $d = ORM::for_table('tbl_users')->find_one($id);
                $ui->assign('agents', ORM::for_table('tbl_users')->where('user_type', 'Agent')->find_many());
            } else if ($admin['user_type'] == 'Admin') {
                $d = ORM::for_table('tbl_users')->where_any_is([
                    ['user_type' => 'Report'],
                    ['user_type' => 'Agent'],
                    ['user_type' => 'Sales']
                ])->find_one($id);
                $ui->assign('agents', ORM::for_table('tbl_users')->where('user_type', 'Agent')->find_many());
            } else {
                // Agent cannot move Sales to other Agent
                $ui->assign('agents', ORM::for_table('tbl_users')->where('id', $admin['id'])->find_many());
                $d = ORM::for_table('tbl_users')->where('root', $admin['id'])->where('user_type', 'Sales')->find_one($id);
            }
        }
        if ($d) {
            if (isset($routes['3']) && $routes['3'] == 'deletePhoto') {
                if ($d['photo'] != '' && strpos($d['photo'], 'default') === false) {
                    if (file_exists($UPLOAD_PATH . $d['photo']) && strpos($d['photo'], 'default') === false) {
                        unlink($UPLOAD_PATH . $d['photo']);
                        if (file_exists($UPLOAD_PATH . $d['photo'] . '.thumb.jpg')) {
                            unlink($UPLOAD_PATH . $d['photo'] . '.thumb.jpg');
                        }
                    }
                    $d->photo = '/admin.default.png';
                    $d->save();
                    $ui->assign('notify_t', 's');
                    $ui->assign('notify', 'You have successfully deleted the photo');
                } else {
                    $ui->assign('notify_t', 'e');
                    $ui->assign('notify', 'No photo found to delete');
                }
            }
            $ui->assign('id', $id);
            $ui->assign('d', $d);
            run_hook('view_edit_admin'); #HOOK
            $csrf_token = Csrf::generateAndStoreToken();
            $ui->assign('csrf_token', $csrf_token);
            $ui->display('admin/admin/edit.tpl');
        } else {
            r2(getUrl('settings/users'), 'e', Lang::T('Account Not Found'));
        }
        break;

    case 'users-delete':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/users'), 'e', 'You cannot perform this action in Demo mode');
        }
        $id = $routes['2'];
        if (($admin['id']) == $id) {
            r2(getUrl('settings/users'), 'e', 'Sorry You can\'t delete yourself');
        }
        $d = ORM::for_table('tbl_users')->find_one($id);
        if ($d) {
            run_hook('delete_admin'); #HOOK
            $d->delete();
            r2(getUrl('settings/users'), 's', Lang::T('User deleted Successfully'));
        } else {
            r2(getUrl('settings/users'), 'e', Lang::T('Account Not Found'));
        }
        break;

    case 'users-post':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/users-add'), 'e', 'You cannot perform this action in Demo mode');
        }
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/users-add'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $username = _post('username');
        $fullname = _post('fullname');
        $password = _post('password');
        $user_type = _post('user_type');
        $allowedUserTypes = $admin['user_type'] === 'SuperAdmin'
            ? ['Report', 'Agent', 'Sales', 'Admin', 'SuperAdmin']
            : ($admin['user_type'] === 'Admin' ? ['Report', 'Agent', 'Sales'] : ['Sales']);
        if (!in_array($user_type, $allowedUserTypes, true)) {
            r2(getUrl('settings/users-add'), 'e', 'You are not allowed to create this user role.');
        }
        $phone = _post('phone');
        $email = _post('email');
        $city = _post('city');
        $subdistrict = _post('subdistrict');
        $ward = _post('ward');
        $send_notif = _post('send_notif');
        $root = _post('root');
        $msg = '';
        if (Validator::Length($username, 45, 2) == false) {
            $msg .= Lang::T('Username should be between 3 to 45 characters') . '<br>';
        }
        if (Validator::Length($fullname, 45, 2) == false) {
            $msg .= Lang::T('Full Name should be between 3 to 45 characters') . '<br>';
        }
        if (!Validator::Length($password, 1000, 5)) {
            $msg .= Lang::T('Password should be minimum 6 characters') . '<br>';
        }

        $d = ORM::for_table('tbl_users')->where('username', $username)->find_one();
        if ($d) {
            $msg .= Lang::T('Account already axist') . '<br>';
        }
        $date_now = date("Y-m-d H:i:s");
        run_hook('add_admin'); #HOOK
        if ($msg == '') {
            $passwordC = Password::_crypt($password);
            $d = ORM::for_table('tbl_users')->create();
            $d->username = $username;
            $d->fullname = $fullname;
            $d->password = $passwordC;
            $d->user_type = $user_type;
            $d->phone = $phone;
            $d->email = $email;
            $d->city = $city;
            $d->subdistrict = $subdistrict;
            $d->ward = $ward;
            $d->status = 'Active';
            $d->creationdate = $date_now;
            if ($admin['user_type'] == 'Agent') {
                // Prevent hacking from form
                $d->root = $admin['id'];
            } else if ($user_type == 'Sales') {
                $d->root = $root;
            }
            $d->save();

            if ($send_notif == 'wa') {
                Message::sendWhatsapp(Lang::phoneFormat($phone), Lang::T('Hello, Your account has been created successfully.') . "\nUsername: $username\nPassword: $password\n\n" . $config['CompanyName']);
            } else if ($send_notif == 'sms') {
                Message::sendSMS($phone, Lang::T('Hello, Your account has been created successfully.') . "\nUsername: $username\nPassword: $password\n\n" . $config['CompanyName']);
            }

            _log('[' . $admin['username'] . ']: ' . "Created $user_type <b>$username</b>", $admin['user_type'], $admin['id']);
            r2(getUrl('settings/users'), 's', Lang::T('Account Created Successfully'));
        } else {
            r2(getUrl('settings/users-add'), 'e', $msg);
        }
        break;

    case 'users-edit-post':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/users-edit/'), 'e', 'You cannot perform this action in Demo mode');
        }
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/users-edit/'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $username = _post('username');
        $fullname = _post('fullname');
        $password = _post('password');
        $cpassword = _post('cpassword');
        $user_type = _post('user_type');
        $phone = _post('phone');
        $email = _post('email');
        $city = _post('city');
        $subdistrict = _post('subdistrict');
        $ward = _post('ward');
        $status = _post('status');
        $root = _post('root');
        $msg = '';
        if (Validator::Length($username, 45, 2) == false) {
            $msg .= Lang::T('Username should be between 3 to 45 characters') . '<br>';
        }
        if (Validator::Length($fullname, 45, 2) == false) {
            $msg .= Lang::T('Full Name should be between 3 to 45 characters') . '<br>';
        }
        if ($password != '') {
            if (!Validator::Length($password, 1000, 5)) {
                $msg .= Lang::T('Password should be minimum 6 characters') . '<br>';
            }
            if ($password != $cpassword) {
                $msg .= Lang::T('Passwords does not match') . '<br>';
            }
        }

        $id = _post('id');
        if ((int)$id !== (int)$admin['id']) {
            $allowedUserTypes = $admin['user_type'] === 'SuperAdmin'
                ? ['Report', 'Agent', 'Sales', 'Admin', 'SuperAdmin']
                : ($admin['user_type'] === 'Admin' ? ['Report', 'Agent', 'Sales'] : ['Sales']);
            if (!in_array($user_type, $allowedUserTypes, true)) {
                r2(getUrl('settings/users-edit/') . $id, 'e', 'You are not allowed to assign this user role.');
            }
        }
        if ($admin['id'] == $id) {
            $d = ORM::for_table('tbl_users')->find_one($id);
        } else {
            if ($admin['user_type'] == 'SuperAdmin') {
                $d = ORM::for_table('tbl_users')->find_one($id);
            } else if ($admin['user_type'] == 'Admin') {
                $d = ORM::for_table('tbl_users')->where_any_is([
                    ['user_type' => 'Report'],
                    ['user_type' => 'Agent'],
                    ['user_type' => 'Sales']
                ])->find_one($id);
            } else {
                $d = ORM::for_table('tbl_users')->where('root', $admin['id'])->where('user_type', 'Sales')->find_one($id);
            }
        }
        if (!$d) {
            $msg .= Lang::T('Data Not Found') . '<br>';
        }

        if ($d['username'] != $username) {
            $c = ORM::for_table('tbl_users')->where('username', $username)->find_one();
            if ($c) {
                $msg .= "<b>$username</b> " . Lang::T('Account already axist') . '<br>';
            }
        }
        run_hook('edit_admin'); #HOOK
        if ($msg == '') {
            if (!empty($_FILES['photo']['name']) && file_exists($_FILES['photo']['tmp_name'])) {
                if (function_exists('imagecreatetruecolor')) {
                    $hash = md5_file($_FILES['photo']['tmp_name']);
                    $subfolder = substr($hash, 0, 2);
                    $folder = $UPLOAD_PATH . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR;
                    if (!file_exists($folder)) {
                        mkdir($folder);
                    }
                    $folder = $UPLOAD_PATH . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR . $subfolder . DIRECTORY_SEPARATOR;
                    if (!file_exists($folder)) {
                        mkdir($folder);
                    }
                    $imgPath = $folder . $hash . '.jpg';
                    if (!file_exists($imgPath)) {
                        File::resizeCropImage($_FILES['photo']['tmp_name'], $imgPath, 1600, 1600, 100);
                    }
                    if (!file_exists($imgPath . '.thumb.jpg')) {
                        if (_post('faceDetect') == 'yes') {
                            try {
                                $detector = new svay\FaceDetector();
                                $detector->setTimeout(5000);
                                $detector->faceDetect($imgPath);
                                $detector->cropFaceToJpeg($imgPath . '.thumb.jpg', false);
                            } catch (Exception $e) {
                                File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                            } catch (Throwable $e) {
                                File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                            }
                        } else {
                            File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                        }
                    }
                    if (file_exists($imgPath)) {
                        if ($d['photo'] != '' && strpos($d['photo'], 'default') === false) {
                            if (file_exists($UPLOAD_PATH . $d['photo'])) {
                                unlink($UPLOAD_PATH . $d['photo']);
                                if (file_exists($UPLOAD_PATH . $d['photo'] . '.thumb.jpg')) {
                                    unlink($UPLOAD_PATH . $d['photo'] . '.thumb.jpg');
                                }
                            }
                        }
                        $d->photo = '/photos/' . $subfolder . '/' . $hash . '.jpg';
                    }
                    if (file_exists($_FILES['photo']['tmp_name']))
                        unlink($_FILES['photo']['tmp_name']);
                } else {
                    r2(getUrl('settings/app'), 'e', 'PHP GD is not installed');
                }
            }

            $d->username = $username;
            if ($password != '') {
                $password = Password::_crypt($password);
                $d->password = $password;
            }

            $d->fullname = $fullname;
            if (($admin['id']) != $id) {
                $user_type = _post('user_type');
                $d->user_type = $user_type;
            }
            $d->phone = $phone;
            $d->email = $email;
            $d->city = $city;
            $d->subdistrict = $subdistrict;
            $d->ward = $ward;
            if (isset($_POST['status'])) {
                $d->status = $status;
            }

            if ($admin['user_type'] == 'Agent') {
                // Prevent hacking from form
                $d->root = $admin['id'];
            } else if ($user_type == 'Sales') {
                $d->root = $root;
            }

            $d->save();

            _log('[' . $admin['username'] . ']: $username ' . Lang::T('User Updated Successfully'), $admin['user_type'], $admin['id']);
            r2(getUrl('settings/users-view/') . $id, 's', 'User Updated Successfully');
        } else {
            r2(getUrl('settings/users-edit/') . $id, 'e', $msg);
        }
        break;

    case 'change-password':
        run_hook('view_change_password'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/change-password.tpl');
        break;

    case 'change-password-post':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/change-password'), 'e', 'You cannot perform this action in Demo mode');
        }
        $password = _post('password');
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/change-password'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        if ($password != '') {
            $d = ORM::for_table('tbl_users')->where('username', $admin['username'])->find_one();
            run_hook('change_password'); #HOOK
            if ($d) {
                $d_pass = $d['password'];
                if (Password::_verify($password, $d_pass) == true) {
                    $npass = _post('npass');
                    $cnpass = _post('cnpass');
                    if (!Validator::Length($npass, 15, 5)) {
                        r2(getUrl('settings/change-password'), 'e', 'New Password must be 6 to 14 character');
                    }
                    if ($npass != $cnpass) {
                        r2(getUrl('settings/change-password'), 'e', 'Both Password should be same');
                    }

                    $npass = Password::_crypt($npass);
                    $d->password = $npass;
                    $d->save();

                    _msglog('s', Lang::T('Password changed successfully, Please login again'));
                    _log('[' . $admin['username'] . ']: Password changed successfully', $admin['user_type'], $admin['id']);

                    r2(getUrl('admin'));
                } else {
                    r2(getUrl('settings/change-password'), 'e', Lang::T('Incorrect Current Password'));
                }
            } else {
                r2(getUrl('settings/change-password'), 'e', Lang::T('Incorrect Current Password'));
            }
        } else {
            r2(getUrl('settings/change-password'), 'e', Lang::T('Incorrect Current Password'));
        }
        break;

    case 'notifications':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        run_hook('view_notifications'); #HOOK
        if (file_exists($UPLOAD_PATH . DIRECTORY_SEPARATOR . "notifications.json")) {
            $ui->assign('_json', json_decode(file_get_contents($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'notifications.json'), true));
        } else {
            $ui->assign('_json', json_decode(file_get_contents($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'notifications.default.json'), true));
        }

        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->assign('_default', json_decode(file_get_contents($UPLOAD_PATH . DIRECTORY_SEPARATOR . 'notifications.default.json'), true));
        $ui->display('admin/settings/notifications.tpl');
        break;
    case 'notifications-post':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/notifications'), 'e', 'You cannot perform this action in Demo mode');
        }
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/notifications'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        file_put_contents($UPLOAD_PATH . "/notifications.json", json_encode($_POST));
        r2(getUrl('settings/notifications'), 's', Lang::T('Settings Saved Successfully'));
        break;
    case 'dbstatus':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }

        $dbc = new mysqli($db_host, $db_user, $db_pass, $db_name);
        if ($result = $dbc->query('SHOW TABLE STATUS')) {
            $tables = array();
            while ($row = $result->fetch_array()) {
                $tables[$row['Name']]['rows'] = ORM::for_table($row["Name"])->count();
                $tables[$row['Name']]['name'] = $row["Name"];
            }
            $ui->assign('tables', $tables);
            run_hook('view_database'); #HOOK
            $ui->display('admin/settings/dbstatus.tpl');
        }
        break;

    case 'dbbackup':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/dbstatus'), 'e', 'You cannot perform this action in Demo mode');
        }
        if (!in_array($admin['user_type'], ['SuperAdmin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $tables = $_POST['tables'];
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Content-Type: application/force-download');
        header('Content-Type: application/octet-stream');
        header('Content-Type: application/download');
        header('Content-Disposition: attachment;filename="phpnuxbill_' . count($tables) . '_tables_' . date('Y-m-d_H_i') . '.json"');
        header('Content-Transfer-Encoding: binary');
        $array = [];
        foreach ($tables as $table) {
            $array[$table] = ORM::for_table($table)->find_array();
        }
        echo json_encode($array);
        break;
    case 'dbrestore':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/dbstatus'), 'e', 'You cannot perform this action in Demo mode');
        }
        if (!in_array($admin['user_type'], ['SuperAdmin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        if (file_exists($_FILES['json']['tmp_name'])) {
            $suc = 0;
            $fal = 0;
            $json = json_decode(file_get_contents($_FILES['json']['tmp_name']), true);
            try {
                ORM::raw_execute("SET FOREIGN_KEY_CHECKS=0;");
            } catch (Throwable $e) {
            } catch (Exception $e) {
            }
            try {
                ORM::raw_execute("SET GLOBAL FOREIGN_KEY_CHECKS=0;");
            } catch (Throwable $e) {
            } catch (Exception $e) {
            }
            foreach ($json as $table => $records) {
                ORM::raw_execute("TRUNCATE $table;");
                foreach ($records as $rec) {
                    try {
                        $t = ORM::for_table($table)->create();
                        foreach ($rec as $k => $v) {
                            $t->set($k, $v);
                        }
                        if ($t->save()) {
                            $suc++;
                        } else {
                            $fal++;
                        }
                    } catch (Throwable $e) {
                        $fal++;
                    } catch (Exception $e) {
                        $fal++;
                    }
                }
            }
            try {
                ORM::raw_execute("SET FOREIGN_KEY_CHECKS=1;");
            } catch (Throwable $e) {
            } catch (Exception $e) {
            }
            try {
                ORM::raw_execute("SET GLOBAL FOREIGN_KEY_CHECKS=1;");
            } catch (Throwable $e) {
            } catch (Exception $e) {
            }
            if (file_exists($_FILES['json']['tmp_name']))
                unlink($_FILES['json']['tmp_name']);
            r2(getUrl('settings/dbstatus'), 's', "Restored $suc success $fal failed");
        } else {
            r2(getUrl('settings/dbstatus'), 'e', 'Upload failed');
        }
        break;
    case 'language':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        run_hook('view_add_language'); #HOOK
        if (file_exists($lan_file)) {
            $ui->assign('langs', json_decode(file_get_contents($lan_file), true));
        } else {
            $ui->assign('langs', []);
        }
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/settings/language-add.tpl');
        break;

    case 'lang-post':
        if ($_app_stage == 'Demo') {
            r2(getUrl('settings/dbstatus'), 'e', 'You cannot perform this action in Demo mode');
        }
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('settings/language'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        file_put_contents($lan_file, json_encode($_POST, JSON_PRETTY_PRINT));
        r2(getUrl('settings/language'), 's', Lang::T('Translation saved Successfully'));
        break;

    case 'maintenance':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
            exit;
        }

        if (_post('save') == 'save') {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/maintenance'), 'e', 'You cannot perform this action in Demo mode');
            }
            $csrf_token = _post('csrf_token');
            if (!Csrf::check($csrf_token)) {
                r2(getUrl('settings/maintenance'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
            }
            $status = isset($_POST['maintenance_mode']) ? 1 : 0; // Checkbox returns 1 if checked, otherwise 0
            $force_logout = isset($_POST['maintenance_mode_logout']) ? 1 : 0; // Checkbox returns 1 if checked, otherwise 0
            $date = isset($_POST['maintenance_date']) ? $_POST['maintenance_date'] : null;

            $settings = [
                'maintenance_mode' => $status,
                'maintenance_mode_logout' => $force_logout,
                'maintenance_date' => $date
            ];

            foreach ($settings as $key => $value) {
                $d = ORM::for_table('tbl_appconfig')->where('setting', $key)->find_one();
                if ($d) {
                    $d->value = $value;
                    $d->save();
                } else {
                    $d = ORM::for_table('tbl_appconfig')->create();
                    $d->setting = $key;
                    $d->value = $value;
                    $d->save();
                }
            }

            r2(getUrl('settings/maintenance'), 's', Lang::T('Settings Saved Successfully'));
        }
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->assign('_c', $config);
        $ui->assign('_title', Lang::T('Maintenance Mode Settings'));
        $ui->display('admin/settings/maintenance-mode.tpl');
        break;

    case 'miscellaneous':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
            exit;
        }
        if (_post('save') == 'save') {
            if ($_app_stage == 'Demo') {
                r2(getUrl('settings/miscellaneous'), 'e', 'You cannot perform this action in Demo mode');
            }
            $csrf_token = _post('csrf_token');
            if (!Csrf::check($csrf_token)) {
                r2(getUrl('settings/miscellaneous'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
            }
            foreach ($_POST as $key => $value) {
                $d = ORM::for_table('tbl_appconfig')->where('setting', $key)->find_one();
                if ($d) {
                    $d->value = $value;
                    $d->save();
                } else {
                    $d = ORM::for_table('tbl_appconfig')->create();
                    $d->setting = $key;
                    $d->value = $value;
                    $d->save();
                }
            }

            r2(getUrl('settings/miscellaneous'), 's', Lang::T('Settings Saved Successfully'));
        }
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->assign('_c', $config);
        $ui->assign('_title', Lang::T('Miscellaneous Settings'));
        $ui->display('admin/settings/miscellaneous.tpl');
        break;

    case 'reseller-permissions':
        if ($_SERVER['REQUEST_METHOD']==='POST' && (!class_exists('ResellerAudit') || !ResellerAudit::schemaReady())) r2(getUrl('settings/reseller-permissions'),'e','Reseller audit migration is required before changing reseller permissions.');
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
            _alert('You do not have permission to access reseller permissions.', 'danger', 'dashboard');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check(_post('csrf_token'))) r2(getUrl('settings/reseller-permissions'), 'e', 'Invalid or expired request token.');
            $settingsDb = ORM::get_db();
            try {
                $settingsDb->beginTransaction();
                $submittedGlobal = $_POST['global'] ?? [];
                if (!is_array($submittedGlobal)) throw new InvalidArgumentException('Invalid global settings payload.');
                $knownKeys = array_column(ResellerSettings::keys(), 'key');
                foreach (array_keys($submittedGlobal) as $submittedKey) {
                    $submittedValue = $submittedGlobal[$submittedKey];
                    if (!in_array((string)$submittedKey, $knownKeys, true) || !is_scalar($submittedValue) || (string)$submittedValue !== '1') {
                        throw new InvalidArgumentException('Invalid value submitted for a global reseller setting.');
                    }
                }
                $before = ResellerSettings::globalValues();
                $after = []; $changes = [];
                foreach (ResellerSettings::keys() as $setting) {
                    $key = $setting['key'];
                    $after[$key] = isset($submittedGlobal[$key]) && (string)$submittedGlobal[$key] === '1';
                    if ($before[$key] !== $after[$key]) {
                        $changes[$key] = ['old' => $before[$key], 'new' => $after[$key]];
                        ResellerSettings::saveGlobal($key, $after[$key], (int)$admin['id']);
                    }
                }
                if ($changes) {
                    $audit = $settingsDb->prepare('INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (NULL,?,?,?,NOW())');
                    $audit->execute([(int)$admin['id'], 'reseller.global_settings.updated', json_encode(['admin_username'=>(string)$admin['username'],'admin_id'=>(int)$admin['id'],'timestamp'=>date('Y-m-d H:i:s'),'ip'=>(string)($_SERVER['REMOTE_ADDR']??'Unknown'),'changes'=>$changes], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
                }
                $settingsDb->commit();
                ResellerSettings::invalidate();
                _log('Admin updated global reseller settings: '.implode(', ',array_keys($changes)));
                r2(getUrl('settings/reseller-permissions'), 's', 'Global Reseller Settings saved successfully.');
            } catch (Throwable $e) {
                if ($settingsDb->inTransaction()) $settingsDb->rollBack();
                ResellerSettings::invalidate();
                r2(getUrl('settings/reseller-permissions'), 'e', $e->getMessage());
            }
        }
        $ui->assign('reseller_setting_keys', ResellerSettings::keys());
        $ui->assign('reseller_setting_groups', ResellerSettings::groups());
        $ui->assign('reseller_global_values', ResellerSettings::globalValues());
        $ui->assign('csrf_token', Csrf::generateAndStoreToken());
        $ui->assign('_title', 'Global Reseller Settings');
        $ui->display('admin/settings/reseller-permissions.tpl');
        break;

    default:
        $ui->display('admin/404.tpl');
}
