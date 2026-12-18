<?php
/** Owner-scoped SMS/WhatsApp notification templates with Admin fallback. */
class ResellerNotificationTemplates
{
    public static function keys(): array
    {
        return [
            'welcome_message'=>'Welcome message',
            'invoice_paid'=>'Payment invoice',
            'invoice_balance'=>'Wallet balance invoice',
            'expired'=>'Service expired',
            'reminder_7_day'=>'Expiry reminder (7 days)',
            'reminder_3_day'=>'Expiry reminder (3 days)',
            'reminder_1_day'=>'Expiry reminder (1 day)',
            'balance_send'=>'Customer balance sent',
            'balance_received'=>'Customer balance received',
        ];
    }

    public static function get(int $resellerId, string $key, string $channel='sms'): ?string
    {
        if (!isset(self::keys()[$key]) || !in_array($channel,['sms','whatsapp'],true)) return null;
        try {
            if ($resellerId>0 && strpos($key,'reminder_')===0) {
                $pref=ORM::get_db()->prepare('SELECT expiry_reminder FROM tbl_reseller_customer_defaults WHERE reseller_id=? LIMIT 1');
                $pref->execute([$resellerId]);$enabled=$pref->fetchColumn();
                if ($enabled!==false && !(int)$enabled) return null;
            }
            $q=ORM::get_db()->prepare('SELECT body,is_enabled FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=? LIMIT 1');
            if ($resellerId>0) {
                $q->execute([$resellerId,$key,$channel]);
                $own=$q->fetch(PDO::FETCH_ASSOC);
                if ($own) {
                    if (!(int)$own['is_enabled']) return null;
                    if (is_string($own['body']) && $own['body']!=='') return $own['body'];
                }
            }
            $q->execute([0,$key,$channel]);
            $row=$q->fetch(PDO::FETCH_ASSOC);
            return $row && (int)$row['is_enabled'] && (string)$row['body']!=='' ? $row['body'] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function listForOwner(int $ownerId): array
    {
        $values=[];
        foreach (array_keys(self::keys()) as $key) foreach (['sms','whatsapp'] as $channel) $values[$key][$channel]='';
        $q=ORM::get_db()->prepare('SELECT template_key,channel,body FROM tbl_reseller_notification_templates WHERE reseller_id=?');
        $q->execute([$ownerId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($values[$row['template_key']][$row['channel']])) $values[$row['template_key']][$row['channel']]=$row['body'];
        }
        return $values;
    }

    public static function modeForOwner(int $ownerId): array
    {
        $values=[];
        foreach(array_keys(self::keys()) as $key)foreach(['sms','whatsapp'] as $channel)$values[$key][$channel]='inherit';
        $q=ORM::get_db()->prepare('SELECT template_key,channel,is_enabled FROM tbl_reseller_notification_templates WHERE reseller_id=?');
        $q->execute([$ownerId]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if(isset($values[$row['template_key']][$row['channel']]))$values[$row['template_key']][$row['channel']] = !(int)$row['is_enabled'] ? 'disabled' : 'custom';
        return $values;
    }

    public static function replaceReceiverPlaceholders(string $message, ?int $resellerId): string
    {
        $gateways=['bkash_personal','bkash_merchant','nagad','rocket'];
        $db=ORM::get_db();
        foreach($gateways as $gateway){
            $receiver='';
            if($resellerId!==null && $resellerId>0){
                $q=$db->prepare('SELECT receiver_number FROM tbl_reseller_gateway_configs WHERE reseller_id=? AND gateway=? AND is_enabled=1 LIMIT 1');
                $q->execute([$resellerId,$gateway]);$receiver=(string)($q->fetchColumn()?:'');
            }else{
                $q=$db->prepare('SELECT receiver_number FROM tbl_autopayment_gateway_settings WHERE gateway=? AND is_enabled=1 LIMIT 1');
                $q->execute([$gateway]);$receiver=(string)($q->fetchColumn()?:'');
            }
            $placeholder='[['.$gateway.'_receiver]]';
            $message=str_replace($placeholder,$receiver,$message);
        }
        return $message;
    }

    public static function save(int $ownerId, int $actorId, array $templates, array $modes=[]): int
    {
        $db=ORM::get_db();$saved=0;
        $upsert=$db->prepare('INSERT INTO tbl_reseller_notification_templates(reseller_id,template_key,channel,body,is_enabled,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()');
        $delete=$db->prepare('DELETE FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=?');
        foreach(array_keys(self::keys()) as $key)foreach(['sms','whatsapp'] as $channel){
            $body=trim((string)($templates[$key][$channel]??''));$mode=(string)($modes[$key][$channel]??($body!==''?'custom':'inherit'));
            if(!in_array($mode,['inherit','custom','disabled'],true))throw new InvalidArgumentException('Invalid mode for '.$key.' '.$channel.'.');
            if(mb_strlen($body)>4000)throw new InvalidArgumentException('Template '.$key.' is too long.');
            if($mode==='inherit'){$delete->execute([$ownerId,$key,$channel]);continue;}
            if($mode==='custom'&&$body==='')throw new InvalidArgumentException('Add a message for the '.$key.' '.$channel.' template or select Inherit/Disabled.');
            $upsert->execute([$ownerId,$key,$channel,$mode==='custom'?$body:'',$mode==='custom'?1:0,$actorId]);$saved++;
        }
        return $saved;
    }
}
