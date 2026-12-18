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
            $q=ORM::get_db()->prepare('SELECT body FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=? AND is_enabled=1 LIMIT 1');
            if ($resellerId>0) {
                if (!class_exists('ResellerSmsManagement')) require_once __DIR__.'/ResellerSmsManagement.php';
                if (ResellerSmsManagement::templateAllowed($resellerId,$key)) {
                    $q->execute([$resellerId,$key,$channel]);
                    $body=$q->fetchColumn();
                    if (is_string($body) && $body!=='') return $body;
                }
            }
            $q->execute([0,$key,$channel]);
            $body=$q->fetchColumn();
            return is_string($body) && $body!=='' ? $body : null;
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

    public static function save(int $ownerId, int $actorId, array $templates): int
    {
        $db=ORM::get_db();$saved=0;if(!class_exists('ResellerAudit'))require_once __DIR__.'/ResellerAudit.php';if(!ResellerAudit::schemaReady())throw new RuntimeException('Reseller audit migration is required before changing templates.');$before=self::listForOwner($ownerId);$ownsTransaction=!$db->inTransaction();if($ownsTransaction)$db->beginTransaction();try{
        $q=$db->prepare('INSERT INTO tbl_reseller_notification_templates(reseller_id,template_key,channel,body,is_enabled,updated_by,created_at,updated_at) VALUES(?,?,?,?,1,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),is_enabled=1,updated_by=VALUES(updated_by),updated_at=NOW()');
        foreach (array_keys(self::keys()) as $key) foreach (['sms','whatsapp'] as $channel) {
            if($ownerId>0){
                if(!class_exists('ResellerSmsManagement'))require_once __DIR__.'/ResellerSmsManagement.php';
                if(!ResellerSmsManagement::templateAllowed($ownerId,$key)){
                    if(isset($templates[$key][$channel]) && trim((string)$templates[$key][$channel])!=='')throw new RuntimeException('Admin has not allowed the '.$key.' template for this reseller.');
                    continue;
                }
            }
            $body=trim((string)($templates[$key][$channel]??''));
            if ($body==='') {
                $delete=$db->prepare('DELETE FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=?');
                $delete->execute([$ownerId,$key,$channel]);continue;
            }
            if (mb_strlen($body)>4000) throw new InvalidArgumentException('Template '.$key.' is too long.');
            $q->execute([$ownerId,$key,$channel,$body,$actorId]);$saved++;
        }
        if(!class_exists('ResellerSmsManagement'))require_once __DIR__.'/ResellerSmsManagement.php';
        ResellerSmsManagement::audit('sms.templates.saved',$ownerId>0?'reseller':'admin',$actorId,$ownerId>0?$ownerId:null,['saved_count'=>$saved]);
        if(!class_exists('ResellerAudit'))require_once __DIR__.'/ResellerAudit.php';$after=self::listForOwner($ownerId);$fingerprint=static function(array $items):array{$out=[];foreach($items as $key=>$channels)foreach($channels as $channel=>$body)$out[$key][$channel]=hash('sha256',(string)$body);return $out;};ResellerAudit::record('sms.templates.changed',$ownerId>0?$ownerId:0,$fingerprint($before),$fingerprint($after),['saved_count'=>$saved,'content_representation'=>'sha256_fingerprint'],['id'=>$actorId,'type'=>$ownerId>0?'Agent':'Admin']);if($ownsTransaction)$db->commit();
        return $saved;}catch(Throwable $e){if($ownsTransaction&&$db->inTransaction())$db->rollBack();throw $e;}
    }
}
