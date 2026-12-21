<?php
/** Reseller-wallet-funded prorata extension of an Admin-assigned active package. */
require_once __DIR__.'/ResellerPackageManager.php';
require_once __DIR__.'/ResellerWallet.php';

class ResellerExpiryExtension
{
    private static function validityDays(array $plan): float
    {
        $value=(float)($plan['validity']??0);
        if($value<=0)return 0;
        $unit=strtolower((string)($plan['validity_unit']??''));
        if($unit==='days')return $value;
        if($unit==='hrs')return $value/24;
        if($unit==='mins')return $value/1440;
        if($unit==='months'||$unit==='period'){
            $start=new DateTimeImmutable('today');
            $end=$start->modify('+'.(int)$value.' months');
            return max(1,(float)$start->diff($end)->days);
        }
        return 0;
    }

    private static function taxAmount(float $baseAmount): float
    {
        global $config;
        if(($config['enable_tax']??'no')!=='yes')return 0.0;
        $rateSetting=$config['tax_rate']??0;
        $rate=$rateSetting==='custom'?(float)($config['custom_tax_rate']??0):(float)$rateSetting;
        return round((float)Package::tax($baseAmount,$rate),2);
    }

    public static function extend(int $resellerId,int $customerId,int $extraDays,string $operationKey,int $actorId): array
    {
        if($resellerId<1||$customerId<1||$actorId<1)throw new InvalidArgumentException('Invalid reseller/customer operation.');
        if($extraDays<1||$extraDays>365)throw new InvalidArgumentException('Extension must be between 1 and 365 days.');
        if(!preg_match('/^[a-f0-9]{32}$/i',$operationKey))throw new InvalidArgumentException('Invalid operation reference.');

        $db=ORM::get_db();
        $lockName='jm_wallet_'.$customerId;
        $lock=$db->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Customer wallet is busy; retry shortly.');

        try{
            $q=$db->prepare('SELECT * FROM tbl_reseller_expiry_extension_operations WHERE operation_key=? LIMIT 1');
            $q->execute([$operationKey]);
            $prior=$q->fetch(PDO::FETCH_ASSOC);
            if($prior){
                if((int)$prior['reseller_id']!==$resellerId||(int)$prior['customer_id']!==$customerId)throw new RuntimeException('Operation reference is already in use.');
                if($prior['status']==='completed')return ['duplicate'=>true,'invoice'=>$prior['invoice'],'amount'=>(float)$prior['amount'],'expires_at'=>$prior['expiry_after']];
                throw new RuntimeException('This expiry operation is already processing or needs Admin reconciliation. Do not submit it again.');
            }

            $q=$db->prepare("SELECT id,username,balance,status,approval_status,reseller_id FROM tbl_customers WHERE id=? AND reseller_id=? AND archived_at IS NULL FOR UPDATE");
            $q->execute([$customerId,$resellerId]);
            $customer=$q->fetch(PDO::FETCH_ASSOC);
            if(!$customer)throw new RuntimeException('Customer does not belong to this reseller.');
            if($customer['status']!=='Active'||$customer['approval_status']!=='approved')throw new RuntimeException('Customer must be approved and active.');

            $q=$db->prepare("SELECT * FROM tbl_user_recharges WHERE customer_id=? AND status='on' AND routers NOT IN ('balance','Custom Balance') ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$customerId]);
            $active=$q->fetch(PDO::FETCH_ASSOC);
            if(!$active)throw new RuntimeException('Customer has no active internet package to extend.');

            $plan=ORM::for_table('tbl_plans')->where('id',(int)$active['plan_id'])->where('enabled',1)->find_one();
            if(!$plan)throw new RuntimeException('The active package is no longer enabled.');
            $assigned=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$resellerId)->where('plan_id',(int)$plan['id'])->where('status',1)->find_one();
            if(!$assigned)throw new RuntimeException('The active package is not assigned to this reseller.');

            $validityDays=self::validityDays($plan->as_array());
            $packagePrice=(float)ResellerPackageManager::validatePrice($assigned['customer_price']);
            if($validityDays<=0||$packagePrice<=0)throw new RuntimeException('Package validity or Admin price is invalid.');
            $baseAmount=round(($packagePrice/$validityDays)*$extraDays,2);
            if($baseAmount<0.01)throw new RuntimeException('Prorata extension amount is below the minimum charge.');
            $taxAmount=self::taxAmount($baseAmount);
            $totalAmount=round($baseAmount+$taxAmount,2);

            $oldTs=strtotime((string)$active['expiration'].' '.(string)$active['time']);
            $baseTs=($oldTs!==false&&$oldTs>time())?$oldTs:time();
            $expiryAfter=date('Y-m-d H:i:s',$baseTs+($extraDays*86400));
            $expiryBefore=$oldTs===false?null:date('Y-m-d H:i:s',$oldTs);

            $q=$db->prepare("INSERT INTO tbl_reseller_expiry_extension_operations
                (operation_key,reseller_id,customer_id,plan_id,extra_days,amount,expiry_before,expiry_after,status,actor_id,created_at,updated_at)
                VALUES(?,?,?,?,?,?,?,?,'processing',?,NOW(),NOW())");
            $q->execute([$operationKey,$resellerId,$customerId,(int)$plan['id'],$extraDays,$totalAmount,$expiryBefore,$expiryAfter,$actorId]);

            $note='Reseller wallet expiry extension: '.$extraDays.' day(s); package '.$plan['name_plan'].
                '; prorata '.$baseAmount.'; tax '.$taxAmount.'; operation '.$operationKey;
            try{
                $invoice=ResellerWallet::purchaseCustomer($resellerId,$customerId,$totalAmount,$operationKey,function()use($customerId,$plan,$baseAmount,$taxAmount,$operationKey,$expiryAfter,$note){
                    return Package::rechargeUser($customerId,(string)$plan['routers'],(int)$plan['id'],
                        'Reseller Wallet','Reseller Expiry Extension',$note,$taxAmount,$baseAmount,$operationKey,false,null,$expiryAfter);
                });
                if(!is_string($invoice)||$invoice==='')throw new RuntimeException('Package engine did not confirm expiry extension.');
                $txn=ORM::for_table('tbl_transactions')->where('invoice',$invoice)->where('user_id',$customerId)->find_one();
                if(!$txn)throw new RuntimeException('Expiry extension invoice is missing; Admin review required.');

                $q=$db->prepare("UPDATE tbl_reseller_expiry_extension_operations SET status='completed',invoice=?,customer_balance_after=?,result_message=NULL,updated_at=NOW() WHERE operation_key=? AND status='processing'");
                $q->execute([$invoice,(float)$customer['balance'],$operationKey]);
                if($q->rowCount()!==1)throw new RuntimeException('Could not finalize expiry extension record; Admin reconciliation required.');
                $q=$db->prepare('INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,customer_id,action,details,created_at) VALUES(?,?,?,\'customer_expiry_extended\',?,NOW())');
                $q->execute([$resellerId,$actorId,$customerId,'Extra '.$extraDays.' days; reseller wallet debit '.$totalAmount.'; expiry '.$expiryAfter.'; invoice '.$invoice]);
                return ['duplicate'=>false,'invoice'=>$invoice,'amount'=>$totalAmount,'expires_at'=>$expiryAfter,'reseller_wallet_charged'=>$totalAmount,'customer_balance'=>(float)$customer['balance']];
            }catch(Throwable $error){
                $status=(stripos($error->getMessage(),'reconciliation')!==false||stripos($error->getMessage(),'reserved')!==false||stripos($error->getMessage(),'review')!==false)?'review':'failed';
                $u=$db->prepare('UPDATE tbl_reseller_expiry_extension_operations SET status=?,result_message=?,updated_at=NOW() WHERE operation_key=? AND status=\'processing\'');
                $u->execute([$status,mb_substr($error->getMessage(),0,500),$operationKey]);
                throw new RuntimeException(($status==='review'?'Expiry extension needs Admin reconciliation; do not retry this reference. ':'Expiry extension failed. ').$error->getMessage(),0,$error);
            }
        }finally{
            $release=$db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }
}
