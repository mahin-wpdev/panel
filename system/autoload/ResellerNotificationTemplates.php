<?php
/** Owner-scoped SMS/WhatsApp/Email templates with Admin fallback. */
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
        if (!isset(self::keys()[$key]) || !in_array($channel,['sms','whatsapp','email'],true)) return null;
        try {
            $db=ORM::get_db();
            if ($resellerId>0) {
                $modeQ=$db->prepare('SELECT mode FROM tbl_reseller_notification_template_modes WHERE reseller_id=? AND template_key=? AND channel=? LIMIT 1');
                $modeQ->execute([$resellerId,$key,$channel]);$mode=$modeQ->fetchColumn();
                if ($mode==='disabled') return null;
                if ($mode==='custom') {
                    $q=$db->prepare('SELECT body FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=? AND is_enabled=1 LIMIT 1');
                    $q->execute([$resellerId,$key,$channel]);$body=$q->fetchColumn();
                    return is_string($body)&&$body!==''?$body:null;
                }
                if ($mode===false) {
                    $q=$db->prepare('SELECT body FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=? AND is_enabled=1 LIMIT 1');
                    $q->execute([$resellerId,$key,$channel]);$body=$q->fetchColumn();
                    if(is_string($body)&&$body!=='')return $body;
                }
            }
            $q=$db->prepare('SELECT body FROM tbl_reseller_notification_templates WHERE reseller_id=0 AND template_key=? AND channel=? AND is_enabled=1 LIMIT 1');
            $q->execute([$key,$channel]);$body=$q->fetchColumn();
            return is_string($body)&&$body!==''?$body:null;
        } catch(Throwable $e){return null;}
    }

    public static function listForOwner(int $ownerId): array
    {
        $values=[];foreach(array_keys(self::keys()) as $key)foreach(['sms','whatsapp','email'] as $channel)$values[$key][$channel]='';
        $q=ORM::get_db()->prepare('SELECT template_key,channel,body FROM tbl_reseller_notification_templates WHERE reseller_id=?');
        $q->execute([$ownerId]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if(isset($values[$row['template_key']][$row['channel']]))$values[$row['template_key']][$row['channel']]=$row['body'];
        return $values;
    }

    public static function modeForOwner(int $ownerId): array
    {
        $out=[];foreach(array_keys(self::keys()) as $key)foreach(['sms','whatsapp','email'] as $channel)$out[$key][$channel]='inherit';
        if($ownerId<=0)return $out;
        $q=ORM::get_db()->prepare('SELECT template_key,channel,mode FROM tbl_reseller_notification_template_modes WHERE reseller_id=?');
        $q->execute([$ownerId]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if(isset($out[$row['template_key']][$row['channel']])&&in_array($row['mode'],['inherit','custom','disabled'],true))$out[$row['template_key']][$row['channel']]=$row['mode'];
        $legacy=ORM::get_db()->prepare('SELECT template_key,channel FROM tbl_reseller_notification_templates WHERE reseller_id=? AND is_enabled=1');
        $legacy->execute([$ownerId]);
        foreach($legacy->fetchAll(PDO::FETCH_ASSOC) as $row)if(isset($out[$row['template_key']][$row['channel']])&&$out[$row['template_key']][$row['channel']]==='inherit')$out[$row['template_key']][$row['channel']]='custom';
        return $out;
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
            if (strpos($message, $placeholder) === false) continue;
            if ($receiver === '') {
                // Never substitute another owner's number. Leave the placeholder visible and log it.
                if (function_exists('_log')) _log('Receiver not configured for '.$gateway.' (owner '.($resellerId ?? 'admin').')');
                continue;
            }
            $message=str_replace($placeholder,$receiver,$message);
        }
        return $message;
    }

    public static function save(int $ownerId, int $actorId, array $templates, array $modes=[]): int
    {
        $db=ORM::get_db();$saved=0;
        $templateQ=$db->prepare('INSERT INTO tbl_reseller_notification_templates(reseller_id,template_key,channel,body,is_enabled,updated_by,created_at,updated_at) VALUES(?,?,?,?,1,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),is_enabled=1,updated_by=VALUES(updated_by),updated_at=NOW()');
        $modeQ=$db->prepare('INSERT INTO tbl_reseller_notification_template_modes(reseller_id,template_key,channel,mode,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE mode=VALUES(mode),updated_by=VALUES(updated_by),updated_at=NOW()');
        $db->beginTransaction();
        try{
            foreach(array_keys(self::keys()) as $key)foreach(['sms','whatsapp','email'] as $channel){
                $body=trim((string)($templates[$key][$channel]??''));if(mb_strlen($body)>4000)throw new InvalidArgumentException('Template '.$key.' is too long.');
                if($ownerId===0){if($body===''){$del=$db->prepare('DELETE FROM tbl_reseller_notification_templates WHERE reseller_id=0 AND template_key=? AND channel=?');$del->execute([$key,$channel]);continue;}$templateQ->execute([0,$key,$channel,$body,$actorId]);$saved++;continue;}
                $mode=(string)($modes[$key][$channel]??($body!==''?'custom':'inherit'));
                if(!in_array($mode,['inherit','custom','disabled'],true))throw new InvalidArgumentException('Invalid template mode for '.$key.' / '.$channel.'.');
                if($mode==='custom'&&$body==='')throw new InvalidArgumentException('Enter a message for custom template '.$key.' / '.$channel.'.');
                $modeQ->execute([$ownerId,$key,$channel,$mode,$actorId]);
                if($mode==='custom'){$templateQ->execute([$ownerId,$key,$channel,$body,$actorId]);$saved++;}
                else{$del=$db->prepare('DELETE FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=?');$del->execute([$ownerId,$key,$channel]);}
            }
            $db->commit();
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        return $saved;
    }
}
