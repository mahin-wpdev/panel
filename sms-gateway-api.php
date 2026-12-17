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
function smsAuth(PDO $pdo, string $deviceId): array {
    $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) smsReply(401, ['success'=>false,'error'=>'Bearer token required']);
    $hash = hash('sha256', trim($m[1]));
    $q = $pdo->prepare('SELECT d.id,d.owner_type,d.reseller_id,d.installation_id,r.name AS reseller_name,r.status AS reseller_status FROM tbl_sms_gateway_devices d LEFT JOIN tbl_resellers r ON r.id=d.reseller_id WHERE d.device_id=? AND d.token_hash=? AND d.is_enabled=1 LIMIT 1');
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
    $u = $pdo->prepare('UPDATE tbl_sms_gateway_devices SET last_seen_at=NOW(), updated_at=NOW() WHERE id=?');
    $u->execute([(int)$device['id']]);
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
        smsAuth($pdo,$deviceId);
        $limit=max(1,min(20,(int)($_GET['limit']??20)));
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT id,recipient,message_content,source_type,reseller_id,status FROM tbl_sms_gateway_outbox WHERE device_id=? AND (status='queued' OR (status='leased' AND (lease_until IS NULL OR lease_until<=NOW())) OR status='failed') ORDER BY created_at ASC LIMIT ".$limit." FOR UPDATE");
        $q->execute([$deviceId]); $rows=$q->fetchAll();
        $lease=$pdo->prepare("UPDATE tbl_sms_gateway_outbox SET status='leased',attempts=attempts+1,lease_until=DATE_ADD(NOW(),INTERVAL 3 MINUTE),updated_at=NOW() WHERE id=? AND device_id=?");
        $messages=[];
        foreach($rows as $row) {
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
        // Sync Android's final status and response into the admin Message Log.
        $logStatus = $status === 'sent' ? 'Success' : ($status === 'failed' ? 'Error' : 'Submitted to SIM');
        $androidResponse = json_encode(['success'=>true,'status'=>$status], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $log = $pdo->prepare("UPDATE tbl_message_logs SET status=?, error_message=CONCAT('Outbox ID: ', ?, ' | Android response: ', ?) WHERE message_type='Android SIM SMS' AND error_message LIKE ? ORDER BY id DESC LIMIT 1");
        $log->execute([$logStatus,$id,$androidResponse,'%'.$id.'%']);
        smsReply(200,['success'=>true,'status'=>$status]);
    }
    smsReply(404,['success'=>false,'error'=>'Endpoint not found']);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction()) $pdo->rollBack();
    error_log('[JM SMS Gateway API] '.$e->getMessage());
    smsReply(500,['success'=>false,'error'=>'SMS gateway server error']);
}
