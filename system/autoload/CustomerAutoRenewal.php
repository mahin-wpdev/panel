<?php
/** Service-agnostic expiry-based wallet auto-renewal with stable per-entitlement idempotency. */
final class CustomerAutoRenewal
{
 public static function afterCredit(int $customerId,float $balanceBefore,float $balanceAfter,string $operationKey): array
 {
  $out=['core_renewed'=>0,'vpn_renewed'=>0,'skipped'=>0,'errors'=>0];
  global $config;
  if($customerId<1||$operationKey===''||($config['enable_balance']??'no')!=='yes'||$balanceAfter<=$balanceBefore)return $out;
  try{
   $db=ORM::get_db();
   $rows=$db->prepare("SELECT r.id,r.plan_id,r.routers,r.type,r.expiration,r.time FROM tbl_user_recharges r
    JOIN tbl_plans p ON p.id=r.plan_id WHERE r.customer_id=? AND r.status IN ('on','off') AND p.enabled=1
    AND r.id=(SELECT MAX(x.id) FROM tbl_user_recharges x WHERE x.customer_id=r.customer_id AND x.type=r.type AND x.routers=r.routers)
    ORDER BY r.id");
   $rows->execute([$customerId]);
   foreach($rows->fetchAll(PDO::FETCH_ASSOC) as $row){
    try{
     $c=ORM::for_table('tbl_customers')->where('id',$customerId)->find_one();$p=ORM::for_table('tbl_plans')->where('id',(int)$row['plan_id'])->find_one();
     if(!$c||!$p||(int)$c['auto_renewal']!==1||(string)$c['status']!=='Active')continue;
     $price=round((float)$p['price'],2);$expiryOverride=null;$rid=(int)($c['reseller_id']??0);
     if($rid>0){$as=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$row['plan_id'])->where('status',1)->find_one();if(!$as)continue;$price=round((float)$as['customer_price'],2);if(class_exists('ResellerPackageManager')){$active=ORM::for_table('tbl_user_recharges')->where('id',(int)$row['id'])->find_one();$expiryOverride=ResellerPackageManager::assertRechargeAllowed($as->as_array(),$active->as_array(),(int)$row['plan_id'],$as->as_array());}}
     if(class_exists('User')){[, $extra]=User::getBills($customerId);$price=round($price+(float)$extra,2);}
     if(!is_finite($price)||$price<=0)continue;
     require_once __DIR__.'/Balance.php';require_once __DIR__.'/Package.php';
     $note='Automatic service renewal after wallet credit; event '.$operationKey;
     for($cycle=0;$cycle<120;$cycle++){
      $wallet=$db->prepare('SELECT balance FROM tbl_customers WHERE id=?');$wallet->execute([$customerId]);
      if((float)$wallet->fetchColumn()+0.0001<$price)break;
      $key=substr(hash('sha256','auto-renew-credit:core:'.$operationKey.':'.(int)$row['id'].':cycle:'.$cycle),0,32);
      $q=$db->prepare('SELECT id FROM tbl_transactions WHERE recharge_operation_key=? LIMIT 1');$q->execute([$key]);
      if($q->fetchColumn())continue;
      $invoice=Balance::purchase($customerId,$price,function()use($customerId,$row,$price,$key,$note,$expiryOverride){
       return Package::rechargeUser($customerId,(string)$row['routers'],(int)$row['plan_id'],'Customer Wallet','Auto Renewal',$note,0,$price,$key,false,null,$expiryOverride);
      });
      if(!$invoice)break;
      $out['core_renewed']++;
     }
    }catch(Throwable $e){$out['errors']++;error_log('[Auto-renew after credit core] '.$e->getMessage());}
   }
   $q=$db->prepare("SELECT s.id,s.plan_id,s.router_limit,s.expires_at,p.name,p.price,p.validity_days
    FROM tbl_managed_vpn_subscriptions s JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id
    WHERE s.customer_id=? AND s.status IN ('active','expired') AND p.enabled=1 ORDER BY s.id");
   $q->execute([$customerId]);
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $sub){
    $sid=(int)$sub['id'];$slots=max(1,(int)$sub['router_limit']);$amount=round((float)$sub['price']*$slots,2);$days=(int)$sub['validity_days'];
    if($amount<=0||$balanceBefore+0.0001>=$amount||$balanceAfter+0.0001<$amount||$days<1||$days>3650)continue;
    $ln='jm_wallet_'.$customerId;$l=$db->prepare('SELECT GET_LOCK(?,0)');$l->execute([$ln]);if((int)$l->fetchColumn()!==1){$out['skipped']++;continue;}
    try{
     $db->beginTransaction();
     $q=$db->prepare('SELECT balance,auto_renewal,status,reseller_id FROM tbl_customers WHERE id=? FOR UPDATE');$q->execute([$customerId]);$c=$q->fetch(PDO::FETCH_ASSOC);
     $q=$db->prepare("SELECT id,router_limit,expires_at,status FROM tbl_managed_vpn_subscriptions WHERE id=? FOR UPDATE");$q->execute([$sid]);$a=$q->fetch(PDO::FETCH_ASSOC);
     if(!$c||!$a||(int)$c['auto_renewal']!==1||$c['status']!=='Active'||!in_array($a['status'],['active','expired'],true)){$db->rollBack();continue;}
     $key=substr(hash('sha256','auto-renew-credit:managed-vpn:'.$operationKey.':'.$sid),0,32);
     $q=$db->prepare('SELECT id FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');$q->execute([$key]);if($q->fetchColumn()){$db->rollBack();continue;}
     if((float)$c['balance']+0.0001<$amount){$db->rollBack();continue;}
     $base=new DateTimeImmutable($a['expires_at']);$now=new DateTimeImmutable('now');if($base<$now)$base=$now;$expires=$base->modify('+'.$days.' days');
     $u=$db->prepare('UPDATE tbl_customers SET balance=balance-? WHERE id=? AND balance>=?');$u->execute([$amount,$customerId,$amount]);if($u->rowCount()!==1)throw new RuntimeException('VPN wallet debit failed.');
     $u=$db->prepare("UPDATE tbl_managed_vpn_subscriptions SET expires_at=?,amount=amount+?,billing_status='paid',billing_operation_key=?,updated_at=NOW() WHERE id=? AND status IN ('active','expired')");$u->execute([$expires->format('Y-m-d H:i:s'),$amount,$key,$sid]);if($u->rowCount()!==1)throw new RuntimeException('VPN renewal update failed.');
     $q=$db->prepare("INSERT INTO tbl_managed_vpn_payments(customer_id,reseller_id,plan_id,subscription_id,amount,quantity,payment_method,status,operation_key,created_at) VALUES(?,?,?,?,?,?,'wallet','paid',?,NOW())");$q->execute([$customerId,(int)$c['reseller_id'],(int)$sub['plan_id'],$sid,$amount,$slots,$key]);
     $q=$db->prepare("INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES(0,?,?,'system',0,'auto_renewal_paid',?)");$q->execute([$customerId,(int)$c['reseller_id'],'Subscription #'.$sid.' renewed after wallet credit; amount '.$amount]);
     $db->commit();$out['vpn_renewed']++;
     try {
      if(!class_exists('CustomerEventNotifications'))require_once __DIR__.'/CustomerEventNotifications.php';
      CustomerEventNotifications::notify($customerId,'customer_managed_vpn_purchase',[
       'package'=>(string)$sub['name'].' (Auto Renewal)',
       'amount'=>number_format($amount,2,'.',''),
       'expiry'=>$expires->format('d-M-Y')
      ],'managed-vpn-auto-renew:'.$key);
     } catch(Throwable $notifyError) { error_log('[VPN auto-renew notification] '.$notifyError->getMessage()); }
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$out['errors']++;error_log('[Auto-renew after credit VPN] '.$e->getMessage());}
    finally{$r=$db->prepare('SELECT RELEASE_LOCK(?)');$r->execute([$ln]);}
   }
  }catch(Throwable $e){$out['errors']++;error_log('[Auto-renew after credit] '.$e->getMessage());}
  return $out;
 }

