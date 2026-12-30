<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function smsReply(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function smsBody(): array {
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || $raw === '') return [];
    if (strlen($raw) > 262144) smsReply(413, ['success'=>false,'error'=>'Request body too large']);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) smsReply(400, ['success'=>false,'error'=>'Invalid JSON body']);
    return $decoded;
}
function smsNeedsPaymentBootstrap(PDO $pdo, array $messages): bool {
    foreach ($messages as $message) {
        $sender = trim((string)($message['sender'] ?? ''));
        if ($sender === '') continue;
        foreach (['bkash_personal', 'bkash_merchant', 'nagad', 'rocket'] as $method) {
            if (jm_sms_sender_is_expected($sender, jm_sms_expected_sender($method, $pdo))) return true;
        }
    }
    return false;
}
function smsCanDeliver(PDO $pdo,array $device,array $message): bool {
    try {
        $global=$pdo->prepare("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_global_enabled' LIMIT 1");$global->execute();
        if((string)$global->fetchColumn()==='0')return false;
        $source=(string)($message['source_type']??'admin');$resellerId=(int)($message['reseller_id']??0);
        if($source!=='reseller')return (string)($device['owner_type']??'admin')==='admin';
        if($resellerId<1)return false;
        $globalSettings=$pdo->prepare("SELECT enabled FROM tbl_reseller_global_settings WHERE setting_key=? LIMIT 1");
        foreach(['sms_management','customer_notification'] as $key){$globalSettings->execute([$key]);$enabled=$globalSettings->fetchColumn();if($enabled!==false && (int)$enabled!==1)return false;}
        $overrides=$pdo->prepare('SELECT enabled FROM tbl_reseller_setting_overrides WHERE reseller_id=? AND setting_key=? LIMIT 1');
        foreach(['sms_management','customer_notification'] as $key){$overrides->execute([$resellerId,$key]);$enabled=$overrides->fetchColumn();if($enabled!==false && (int)$enabled!==1)return false;}
        $permission=$pdo->prepare('SELECT use_global_gateway,allow_own_gateway FROM tbl_reseller_sms_permissions WHERE reseller_id=? LIMIT 1');
        $permission->execute([$resellerId]);$access=$permission->fetch();
        if(!$access)$access=['use_global_gateway'=>0,'allow_own_gateway'=>1];
        if((string)($device['owner_type']??'admin')==='reseller'){
            return (int)($device['reseller_id']??0)===$resellerId && (int)$access['allow_own_gateway']===1;
        }
        $globalAccess=$pdo->prepare("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_allow_reseller_global' LIMIT 1");$globalAccess->execute();
        return (string)$globalAccess->fetchColumn()==='1' && (int)$access['use_global_gateway']===1;
    } catch(Throwable $e) {
        error_log('[JM SMS Gateway API] SMS permission check failed: '.$e->getMessage());
        return false;
    }
}

