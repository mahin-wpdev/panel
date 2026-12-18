<?php
/** Admin-owned reseller package assignments, pricing and change policies. */
final class ResellerPackageManager
{
    private static function db(): PDO { return ORM::get_db(); }

    public static function validatePrice($value): string
    {
        $value = trim((string)$value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Package price must be a valid amount with up to two decimal places.');
        }
        $amount = round((float)$value, 2);
        if ($amount < 0.01 || $amount > 100000000) {
            throw new InvalidArgumentException('Package price must be between 0.01 and 100000000.');
        }
        return number_format($amount, 2, '.', '');
    }

    public static function saveAdminAssignments(int $resellerId, array $settings, int $adminId): int
    {
        if ($resellerId < 1 || !ORM::for_table('tbl_resellers')->find_one($resellerId)) {
            throw new InvalidArgumentException('Select a valid reseller.');
        }
        if (count($settings) > 1000) throw new InvalidArgumentException('Too many package settings were submitted.');
        $db = self::db();
        $changes = [];
        $db->beginTransaction();
        try {
            $resellerLock = $db->prepare('SELECT id FROM tbl_resellers WHERE id=? FOR UPDATE');
            $resellerLock->execute([$resellerId]);
            if (!$resellerLock->fetchColumn()) throw new RuntimeException('Reseller was not found.');
            $find = $db->prepare('SELECT * FROM tbl_reseller_packages WHERE reseller_id=? AND plan_id=? FOR UPDATE');
            $planQuery = $db->prepare('SELECT id,price,enabled FROM tbl_plans WHERE id=?');
            $insert = $db->prepare("INSERT INTO tbl_reseller_packages (reseller_id,plan_id,customer_price,base_cost,profit_type,profit_value,status,allow_package_change,expiry_policy,created_at,updated_at) VALUES (?,?,?,?,'percentage',0,?,?,?,NOW(),NOW())");
            $update = $db->prepare("UPDATE tbl_reseller_packages SET customer_price=?,base_cost=?,status=?,allow_package_change=?,expiry_policy=?,updated_at=NOW() WHERE id=? AND reseller_id=?");
            foreach ($settings as $rawPlanId => $row) {
                $planId = filter_var($rawPlanId, FILTER_VALIDATE_INT);
                if (!$planId || $planId < 1 || !is_array($row)) throw new InvalidArgumentException('Invalid package selection.');
                $planQuery->execute([$planId]);
                $plan = $planQuery->fetch(PDO::FETCH_ASSOC);
                if (!$plan) throw new InvalidArgumentException('A selected package no longer exists.');
                $assigned = !empty($row['assigned']) && (string)$row['assigned'] === '1';
                $allowChange = !empty($row['allow_package_change']) && (string)$row['allow_package_change'] === '1' ? 1 : 0;
                $expiryPolicy = (string)($row['expiry_policy'] ?? 'standard');
                if (!in_array($expiryPolicy, ['standard','block_early_change','carry_forward'], true)) throw new InvalidArgumentException('Invalid customer expiry policy.');
                $find->execute([$resellerId, $planId]);
                $existing = $find->fetch(PDO::FETCH_ASSOC);
                if (!$existing && !$assigned) continue;
                $priceInput = trim((string)($row['customer_price'] ?? ($existing['customer_price'] ?? $plan['price'])));
                if ($assigned) $price = self::validatePrice($priceInput);
                else {
                    if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $priceInput)) throw new InvalidArgumentException('Package price must be a valid amount with up to two decimal places.');
                    $price = number_format(round((float)$priceInput,2),2,'.','');
                }
                $status = $assigned && (int)$plan['enabled'] === 1 ? 1 : 0;
                $before = $existing ? [
                    'status'=>(int)$existing['status'], 'customer_price'=>(string)$existing['customer_price'],
                    'allow_package_change'=>(int)$existing['allow_package_change'], 'expiry_policy'=>(string)$existing['expiry_policy']
                ] : null;
                $after = ['status'=>$status, 'customer_price'=>$price, 'allow_package_change'=>$allowChange, 'expiry_policy'=>$expiryPolicy];
                if ($existing) {
                    $update->execute([$price, number_format((float)$plan['price'],2,'.',''), $status, $allowChange, $expiryPolicy, (int)$existing['id'], $resellerId]);
                } else {
                    $insert->execute([$resellerId,$planId,$price,number_format((float)$plan['price'],2,'.',''),$status,$allowChange,$expiryPolicy]);
                }
                if ($before !== $after) $changes[] = ['plan_id'=>$planId,'before'=>$before,'after'=>$after];
            }
            if ($changes) {
                $audit = $db->prepare("INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,action,details,created_at) VALUES (?,?, 'reseller.package_settings_updated', ?, NOW())");
                $audit->execute([$resellerId,$adminId,json_encode(['changes'=>$changes],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
            }
            $db->commit();
            return count($changes);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function assertRechargeAllowed(array $assignment, ?array $activeRecharge, int $newPlanId, ?array $currentAssignment = null): ?string
    {
        if (!$activeRecharge || (int)$activeRecharge['plan_id'] === $newPlanId) return null;
        if ((int)($assignment['allow_package_change'] ?? 1) !== 1
            || ($currentAssignment !== null && (int)($currentAssignment['allow_package_change'] ?? 1) !== 1)) {
            throw new RuntimeException('Admin has disabled package changes for this reseller package.');
        }
        $policySource = $currentAssignment ?? $assignment;
        $policy = (string)($policySource['expiry_policy'] ?? 'standard');
        $expiry = strtotime((string)$activeRecharge['expiration'].' '.(string)$activeRecharge['time']);
        $hasRemaining = $expiry !== false && $expiry > time();
        if ($policy === 'block_early_change' && $hasRemaining) {
            throw new RuntimeException('Package change is blocked until the current customer package expires.');
        }
        if ($policy !== 'carry_forward' || !$hasRemaining) return null;
        $plan = ORM::for_table('tbl_plans')->where('id',$newPlanId)->where('enabled',1)->find_one();
        if (!$plan) throw new RuntimeException('Selected package is unavailable.');
        $validity = (float)$plan['validity'];
        if ($validity <= 0) throw new RuntimeException('Selected package validity is invalid.');
        $date = (new DateTimeImmutable('@'.$expiry))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $unit = strtolower((string)$plan['validity_unit']);
        $modifier = match ($unit) {
            'months', 'period' => '+'.(int)$validity.' months',
            'days' => '+'.(int)$validity.' days',
            'hrs' => '+'.(int)round($validity).' hours',
            'mins' => '+'.(int)round($validity).' minutes',
            default => null,
        };
        if ($modifier === null) throw new RuntimeException('Selected package validity unit is unsupported by the carry-forward policy.');
        return $date->modify($modifier)->format('Y-m-d H:i:s');
    }

    public static function auditCustomerChange(int $resellerId, int $customerId, int $actorId, ?array $previous, array $plan, string $price, string $invoice, ?string $expiryOverride): void
    {
        $db = self::db();
        $details = [
            'previous_plan_id'=>$previous ? (int)$previous['plan_id'] : null,
            'previous_package'=>$previous ? (string)$previous['namebp'] : null,
            'new_plan_id'=>(int)$plan['id'], 'new_package'=>(string)$plan['name_plan'],
            'customer_price'=>$price, 'invoice'=>$invoice, 'expiry_override'=>$expiryOverride
        ];
        $q = $db->prepare("INSERT INTO tbl_reseller_activity_logs (reseller_id,user_id,customer_id,action,details,created_at) VALUES (?,?,?,'customer.package_changed',?,NOW())");
        $q->execute([$resellerId,$actorId,$customerId,json_encode($details,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
    }
}
