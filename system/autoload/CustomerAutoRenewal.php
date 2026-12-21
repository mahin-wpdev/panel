<?php
/** Cron-driven active-package auto renewal: at most one check and recharge per customer per five-minute bucket. */
class CustomerAutoRenewal
{
    public static function processCronRenewals(int $limit = 1000): array
    {
        global $config;
        $stats=['checked'=>0,'renewed'=>0,'insufficient'=>0,'skipped'=>0,'errors'=>0];
        if(isset($config['enable_balance']) && $config['enable_balance']!=='yes') return $stats;
        $db=ORM::get_db(); $limit=max(1,min(5000,$limit)); $bucket=intdiv(time(),300);
        $rows=$db->query("SELECT c.id customer_id,r.id recharge_id,r.plan_id,r.routers
            FROM tbl_customers c JOIN tbl_user_recharges r ON r.id=(
                SELECT MAX(r2.id) FROM tbl_user_recharges r2 WHERE r2.customer_id=c.id
            )
            WHERE c.auto_renewal=1 AND c.status='Active'
              AND (r.status='on' OR (r.status='off' AND TIMESTAMP(r.expiration,COALESCE(r.time,'23:59:59'))<=NOW()))
            ORDER BY c.id ASC LIMIT ".(int)$limit)->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as $row){
            $customerId=(int)$row['customer_id']; $stats['checked']++;
            try{
                $key=substr(hash('sha256','cron-auto-renew:'.$customerId.':'.$bucket),0,32);
                $q=$db->prepare('SELECT id FROM tbl_transactions WHERE recharge_operation_key=? LIMIT 1'); $q->execute([$key]);
                if($q->fetchColumn()){ $stats['skipped']++; continue; }
                $customer=ORM::for_table('tbl_customers')->where('id',$customerId)->find_one();
                $active=ORM::for_table('tbl_user_recharges')->where('id',(int)$row['recharge_id'])->find_one();
                $plan=ORM::for_table('tbl_plans')->where('id',(int)$row['plan_id'])->find_one();
                if(!$customer||!$active||!$plan||(int)$customer['auto_renewal']!==1||(string)$customer['status']!=='Active'||(int)$plan['enabled']!==1){$stats['skipped']++;continue;}
                $price=round((float)$plan['price'],2); $expiryOverride=null; $rid=(int)($customer['reseller_id']??0);
                if($rid>0){
                    $assignment=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$active['plan_id'])->where('status',1)->find_one();
                    if(!$assignment){$stats['skipped']++;continue;}
                    $price=round((float)$assignment['customer_price'],2);
                    if(class_exists('ResellerPackageManager')) $expiryOverride=ResellerPackageManager::assertRechargeAllowed($assignment->as_array(),$active->as_array(),(int)$active['plan_id'],$assignment->as_array());
                }
                if(class_exists('User')){[, $additionalCost]=User::getBills($customerId);$price=round($price+(float)$additionalCost,2);}
                if(!is_finite($price)||$price<=0){$stats['skipped']++;continue;}
                require_once __DIR__.'/Balance.php'; require_once __DIR__.'/Package.php';
                $note='Automatic active-package renewal by five-minute cron; run '.$bucket;
                $invoice=Balance::purchase($customerId,$price,function()use($customerId,$active,$price,$key,$note,$expiryOverride){
                    return Package::rechargeUser($customerId,(string)$active['routers'],(int)$active['plan_id'],'Customer Wallet','Auto Renewal',$note,0,$price,$key,false,null,$expiryOverride);
                });
                if($invoice){$stats['renewed']++;echo 'Auto-renewed customer #'.$customerId.' package #'.(int)$active['plan_id'].' for Tk '.number_format($price,2).' invoice '.$invoice."
";}
                else{$q=$db->prepare('SELECT balance FROM tbl_customers WHERE id=?');$q->execute([$customerId]);$balance=(float)$q->fetchColumn();if($balance+0.0001<$price)$stats['insufficient']++;else $stats['skipped']++;}
            }catch(Throwable $error){$stats['errors']++;error_log('[Customer auto-renewal cron] customer #'.$customerId.': '.$error->getMessage());}
        }
        return $stats;
    }
}
