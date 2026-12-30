<?php
/** Owner-scoped SMS/WhatsApp notification templates with Admin fallback. */
class ResellerNotificationTemplates
{
    public static function keys(): array
    {
        return [
            'welcome_message'=>'নতুন সংযোগের স্বাগত বার্তা',
            'invoice_paid'=>'পেমেন্ট সম্পন্ন হওয়ার রসিদ',
            'invoice_balance'=>'ওয়ালেট ব্যালেন্সের রসিদ',
            'expired'=>'ইন্টারনেট প্যাকেজের মেয়াদ শেষ',
            'customer_expired'=>'কাস্টমারের ইন্টারনেট প্যাকেজের মেয়াদ শেষ',
            'reminder_7_day'=>'মেয়াদ শেষ হওয়ার ৭ দিন আগে রিমাইন্ডার',
            'reminder_3_day'=>'মেয়াদ শেষ হওয়ার ৩ দিন আগে রিমাইন্ডার',
            'reminder_1_day'=>'মেয়াদ শেষ হওয়ার ১ দিন আগে রিমাইন্ডার',
            'balance_send'=>'কাস্টমারের ওয়ালেট থেকে টাকা পাঠানো হয়েছে',
            'balance_received'=>'কাস্টমারের ওয়ালেটে টাকা যোগ হয়েছে',
            'customer_wallet_credit'=>'কাস্টমারের ওয়ালেটে টাকা যোগ',
            'customer_wallet_debit'=>'কাস্টমারের ওয়ালেট থেকে টাকা কাটা',
            'customer_wallet_adjustment'=>'কাস্টমারের ওয়ালেট সমন্বয়',
            'customer_wallet_credit_sms'=>'SMS পেমেন্ট থেকে ওয়ালেটে টাকা যোগ',
            'customer_recharge_done'=>'ইন্টারনেট প্যাকেজ রিচার্জ সম্পন্ন',
            'customer_expiry_updated'=>'প্যাকেজের মেয়াদ পরিবর্তন',
            'customer_package_changed'=>'ইন্টারনেট প্যাকেজ পরিবর্তন',
            'customer_managed_vpn_purchase'=>'Managed VPN ক্রয় সম্পন্ন',
            'customer_managed_vpn_expired'=>'Managed VPN মেয়াদ শেষ',
        ];
    }

    public static function defaultChannelEnabled(string $key, string $channel): bool
    {
        return $channel === 'sms' ? in_array($key, ['expired','customer_expired','customer_managed_vpn_expired'], true) : !in_array($key, ['expired','customer_expired','customer_managed_vpn_expired'], true);
    }
    public static function channelEnabled(int $ownerId, string $key, string $channel): bool
    {
        if (!isset(self::keys()[$key]) || !in_array($channel, ['sms','whatsapp'], true)) return false;
        try {
            $db=ORM::get_db();
            $q=$db->prepare('SELECT is_enabled FROM tbl_reseller_notification_templates WHERE reseller_id=0 AND template_key=? AND channel=? LIMIT 1');
            $q->execute([$key,$channel]); $v=$q->fetchColumn();
            $adminEnabled=$v===false ? self::defaultChannelEnabled($key,$channel) : (int)$v===1;
            if (!$adminEnabled || $ownerId<1) return $adminEnabled;
            if (!class_exists('ResellerSmsManagement')) require_once __DIR__.'/ResellerSmsManagement.php';
            if (!ResellerSmsManagement::templateAllowed($ownerId,$key)) return false;
            $q=$db->prepare('SELECT is_enabled FROM tbl_reseller_notification_templates WHERE reseller_id=? AND template_key=? AND channel=? LIMIT 1');
            $q->execute([$ownerId,$key,$channel]); $v=$q->fetchColumn();
            return $v===false ? true : (int)$v===1;
        } catch (Throwable $e) { return false; }
    }
    public static function enabledChannels(int $ownerId, string $key): array
    {
        $enabled=[];
        foreach (['sms','whatsapp'] as $channel) if (self::channelEnabled($ownerId,$key,$channel)) $enabled[]=$channel;
        return $enabled;
    }
    public static function preferredChannel(int $ownerId, string $key): ?string
    {
        $channels=self::enabledChannels($ownerId,$key);
        if (in_array('whatsapp',$channels,true)) return 'whatsapp';
        if (in_array('sms',$channels,true)) return 'sms';
        return null;
    }