 public static function processCronRenewals(int $limit=1000): array
 {
  global $config;
  $s=['checked'=>0,'renewed'=>0,'insufficient'=>0,'skipped'=>0,'errors'=>0,'vpn_checked'=>0,'vpn_renewed'=>0,'vpn_insufficient'=>0,'vpn_skipped'=>0,'vpn_errors'=>0];
  if(isset($config['enable_balance'])&&$config['enable_balance']!=='yes')return $s;
  $db=ORM::get_db();$limit=max(1,min(5000,$limit));
  // Latest entitlement for each customer/service type/router, and only after expiry.
  $sql="SELECT r.id recharge_id,r.customer_id,r.plan_id,r.routers,r.type,r.expiration,r.time FROM tbl_user_recharges r
   JOIN tbl_customers c ON c.id=r.customer_id WHERE c.auto_renewal=1 AND c.status='Active'
   AND r.status IN ('on','off') AND TIMESTAMP(r.expiration,COALESCE(r.time,'23:59:59'))<=NOW()
   AND r.id=(SELECT MAX(x.id) FROM tbl_user_recharges x WHERE x.customer_id=r.customer_id AND x.type=r.type AND x.routers=r.routers)
   ORDER BY r.customer_id,r.id LIMIT ".(int)$limit;
  foreach($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row){
   $cid=(int)$row['customer_id'];$s['checked']++;
   try{
    $c=ORM::for_table('tbl_customers')->where('id',$cid)->find_one();$a=ORM::for_table('tbl_user_recharges')->where('id',(int)$row['recharge_id'])->find_one();$p=ORM::for_table('tbl_plans')->where('id',(int)$row['plan_id'])->find_one();
    if(!$c||!$a||!$p||(int)$c['auto_renewal']!==1||(string)$c['status']!=='Active'||(int)$p['enabled']!==1){$s['skipped']++;continue;}
    $price=round((float)$p['price'],2);$expiryOverride=null;$rid=(int)($c['reseller_id']??0);
    if($rid>0){$as=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',(int)$a['plan_id'])->where('status',1)->find_one();if(!$as){$s['skipped']++;continue;}$price=round((float)$as['customer_price'],2);if(class_exists('ResellerPackageManager'))$expiryOverride=ResellerPackageManager::assertRechargeAllowed($as->as_array(),$a->as_array(),(int)$a['plan_id'],$as->as_array());}
    if(class_exists('User')){[, $extra]=User::getBills($cid);$price=round($price+(float)$extra,2);}
    if(!is_finite($price)||$price<=0){$s['skipped']++;continue;}
    $due=(string)$row['expiration'].' '.(string)$row['time'];
    require_once __DIR__.'/Balance.php';require_once __DIR__.'/Package.php';$note='Automatic service renewal at expiry; recharge #'.(int)$row['recharge_id'];
    for($cycle=0;$cycle<120;$cycle++){
     $wallet=$db->prepare('SELECT balance FROM tbl_customers WHERE id=?');$wallet->execute([$cid]);
     if((float)$wallet->fetchColumn()+0.0001<$price){if($cycle===0)$s['insufficient']++;break;}
     $key=substr(hash('sha256','auto-renew:core:'.$cid.':'.(int)$row['recharge_id'].':'.$due.':cycle:'.$cycle),0,32);
     $q=$db->prepare('SELECT id FROM tbl_transactions WHERE recharge_operation_key=? LIMIT 1');$q->execute([$key]);if($q->fetchColumn())continue;
     $invoice=Balance::purchase($cid,$price,function()use($cid,$a,$price,$key,$note,$expiryOverride){return Package::rechargeUser($cid,(string)$a['routers'],(int)$a['plan_id'],'Customer Wallet','Auto Renewal',$note,0,$price,$key,false,null,$expiryOverride);});
     if($invoice){$s['renewed']++;continue;}
     $q=$db->prepare('SELECT balance FROM tbl_customers WHERE id=?');$q->execute([$cid]);
     if((float)$q->fetchColumn()+0.0001<$price)$s['insufficient']++;else$s['skipped']++;
     break;
    }
   }catch(Throwable $e){$s['errors']++;error_log('[Auto-renew core] #'.$cid.': '.$e->getMessage());}
  }
  // Managed VPN: same customer switch/shared wallet, renewal amount = plan price x existing router slots.
  try{
   $q=$db->query("SELECT s.id,s.customer_id,s.plan_id FROM tbl_managed_vpn_subscriptions s JOIN tbl_customers c ON c.id=s.customer_id JOIN tbl_managed_vpn_plans p ON p.id=s.plan_id WHERE c.auto_renewal=1 AND c.status='Active' AND s.status='active' AND s.expires_at<=NOW() AND p.enabled=1 ORDER BY s.expires_at,s.id LIMIT ".(int)$limit);
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $sub){
    $s['vpn_checked']++;$cid=(int)$sub['customer_id'];$sid=(int)$sub['id'];$ln='jm_wallet_'.$cid;$l=$db->prepare('SELECT GET_LOCK(?,0)');$l->execute([$ln]);if((int)$l->fetchColumn()!==1){$s['vpn_skipped']++;continue;}
    try{
     $db->beginTransaction();$q=$db->prepare('SELECT id,balance,reseller_id,auto_renewal,status FROM tbl_customers WHERE id=? FOR UPDATE');$q->execute([$cid]);$c=$q->fetch(PDO::FETCH_ASSOC);
     $q=$db->prepare('SELECT id,plan_id,router_limit,expires_at,status FROM tbl_managed_vpn_subscriptions WHERE id=? FOR UPDATE');$q->execute([$sid]);$a=$q->fetch(PDO::FETCH_ASSOC);
     $q=$db->prepare('SELECT id,name,price,validity_days,enabled FROM tbl_managed_vpn_plans WHERE id=? FOR UPDATE');$q->execute([(int)$sub['plan_id']]);$p=$q->fetch(PDO::FETCH_ASSOC);
     if(!$c||!$a||!$p||(int)$c['auto_renewal']!==1||$c['status']!=='Active'||$a['status']!=='active'||(int)$p['enabled']!==1||strtotime($a['expires_at'])>time()){$db->rollBack();$s['vpn_skipped']++;continue;}
     $slots=max(1,(int)$a['router_limit']);$amount=round((float)$p['price']*$slots,2);$days=(int)$p['validity_days'];if(!is_finite($amount)||$amount<=0||$days<1||$days>3650){$db->rollBack();$s['vpn_skipped']++;continue;}
     $key=substr(hash('sha256','auto-renew:managed-vpn:'.$sid.':'.$a['expires_at']),0,32);$q=$db->prepare('SELECT id FROM tbl_managed_vpn_payments WHERE operation_key=? LIMIT 1 FOR UPDATE');$q->execute([$key]);if($q->fetchColumn()){$db->rollBack();$s['vpn_skipped']++;continue;}
     if((float)$c['balance']+0.0001<$amount){$db->rollBack();$s['vpn_insufficient']++;continue;}
     $base=new DateTimeImmutable($a['expires_at']);$now=new DateTimeImmutable('now');if($base<$now)$base=$now;$expires=$base->modify('+'.$days.' days');
     $u=$db->prepare('UPDATE tbl_customers SET balance=balance-? WHERE id=? AND balance>=?');$u->execute([$amount,$cid,$amount]);if($u->rowCount()!==1)throw new RuntimeException('VPN wallet debit failed.');
     $u=$db->prepare("UPDATE tbl_managed_vpn_subscriptions SET expires_at=?,amount=amount+?,billing_status='paid',billing_operation_key=?,updated_at=NOW() WHERE id=? AND status='active' AND expires_at<=NOW()");$u->execute([$expires->format('Y-m-d H:i:s'),$amount,$key,$sid]);if($u->rowCount()!==1)throw new RuntimeException('VPN renewal update failed.');
     $q=$db->prepare("INSERT INTO tbl_managed_vpn_payments(customer_id,reseller_id,plan_id,subscription_id,amount,quantity,payment_method,status,operation_key,created_at) VALUES(?,?,?,?,?,?,'wallet','paid',?,NOW())");$q->execute([$cid,(int)$c['reseller_id'],(int)$p['id'],$sid,$amount,$slots,$key]);
     $q=$db->prepare("INSERT INTO tbl_managed_vpn_events(site_id,customer_id,reseller_id,actor_type,actor_id,event_type,details) VALUES(0,?,?,'system',0,'auto_renewal_paid',?)");$q->execute([$cid,(int)$c['reseller_id'],'Subscription #'.$sid.' · '.$p['name'].' · router slots '.$slots.' · amount '.$amount]);
     $db->commit();$s['vpn_renewed']++;
     try{if(!class_exists('CustomerEventNotifications'))require_once __DIR__.'/CustomerEventNotifications.php';CustomerEventNotifications::notify($cid,'customer_managed_vpn_purchase',['package'=>(string)$p['name'].' (Auto Renewal)','amount'=>number_format($amount,2,'.',''),'expiry'=>$expires->format('d-M-Y')],'managed-vpn-auto-renew:'.$key);}catch(Throwable $ne){error_log('[VPN auto-renew notification] '.$ne->getMessage());}
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$s['vpn_errors']++;error_log('[VPN auto-renew] subscription #'.$sid.': '.$e->getMessage());}
    finally{$r=$db->prepare('SELECT RELEASE_LOCK(?)');$r->execute([$ln]);}
   }
  }catch(Throwable $e){$s['vpn_errors']++;error_log('[VPN auto-renew scan] '.$e->getMessage());}
  return $s;
 }
}