function smsAuth(PDO $pdo, string $deviceId): array {
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) smsReply(401, ['success'=>false,'error'=>'Bearer token required']);
    $hash = hash('sha256', trim($m[1]));
    $q = $pdo->prepare('SELECT d.id,d.owner_type,d.reseller_id,d.installation_id,r.name AS reseller_name,r.status AS reseller_status FROM tbl_sms_gateway_devices d LEFT JOIN tbl_resellers r ON r.id=d.reseller_id WHERE d.device_id=? AND d.token_hash=? AND d.is_enabled=1 AND d.deleted_at IS NULL LIMIT 1');
    $q->execute([$deviceId,$hash]);
    $device = $q->fetch();
    if (!$device) smsReply(401, ['success'=>false,'error'=>'Invalid device credentials']);
    if (($device['owner_type'] ?? 'admin') === 'reseller' && (empty($device['reseller_id']) || ($device['reseller_status'] ?? '') !== 'active')) {
        smsReply(403, ['success'=>false,'error'=>'DEVICE_OWNER_INVALID']);
    }
    if (($device['owner_type'] ?? 'admin') === 'admin' && !empty($device['reseller_id'])) {
        smsReply(403, ['success'=>false,'error'=>'DEVICE_OWNER_INVALID']);
    }
    $installationId = trim((string)($_SERVER['HTTP_X_INSTALLATION_ID'] ?? ''));
    if ($installationId !== '') {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $installationId)) {
            smsReply(400, ['success'=>false,'error'=>'Invalid installation ID']);
        }
        if (!empty($device['installation_id']) && !hash_equals((string)$device['installation_id'], $installationId)) {
            smsReply(403, ['success'=>false,'error'=>'DEVICE_MISMATCH']);
        }
        if (empty($device['installation_id'])) {
            $bind = $pdo->prepare('UPDATE tbl_sms_gateway_devices SET installation_id=?,last_seen_at=NOW(),updated_at=NOW() WHERE id=? AND installation_id IS NULL');
            $bind->execute([$installationId,(int)$device['id']]);
            if ($bind->rowCount() !== 1) {
                $check = $pdo->prepare('SELECT installation_id FROM tbl_sms_gateway_devices WHERE id=?');
                $check->execute([(int)$device['id']]);
                $stored = (string)$check->fetchColumn();
                if (!hash_equals($stored, $installationId)) smsReply(403, ['success'=>false,'error'=>'DEVICE_MISMATCH']);
            }
            $device['installation_id'] = $installationId;
        }
    } elseif (!empty($device['installation_id'])) {
        smsReply(403, ['success'=>false,'error'=>'INSTALLATION_ID_REQUIRED']);
    }
    $reportedVersion = trim((string)($_SERVER['HTTP_X_APP_VERSION'] ?? ''));
    $reportedVersionCode = filter_var($_SERVER['HTTP_X_APP_VERSION_CODE'] ?? null, FILTER_VALIDATE_INT);
    if ($reportedVersion !== '' && strlen($reportedVersion) <= 32
        && preg_match('/^[0-9A-Za-z][0-9A-Za-z.+_-]{0,31}$/', $reportedVersion)
        && $reportedVersionCode !== false && $reportedVersionCode !== null
        && $reportedVersionCode > 0 && $reportedVersionCode <= 2147483647) {
        $u = $pdo->prepare('UPDATE tbl_sms_gateway_devices SET last_seen_at=NOW(), updated_at=NOW(), app_version=?, app_version_code=?, app_version_seen_at=NOW() WHERE id=?');
        $u->execute([$reportedVersion, $reportedVersionCode, (int)$device['id']]);
    } else {
        $u = $pdo->prepare('UPDATE tbl_sms_gateway_devices SET last_seen_at=NOW(), updated_at=NOW() WHERE id=?');
        $u->execute([(int)$device['id']]);
    }
    return $device;
}
try {
    require __DIR__ . '/config.php';
    $dsn = 'mysql:host='.$db_host.';dbname='.$db_name.($db_port !== '' ? ';port='.$db_port : '').';charset=utf8mb4';
    $pdo = new PDO($dsn,$db_user,$db_pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);

    require_once __DIR__ . '/system/mobile/sms-payment-ingest.php';

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $route = trim((string)($_GET['route'] ?? $_GET['path'] ?? ''),'/');
    $parts = $route === '' ? [] : explode('/',$route);

    if ($method==='GET' && ($parts[0]??'')==='handshake' && count($parts)===1) {
        $deviceId=trim((string)($_GET['device_id']??''));
        if ($deviceId==='') smsReply(400,['success'=>false,'error'=>'device_id is required']);
        $device=smsAuth($pdo,$deviceId);
        $pendingInbox=$pdo->prepare("SELECT sender FROM tbl_sms_gateway_inbox WHERE device_id=? AND payment_status='pending' ORDER BY created_at ASC LIMIT 25");
        $pendingInbox->execute([$deviceId]);
        if (smsNeedsPaymentBootstrap($pdo, $pendingInbox->fetchAll(PDO::FETCH_ASSOC))) {
            // Must be included from this top-level route scope so PHPNuxBill's
            // autoloader receives the global root path.
            require_once __DIR__ . '/init.php';
        }
        jm_sms_process_pending_inbox($pdo,$deviceId,$device,25);
        $q=$pdo->query("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_heartbeat_minutes' LIMIT 1");
        $minutes=max(1,min(1440,(int)($q->fetchColumn()?:10)));

        // Optional additive sender allowlist configured in tbl_appconfig.
        // Accept either JSON array or comma/newline-separated values.
        $senderSetting=$pdo->prepare("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_allowed_senders' LIMIT 1");
        $senderSetting->execute();
        $storedSenders=$senderSetting->fetchColumn();
        $rawSenders=$storedSenders === false ? '' : trim((string)$storedSenders);
        $decodedSenders=json_decode($rawSenders,true);
        $senderValues=is_array($decodedSenders) ? $decodedSenders : preg_split('/[,\r\n]+/', $rawSenders);
        $allowedSenders=[];
        foreach (['bkash_personal','bkash_merchant','nagad','rocket'] as $gateway) {
            $gatewayQuery=$pdo->prepare('SELECT value FROM tbl_appconfig WHERE setting=? LIMIT 1');
            $gatewayQuery->execute(['sms_gateway_'.$gateway.'_senders']);
            $gatewayValues=preg_split('/[,;\r\n]+/',(string)($gatewayQuery->fetchColumn()?:''))?:[];
            foreach($gatewayValues as $gatewaySender){$gatewaySender=trim($gatewaySender);if($gatewaySender!=='')$allowedSenders[$gatewaySender]=$gatewaySender;}
        }
        foreach ($senderValues as $sender) {
            if (!is_string($sender) && !is_numeric($sender)) continue;
            $sender=trim((string)$sender);
            if ($sender!=='' && strlen($sender)<=64) $allowedSenders[$sender]=$sender;
        }
        $q=$pdo->prepare("SELECT COUNT(*) FROM tbl_sms_gateway_outbox WHERE device_id=? AND (status='queued' OR (status='leased' AND (lease_until IS NULL OR lease_until<=NOW())) OR status='failed')");
        $q->execute([$deviceId]); $pending=(int)$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM tbl_sms_gateway_inbox WHERE device_id=?');
        $q->execute([$deviceId]); $incoming=(int)$q->fetchColumn();
        smsReply(200,['success'=>true,'server_time'=>date('c'),'heartbeat_interval_seconds'=>$minutes*60,'pending_outgoing'=>$pending,'incoming_count'=>$incoming,'allowed_senders'=>array_values($allowedSenders),'device_owner_type'=>(string)$device['owner_type'],'device_owner_label'=>((string)$device['owner_type']==='reseller'?'Reseller: '.(string)($device['reseller_name']?:'Assigned reseller'):'Admin')]);
    }

    if ($method==='POST' && ($parts[0]??'')==='manual-payment' && count($parts)===1) {
        $body=smsBody();
        $deviceId=trim((string)($body['device_id']??''));
        $paymentMethod=strtolower(trim((string)($body['payment_method']??'')));
        $content=trim((string)($body['message']??''));
        if($deviceId==='') smsReply(400,['success'=>false,'error'=>'device_id is required']);
        if(!in_array($paymentMethod,['bkash_personal','bkash_merchant','nagad'],true)) smsReply(422,['success'=>false,'error'=>'Unsupported payment method']);
        if($content==='' || strlen($content)>2048) smsReply(422,['success'=>false,'error'=>'Paste the complete provider SMS (maximum 2 KB)']);
        $device=smsAuth($pdo,$deviceId);
        $expected=jm_sms_expected_sender($paymentMethod,$pdo);
        if(!$expected) smsReply(422,['success'=>false,'error'=>'This payment gateway sender is not configured on the server']);
        $parsed=$paymentMethod==='bkash_personal'
            ? jm_sms_parse_send_money_bkash_personal($content)
            : jm_sms_parse_payment($content,$paymentMethod);
        if(!$parsed || trim((string)($parsed['username']??''))==='' || (float)($parsed['amount']??0)<=0) {
            smsReply(422,['success'=>false,'error'=>'SMS format or customer Reference is invalid. No wallet credit was made.']);
        }

        // Manual submissions share the same per-device lock and durable inbox/audit trail
        // as handset SMS, while the provider TrxID remains the global idempotency key.
        $lockName='sms_incoming_'.substr(hash('sha256',$deviceId),0,40);
        $lock=$pdo->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1) smsReply(429,['success'=>false,'error'=>'Device ingest is busy; retry shortly']);
        try {
            $count=$pdo->prepare('SELECT COUNT(*) FROM tbl_sms_gateway_inbox WHERE device_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)');
            $count->execute([$deviceId]);
            if(jm_sms_rate_limit_exceeded((int)$count->fetchColumn(),1)) smsReply(429,['success'=>false,'error'=>'Device incoming rate limit exceeded']);
            $next=$pdo->prepare('SELECT COALESCE(MAX(local_id),0)+1 FROM tbl_sms_gateway_inbox WHERE device_id=?');
            $next->execute([$deviceId]);$localId=max(1,(int)$next->fetchColumn());
            $receivedAt=(int)floor(microtime(true)*1000);
            $sender=$expected[0]; // Server-configured sender identity; never supplied by the app.
            $pdo->beginTransaction();
            $insert=$pdo->prepare("INSERT INTO tbl_sms_gateway_inbox(device_id,local_id,sender,message_content,received_at_ms,created_at,payment_status) VALUES(?,?,?,?,?,NOW(),'pending')");
            $insert->execute([$deviceId,$localId,$sender,$content,$receivedAt]);
            $audit=$pdo->prepare("INSERT INTO tbl_sms_gateway_payment_audit(device_id,local_id,outcome,created_at) VALUES(?,?,'pending',NOW())");
            $audit->execute([$deviceId,$localId]);
            $pdo->commit();
        } catch(Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        } finally {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lockName]);
        }

        if(smsNeedsPaymentBootstrap($pdo,[['sender'=>$sender]])) require_once __DIR__ . '/init.php';
        $metadata=[];
        $outcome=jm_sms_credit_payment($pdo,$deviceId,$localId,$sender,$content,$metadata,$device,$paymentMethod);
        $status=$pdo->prepare('UPDATE tbl_sms_gateway_inbox SET payment_status=?,payment_method=?,transaction_id=? WHERE device_id=? AND local_id=? AND received_at_ms=?');
        $status->execute([$outcome,$metadata['payment_method']??$paymentMethod,$metadata['transaction_id']??($parsed['trxid']??null),$deviceId,$localId,$receivedAt]);
        $auditUpdate=$pdo->prepare('UPDATE tbl_sms_gateway_payment_audit SET transaction_id=?,payment_method=?,outcome=?,updated_at=NOW() WHERE device_id=? AND local_id=?');
        $auditUpdate->execute([$metadata['transaction_id']??($parsed['trxid']??null),$metadata['payment_method']??$paymentMethod,$outcome,$deviceId,$localId]);

        $renewalStats=['renewed'=>0,'checked'=>0,'errors'=>0];
        $customerRenewed=false;$renewalInvoice=null;
        if($outcome==='credited' && !str_ends_with(strtolower((string)$parsed['username']),'.reseller')) {
            try {
                $reference=strtolower(trim((string)$parsed['username']));
                $customerLookup=$pdo->prepare("SELECT id FROM tbl_customers WHERE (LOWER(username)=? OR LOWER(pppoe_username)=?) AND archived_at IS NULL AND approval_status='approved' LIMIT 2");
                $customerLookup->execute([$reference,$reference]);$customerMatches=$customerLookup->fetchAll(PDO::FETCH_ASSOC);
                $targetCustomerId=count($customerMatches)===1?(int)$customerMatches[0]['id']:0;
                require_once __DIR__.'/system/autoload/CustomerAutoRenewal.php';
                $renewalStats=CustomerAutoRenewal::processCronRenewals(1000);
                if($targetCustomerId>0){
                    $bucket=intdiv(time(),300);
                    $renewalKey=substr(hash('sha256','cron-auto-renew:'.$targetCustomerId.':'.$bucket),0,32);
                    $renewedQuery=$pdo->prepare('SELECT invoice FROM tbl_transactions WHERE recharge_operation_key=? AND user_id=? LIMIT 1');
                    $renewedQuery->execute([$renewalKey,$targetCustomerId]);
                    $invoice=$renewedQuery->fetchColumn();
                    if($invoice!==false){$customerRenewed=true;$renewalInvoice=(string)$invoice;}
                }
            } catch(Throwable $renewalError) {
                error_log('[JM SMS manual payment renewal] '.$renewalError->getMessage());
                $renewalStats['errors']=1;
            }
        }
        // Send the wallet-credit notice only after the immediate Auto Renewal attempt.
        // This keeps the payment and recharge notifications aligned to the final persisted balance.
        if ($outcome==='credited' && !str_ends_with(strtolower((string)$parsed['username']),'.reseller')) {
            try {
                $reference=strtolower(trim((string)$parsed['username']));
                $customerLookup=$pdo->prepare("SELECT id FROM tbl_customers WHERE (LOWER(username)=? OR LOWER(pppoe_username)=?) AND archived_at IS NULL AND approval_status='approved' LIMIT 2");
                $customerLookup->execute([$reference,$reference]);$customerMatches=$customerLookup->fetchAll(PDO::FETCH_ASSOC);
                if (count($customerMatches)===1) {
                    $targetCustomerId=(int)$customerMatches[0]['id'];
                    $balanceQuery=$pdo->prepare('SELECT balance FROM tbl_customers WHERE id=? LIMIT 1');
                    $balanceQuery->execute([$targetCustomerId]);$finalBalance=(float)$balanceQuery->fetchColumn();
                    require_once __DIR__.'/system/autoload/CustomerEventNotifications.php';
                    CustomerEventNotifications::notify($targetCustomerId,'customer_wallet_credit_sms',[
                        'amount'=>number_format((float)$parsed['amount'],2,'.',''),
                        'balance'=>number_format($finalBalance,2,'.',''),
                        'operation'=>'credit'
                    ],'sms-wallet-credit-notice:'.$deviceId.':'.$localId);
                }
            } catch(Throwable $notificationError) {
                error_log('[JM SMS manual payment wallet notification] '.$notificationError->getMessage());
            }
        }
        try {
            $details=json_encode(['source'=>'manual_app','device_id'=>$deviceId,'local_id'=>$localId,'payment_method'=>$paymentMethod,
                'transaction_id'=>$metadata['transaction_id']??($parsed['trxid']??null),'outcome'=>$outcome,
                'amount'=>(float)$parsed['amount'],'reference'=>(string)$parsed['username'],'message_sha256'=>hash('sha256',$content)],JSON_UNESCAPED_SLASHES);
            $log=$pdo->prepare('INSERT INTO tbl_sms_audit_logs(event_type,actor_type,actor_id,reseller_id,details,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())');
            $log->execute(['sms.payment.manual.submit',(string)$device['owner_type'],(int)$device['id'],$device['reseller_id']?:null,$details,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45)]);
        } catch(Throwable $auditError) { error_log('[JM SMS manual payment audit] '.$auditError->getMessage()); }
        smsReply(200,['success'=>true,'outcome'=>$outcome,'payment_method'=>$paymentMethod,
            'transaction_id'=>$metadata['transaction_id']??($parsed['trxid']??null),'amount'=>(float)$parsed['amount'],
            'reference'=>(string)$parsed['username'],'customer_renewed'=>$customerRenewed,'renewal_invoice'=>$renewalInvoice,
            'renewal_errors'=>(int)($renewalStats['errors']??0)]);
    }

    if ($method==='POST' && ($parts[0]??'')==='incoming' && count($parts)===1) {
        $body=smsBody(); $deviceId=trim((string)($body['device_id']??''));
        if ($deviceId==='') smsReply(400,['success'=>false,'error'=>'device_id is required']);
        $device=smsAuth($pdo,$deviceId);
        $messages=$body['messages']??[];
        if (!is_array($messages)) smsReply(400,['success'=>false,'error'=>'messages must be an array']);

        $valid=[];
        $accepted=[];
        $exists=$pdo->prepare('SELECT id FROM tbl_sms_gateway_inbox WHERE device_id=? AND local_id=? AND received_at_ms=? LIMIT 1');
        foreach (array_slice($messages,0,100) as $message) {
            if (!is_array($message)) continue;
            $local=(int)($message['local_id']??0);
            $from=trim((string)($message['from']??''));
            $content=trim((string)($message['message']??''));
            $at=(int)($message['received_at']??0);
            if ($local<1 || $from==='' || $content==='' || $at<1) continue;
            if (strlen($content)>2048) smsReply(413,['success'=>false,'error'=>'SMS body exceeds 2 KB']);
            $accepted[]=$local;
            $exists->execute([$deviceId,$local,$at]);
            if (!$exists->fetchColumn()) {
                $valid[]=['local_id'=>$local,'sender'=>mb_substr($from,0,64),
                    'message'=>$content,'received_at'=>$at];
            }
        }

        // Serialize rate checks and inserts per authenticated device.
        $lockName='sms_incoming_'.substr(hash('sha256',$deviceId),0,40);
        $lock=$pdo->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn()!==1) smsReply(429,['success'=>false,'error'=>'Device ingest is busy; retry shortly']);

        $rateLimited=false;
        $toProcess=[];
        try {
            $count=$pdo->prepare('SELECT COUNT(*) FROM tbl_sms_gateway_inbox WHERE device_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)');
            $count->execute([$deviceId]);
            $recent=(int)$count->fetchColumn();
            $rateLimited=jm_sms_rate_limit_exceeded($recent,count($valid));
            if (!$rateLimited && $valid) {
                $pdo->beginTransaction();
                $insert=$pdo->prepare("INSERT INTO tbl_sms_gateway_inbox
                    (device_id,local_id,sender,message_content,received_at_ms,created_at,payment_status)
                    VALUES (?,?,?,?,?,NOW(),'pending')");
                $audit=$pdo->prepare("INSERT INTO tbl_sms_gateway_payment_audit
                    (device_id,local_id,outcome,created_at) VALUES (?,?, 'pending',NOW())
                    ON DUPLICATE KEY UPDATE updated_at=NOW()");
                foreach ($valid as $message) {
                    $insert->execute([$deviceId,$message['local_id'],$message['sender'],
                        $message['message'],$message['received_at']]);
                    if ($insert->rowCount()===1) {
                        $audit->execute([$deviceId,$message['local_id']]);
                        $toProcess[]=$message;
                    }
                }
                $pdo->commit();
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        } finally {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
        if ($rateLimited) smsReply(429,['success'=>false,'error'=>'Device incoming rate limit exceeded']);

        // The API opens its own PDO connection and does not load PHPNuxBill's
        // web bootstrap. Include it at this top-level route scope before any
        // verified payment handler runs; including it from inside a function
        // breaks the global class autoloader (notably File/ORM).
        if (smsNeedsPaymentBootstrap($pdo, $toProcess)) {
            require_once __DIR__ . '/init.php';
        }

        foreach ($toProcess as $message) {
            $metadata=[];
            $outcome=jm_sms_credit_payment($pdo,$deviceId,$message['local_id'],
                $message['sender'],$message['message'],$metadata,$device);
            $status=$pdo->prepare('UPDATE tbl_sms_gateway_inbox
                SET payment_status=?,payment_method=?,transaction_id=?
                WHERE device_id=? AND local_id=? AND received_at_ms=?');
            $status->execute([$outcome,$metadata['payment_method']??null,
                $metadata['transaction_id']??null,$deviceId,$message['local_id'],$message['received_at']]);
            $auditUpdate=$pdo->prepare('UPDATE tbl_sms_gateway_payment_audit
                SET transaction_id=?,payment_method=?,outcome=?,updated_at=NOW()
                WHERE device_id=? AND local_id=?');
            $auditUpdate->execute([$metadata['transaction_id']??null,
                $metadata['payment_method']??null,$outcome,$deviceId,$message['local_id']]);
        }

        smsReply(200,['success'=>true,'accepted_local_ids'=>array_values(array_unique($accepted))]);
    }

    if ($method==='GET' && ($parts[0]??'')==='outbox' && count($parts)===1) {
        $deviceId=trim((string)($_GET['device_id']??''));
        if($deviceId==='') smsReply(400,['success'=>false,'error'=>'device_id is required']);
        $device=smsAuth($pdo,$deviceId);
        $limit=max(1,min(20,(int)($_GET['limit']??20)));
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT id,recipient,message_content,source_type,reseller_id,status FROM tbl_sms_gateway_outbox WHERE device_id=? AND (status='queued' OR (status='leased' AND (lease_until IS NULL OR lease_until<=NOW())) OR status='failed') ORDER BY created_at ASC LIMIT ".$limit." FOR UPDATE");
        $q->execute([$deviceId]); $rows=$q->fetchAll();
        $lease=$pdo->prepare("UPDATE tbl_sms_gateway_outbox SET status='leased',attempts=attempts+1,lease_until=DATE_ADD(NOW(),INTERVAL 3 MINUTE),updated_at=NOW() WHERE id=? AND device_id=?");
        $messages=[];
        foreach($rows as $row) {
            if(!smsCanDeliver($pdo,$device,$row))continue;
            $lease->execute([$row['id'],$deviceId]);
            if($lease->rowCount()===1) $messages[]=['id'=>(string)$row['id'],'to'=>(string)$row['recipient'],'message'=>(string)$row['message_content']];
        }
        $pdo->commit();
        smsReply(200,['success'=>true,'messages'=>$messages]);
    }

    if ($method==='POST' && ($parts[0]??'')==='outbox' && count($parts)===3 && ($parts[2]??'')==='status') {
        $id=(string)$parts[1];
        if(!preg_match('/^[A-Za-z0-9_-]{1,64}$/',$id)) smsReply(400,['success'=>false,'error'=>'Invalid message id']);
        $body=smsBody(); $deviceId=trim((string)($body['device_id']??'')); $status=trim((string)($body['status']??''));
        if($deviceId===''||!in_array($status,['submitted_to_sim','sent','failed','manual_review'],true)) smsReply(400,['success'=>false,'error'=>'Invalid status payload']);
        smsAuth($pdo,$deviceId);
        if($status==='sent') $sql="UPDATE tbl_sms_gateway_outbox SET status='sent',sent_at=NOW(),lease_until=NULL,error_message=NULL,updated_at=NOW() WHERE id=? AND device_id=?";
        elseif($status==='failed') $sql="UPDATE tbl_sms_gateway_outbox SET status='failed',lease_until=NULL,error_message='Android reported SMS send failure',updated_at=NOW() WHERE id=? AND device_id=?";
        elseif($status==='manual_review') $sql="UPDATE tbl_sms_gateway_outbox SET status='manual_review',lease_until=NULL,error_message='Android send result is uncertain; manual reconciliation required',updated_at=NOW() WHERE id=? AND device_id=?";
        else $sql="UPDATE tbl_sms_gateway_outbox SET status='submitted_to_sim',lease_until=NULL,error_message=NULL,updated_at=NOW() WHERE id=? AND device_id=?";
        $q=$pdo->prepare($sql); $q->execute([$id,$deviceId]);
        if($q->rowCount()<1) {
            $check=$pdo->prepare('SELECT id FROM tbl_sms_gateway_outbox WHERE id=? AND device_id=? LIMIT 1');
            $check->execute([$id,$deviceId]);
            if(!$check->fetchColumn()) smsReply(404,['success'=>false,'error'=>'Outbox message not found']);
        }
        // Correlate delivery status by the exact outbox->message-log ID, never by a LIKE match.
        $outboxRow=$pdo->prepare('SELECT message_log_id,source_type,reseller_id,recipient FROM tbl_sms_gateway_outbox WHERE id=? AND device_id=? LIMIT 1');
        $outboxRow->execute([$id,$deviceId]);$outboxData=$outboxRow->fetch();
        $logStatus = $status === 'sent' ? 'Success' : ($status === 'failed' ? 'Error' : ($status==='manual_review'?'Manual Review':'Submitted to SIM'));
        $androidResponse = json_encode(['success'=>true,'status'=>$status], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if($outboxData && !empty($outboxData['message_log_id'])){
            $log=$pdo->prepare("UPDATE tbl_message_logs SET status=?,error_message=CONCAT('Android response: ',?) WHERE id=? AND source_type=? AND (reseller_id <=> ?)");
            $log->execute([$logStatus,$androidResponse,(int)$outboxData['message_log_id'],(string)$outboxData['source_type'],$outboxData['reseller_id']]);
        }
        try{
            $audit=$pdo->prepare('INSERT INTO tbl_sms_audit_logs(event_type,actor_type,actor_id,reseller_id,details,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())');
            $audit->execute(['sms.delivery.'.$status,'system',(int)$device['id'],$outboxData && !empty($outboxData['reseller_id'])?(int)$outboxData['reseller_id']:null,json_encode(['outbox_id'=>$id,'device_id'=>$deviceId,'recipient'=>$outboxData['recipient']??null,'status'=>$status],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(string)($_SERVER['REMOTE_ADDR']??'')]);
        }catch(Throwable $auditError){error_log('[JM SMS Gateway API] Delivery audit write failed: '.$auditError->getMessage());}
        smsReply(200,['success'=>true,'status'=>$status]);
    }
    smsReply(404,['success'=>false,'error'=>'Endpoint not found']);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction()) $pdo->rollBack();
    error_log('[JM SMS Gateway API] '.$e->getMessage());
    smsReply(500,['success'=>false,'error'=>'SMS gateway server error']);
}