    public static function channelSettingsForOwner(int $ownerId): array
    {
        $settings=[];
        foreach (array_keys(self::keys()) as $key) foreach (['sms','whatsapp'] as $channel) $settings[$key][$channel]=self::channelEnabled($ownerId,$key,$channel);
        return $settings;
    }

    public static function get(int $resellerId, string $key, string $channel='sms'): ?string
    {
        if (!self::channelEnabled($resellerId,$key,$channel)) return null;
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
            if (is_string($body) && $body!=='') return $body;

            // If no saved override exists yet, send the same Bangla defaults shown in the editor.
            $defaults=self::listForOwner(0);
            $fallback=$defaults[$key][$channel] ?? null;
            return is_string($fallback) && $fallback!=='' ? $fallback : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function listForOwner(int $ownerId): array
    {
        $values=[];
        foreach (array_keys(self::keys()) as $key) foreach (['sms','whatsapp'] as $channel) $values[$key][$channel]='';

        // Show PHPNuxBill's built-in defaults instead of presenting an empty editor.
        $defaultsFile=__DIR__ . '/../uploads/notifications.default.json';
        if (is_file($defaultsFile)) {
            $defaults=json_decode((string)file_get_contents($defaultsFile),true);
            if (is_array($defaults)) foreach ($defaults as $key=>$body) {
                if (isset($values[$key]) && is_string($body)) {
                    $values[$key]['sms']=$body;
                    $values[$key]['whatsapp']=$body;
                }
            }
        }

        // Bangla defaults: concise SMS and detailed WhatsApp for every customer event.
        $eventDefaults=[
            'welcome_message'=>['sms'=>'প্রিয় [[name]], [[company]]-এ আপনাকে স্বাগতম। লগইন: [[url]] | ইউজার: [[username]] | পাসওয়ার্ড: [[password]]','whatsapp'=>"প্রিয় [[name]],\n\n[[company]] পরিবারের পক্ষ থেকে আপনাকে স্বাগতম। আপনার ইন্টারনেট সংযোগ প্রস্তুত।\n\nগ্রাহক পোর্টাল: [[url]]\nইউজারনেম: [[username]]\nপ্রাথমিক পাসওয়ার্ড: [[password]]\n\nনিরাপত্তার জন্য প্রথম লগইনেই পাসওয়ার্ড পরিবর্তন করুন। প্রয়োজনে আমাদের সাপোর্টে যোগাযোগ করুন।"],
            'invoice_paid'=>['sms'=>'[[company_name]]: পেমেন্ট সফল। রসিদ [[invoice]], প্যাকেজ [[plan_name]], মূল্য ৳[[plan_price]], মেয়াদ [[expired_date]]।','whatsapp'=>"[[company_name]]\nপেমেন্ট সফলভাবে গ্রহণ করা হয়েছে।\n\nরসিদ নম্বর: [[invoice]]\nতারিখ: [[date]]\nপেমেন্ট মাধ্যম: [[payment_gateway]] [[payment_channel]]\nধরন: [[type]]\nপ্যাকেজ: [[plan_name]]\nমূল্য: ৳[[plan_price]]\nইউজারনেম: [[user_name]]\nমেয়াদ: [[expired_date]]\n\n[[footer]]"],
            'invoice_balance'=>['sms'=>'[[company_name]]: ওয়ালেট লেনদেন সম্পন্ন। রসিদ [[invoice]], ধরন [[type]], প্যাকেজ [[plan_name]], মূল্য ৳[[plan_price]]।','whatsapp'=>"[[company_name]]\nআপনার ওয়ালেট লেনদেনের বিবরণ:\n\nরসিদ নম্বর: [[invoice]]\nতারিখ: [[date]]\nপেমেন্ট মাধ্যম: [[payment_gateway]] [[payment_channel]]\nধরন: [[type]]\nপ্যাকেজ: [[plan_name]]\nমূল্য: ৳[[plan_price]]\n\n[[footer]]"],
            'expired'=>['sms'=>'⛔ প্রিয় [[name]], আপনার [[package]] প্যাকেজের মেয়াদ শেষ হয়েছে। 💳 মূল্য: ৳[[price]]। পেমেন্ট: bKash Personal [[bkash_personal_receiver]], bKash Merchant [[bkash_merchant_receiver]], Nagad [[nagad_receiver]], Rocket [[rocket_receiver]]। Reference: [[reference]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার [[package]] ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। ইন্টারনেট ব্যবহার চালু রাখতে অনুগ্রহ করে প্যাকেজ রিচার্জ করুন। প্রয়োজনে আমাদের সাপোর্টে যোগাযোগ করুন।"],
            'customer_expired'=>['sms'=>'⛔ প্রিয় [[name]], আপনার [[package]] প্যাকেজের মেয়াদ শেষ হয়েছে। 💳 মূল্য: ৳[[price]]। পেমেন্ট: bKash Personal [[bkash_personal_receiver]], bKash Merchant [[bkash_merchant_receiver]], Nagad [[nagad_receiver]], Rocket [[rocket_receiver]]। Reference: [[reference]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। সেবা চালু রাখতে রিচার্জ করুন।"],
            'reminder_7_day'=>['sms'=>'প্রিয় [[name]], আপনার [[package]] প্যাকেজের মেয়াদ ৭ দিন পর শেষ হবে। সময়মতো রিচার্জ করুন।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার [[package]] ইন্টারনেট প্যাকেজের মেয়াদ আর ৭ দিন পর শেষ হবে। সংযোগ নিরবচ্ছিন্ন রাখতে মেয়াদ শেষ হওয়ার আগেই রিচার্জ করে নিন।"],
            'reminder_3_day'=>['sms'=>'প্রিয় [[name]], আপনার [[package]] প্যাকেজের মেয়াদ ৩ দিন পর শেষ হবে। সময়মতো রিচার্জ করুন।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার [[package]] ইন্টারনেট প্যাকেজের মেয়াদ আর ৩ দিন পর শেষ হবে। সংযোগ নিরবচ্ছিন্ন রাখতে দ্রুত রিচার্জ করে নিন।"],
            'reminder_1_day'=>['sms'=>'প্রিয় [[name]], আপনার [[package]] প্যাকেজের মেয়াদ আগামীকাল শেষ হবে। রিচার্জ করতে ভুলবেন না।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার [[package]] ইন্টারনেট প্যাকেজের মেয়াদ আগামীকাল শেষ হবে। ইন্টারনেট সংযোগ চালু রাখতে আজই রিচার্জ সম্পন্ন করুন।"],
            'balance_send'=>['sms'=>'আপনি [[name]]-কে ৳[[balance]] পাঠিয়েছেন।','whatsapp'=>"আপনার ওয়ালেট থেকে [[name]]-এর ওয়ালেটে ৳[[balance]] পাঠানো হয়েছে।\n\nলেনদেনটি সম্পন্ন হয়েছে।"],
            'balance_received'=>['sms'=>'আপনি [[name]]-এর কাছ থেকে ৳[[balance]] পেয়েছেন।','whatsapp'=>"[[name]] আপনার ওয়ালেটে ৳[[balance]] পাঠিয়েছেন।\n\nটাকাটি আপনার ওয়ালেটে যোগ হয়েছে।"],
            'customer_wallet_credit'=>['sms'=>'প্রিয় [[name]], ওয়ালেটে ৳[[amount]] যোগ হয়েছে। বর্তমান ব্যালেন্স ৳[[balance]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ওয়ালেটে ৳[[amount]] যোগ করা হয়েছে।\nআগের ব্যালেন্স: ৳[[balance_before]]\nবর্তমান ব্যালেন্স: ৳[[balance]]\n\nধন্যবাদ।"],
            'customer_wallet_debit'=>['sms'=>'প্রিয় [[name]], ওয়ালেট থেকে ৳[[amount]] কাটা হয়েছে। বর্তমান ব্যালেন্স ৳[[balance]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ওয়ালেট থেকে ৳[[amount]] কাটা হয়েছে।\nআগের ব্যালেন্স: ৳[[balance_before]]\nবর্তমান ব্যালেন্স: ৳[[balance]]"],
            'customer_wallet_adjustment'=>['sms'=>'প্রিয় [[name]], ওয়ালেট সমন্বয় ৳[[amount]]। বর্তমান ব্যালেন্স ৳[[balance]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ওয়ালেটের হিসাব সমন্বয় করা হয়েছে।\nসমন্বয়ের পরিমাণ: ৳[[amount]]\nআগের ব্যালেন্স: ৳[[balance_before]]\nবর্তমান ব্যালেন্স: ৳[[balance]]\nকারণ: [[note]]"],
            'customer_wallet_credit_sms'=>['sms'=>'💰 প্রিয় [[name]], ৳[[amount]] ওয়ালেটে যোগ হয়েছে। 📦 প্যাকেজ: [[package]] | মূল্য: ৳[[price]]। 💳 ব্যালেন্স: ৳[[balance]]। bKash [[bkash_personal_receiver]], bKash Merchant [[bkash_merchant_receiver]], Nagad [[nagad_receiver]], Rocket [[rocket_receiver]]। Reference: [[reference]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ৳[[amount]] পেমেন্ট গ্রহণ করে ওয়ালেটে যোগ করা হয়েছে।\nবর্তমান ওয়ালেট ব্যালেন্স: ৳[[balance]]\n\nধন্যবাদ।"],
            'customer_recharge_done'=>['sms'=>'✅ প্রিয় [[name]], রিচার্জ সফল! 📦 [[package]] | 💳 মূল্য: ৳[[price]] | 💰 ব্যালেন্স: ৳[[balance]] | ⏳ মেয়াদ: [[expiry]]। bKash [[bkash_personal_receiver]], bKash Merchant [[bkash_merchant_receiver]], Nagad [[nagad_receiver]], Rocket [[rocket_receiver]]। Reference: [[reference]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ইন্টারনেট প্যাকেজ রিচার্জ সফল হয়েছে।\nপ্যাকেজ: [[package]]\nপরিশোধ: ৳[[price]]\nঅবশিষ্ট ওয়ালেট ব্যালেন্স: ৳[[balance]]\nমেয়াদ শেষ: [[expiry]]\n\nআমাদের সাথে থাকার জন্য ধন্যবাদ।"],
            'customer_expiry_updated'=>['sms'=>'প্রিয় [[name]], প্যাকেজের নতুন মেয়াদ [[expiry]]। ওয়ালেট ব্যালেন্স ৳[[balance]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ইন্টারনেট প্যাকেজের মেয়াদ পরিবর্তন করা হয়েছে।\nনতুন মেয়াদ: [[expiry]]\nওয়ালেট ব্যালেন্স: ৳[[balance]]\n\nধন্যবাদ।"],
            'customer_package_changed'=>['sms'=>'প্রিয় [[name]], নতুন প্যাকেজ [[package]]। ব্যালেন্স ৳[[balance]], মেয়াদ [[expiry]]।','whatsapp'=>"প্রিয় [[name]],\n\nআপনার ইন্টারনেট প্যাকেজ পরিবর্তন করা হয়েছে।\nনতুন প্যাকেজ: [[package]]\nওয়ালেট ব্যালেন্স: ৳[[balance]]\nমেয়াদ শেষ: [[expiry]]\n\nধন্যবাদ।"],
            'customer_managed_vpn_purchase'=>['sms'=>'','whatsapp'=>"প্রিয় [[name]], আপনার JM Broadband Managed VPN চালু হয়েছে।\n\nপ্ল্যান: [[package]]\nমূল্য: ৳[[amount]]\nমেয়াদ শেষ: [[expiry]]\n\nআপনার ড্যাশবোর্ড থেকে MikroTik সেটআপ কমান্ড ও VPN তথ্য পাবেন।"],
            'customer_managed_vpn_expired'=>['sms'=>'প্রিয় [[name]], আপনার JM Broadband Managed VPN-এর মেয়াদ শেষ হয়েছে। পুনরায় চালু করতে VPN নবায়ন করুন।','whatsapp'=>'']
        ];
        foreach ($eventDefaults as $key=>$channels) foreach ($channels as $channel=>$body) $values[$key][$channel]=$body;

        $db=ORM::get_db();
        // Reseller defaults inherit Admin's saved template; own templates override it.
        if ($ownerId>0) {
            $q=$db->prepare('SELECT template_key,channel,body FROM tbl_reseller_notification_templates WHERE reseller_id=0');
            $q->execute();
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (isset($values[$row['template_key']][$row['channel']]) && (string)$row['body']!=='') $values[$row['template_key']][$row['channel']]=$row['body'];
            }
        }
        $q=$db->prepare('SELECT template_key,channel,body FROM tbl_reseller_notification_templates WHERE reseller_id=?');
        $q->execute([$ownerId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($values[$row['template_key']][$row['channel']]) && (string)$row['body']!=='') $values[$row['template_key']][$row['channel']]=$row['body'];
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

    public static function save(int $ownerId, int $actorId, array $templates, array $channels=[]): int
    {
        $db=ORM::get_db(); $saved=0;
        if(!class_exists('ResellerAudit')) require_once __DIR__.'/ResellerAudit.php';
        if(!ResellerAudit::schemaReady()) throw new RuntimeException('Reseller audit migration is required before changing templates.');
        $before=self::channelSettingsForOwner($ownerId);
        $ownsTransaction=!$db->inTransaction(); if($ownsTransaction)$db->beginTransaction();
        try {
            $q=$db->prepare('INSERT INTO tbl_reseller_notification_templates(reseller_id,template_key,channel,body,is_enabled,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by),updated_at=NOW()');
            foreach (array_keys(self::keys()) as $key) foreach (['sms','whatsapp'] as $channel) {
                if($ownerId>0) {
                    if(!class_exists('ResellerSmsManagement')) require_once __DIR__.'/ResellerSmsManagement.php';
                    if(!ResellerSmsManagement::templateAllowed($ownerId,$key)) {
                        if(isset($templates[$key][$channel]) && trim((string)$templates[$key][$channel])!=='') throw new RuntimeException('Admin has not allowed the '.$key.' template for this reseller.');
                        continue;
                    }
                    $adminAllowed=self::channelEnabled(0,$key,$channel);
                    if(!$adminAllowed && !empty($channels[$key][$channel])) throw new RuntimeException('Admin has disabled '.$channel.' for '.$key.'.');
                    $enabled=$adminAllowed && isset($channels[$key][$channel]) ? ((string)$channels[$key][$channel]==='1'?1:0) : ($adminAllowed && self::channelEnabled($ownerId,$key,$channel)?1:0);
                } else {
                    $enabled=isset($channels[$key][$channel]) ? ((string)$channels[$key][$channel]==='1'?1:0) : (self::defaultChannelEnabled($key,$channel)?1:0);
                }
                $body=trim((string)($templates[$key][$channel]??''));
                if(mb_strlen($body)>4000) throw new InvalidArgumentException('Template '.$key.' is too long.');
                $q->execute([$ownerId,$key,$channel,$body,$enabled,$actorId]); $saved++;
            }
            if(!class_exists('ResellerSmsManagement')) require_once __DIR__.'/ResellerSmsManagement.php';
            ResellerSmsManagement::audit('sms.templates.saved',$ownerId>0?'reseller':'admin',$actorId,$ownerId>0?$ownerId:null,['saved_count'=>$saved]);
            $after=self::channelSettingsForOwner($ownerId);
            ResellerAudit::record('sms.templates.changed',$ownerId>0?$ownerId:0,$before,$after,['saved_count'=>$saved],['id'=>$actorId,'type'=>$ownerId>0?'Agent':'Admin']);
            if($ownsTransaction)$db->commit();
            return $saved;
        } catch(Throwable $e) {
            if($ownsTransaction&&$db->inTransaction())$db->rollBack();
            throw $e;
        }
    }
}
