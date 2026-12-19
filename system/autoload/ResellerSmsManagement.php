<?php
/** Central Admin-controlled SMS gateway, template permissions and audit helpers. */
final class ResellerSmsManagement
{
    public static function globalEnabled(): bool
    {
        try {
            $q=ORM::get_db()->prepare("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_global_enabled' LIMIT 1");
            $q->execute();$value=$q->fetchColumn();
            return $value===false ? true : (string)$value==='1';
        } catch(Throwable $e) { return false; }
    }


    public static function globalResellerAccessEnabled(): bool
    {
        try {
            $q=ORM::get_db()->prepare("SELECT value FROM tbl_appconfig WHERE setting='sms_gateway_allow_reseller_global' LIMIT 1");
            $q->execute();$value=$q->fetchColumn();
            return $value!==false && (string)$value==='1';
        } catch(Throwable $e) { return false; }
    }

    public static function config(int $resellerId): array
    {
        $defaults=['use_global_gateway'=>0,'allow_own_gateway'=>1,'allow_test_sms'=>0];
        if($resellerId<1)return $defaults;
        try {
            $q=ORM::get_db()->prepare('SELECT use_global_gateway,allow_own_gateway,allow_test_sms FROM tbl_reseller_sms_permissions WHERE reseller_id=? LIMIT 1');
            $q->execute([$resellerId]);$row=$q->fetch(PDO::FETCH_ASSOC);
            return is_array($row)?array_merge($defaults,array_map('intval',$row)):$defaults;
        } catch(Throwable $e) { return $defaults; }
    }

    public static function templateAllowed(int $resellerId,string $key): bool
    {
        if($resellerId<1 || !isset(ResellerNotificationTemplates::keys()[$key]))return false;
        try {
            $q=ORM::get_db()->prepare('SELECT allowed FROM tbl_reseller_sms_template_permissions WHERE reseller_id=? AND template_key=? LIMIT 1');
            $q->execute([$resellerId,$key]);$value=$q->fetchColumn();
            return $value===false || (int)$value===1;
        } catch(Throwable $e) { return false; }
    }

    public static function allowedTemplateKeys(int $resellerId): array
    {
        $allowed=[];
        foreach(array_keys(ResellerNotificationTemplates::keys()) as $key)if(self::templateAllowed($resellerId,$key))$allowed[$key]=true;
        return $allowed;
    }

    public static function claimIdempotency(string $key,string $phone,string $message): bool
    {
        $hash=hash('sha256',$key);$messageHash=hash('sha256',$message);
        $db=ORM::get_db();
        try{
            $q=$db->prepare("INSERT INTO tbl_sms_send_dedup(idempotency_key,recipient,message_hash,status,created_at) VALUES(?,?,?,'processing',NOW())");
            $q->execute([$hash,$phone,$messageHash]);return true;
        }catch(PDOException $e){
            if((string)$e->getCode()!=='23000')throw $e;
            $q=$db->prepare('SELECT recipient,message_hash FROM tbl_sms_send_dedup WHERE idempotency_key=? LIMIT 1');$q->execute([$hash]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row || !hash_equals((string)$row['recipient'],$phone) || !hash_equals((string)$row['message_hash'],$messageHash))throw new RuntimeException('SMS idempotency key was already used for a different message.');
            return false;
        }
    }

    public static function finishIdempotency(string $key,string $status): void
    {
        $q=ORM::get_db()->prepare('UPDATE tbl_sms_send_dedup SET status=?,updated_at=NOW() WHERE idempotency_key=?');
        $q->execute([$status,hash('sha256',$key)]);
    }

    public static function audit(string $event,string $actorType,int $actorId,?int $resellerId,array $details=[]): void
    {
        try {
            $actorType = in_array($actorType, ['admin', 'reseller', 'system'], true) ? $actorType : 'system';
            $q=ORM::get_db()->prepare('INSERT INTO tbl_sms_audit_logs(event_type,actor_type,actor_id,reseller_id,details,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())');
            $q->execute([substr($event,0,80),$actorType,$actorId,$resellerId,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),substr((string)($_SERVER['REMOTE_ADDR']??''),0,45)]);
        } catch(Throwable $e) { error_log('[SMS audit] '.$e->getMessage()); }
    }

    public static function saveAppConfig(string $key,string $value): void
    {
        $db=ORM::get_db();$q=$db->prepare('SELECT setting FROM tbl_appconfig WHERE setting=? LIMIT 1');$q->execute([$key]);$exists=$q->fetchColumn();
        if($exists!==false){$update=$db->prepare('UPDATE tbl_appconfig SET value=? WHERE setting=?');$update->execute([$value,$key]);}
        else{$insert=$db->prepare('INSERT INTO tbl_appconfig(setting,value) VALUES(?,?)');$insert->execute([$key,$value]);}
    }
}
