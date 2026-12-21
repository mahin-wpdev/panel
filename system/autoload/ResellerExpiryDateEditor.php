<?php
/** Reseller wallet-synced manual expiry-date editor. */
require_once __DIR__.'/ResellerPackageManager.php';
require_once __DIR__.'/ResellerWallet.php';
class ResellerExpiryDateEditor
{
    private static function validityDays(array $p): float {
        $v=(float)($p['validity']??0); if($v<=0)return 0;
        $u=strtolower((string)($p['validity_unit']??''));
        if($u==='days')return $v; if($u==='hrs')return $v/24; if($u==='mins')return $v/1440;
        if($u==='months'||$u==='period'){$s=new DateTimeImmutable('today');return max(1,(float)$s->diff($s->modify('+'.(int)$v.' months'))->days);}
        return 0;
    }
    private static function tax(float $base): float {
        global $config; if(($config['enable_tax']??'no')!=='yes')return 0;
        $r=$config['tax_rate']??0;$rate=$r==='custom'?(float)($config['custom_tax_rate']??0):(float)$r;
        return round((float)Package::tax($base,$rate),2);
    }
    public static function set(int $rid,int $cid,string $date,string $key,int $actor): array {
        if($rid<1||$cid<1||$actor<1||!preg_match('/^[a-f0-9]{32}$/i',$key))throw new InvalidArgumentException('Invalid expiry update request.');
        $dt=DateTimeImmutable::createFromFormat('!d-M-Y',$date);
        if(!$dt||strtolower($dt->format('d-M-Y'))!==strtolower($date))throw new InvalidArgumentException('Use expiry date format DD-MMM-YYYY, for example 12-dec-2026.');
        $target=$dt->setTime(23,59,59); if($target->getTimestamp()<=time())throw new InvalidArgumentException('Expiry date must be in the future.');
        $db=ORM::get_db();$lockName='jm_expiry_'.$cid;$l=$db->prepare('SELECT GET_LOCK(?,0)');$l->execute([$lockName]);
        if((int)$l->fetchColumn()!==1)throw new RuntimeException('Customer expiry is busy; retry shortly.');
        try {
            $q=$db->prepare("SELECT c.id,c.username FROM tbl_customers c WHERE c.id=? AND c.reseller_id=? AND c.archived_at IS NULL AND c.approval_status='approved' AND c.status='Active'");
            $q->execute([$cid,$rid]);$customer=$q->fetch(PDO::FETCH_ASSOC);if(!$customer)throw new RuntimeException('Customer is not active or does not belong to this reseller.');
            $q=$db->prepare("SELECT * FROM tbl_user_recharges WHERE customer_id=? AND status='on' AND routers NOT IN ('balance','Custom Balance') ORDER BY id DESC LIMIT 1");
            $q->execute([$cid]);$active=$q->fetch(PDO::FETCH_ASSOC);if(!$active)throw new RuntimeException('Customer has no active internet package.');
            $old=strtotime((string)$active['expiration'].' '.(string)$active['time']);if($old===false)throw new RuntimeException('Current expiry date is invalid.');
            $new=$target->getTimestamp();if($new===$old)return ['duplicate'=>true,'amount'=>0,'expires_at'=>$target->format('Y-m-d H:i:s'),'direction'=>'none'];
            $plan=ORM::for_table('tbl_plans')->where('id',(int)$active['plan_id'])->where('enabled',1)->find_one();if(!$plan)throw new RuntimeException('Active package is unavailable.');
            $assignment=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$plan['id'])->where('status',1)->find_one();if(!$assignment)throw new RuntimeException('Active package is not assigned to this reseller.');
            $days=self::validityDays($plan->as_array());$price=(float)ResellerPackageManager::validatePrice($assignment['customer_price']);if($days<=0||$price<=0)throw new RuntimeException('Package price or validity is invalid.');
            $baseline=max($old,time());$seconds=abs($new-$baseline);$base=round(($price/($days*86400))*$seconds,2);if($base<0.01)throw new RuntimeException('Expiry difference is too small to create a wallet adjustment.');
            $tax=self::tax($base);$amount=round($base+$tax,2);$op=strtolower($key);
            if($new>$baseline){
                $invoice=ResellerWallet::purchaseCustomer($rid,$cid,$amount,$op,function()use($cid,$plan,$base,$tax,$op,$target,$customer){
                    return Package::rechargeUser($cid,(string)$plan['routers'],(int)$plan['id'],'Reseller Wallet','Expiry Date Update',
                        'Expiry date extended; wallet debit; customer '.$customer['username'],$tax,$base,$op,false,null,$target->format('Y-m-d H:i:s'));
                });
                try { if(!class_exists('CustomerEventNotifications')) require_once __DIR__.'/CustomerEventNotifications.php'; CustomerEventNotifications::notify($cid,'customer_expiry_updated',['expiry'=>$target->format('Y-m-d H:i:s'),'amount'=>number_format($amount,2,'.',''),'balance'=>number_format((float)(ORM::for_table('tbl_customers')->find_one($cid)['balance']??0),2,'.','')],$op); } catch(Throwable $notifyError) { error_log('[Customer notification] expiry: '.$notifyError->getMessage()); }
                return ['duplicate'=>false,'amount'=>$amount,'expires_at'=>$target->format('Y-m-d H:i:s'),'direction'=>'debit','invoice'=>$invoice];
            }
            // Shortening the date first updates the entitlement through the normal provisioning/outbox path at zero package cost.
            $invoice=Package::rechargeUser($cid,(string)$plan['routers'],(int)$plan['id'],'Reseller Wallet','Expiry Date Update',
                'Expiry date reduced; proportional reseller wallet refund',0.0,0.0,$op,false,null,$target->format('Y-m-d H:i:s'));
            if(!is_string($invoice)||$invoice==='')throw new RuntimeException('Expiry date update did not complete.');
            try { $wallet=ResellerWallet::adminAdjust($rid,$amount,$actor,'Expiry date reduction refund for customer #'.$cid.'; '.$active['expiration'].' to '.$target->format('Y-m-d'),$op); }
            catch(Throwable $e){_log('Expiry date updated but reseller refund needs Admin reconciliation for customer #'.$cid.': '.$e->getMessage());throw new RuntimeException('Expiry date was updated, but the reseller wallet refund needs Admin reconciliation. Contact Admin; do not retry.');}
            try { if(!class_exists('CustomerEventNotifications')) require_once __DIR__.'/CustomerEventNotifications.php'; CustomerEventNotifications::notify($cid,'customer_expiry_updated',['expiry'=>$target->format('Y-m-d H:i:s'),'amount'=>number_format($amount,2,'.',''),'balance'=>number_format((float)(ORM::for_table('tbl_customers')->find_one($cid)['balance']??0),2,'.','')],$op); } catch(Throwable $notifyError) { error_log('[Customer notification] expiry: '.$notifyError->getMessage()); }
            return ['duplicate'=>false,'amount'=>$amount,'expires_at'=>$target->format('Y-m-d H:i:s'),'direction'=>'credit','invoice'=>$invoice,'wallet_balance'=>$wallet['balance']??null];
        } finally {$r=$db->prepare('SELECT RELEASE_LOCK(?)');$r->execute([$lockName]);}
    }
}
