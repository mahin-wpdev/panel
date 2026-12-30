<?php
/** Customer event notifications, durable per-channel logs and Admin approval queue. */
final class CustomerEventNotifications
{
    private static function db(): PDO { return ORM::get_db(); }
    public static function ensureSchema(): void {
        self::db()->exec("CREATE TABLE IF NOT EXISTS tbl_customer_event_notifications (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, customer_id INT UNSIGNED NOT NULL, reseller_id INT UNSIGNED NULL,
          event_type VARCHAR(64) NOT NULL, channel VARCHAR(16) NOT NULL, recipient VARCHAR(32) NOT NULL,
          message_content TEXT NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'queued', gateway_result TEXT NULL,
          message_log_id BIGINT UNSIGNED NULL, operation_key VARCHAR(128) NULL, approval_required TINYINT(1) NOT NULL DEFAULT 0,
          approved_by INT UNSIGNED NULL, approved_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          sent_at DATETIME NULL, PRIMARY KEY(id), KEY idx_customer_event_status(status,created_at),
          KEY idx_customer_event_owner(customer_id,created_at), KEY idx_customer_event_reseller(reseller_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    private static function defaults(): array {
        return [
          'customer_wallet_credit'=>['sms'=>'[[name]]: Wallet +BDT [[amount]]. Balance BDT [[balance]].','whatsapp'=>"Dear [[name]],\n\nBDT [[amount]] has been added to your wallet.\nPrevious balance: BDT [[balance_before]]\nAvailable balance: BDT [[balance]]\nThank you."],
          'customer_wallet_debit'=>['sms'=>'[[name]]: Wallet -BDT [[amount]]. Balance BDT [[balance]].','whatsapp'=>"Dear [[name]],\n\nBDT [[amount]] has been deducted from your wallet.\nPrevious balance: BDT [[balance_before]]\nAvailable balance: BDT [[balance]]."],
          'customer_wallet_adjustment'=>['sms'=>'[[name]]: Wallet adjusted BDT [[amount]]. Balance BDT [[balance]].','whatsapp'=>"Dear [[name]],\n\nYour wallet was manually adjusted.\nAdjustment: BDT [[amount]]\nPrevious balance: BDT [[balance_before]]\nAvailable balance: BDT [[balance]]\nNote: [[note]]"],
          'customer_wallet_credit_sms'=>['sms'=>'[[name]]: BDT [[amount]] received. Wallet balance BDT [[balance]].','whatsapp'=>"Dear [[name]],\n\nYour payment of BDT [[amount]] has been received and credited to your wallet.\nAvailable balance: BDT [[balance]]."],
          'customer_recharge_done'=>['sms'=>'[[name]]: [[package]] renewed. Paid BDT [[price]]. Wallet BDT [[balance]]. Exp: [[expiry]].','whatsapp'=>"Dear [[name]],\n\nYour internet package recharge is successful.\nPackage: [[package]]\nPaid: BDT [[price]]\nAvailable wallet balance: BDT [[balance]]\nExpires: [[expiry]]\nThank you for staying with us."],
          'customer_expiry_updated'=>['sms'=>'[[name]]: Package expiry updated to [[expiry]]. Wallet BDT [[balance]].','whatsapp'=>"Dear [[name]],\n\nYour package expiry date has been updated.\nNew expiry: [[expiry]]\nWallet balance: BDT [[balance]]."],
          'customer_package_changed'=>['sms'=>'[[name]]: Package changed to [[package]]. Wallet BDT [[balance]]. Exp: [[expiry]].','whatsapp'=>"Dear [[name]],\n\nYour package has been changed.\nNew package: [[package]]\nWallet balance: BDT [[balance]]\nExpiry: [[expiry]]."],
          'customer_expired'=>['sms'=>'প্রিয় [[name]], আপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। সেবা চালু রাখতে রিচার্জ করুন।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। সেবা চালু রাখতে রিচার্জ করুন।"],

          'customer_managed_vpn_purchase'=>['sms'=>'','whatsapp'=>"প্রিয় [[name]], আপনার JM Broadband Managed VPN চালু হয়েছে।\nপ্ল্যান: [[package]]\nমূল্য: ৳[[amount]]\nমেয়াদ শেষ: [[expiry]]\nআপনার ড্যাশবোর্ড থেকে MikroTik সেটআপ কমান্ড পাবেন।"],
          'customer_managed_vpn_expired'=>['sms'=>'প্রিয় [[name]], আপনার JM Broadband Managed VPN-এর মেয়াদ শেষ হয়েছে। পুনরায় চালু করতে VPN নবায়ন করুন।','whatsapp'=>''],
        ];
    }
    private static function render(int $rid,string $event,string $channel,array $values): string {
        if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__.'/ResellerNotificationTemplates.php';
        $body=ResellerNotificationTemplates::get($rid,$event,$channel);
        if (!$body) $body=self::defaults()[$event][$channel]??'';
        foreach($values as $k=>$v)$body=str_replace('[['.$k.']]',(string)$v,$body);
        return trim(ResellerNotificationTemplates::replaceReceiverPlaceholders($body,$rid>0?$rid:null));
    }
    private static function record(int $cid,int $rid,string $event,string $channel,string $phone,string $body,bool $approval,string $key=''): int {
        self::ensureSchema();
        if($key!=='') {
            $q=self::db()->prepare('SELECT id FROM tbl_customer_event_notifications WHERE customer_id=? AND event_type=? AND channel=? AND operation_key=? LIMIT 1');
            $q->execute([$cid,$event,$channel,hash('sha256',$key)]);$old=$q->fetchColumn();if($old)return -(int)$old;
        }
        $q=self::db()->prepare('INSERT INTO tbl_customer_event_notifications(customer_id,reseller_id,event_type,channel,recipient,message_content,status,gateway_result,operation_key,approval_required,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW())');
        $q->execute([$cid,$rid?:null,$event,$channel,$phone,$body,$approval?'pending_approval':'queued',null,$key!==''?hash('sha256',$key):null,$approval?1:0]);
        return (int)self::db()->lastInsertId();
    }
    private static function dispatch(int $logId,int $cid,int $rid,string $event,string $channel,string $phone,string $body,int $actor=0): void {
        try {
            $context=$rid>0?['source_type'=>'reseller','reseller_id'=>$rid]:['source_type'=>'admin'];
            $result=$channel==='sms'?Message::sendSMS($phone,$body,$context):Message::sendWhatsapp($phone,$body,$context);
            $ok=!($result===false||$result==='');
            $status=$ok?($channel==='sms'?'submitted':'sent'):'failed';
            $detail=is_scalar($result)?(string)$result:json_encode($result);
            $msgId=0;
            try{$q=self::db()->prepare("SELECT id FROM tbl_message_logs WHERE recipient=? AND message_content=? ORDER BY id DESC LIMIT 1");$q->execute([$phone,$body]);$msgId=(int)$q->fetchColumn();}catch(Throwable $ignored){}
            $q=self::db()->prepare('UPDATE tbl_customer_event_notifications SET status=?,gateway_result=?,message_log_id=?,approved_by=?,approved_at=IF(approved_at IS NULL,NULL,NOW()),sent_at=IF(? IN (\'sent\',\'submitted\'),NOW(),NULL) WHERE id=?');
            $q->execute([$status,substr($detail,0,4000),$msgId?:null,$actor?:null,$status,$logId]);
        } catch(Throwable $e) {
            self::db()->prepare('UPDATE tbl_customer_event_notifications SET status=\'failed\',gateway_result=? WHERE id=?')->execute([substr($e->getMessage(),0,4000),$logId]);
        }
    }
    public static function notify(int $customerId,string $event,array $vars=[],string $operationKey=''): void {
        if($customerId<1||!isset(self::defaults()[$event]))return;
        try {
            $q=self::db()->prepare('SELECT id,username,fullname,phonenumber,balance,reseller_id FROM tbl_customers WHERE id=? LIMIT 1');$q->execute([$customerId]);$c=$q->fetch(PDO::FETCH_ASSOC);
            if(!$c||trim((string)$c['phonenumber'])==='')return;
            $rid=(int)$c['reseller_id'];$walletEvents=['customer_wallet_credit','customer_wallet_debit','customer_wallet_adjustment','customer_wallet_credit_sms'];$manual=in_array($event,$walletEvents,true)?false:(bool)($vars['approval_required']??false);
            $packageName=''; $packagePrice=0.0;
            try {
                $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$customerId)->order_by_desc('id')->find_one();
                if($active){
                    $packageName=(string)($active['namebp']??'');
                    $plan=ORM::for_table('tbl_plans')->find_one((int)($active['plan_id']??0));
                    if($plan)$packagePrice=(float)$plan['price'];
                }
            } catch(Throwable $ignored) {}
            $values=array_merge(['name'=>(string)($c['fullname']?:$c['username']),'username'=>$c['username'],'reference'=>(string)$c['username'],'balance'=>number_format((float)$c['balance'],2,'.',''),'balance_before'=>'','amount'=>'','price'=>number_format($packagePrice,2,'.',''),'package'=>$packageName,'expiry'=>'','note'=>'','operation'=>''],$vars);
            // Admin controls the master channel; reseller switches can only narrow that permission.
            if (!class_exists('ResellerNotificationTemplates')) require_once __DIR__.'/ResellerNotificationTemplates.php';
            $channels = ResellerNotificationTemplates::enabledChannels($rid,$event);
            foreach($channels as $channel){
                $body=self::render($rid,$event,$channel,$values);if($body==='')continue;
                $id=self::record($customerId,$rid,$event,$channel,(string)$c['phonenumber'],$body,$manual,$operationKey);
                if(!$manual)self::dispatch($id,$customerId,$rid,$event,$channel,(string)$c['phonenumber'],$body);
            }
        }catch(Throwable $e){error_log('[CustomerEventNotifications] '.$event.' #'.$customerId.': '.$e->getMessage());}
    }
    public static function pending(int $limit=200): array {self::ensureSchema();return self::db()->query("SELECT n.*,c.username,c.fullname FROM tbl_customer_event_notifications n LEFT JOIN tbl_customers c ON c.id=n.customer_id WHERE n.status='pending_approval' ORDER BY n.id DESC LIMIT ".max(1,min(500,$limit)))->fetchAll(PDO::FETCH_ASSOC);}
    public static function logs(int $limit=500): array {self::ensureSchema();return self::db()->query('SELECT n.*,c.username,c.fullname,COALESCE(m.status,n.status) effective_status,COALESCE(m.error_message,n.gateway_result) effective_result FROM tbl_customer_event_notifications n LEFT JOIN tbl_customers c ON c.id=n.customer_id LEFT JOIN tbl_message_logs m ON m.id=n.message_log_id ORDER BY n.id DESC LIMIT '.max(1,min(1000,$limit)))->fetchAll(PDO::FETCH_ASSOC);}
    public static function approve(int $id,int $adminId): void {
        self::ensureSchema();$db=self::db();$db->beginTransaction();
        try{$q=$db->prepare("SELECT * FROM tbl_customer_event_notifications WHERE id=? AND status='pending_approval' FOR UPDATE");$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Pending notification not found or already processed.');$db->prepare("UPDATE tbl_customer_event_notifications SET status='approved_queued',approved_by=?,approved_at=NOW() WHERE id=?")->execute([$adminId,$id]);$db->commit();self::dispatch($id,(int)$r['customer_id'],(int)$r['reseller_id'],$r['event_type'],$r['channel'],$r['recipient'],$r['message_content'],$adminId);}
        catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    public static function reject(int $id,int $adminId): void {self::ensureSchema();$q=self::db()->prepare("UPDATE tbl_customer_event_notifications SET status='rejected',approved_by=?,approved_at=NOW(),gateway_result='Rejected by Admin' WHERE id=? AND status='pending_approval'");$q->execute([$adminId,$id]);if(!$q->rowCount())throw new RuntimeException('Pending notification not found or already processed.');}
}
