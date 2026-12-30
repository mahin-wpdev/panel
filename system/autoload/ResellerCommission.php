<?php
/** Canonical reseller wallet-top-up commission ledger; never writes legacy earnings. */
class ResellerCommission
{
    private static function db(): PDO { return ORM::get_db(); }

    /** Deterministic commission quote shared by every eligible top-up entry path. */
    public static function quote(float $amount, float $configuredRate, bool $enabled): array
    {
        if (!is_finite($amount) || $amount <= 0) throw new InvalidArgumentException('Top-up amount must be greater than zero.');
        $rate = $enabled ? max(0.0, min(100.0, $configuredRate)) : 0.0;
        $rate = round($rate, 2);
        return ['rate'=>$rate, 'commission'=>round($amount * $rate / 100, 2)];
    }

    public static function enabled(): bool
    {
        $row = ORM::for_table('tbl_appconfig')->where('setting','reseller_wallet_topup_commission_enabled')->find_one();
        return $row ? (string)$row['value'] === '1' : false;
    }

    public static function setEnabled(bool $enabled, int $actorId): void
    {
        if ($actorId < 1) throw new InvalidArgumentException('Admin actor is required.');
        $db=self::db(); $db->beginTransaction();
        try {
            $q=$db->prepare("INSERT INTO tbl_appconfig(setting,value) VALUES('reseller_wallet_topup_commission_enabled',?) ON DUPLICATE KEY UPDATE value=VALUES(value)");
            $q->execute([$enabled?'1':'0']);
            $audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(NULL,?,'reseller.commission.settings',?,NOW())");
            $audit->execute([$actorId,json_encode(['enabled'=>$enabled],JSON_UNESCAPED_SLASHES)]);
            $db->commit();
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }

    /** Must be called inside the wallet top-up credit transaction. */
    public static function recordWalletTopup(PDO $db, array $request, float $commission, float $rate, string $reference): void
    {
        $commission=round(max(0,$commission),2); $rate=max(0,min(100,$rate));
        $key='wallet-topup-commission:'.(int)$request['id'];
        $q=$db->prepare("INSERT INTO tbl_profit_events
            (recharge_id,event_type,source_type,source_id,idempotency_key,customer_id,owner_reseller_id,actor_type,method,
             recharge_amount,base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,reseller_income,
             status,actor_id,note,effective_on,created_at)
            VALUES(NULL,'wallet_topup_commission','reseller_wallet_topup',?,?,?,?,?,?,?,?,?,'percentage',?,0,0,?,'earned',NULL,?,CURDATE(),NOW())");
        $q->execute([(int)$request['id'],$key,0,(int)$request['reseller_id'],'reseller','Reseller Wallet Top-up',
            (float)$request['amount'],(float)$request['amount'],$commission,$rate,$commission,
            'Verified reseller wallet top-up '.$reference]);
    }

    /** Admin-created reseller wallet credits also receive the configured top-up commission. */
    public static function recordAdminWalletCredit(PDO $db, int $resellerId, float $deposit, float $commission, float $rate, int $adminId, string $operationReference): void
    {
        $commission=round(max(0,$commission),2);$rate=max(0,min(100,$rate));
        $key='wallet-topup-commission:'.$operationReference;
        $q=$db->prepare("INSERT INTO tbl_profit_events
            (recharge_id,event_type,source_type,source_id,idempotency_key,customer_id,owner_reseller_id,actor_type,method,
             recharge_amount,base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,reseller_income,
             status,actor_id,note,effective_on,created_at)
            VALUES(NULL,'wallet_topup_commission','admin_wallet_credit',NULL,?,0,?,'admin','Admin Wallet Top-up',
            ?, ?, ?, 'percentage', ?,0,0,?,'earned',?,?,CURDATE(),NOW())");
        $q->execute([$key,$resellerId,$deposit,$deposit,$commission,$rate,$commission,$adminId,
            'Admin wallet top-up '.$operationReference]);
    }

    /** Verified Admin SMS reseller top-ups use the same bonus rules as manual credits. */
    public static function recordSmsWalletTopup(PDO $db, int $resellerId, float $deposit, float $commission, float $rate, string $operationReference): void
    {
        $commission=round(max(0,$commission),2);$rate=max(0,min(100,$rate));
        if($commission<=0)return;
        $key='wallet-topup-commission:'.$operationReference;
        $q=$db->prepare("INSERT INTO tbl_profit_events
            (recharge_id,event_type,source_type,source_id,idempotency_key,customer_id,owner_reseller_id,actor_type,method,
             recharge_amount,base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,reseller_income,
             status,actor_id,note,effective_on,created_at)
            VALUES(NULL,'wallet_topup_commission','reseller_wallet_topup',NULL,?,0,?,'reseller','Verified SMS Wallet Top-up',
            ?, ?, ?, 'percentage', ?,0,0,?,'earned',NULL,?,CURDATE(),NOW())");
        $q->execute([$key,$resellerId,$deposit,$deposit,$commission,$rate,$commission,'Verified SMS reseller wallet top-up '.$operationReference]);
    }

    /** Signed, append-only admin adjustment with idempotency and activity audit. */
    public static function adjust(int $resellerId, string $signedAmount, int $adminId, string $note, string $operationKey): array
    {
        if($resellerId<1||$adminId<1)throw new InvalidArgumentException('Select a valid reseller and Admin actor.');
        if(!preg_match('/^-?[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D',trim($signedAmount)))throw new InvalidArgumentException('Enter a signed adjustment amount.');
        $delta=round((float)$signedAmount,2); if(abs($delta)<0.01)throw new InvalidArgumentException('Adjustment must be at least 0.01.');
        $note=trim($note); if($note==='')throw new InvalidArgumentException('A reason is required.');
        if(!preg_match('/^[a-f0-9]{32,64}$/i',$operationKey))throw new InvalidArgumentException('Invalid operation reference.');
        $key='admin-commission-adjustment:'.strtolower($operationKey); $db=self::db(); $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT id,owner_reseller_id,reseller_income FROM tbl_profit_events WHERE idempotency_key=? FOR UPDATE');$q->execute([$key]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if($old){if((int)$old['owner_reseller_id']!==$resellerId)throw new RuntimeException('This commission operation reference was already used for another reseller.');$db->commit();return ['duplicate'=>true,'event_id'=>(int)$old['id'],'amount'=>(float)$old['reseller_income']];}
            $q=$db->prepare('SELECT id FROM tbl_resellers WHERE id=? FOR UPDATE');$q->execute([$resellerId]);if(!$q->fetchColumn())throw new RuntimeException('Reseller not found.');
            $q=$db->prepare("INSERT INTO tbl_profit_events
                (recharge_id,event_type,source_type,source_id,idempotency_key,customer_id,owner_reseller_id,actor_type,method,
                 recharge_amount,base_cost,gross_profit,profit_type,profit_value,direct_income,admin_share,reseller_income,
                 status,actor_id,note,effective_on,created_at)
                VALUES(NULL,'admin_commission_adjustment','admin_adjustment',NULL,?,0,?,'admin','Admin Commission Adjustment',
                0,0,?, 'fixed',?,0,0,?,'earned',?,?,CURDATE(),NOW())");
            $q->execute([$key,$resellerId,abs($delta),abs($delta),$delta,$adminId,substr($note,0,255)]);
            $eventId=(int)$db->lastInsertId();
            $audit=$db->prepare("INSERT INTO tbl_reseller_activity_logs(reseller_id,user_id,action,details,created_at) VALUES(?,?,'reseller.commission.adjusted',?,NOW())");
            $audit->execute([$resellerId,$adminId,json_encode(['event_id'=>$eventId,'amount'=>$delta,'note'=>$note,'reference'=>$key],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
            $db->commit();return ['duplicate'=>false,'event_id'=>$eventId,'amount'=>$delta];
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }
}
