<?php
/** Reseller Settings policies, safe defaults and dedicated audit trail. */
class ResellerSettings
{
    public static function sections(): array
    {
        return ['profile'=>'Profile','payment'=>'Payment','sms_gateway'=>'SMS Gateway','android_device'=>'Android Device','notifications'=>'Notifications','customer_defaults'=>'Customer Defaults','security'=>'Security','activity_log'=>'Activity Log'];
    }
    public static function globalPolicy(string $section): string
    {
        if (!isset(self::sections()[$section])) return 'disabled';
        $q=ORM::get_db()->prepare('SELECT access_mode FROM tbl_reseller_global_setting_policies WHERE section_key=? LIMIT 1');
        $q->execute([$section]);$mode=$q->fetchColumn();
        return in_array($mode,['enabled','read_only','disabled'],true)?$mode:'enabled';
    }
    public static function globalPolicies(): array
    {
        $out=array_fill_keys(array_keys(self::sections()),'enabled');
        $q=ORM::get_db()->query('SELECT section_key,access_mode FROM tbl_reseller_global_setting_policies');
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset($out[$r['section_key']])&&in_array($r['access_mode'],['enabled','read_only','disabled'],true))$out[$r['section_key']]=$r['access_mode'];
        return $out;
    }
    public static function policy(int $rid, string $section): string
    {
        if (!isset(self::sections()[$section])) return 'disabled';
        $q=ORM::get_db()->prepare('SELECT access_mode FROM tbl_reseller_setting_policies WHERE reseller_id=? AND section_key=? LIMIT 1');
        $q->execute([$rid,$section]);$mode=$q->fetchColumn();
        return in_array($mode,['enabled','read_only','disabled'],true)?$mode:self::globalPolicy($section);
    }
    public static function canView(int $rid,string $section): bool { return self::policy($rid,$section)!=='disabled'; }
    public static function canEdit(int $rid,string $section): bool { return self::policy($rid,$section)==='enabled'; }
    public static function policies(int $rid): array
    {
        $out=self::globalPolicies();
        $q=ORM::get_db()->prepare('SELECT section_key,access_mode FROM tbl_reseller_setting_policies WHERE reseller_id=?');$q->execute([$rid]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset($out[$r['section_key']])&&in_array($r['access_mode'],['enabled','read_only','disabled'],true))$out[$r['section_key']]=$r['access_mode'];
        return $out;
    }
    public static function overrides(int $rid): array
    {
        $out=array_fill_keys(array_keys(self::sections()),'inherit');
        $q=ORM::get_db()->prepare('SELECT section_key,access_mode FROM tbl_reseller_setting_policies WHERE reseller_id=?');$q->execute([$rid]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset($out[$r['section_key']])&&in_array($r['access_mode'],['enabled','read_only','disabled'],true))$out[$r['section_key']]=$r['access_mode'];
        return $out;
    }
    public static function saveGlobalPolicies(int $actor,array $input): void
    {
        $db=ORM::get_db();$db->beginTransaction();
        try{
            foreach(self::sections() as $key=>$label){
                $mode=(string)($input[$key]??'enabled');
                if(!in_array($mode,['enabled','read_only','disabled'],true))throw new InvalidArgumentException('Invalid global permission for '.$label.'.');
                $old=self::globalPolicy($key);
                $q=$db->prepare('INSERT INTO tbl_reseller_global_setting_policies(section_key,access_mode,updated_by,created_at,updated_at) VALUES(?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE access_mode=VALUES(access_mode),updated_by=VALUES(updated_by),updated_at=NOW()');
                $q->execute([$key,$mode,$actor]);
                if($old!==$mode)self::audit(0,$actor,'admin','global_permissions',$key,['access_mode'=>$old],['access_mode'=>$mode]);
            }
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    public static function savePolicies(int $rid,int $actor,array $input): void
    {
        $db=ORM::get_db();$db->beginTransaction();
        try{
            foreach(self::sections() as $key=>$label){
                $mode=(string)($input[$key]??'inherit');
                if(!in_array($mode,['inherit','enabled','read_only','disabled'],true))throw new InvalidArgumentException('Invalid permission for '.$label.'.');
                $oldOverride=self::overrides($rid)[$key]??'inherit';
                $oldEffective=self::policy($rid,$key);
                if($mode==='inherit'){
                    $q=$db->prepare('DELETE FROM tbl_reseller_setting_policies WHERE reseller_id=? AND section_key=?');$q->execute([$rid,$key]);
                }else{
                    $q=$db->prepare('INSERT INTO tbl_reseller_setting_policies(reseller_id,section_key,access_mode,updated_by,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE access_mode=VALUES(access_mode),updated_by=VALUES(updated_by),updated_at=NOW()');
                    $q->execute([$rid,$key,$mode,$actor]);
                }
                $newEffective=self::policy($rid,$key);
                if($oldOverride!==$mode||$oldEffective!==$newEffective)self::audit($rid,$actor,'admin','permissions',$key,['override'=>$oldOverride,'effective'=>$oldEffective],['override'=>$mode,'effective'=>$newEffective]);
            }
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    public static function defaults(int $rid): array
    {
        $q=ORM::get_db()->prepare('SELECT * FROM tbl_reseller_customer_defaults WHERE reseller_id=? LIMIT 1');$q->execute([$rid]);$r=$q->fetch(PDO::FETCH_ASSOC);
        return $r?:['default_service_type'=>'PPPoE','default_gateway'=>'','welcome_sms'=>1,'welcome_whatsapp'=>0,'expiry_reminder'=>1];
    }
    public static function saveDefaults(int $rid,int $actor,array $in): void
    {
        $service=(string)($in['default_service_type']??'PPPoE');if(!in_array($service,['PPPoE','Hotspot','Others'],true))throw new InvalidArgumentException('Invalid default service type.');
        $gateway=(string)($in['default_gateway']??'');if($gateway!==''&&!in_array($gateway,array_keys(ResellerWallet::gateways()),true))throw new InvalidArgumentException('Invalid default payment gateway.');
        if($gateway!==''){$q=ORM::get_db()->prepare("SELECT COUNT(*) FROM tbl_reseller_gateway_configs WHERE reseller_id=? AND gateway=? AND is_enabled=1 AND receiver_number<>''");$q->execute([$rid,$gateway]);if(!(int)$q->fetchColumn())throw new InvalidArgumentException('The default payment gateway must have an enabled receiver account in Payment Settings.');}
        $before=self::defaults($rid);$after=['default_service_type'=>$service,'default_gateway'=>$gateway,'welcome_sms'=>!empty($in['welcome_sms'])?1:0,'welcome_whatsapp'=>!empty($in['welcome_whatsapp'])?1:0,'expiry_reminder'=>!empty($in['expiry_reminder'])?1:0];
        $q=ORM::get_db()->prepare('INSERT INTO tbl_reseller_customer_defaults(reseller_id,default_service_type,default_gateway,welcome_sms,welcome_whatsapp,expiry_reminder,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE default_service_type=VALUES(default_service_type),default_gateway=VALUES(default_gateway),welcome_sms=VALUES(welcome_sms),welcome_whatsapp=VALUES(welcome_whatsapp),expiry_reminder=VALUES(expiry_reminder),updated_by=VALUES(updated_by),updated_at=NOW()');
        $q->execute([$rid,$after['default_service_type'],$after['default_gateway'],$after['welcome_sms'],$after['welcome_whatsapp'],$after['expiry_reminder'],$actor]);self::audit($rid,$actor,'reseller','customer_defaults','updated',$before,$after);
    }
    public static function audit(int $rid,int $actor,string $role,string $section,string $action,$before=null,$after=null): void
    {
        $q=ORM::get_db()->prepare('INSERT INTO tbl_reseller_settings_audit(reseller_id,actor_user_id,actor_role,section_key,action,before_data,after_data,ip_address,user_agent,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())');
        $q->execute([$rid>0?$rid:null,$actor>0?$actor:null,substr($role,0,32),substr($section,0,64),substr($action,0,100),$before===null?null:json_encode($before,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$after===null?null:json_encode($after,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500)]);
    }
    public static function recentAudit(int $rid,int $limit=100): array
    {
        $limit=max(1,min(250,$limit));$q=ORM::get_db()->prepare('SELECT id,actor_user_id,actor_role,section_key,action,before_data,after_data,ip_address,created_at FROM tbl_reseller_settings_audit WHERE reseller_id=? ORDER BY id DESC LIMIT '.$limit);$q->execute([$rid]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
