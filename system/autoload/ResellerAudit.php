<?php
/** Append-only, searchable audit trail for reseller administration. */
final class ResellerAudit
{
    private static ?bool $ready = null;
    private static function db(): PDO { return ORM::get_db(); }
    public static function schemaReady(): bool {
        if (self::$ready !== null) return self::$ready;
        try { $q=self::db()->query("SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tbl_reseller_audit_trail') + (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name IN ('trg_reseller_audit_no_update','trg_reseller_audit_no_delete'))"); return self::$ready=((int)$q->fetchColumn()===3); }
        catch(Throwable $e) { return self::$ready=false; }
    }
    private static function clean($value, string $key='') {
        if (preg_match('/password|passwd|otp|one.?time|secret|token|credential|api.?key|private.?key|authorization/i',$key)) return '[REDACTED]';
        if (is_array($value)) { $out=[]; foreach($value as $k=>$v) $out[$k]=self::clean($v,(string)$k); return $out; }
        if (is_object($value)) return '[OBJECT]';
        if (is_string($value)) return function_exists('mb_substr')?mb_substr($value,0,4000):substr($value,0,4000);
        if (is_scalar($value)||$value===null) return $value;
        return '[UNSUPPORTED]';
    }
    public static function snapshot(string $table, string $idColumn, int $id, array $fields): array {
        $allowed=['tbl_resellers'=>['id','user_id','name','reseller_code','customer_prefix','mobile','email','status','topup_bonus_percent','auto_approve_customers','allow_sms','allow_whatsapp','allow_email','notes'],'tbl_users'=>['id','username','fullname','email','phone','status','user_type'],'tbl_reseller_wallets'=>['reseller_id','balance','reserved_balance','status'],'tbl_reseller_packages'=>['id','reseller_id','plan_id','customer_price','base_cost','profit_type','profit_value','status','allow_package_change','expiry_policy'],'tbl_customers'=>['id','username','fullname','email','phonenumber','address','status','approval_status','balance','reseller_id','archived_at'],'tbl_reseller_security_settings'=>['reseller_id','two_fa_policy','allow_self_service','ip_restriction_enabled','allowed_ips','account_locked','lock_reason','lock_until'],'tbl_reseller_sms_permissions'=>['reseller_id','use_global_gateway','allow_own_gateway','allow_test_sms'],'tbl_reseller_sms_template_permissions'=>['reseller_id','template_key','allowed']];
        if (!isset($allowed[$table])||!in_array($idColumn,['id','reseller_id','user_id','plan_id'],true)) throw new InvalidArgumentException('Unsupported audit snapshot target.');
        $fields=array_values(array_intersect($fields,$allowed[$table])); if(!$fields)return [];
        $cols=implode(',',array_map(static fn($f)=>'`'.$f.'`',$fields));$q=self::db()->prepare("SELECT {$cols} FROM `{$table}` WHERE `{$idColumn}`=? LIMIT 1");$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?self::clean($row):[];
    }
    public static function paymentSnapshot(string $sourceType,int $sourceId): array {
        $tables=['reseller_topup'=>'tbl_reseller_topup_requests','reseller_customer_payment'=>'tbl_reseller_customer_payments'];$table=$tables[$sourceType]??null;if($sourceId<1)return [];
        if($sourceType==='core_gateway'){$q=self::db()->prepare('SELECT p.id,COALESCE(c.reseller_id,0) reseller_id,p.username,p.status,p.gateway,p.price,p.gateway_trx_id,p.trx_invoice FROM tbl_payment_gateway p LEFT JOIN tbl_customers c ON c.id=p.user_id OR (p.user_id=0 AND c.username=p.username) WHERE p.id=? LIMIT 1');$q->execute([$sourceId]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?self::clean($row):[];}
        if($sourceType==='sms_inbox'){$q=self::db()->prepare('SELECT i.id,d.reseller_id,i.payment_status status,i.device_id,i.local_id FROM tbl_sms_gateway_inbox i LEFT JOIN tbl_sms_gateway_devices d ON d.device_id=i.device_id WHERE i.id=? LIMIT 1');$q->execute([$sourceId]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?self::clean($row):[];}
        if(!$table)return []; $fields=$table==='tbl_reseller_topup_requests'?'id,reseller_id,status,amount,total_credit,gateway,ref_code,gateway_trxid,sender_phone':'id,reseller_id,customer_id,status,expected_amount,paid_amount,gateway,ref_code,gateway_trxid,sender_phone';
        $q=self::db()->prepare("SELECT {$fields} FROM `{$table}` WHERE id=? LIMIT 1");$q->execute([$sourceId]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?self::clean($row):[];
    }
    public static function commissionSnapshot(int $rid): array { $q=self::db()->prepare("SELECT COUNT(*) event_count,COALESCE(SUM(reseller_income),0) total_commission FROM tbl_profit_events WHERE owner_reseller_id=? AND status='earned' AND event_type IN ('wallet_topup_commission','admin_commission_adjustment')");$q->execute([$rid]);return $q->fetch(PDO::FETCH_ASSOC)?:[]; }
    public static function packageSnapshot(int $rid): array { $q=self::db()->prepare('SELECT rp.plan_id,p.name_plan,rp.customer_price,rp.base_cost,rp.profit_type,rp.profit_value,rp.status,rp.allow_package_change,rp.expiry_policy FROM tbl_reseller_packages rp LEFT JOIN tbl_plans p ON p.id=rp.plan_id WHERE rp.reseller_id=? ORDER BY rp.plan_id');$q->execute([$rid]);return self::clean($q->fetchAll(PDO::FETCH_ASSOC)); }
    public static function record(string $action, int $resellerId=0, $previous=null, $new=null, array $meta=[], ?array $actorOverride=null): void {
        if (!self::schemaReady()) throw new RuntimeException('Reseller audit migration is required; refusing to complete an unaudited action.');
        $actorId=(int)($actorOverride['id']??$GLOBALS['admin']['id']??$_SESSION['aid']??0);
        $actorUsername=(string)($actorOverride['username']??$GLOBALS['admin']['username']??'');
        if($actorUsername===''&&$actorId>0){$q=self::db()->prepare('SELECT username FROM tbl_users WHERE id=? LIMIT 1');$q->execute([$actorId]);$actorUsername=(string)$q->fetchColumn();}
        $actorType=(string)($actorOverride['type']??$GLOBALS['admin']['user_type']??'');if($actorType===''&&$actorId>0){$q=self::db()->prepare('SELECT user_type FROM tbl_users WHERE id=? LIMIT 1');$q->execute([$actorId]);$actorType=(string)$q->fetchColumn();}if(!in_array($actorType,['Admin','SuperAdmin','Agent'],true))$actorType='system';if($actorUsername==='')$actorUsername=$actorType==='system'?'system':'unknown';
        $ip=(string)($_SERVER['REMOTE_ADDR']??'');$trusted=array_filter(array_map('trim',explode(',',(string)getenv('TRUSTED_PROXY_IPS'))));
        if(in_array($ip,$trusted,true)){if(!empty($_SERVER['HTTP_CF_CONNECTING_IP'])&&filter_var($_SERVER['HTTP_CF_CONNECTING_IP'],FILTER_VALIDATE_IP))$ip=(string)$_SERVER['HTTP_CF_CONNECTING_IP'];elseif(!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){$candidate=trim(explode(',',(string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);if(filter_var($candidate,FILTER_VALIDATE_IP))$ip=$candidate;}}
        if(!filter_var($ip,FILTER_VALIDATE_IP))$ip='Unknown';
        $safeMeta=self::clean($meta);$prev=self::clean($previous??[]);$next=self::clean($new??[]);
        $q=self::db()->prepare('INSERT INTO tbl_reseller_audit_trail(reseller_id,actor_id,actor_username,actor_type,action,previous_value,new_value,meta,ip_address,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())');
        $q->execute([$resellerId>0?$resellerId:null,$actorId,$actorUsername,$actorType,(function_exists('mb_substr')?mb_substr($action,0,100):substr($action,0,100)),json_encode($prev,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),json_encode($next,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$safeMeta===[]?null:json_encode($safeMeta,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$ip]);
    }
}
