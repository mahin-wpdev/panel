<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/



class Package
{
    /**
     * @param int   $id_customer String user identifier
     * @param string $router_name router name for this package
     * @param int   $plan_id plan id for this package
     * @param string $gateway payment gateway name
     * @param string $channel channel payment gateway
     * @param array $pgids payment gateway ids
     * @return boolean
     */
    public static function rechargeUser($id_customer, $router_name, $plan_id, $gateway, $channel, $note = '', $taxAmount = 0, $priceOverride = null, ?string $operationKey = null, bool $skipProvisioning = false, ?string $invoiceOverride = null, ?string $expiryOverride = null)
    {
        // Every channel funnels through this lock, so web, mobile, cron and
        // gateway callbacks cannot mutate one customer's entitlement together.
        $id = (int)$id_customer;
        $key = $id > 0 ? (string)$id : 'voucher-' . substr(hash('sha256', (string)$channel), 0, 32);
        $lockName = 'jm_recharge_' . $key;
        $db = ORM::get_db();
        $operationKey = $operationKey ?: bin2hex(random_bytes(16));
        $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) return false;
        try {
            if ($id > 0 && !$skipProvisioning && class_exists('RechargeOutbox')) {
                RechargeOutbox::processProvisioned(10, $id);
                if (RechargeOutbox::hasOutstandingCustomer($db, $id)) {
                    throw new RuntimeException('A previous recharge for this customer needs reconciliation before another recharge can run.');
                }
            }
            $result = self::rechargeUserLocked($id_customer, $router_name, $plan_id, $gateway, $channel, $note, $taxAmount, $priceOverride, $operationKey, $skipProvisioning, $invoiceOverride, $expiryOverride);
            if ($id > 0 && is_string($result) && $result !== '' && stripos((string)$channel, 'Expiry Date Update') === false) {
                try { $customer=ORM::for_table('tbl_customers')->find_one($id); $active=ORM::for_table('tbl_user_recharges')->where('customer_id',$id)->where('status','on')->order_by_desc('id')->find_one(); if($customer && $active) { if(!class_exists('CustomerEventNotifications')) require_once __DIR__.'/CustomerEventNotifications.php'; $paid=0.0; try { $tx=ORM::for_table('tbl_transactions')->where('invoice',(string)$result)->find_one(); if($tx)$paid=(float)$tx['price']; } catch(Throwable $ignored) {} if($paid<=0 && $priceOverride!==null)$paid=(float)$priceOverride; if($paid<=0){$planRow=ORM::for_table('tbl_plans')->find_one((int)$active['plan_id']);if($planRow)$paid=(float)$planRow['price'];} $notificationBalance=(float)$customer['balance']; if(stripos((string)$channel,'Auto Renewal')!==false){$notificationBalance=max(0.0,round($notificationBalance-$paid,2));} CustomerEventNotifications::notify($id,'customer_recharge_done',['package'=>(string)$active['namebp'],'price'=>number_format($paid,2,'.',''),'balance'=>number_format($notificationBalance,2,'.',''),'expiry'=>trim((string)$active['expiration'].' '.(string)$active['time'])],(string)$operationKey); } } catch(Throwable $notifyError) { error_log('[Customer notification] recharge: '.$notifyError->getMessage()); }
            }
            return $result;
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    private static function rechargeUserLocked($id_customer, $router_name, $plan_id, $gateway, $channel, $note = '', $taxAmount = 0, $priceOverride = null, ?string $operationKey = null, bool $skipProvisioning = false, ?string $invoiceOverride = null, ?string $expiryOverride = null)
    {
        global $config, $admin, $c, $p, $b, $t, $d, $zero, $trx, $_app_stage, $isChangePlan;
        $date_only = date("Y-m-d");
        $time_only = date("H:i:s");
        $time = date("H:i:s");
        $inv = $invoiceOverride ?: "INV-" . Package::_raid();
        $isVoucher = false;
        $d = null;
        $c = [];
        if ($trx && $trx['status'] == 2) {
            // if its already paid, return it
            return;
        }

        if ($id_customer == '' or $router_name == '' or $plan_id == '') {
            return false;
        }
        if (trim($gateway) == 'Voucher' && $id_customer == 0) {
            $isVoucher = true;
        }

        $p = ORM::for_table('tbl_plans')->where('id', $plan_id)->find_one();
        if ($p && $priceOverride !== null) {
            $priceOverride = round((float)$priceOverride, 2);
            if (!is_finite($priceOverride) || $priceOverride < 0) {
                throw new InvalidArgumentException('Recharge price override must be a finite non-negative amount.');
            }
            $p['price'] = $priceOverride;
        }

        // RADIUS plans are independent of the incoming MikroTik/router label.
        // Normalize all recharge paths (SMS, gateway, admin and app).
        if ($p && (int) $p['is_radius'] === 1
            && $router_name !== 'balance' && $router_name !== 'Custom Balance') {
            $router_name = 'radius';
        }

        if (!$isVoucher) {
            $c = ORM::for_table('tbl_customers')->where('id', $id_customer)->find_one();
            if ($c['status'] != 'Active') {
                _alert(Lang::T('This account status') . ' : ' . Lang::T($c['status']), 'danger', "");
            }
        } else {
            $c = [
                'fullname' => $gateway,
                'email' => '',
                'username' => $channel,
                'password' => $channel,
            ];
        }

        $add_cost = 0;
        $bills = [];
        // Zero cost recharge
        if (isset($zero) && $zero == 1) {
            $p['price'] = 0;
        } else {
            // Additional cost
            list($bills, $add_cost) = User::getBills($id_customer);
            if ($add_cost != 0 && $router_name != 'balance') {
                foreach ($bills as $k => $v) {
                    $note .= $k . " : " . Lang::moneyFormat($v) . "\n";
                }
                $note .= $p['name_plan'] . " : " . Lang::moneyFormat($p['price']) . "\n";
            }
        }


        if (!$p['enabled']) {
            if (!isset($admin) || !isset($admin['id']) || empty($admin['id'])) {
                r2(getUrl('home'), 'e', Lang::T('Plan Not found'));
            }
            if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
                r2(getUrl('dashboard'), 'e', Lang::T('You do not have permission to access this page'));
            }
        }

        if ($p['validity_unit'] == 'Period') {
            // if customer has attribute Expired Date use it
            $day_exp = User::getAttribute("Expired Date", $c['id']);
            if (!$day_exp) {
                // if customer no attribute Expired Date use plan expired date
                $day_exp = 20;
                if ($p['prepaid'] == 'no') {
                    $day_exp = $p['expired_date'];
                }
                if (empty($day_exp)) {
                    $day_exp = 20;
                }
            }
        }



        if ($router_name == 'balance') {
            return self::rechargeBalance($c, $p, $gateway, $channel);
        }

        if ($router_name == 'Custom Balance') {
            return self::rechargeCustomBalance($c, $p, $gateway, $channel);
        }

        /**
         * 1 Customer only can have 1 PPPOE and 1 Hotspot Plan, 1 prepaid and 1 postpaid
         */

        $query = ORM::for_table('tbl_user_recharges')
            ->select('tbl_user_recharges.id', 'id')
            ->select('customer_id')
            ->select('username')
            ->select('plan_id')
            ->select('namebp')
            ->select('recharged_on')
            ->select('recharged_time')
            ->select('expiration')
            ->select('time')
            ->select('status')
            ->select('method')
            ->select('tbl_user_recharges.routers', 'routers')
            ->select('tbl_user_recharges.type', 'type')
            ->select('admin_id')
            ->select('prepaid')
            ->where('tbl_user_recharges.Type', $p['type'])
            # PPPOE or Hotspot only can have 1 per customer prepaid or postpaid
            # because 1 customer can have 1 PPPOE and 1 Hotspot Plan in mikrotik
            //->where('prepaid', $p['prepaid'])
            ->left_outer_join('tbl_plans', array('tbl_plans.id', '=', 'tbl_user_recharges.plan_id'));
        if ($isVoucher) {
            $query->where('username', $c['username']);
        } else {
            $query->where('customer_id', $id_customer);
        }
        // Always reuse the newest RADIUS entitlement, even if a legacy
        // incoming router name once put it under 'Mikrotik'. Never renew an
        // older expired row instead of a later paid subscription.
        if ((int) $p['is_radius'] === 1) {
            $query->where('tbl_plans.is_radius', 1)
                ->order_by_desc('tbl_user_recharges.id');
        } else {
            $query->where('tbl_user_recharges.routers', $router_name);
        }
        $b = $query->find_one();

        run_hook("recharge_user");

        if ($p['validity_unit'] == 'Months') {
            $date_exp = date("Y-m-d", strtotime('+' . $p['validity'] . ' month'));
        } else if ($p['validity_unit'] == 'Period') {
            $current_date = new DateTime($date_only);
            $exp_date = clone $current_date;
            $exp_date->modify('first day of next month');
            $exp_date->setDate($exp_date->format('Y'), $exp_date->format('m'), $day_exp);

            $min_days = 7 * $p['validity'];
            $max_days = 35 * $p['validity'];

            $days_until_exp = $exp_date->diff($current_date)->days;

            // If less than min_days away, move to the next period
            while ($days_until_exp < $min_days) {
                $exp_date->modify('+1 month');
                $days_until_exp = $exp_date->diff($current_date)->days;
            }

            // If more than max_days away, move to the previous period
            while ($days_until_exp > $max_days) {
                $exp_date->modify('-1 month');
                $days_until_exp = $exp_date->diff($current_date)->days;
            }

            // Final check to ensure we're not less than min_days or in the past
            if ($days_until_exp < $min_days || $exp_date <= $current_date) {
                $exp_date->modify('+1 month');
            }

            // Adjust for multiple periods
            if ($p['validity'] > 1) {
                $exp_date->modify('+' . ($p['validity'] - 1) . ' months');
            }

            $date_exp = $exp_date->format('Y-m-d');
            $time = "23:59:59";
        } else if ($p['validity_unit'] == 'Days') {
            $datetime = explode(' ', date("Y-m-d H:i:s", strtotime('+' . $p['validity'] . ' day')));
            $date_exp = $datetime[0];
            $time = $datetime[1];
        } else if ($p['validity_unit'] == 'Hrs') {
            $datetime = explode(' ', date("Y-m-d H:i:s", strtotime('+' . $p['validity'] . ' hour')));
            $date_exp = $datetime[0];
            $time = $datetime[1];
        } else if ($p['validity_unit'] == 'Mins') {
            $datetime = explode(' ', date("Y-m-d H:i:s", strtotime('+' . $p['validity'] . ' minute')));
            $date_exp = $datetime[0];
            $time = $datetime[1];
        }

        if ($b) {
            $lastExpired = Lang::dateAndTimeFormat($b['expiration'], $b['time']);
            $isChangePlan = false;
            $existingExpiry = strtotime($b['expiration'] . ' ' . $b['time']);
            $isAutoRenewal = stripos((string)$channel, 'Auto Renewal') !== false;
            if ($b['namebp'] == $p['name_plan'] && $b['status'] == 'on'
                && (($config['extend_expiry'] ?? 'no') == 'yes' || $isAutoRenewal)
                && $existingExpiry !== false && $existingExpiry > time()) {
                // if it same internet plan, expired will extend
                switch ($p['validity_unit']) {
                    case 'Months':
                        $date_exp = date("Y-m-d", strtotime($b['expiration'] . ' +' . $p['validity'] . ' months'));
                        $time = $b['time'];
                        break;
                    case 'Period':
                        $date_exp = date("Y-m-$day_exp", strtotime($b['expiration'] . ' +' . $p['validity'] . ' months'));
                        $time = date("23:59:00");
                        break;
                    case 'Days':
                        $date_exp = date("Y-m-d", strtotime($b['expiration'] . ' +' . $p['validity'] . ' days'));
                        $time = $b['time'];
                        break;
                    case 'Hrs':
                        $datetime = explode(' ', date("Y-m-d H:i:s", strtotime($b['expiration'] . ' ' . $b['time'] . ' +' . $p['validity'] . ' hours')));
                        $date_exp = $datetime[0];
                        $time = $datetime[1];
                        break;
                    case 'Mins':
                        $datetime = explode(' ', date("Y-m-d H:i:s", strtotime($b['expiration'] . ' ' . $b['time'] . ' +' . $p['validity'] . ' minutes')));
                        $date_exp = $datetime[0];
                        $time = $datetime[1];
                        break;
                }
            } else {
                $isChangePlan = true;
            }

            //if ($b['status'] == 'on') {
            if ($expiryOverride !== null) { $overrideTs = strtotime($expiryOverride); if ($overrideTs === false || $overrideTs <= time()) throw new InvalidArgumentException('Invalid expiry extension date.'); $date_exp = date('Y-m-d', $overrideTs); $time = date('H:i:s', $overrideTs); }
            self::prepareRechargeProvisioning($id_customer, $p, $router_name, $gateway, $channel, $note, $taxAmount, $priceOverride, $operationKey, $inv, $skipProvisioning, $expiryOverride);
            try {
                if (!$skipProvisioning) self::provisionCustomer($c, $p, $router_name, $_app_stage, $date_exp . ' ' . $time);
                self::finishRechargeProvisioning($operationKey, $skipProvisioning);
            } catch (Throwable $error) {
                if (!$skipProvisioning) RechargeOutbox::manualReview(ORM::get_db(), $operationKey, $error);
                throw $error;
            }
            //}

            // if contains 'mikrotik', 'hotspot', 'pppoe', 'radius' then recharge it
            if (Validator::containsKeyword($p['device'])) {
                $b->customer_id = $id_customer;
                $b->username = $c['username'];
                $b->plan_id = $plan_id;
                $b->namebp = $p['name_plan'];
                $b->recharged_on = $date_only;
                $b->recharged_time = $time_only;
                $b->expiration = $date_exp;
                $b->time = $time;
                $b->status = "on";
                $b->method = "$gateway - $channel";
                $b->routers = $router_name;
                $b->type = $p['type'];
                if ($admin) {
                    $b->admin_id = ($admin['id']) ? $admin['id'] : '0';
                } else {
                    $b->admin_id = '0';
                }
            }

            // insert table transactions
            $t = ORM::for_table('tbl_transactions')->create();
            $t->invoice = $inv;
            $t->recharge_operation_key = $operationKey;
            $t->username = $c['username'];
            $t->user_id = $id_customer;
            $t->owner_reseller_id = (int)($c['reseller_id'] ?? 0);
            $t->owner_snapshot_saved = 1;
            $t->plan_name = $p['name_plan'];
            if ($gateway == 'Voucher' && User::isUserVoucher($channel)) {
                //its already paid
                $t->price = 0;
            } else {
                if ($p['validity_unit'] == 'Period') {
                    // Postpaid price from field
                    $add_inv = User::getAttribute("Invoice", $id_customer);
                    if ($priceOverride !== null) {
                        $t->price = $priceOverride + $add_cost;
                    } elseif (empty($add_inv) or $add_inv == 0) {
                        $t->price = $p['price'] + $add_cost;
                    } else {
                        $t->price = $add_inv + $add_cost;
                    }
                } else {
                    $t->price = $p['price'] + $add_cost;
                }
            }
            $t->tax_amount = round(max(0, (float)$taxAmount), 2);
            $t->recharged_on = $date_only;
            $t->recharged_time = $time_only;
            $t->expiration = $date_exp;
            $t->time = $time;
            $t->method = "$gateway - $channel";
            $t->routers = $router_name;
            $t->note = $note;
            $t->type = $p['type'];
            if ($admin) {
                $t->admin_id = ($admin['id']) ? $admin['id'] : '0';
            } else {
                $t->admin_id = '0';
            }
            self::saveRechargeProfit($t, $c, $p, $bills, (int)$id_customer, $b, $operationKey);

            try {
            if ($p['validity_unit'] == 'Period') {
                // insert price to fields for invoice next month
                $fl = ORM::for_table('tbl_customers_fields')->where('field_name', 'Invoice')->where('customer_id', $c['id'])->find_one();
                if (!$fl) {
                    $fl = ORM::for_table('tbl_customers_fields')->create();
                    $fl->customer_id = $c['id'];
                    $fl->field_name = 'Invoice';
                    $fl->field_value = $p['price'];
                    $fl->save();
                } else {
                    $fl->customer_id = $c['id'];
                    $fl->field_value = $p['price'];
                    $fl->save();
                }
            }

            Message::sendTelegram("#u$c[username] $c[fullname] #recharge #$p[type] \n" . $p['name_plan'] .
                "\nRouter: " . $router_name .
                "\nGateway: " . $gateway .
                "\nChannel: " . $channel .
                "\nLast Expired: $lastExpired" .
                "\nNew Expired: " . Lang::dateAndTimeFormat($date_exp, $time) .
                "\nPrice: " . Lang::moneyFormat($p['price'] + $add_cost) .
                "\nNote:\n" . $note);
            } catch (Throwable $error) {
                _log('Recharge follow-up warning for invoice '.$inv.': '.$error->getMessage());
            }
        } else {
            // active plan not exists
            if ($expiryOverride !== null) { $overrideTs = strtotime($expiryOverride); if ($overrideTs === false || $overrideTs <= time()) throw new InvalidArgumentException('Invalid expiry extension date.'); $date_exp = date('Y-m-d', $overrideTs); $time = date('H:i:s', $overrideTs); }
            self::prepareRechargeProvisioning($id_customer, $p, $router_name, $gateway, $channel, $note, $taxAmount, $priceOverride, $operationKey, $inv, $skipProvisioning, $expiryOverride);
            try {
                if (!$skipProvisioning) self::provisionCustomer($c, $p, $router_name, $_app_stage, $date_exp . ' ' . $time);
                self::finishRechargeProvisioning($operationKey, $skipProvisioning);
            } catch (Throwable $error) {
                if (!$skipProvisioning) RechargeOutbox::manualReview(ORM::get_db(), $operationKey, $error);
                throw $error;
            }

            // if contains 'mikrotik', 'hotspot', 'pppoe', 'radius' then recharge it
            if (Validator::containsKeyword($p['device'])) {
                $d = ORM::for_table('tbl_user_recharges')->create();
                $d->customer_id = $id_customer;
                $d->username = $c['username'];
                $d->plan_id = $plan_id;
                $d->namebp = $p['name_plan'];
                $d->recharged_on = $date_only;
                $d->recharged_time = $time_only;
                $d->expiration = $date_exp;
                $d->time = $time;
                $d->status = "on";
                $d->method = "$gateway - $channel";
                $d->routers = $router_name;
                $d->type = $p['type'];
                if ($admin) {
                    $d->admin_id = ($admin['id']) ? $admin['id'] : '0';
                } else {
                    $d->admin_id = '0';
                }
            }

            // insert table transactions
            $t = ORM::for_table('tbl_transactions')->create();
            $t->invoice = $inv;
            $t->recharge_operation_key = $operationKey;
            $t->username = $c['username'];
            $t->user_id = $id_customer;
            $t->owner_reseller_id = (int)($c['reseller_id'] ?? 0);
            $t->owner_snapshot_saved = 1;
            $t->plan_name = $p['name_plan'];
            if ($gateway == 'Voucher' && User::isUserVoucher($channel)) {
                $t->price = 0;
                // its already paid
            } else {
                if ($p['validity_unit'] == 'Period') {
                    // Postpaid price always zero for first time
                    $note = '';
                    $bills = [];
                    $t->price = 0;
                } else {
                    $t->price = $p['price'] + $add_cost;
                }
            }
            $t->tax_amount = round(max(0, (float)$taxAmount), 2);
            $t->recharged_on = $date_only;
            $t->recharged_time = $time_only;
            $t->expiration = $date_exp;
            $t->time = $time;
            $t->method = "$gateway - $channel";
            $t->note = $note;
            $t->routers = $router_name;
            if ($admin) {
                $t->admin_id = ($admin['id']) ? $admin['id'] : '0';
            } else {
                $t->admin_id = '0';
            }
            $t->type = $p['type'];
            // Keep the billing transaction and its profit snapshot atomic.
            self::saveRechargeProfit($t, $c, $p, $bills, (int)$id_customer, $d, $operationKey);

            try {
            if ($p['validity_unit'] == 'Period' && $p['price'] != 0) {
                // insert price to fields for invoice next month
                $fl = ORM::for_table('tbl_customers_fields')->where('field_name', 'Invoice')->where('customer_id', $c['id'])->find_one();
                if (!$fl) {
                    $fl = ORM::for_table('tbl_customers_fields')->create();
                    $fl->customer_id = $c['id'];
                    $fl->field_name = 'Invoice';
                    // Calculating Price
                    $sd = new DateTime("$date_only");
                    $ed = new DateTime("$date_exp");
                    $td = $ed->diff($sd);
                    $fd = $td->format("%a");
                    $gi = ($p['price'] / (30 * $p['validity'])) * $fd;
                    if ($gi > $p['price']) {
                        $fl->field_value = $p['price'];
                    } else {
                        $fl->field_value = $gi;
                    }
                    $fl->save();
                } else {
                    $fl->customer_id = $c['id'];
                    $fl->field_value = $p['price'];
                    $fl->save();
                }
            }

            Message::sendTelegram("#u$c[username] $c[fullname] #buy #$p[type] \n" . $p['name_plan'] .
                "\nRouter: " . $router_name .
                "\nGateway: " . $gateway .
                "\nChannel: " . $channel .
                "\nExpired: " . Lang::dateAndTimeFormat($date_exp, $time) .
                "\nPrice: " . Lang::moneyFormat($p['price'] + $add_cost) .
                "\nNote:\n" . $note);
            } catch (Throwable $error) {
                _log('Recharge follow-up warning for invoice '.$inv.': '.$error->getMessage());
            }
        }

        try { run_hook("recharge_user_finish"); }
        catch (Throwable $error) { _log('Recharge hook warning for invoice '.$inv.': '.$error->getMessage()); }
        try { Message::sendInvoice($c, $t); }
        catch (Throwable $error) { _log('Recharge invoice-notification warning for invoice '.$inv.': '.$error->getMessage()); }
        if ($trx) {
            $trx->trx_invoice = $inv;
        }
        return $inv;
    }

    private static function prepareRechargeProvisioning(int $customerId, $plan, string $router, string $gateway, string $channel, string $note, $taxAmount, $priceOverride, ?string $operationKey, string $invoice, bool $skipProvisioning, ?string $expiryOverride = null): void
    {
        if (!$operationKey || $customerId <= 0 || !class_exists('RechargeOutbox')) return;
        $db = ORM::get_db();
        if ($skipProvisioning) {
            $entry = RechargeOutbox::find($db, $operationKey);
            if (!$entry || $entry['status'] !== 'provisioned') {
                throw new RuntimeException('Recharge cannot be replayed because network provisioning is not confirmed.');
            }
            return;
        }
        global $admin;
        RechargeOutbox::begin($db, [
            'operation_key' => $operationKey,
            'customer_id' => $customerId,
            'plan_id' => (int)$plan['id'],
            'router' => $router,
            'gateway' => $gateway,
            'channel' => $channel,
            'note' => $note,
            'tax_amount' => $taxAmount,
            'price_override' => $priceOverride,
            'expiry_override' => $expiryOverride,
            'invoice' => $invoice,
            'admin_id' => (int)($admin['id'] ?? 0),
        ]);
    }

    private static function finishRechargeProvisioning(?string $operationKey, bool $skipProvisioning): void
    {
        if ($operationKey && !$skipProvisioning && class_exists('RechargeOutbox')) {
            RechargeOutbox::markProvisioned(ORM::get_db(), $operationKey);
        }
    }

    /** Replay the accounting half for a router operation already confirmed as provisioned. */
    public static function replayProvisionedOperation(array $entry): string
    {
        $invoice = self::rechargeUser(
            (int)$entry['customer_id'], (string)$entry['router'], (int)$entry['plan_id'],
            (string)$entry['gateway'], (string)$entry['channel'], (string)$entry['note'],
            (float)$entry['tax_amount'], $entry['price_override'] === null ? null : (float)$entry['price_override'],
            (string)$entry['operation_key'], true, (string)$entry['invoice'],
            isset($entry['expiry_override']) && $entry['expiry_override'] !== '' ? (string)$entry['expiry_override'] : null
        );
        if (!is_string($invoice) || $invoice === '') throw new RuntimeException('Recharge ledger replay failed.');
        return $invoice;
    }

    private static function saveRechargeProfit($transaction, $customer, $plan, array $bills = [], int $customerId = 0, $rechargeRow = null, ?string $operationKey = null): int
    {
        $db = ORM::get_db();
        if ($db->inTransaction()) {
            throw new RuntimeException('Recharge save started inside another database transaction.');
        }
        $db->beginTransaction();
        try {
            if ($rechargeRow) $rechargeRow->save();
            $transaction->save();
            ResellerProfit::record($customer, $transaction, $plan);
            if ($bills && $customerId > 0) User::billsPaid($bills, $customerId);
            if ($operationKey && class_exists('RechargeOutbox')) {
                RechargeOutbox::complete($db, $operationKey, (int)$transaction->id(), (string)$transaction->invoice);
            }
            $id = (int)$transaction->id();
            $db->commit();
            return $id;
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    /** Credit a customer wallet; reseller-owned customers are funded through the reseller wallet ledger. */
    private static function creditBalanceTopupWallet(array $customer, $amount, string $operationKey, int $actorId): void
    {
        $customerId=(int)$customer['id'];$resellerId=(int)($customer['reseller_id']??0);$before=(float)$customer['balance'];
        if($resellerId>0){
            if(!class_exists('ResellerCustomerWallet'))require_once __DIR__.'/ResellerCustomerWallet.php';
            ResellerCustomerWallet::adjust($resellerId,$customerId,'credit',number_format((float)$amount,2,'.',''),$operationKey,$actorId);
            return;
        }
        if(!Balance::plus($customerId,$amount))throw new RuntimeException('Customer wallet could not be credited.');
        $after=round($before+(float)$amount,2);
        try{if(!class_exists('CustomerAutoRenewal'))require_once __DIR__.'/CustomerAutoRenewal.php';CustomerAutoRenewal::afterCredit($customerId,$before,$after,$operationKey);}
        catch(Throwable $renewalError){error_log('[Package balance auto-renew] '.$renewalError->getMessage());}
    }

    public static function rechargeBalance($customer, $plan, $gateway, $channel, $note = '')
    {
        global $admin, $config;
        // insert table transactions
        $t = ORM::for_table('tbl_transactions')->create();
        $t->invoice = $inv = "INV-" . Package::_raid();
        $t->username = $customer['username'];
        $t->user_id = $customer['id'];
        $t->owner_reseller_id = (int)($customer['reseller_id'] ?? 0);
        $t->owner_snapshot_saved = 1;
        $t->plan_name = $plan['name_plan'];
        $t->price = $plan['price'];
        $t->recharged_on = date("Y-m-d");
        $t->recharged_time = date("H:i:s");
        $t->expiration = date("Y-m-d");
        $t->time = date("H:i:s");
        $t->method = "$gateway - $channel";
        $t->routers = 'balance';
        $t->type = "Balance";
        $t->note = $note;
        if ($admin) {
            $t->admin_id = ($admin['id']) ? $admin['id'] : '0';
        } else {
            $t->admin_id = '0';
        }
        $t->save();

        $balance_before = (float)$customer['balance'];
        $walletOperationKey=substr(hash('sha256','package-balance-topup:'.(int)$t->id()),0,32);
        self::creditBalanceTopupWallet($customer,$plan['price'],$walletOperationKey,(int)($admin['id']??0));
        $balanceQuery = ORM::get_db()->prepare('SELECT balance FROM tbl_customers WHERE id=?');
        $balanceQuery->execute([(int)$customer['id']]);
        $balance = (float)$balanceQuery->fetchColumn();

        $invoiceChannel = ResellerNotificationTemplates::preferredChannel((int)($customer['reseller_id']??0), 'invoice_balance');
        $textInvoice = $invoiceChannel ? Lang::getNotifText('invoice_balance',(int)($customer['reseller_id']??0),$invoiceChannel) : '';
        $textInvoice = str_replace('[[company_name]]', $config['CompanyName'], $textInvoice);
        $textInvoice = str_replace('[[address]]', $config['address'], $textInvoice);
        $textInvoice = str_replace('[[phone]]', $config['phone'], $textInvoice);
        $textInvoice = str_replace('[[invoice]]', $inv, $textInvoice);
        $textInvoice = str_replace('[[date]]', Lang::dateTimeFormat(date("Y-m-d H:i:s")), $textInvoice);
        $textInvoice = str_replace('[[trx_date]]', Lang::dateTimeFormat(date("Y-m-d H:i:s")), $textInvoice);
        $textInvoice = str_replace('[[payment_gateway]]', $gateway, $textInvoice);
        $textInvoice = str_replace('[[payment_channel]]', $channel, $textInvoice);
        $textInvoice = str_replace('[[type]]', 'Balance', $textInvoice);
        $textInvoice = str_replace('[[plan_name]]', $plan['name_plan'], $textInvoice);
        $textInvoice = str_replace('[[plan_price]]', Lang::moneyFormat($plan['price']), $textInvoice);
        $textInvoice = str_replace('[[name]]', $customer['fullname'], $textInvoice);
        $textInvoice = str_replace('[[user_name]]', $customer['username'], $textInvoice);
        $textInvoice = str_replace('[[user_password]]', $customer['password'], $textInvoice);
        $textInvoice = str_replace('[[footer]]', $config['note'], $textInvoice);
        $textInvoice = str_replace('[[balance_before]]', Lang::moneyFormat($balance_before), $textInvoice);
        $textInvoice = str_replace('[[balance]]', Lang::moneyFormat($balance), $textInvoice);

        if ($invoiceChannel === 'sms' && $textInvoice !== '') {
            Message::sendSMS($customer['phonenumber'], $textInvoice, Message::customerOwnershipContext($customer));
        } else if ($invoiceChannel === 'whatsapp' && $textInvoice !== '') {
            Message::sendWhatsapp($customer['phonenumber'], $textInvoice, Message::customerOwnershipContext($customer));
        }
        return $t->id();
    }

    public static function rechargeCustomBalance($customer, $plan, $gateway, $channel, $note = '')
    {
        global $admin, $config;
        $plan = ORM::for_table('tbl_payment_gateway')
            ->where('username', $customer['username'])
            ->where('routers', 'Custom Balance')
            ->where('status', '1')
            ->find_one();
        if (!$plan) {
            return false;
        }
        // insert table transactions
        $t = ORM::for_table('tbl_transactions')->create();
        $t->invoice = $inv = "INV-" . Package::_raid();
        $t->username = $customer['username'];
        $t->user_id = $customer['id'];
        $t->owner_reseller_id = (int)($customer['reseller_id'] ?? 0);
        $t->owner_snapshot_saved = 1;
        $t->plan_name = 'Custom Balance';
        $t->price = $plan['price'];
        $t->recharged_on = date("Y-m-d");
        $t->recharged_time = date("H:i:s");
        $t->expiration = date("Y-m-d");
        $t->time = date("H:i:s");
        $t->method = "$gateway - $channel";
        $t->routers = 'balance';
        $t->type = "Balance";
        $t->note = $note;
        if ($admin) {
            $t->admin_id = ($admin['id']) ? $admin['id'] : '0';
        } else {
            $t->admin_id = '0';
        }
        $t->save();

        $balance_before = (float)$customer['balance'];
        $walletOperationKey=substr(hash('sha256','package-balance-topup:'.(int)$t->id()),0,32);
        self::creditBalanceTopupWallet($customer,$plan['price'],$walletOperationKey,(int)($admin['id']??0));
        $balanceQuery = ORM::get_db()->prepare('SELECT balance FROM tbl_customers WHERE id=?');
        $balanceQuery->execute([(int)$customer['id']]);
        $balance = (float)$balanceQuery->fetchColumn();

        $invoiceChannel = ResellerNotificationTemplates::preferredChannel((int)($customer['reseller_id']??0), 'invoice_balance');
        $textInvoice = $invoiceChannel ? Lang::getNotifText('invoice_balance',(int)($customer['reseller_id']??0),$invoiceChannel) : '';
        $textInvoice = str_replace('[[company_name]]', $config['CompanyName'], $textInvoice);
        $textInvoice = str_replace('[[address]]', $config['address'], $textInvoice);
        $textInvoice = str_replace('[[phone]]', $config['phone'], $textInvoice);
        $textInvoice = str_replace('[[invoice]]', $inv, $textInvoice);
        $textInvoice = str_replace('[[date]]', Lang::dateTimeFormat(date("Y-m-d H:i:s")), $textInvoice);
        $textInvoice = str_replace('[[trx_date]]', Lang::dateTimeFormat(date("Y-m-d H:i:s")), $textInvoice);
        $textInvoice = str_replace('[[payment_gateway]]', $gateway, $textInvoice);
        $textInvoice = str_replace('[[payment_channel]]', $channel, $textInvoice);
        $textInvoice = str_replace('[[type]]', 'Balance', $textInvoice);
        $textInvoice = str_replace('[[plan_name]]', $plan['name_plan'], $textInvoice);
        $textInvoice = str_replace('[[plan_price]]', Lang::moneyFormat($plan['price']), $textInvoice);
        $textInvoice = str_replace('[[name]]', $customer['fullname'], $textInvoice);
        $textInvoice = str_replace('[[user_name]]', $customer['username'], $textInvoice);
        $textInvoice = str_replace('[[user_password]]', $customer['password'], $textInvoice);
        $textInvoice = str_replace('[[footer]]', $config['note'], $textInvoice);
        $textInvoice = str_replace('[[balance_before]]', Lang::moneyFormat($balance_before), $textInvoice);
        $textInvoice = str_replace('[[balance]]', Lang::moneyFormat($balance), $textInvoice);

        if ($invoiceChannel === 'sms' && $textInvoice !== '') {
            Message::sendSMS($customer['phonenumber'], $textInvoice, Message::customerOwnershipContext($customer));
        } else if ($invoiceChannel === 'whatsapp' && $textInvoice !== '') {
            Message::sendWhatsapp($customer['phonenumber'], $textInvoice, Message::customerOwnershipContext($customer));
        }
        return $t->id();
    }

    public static function _raid()
    {
        return ORM::for_table('tbl_transactions')->max('id') + 1;
    }

    /**
     * @param in   tbl_transactions
     * @param string $router_name router name for this package
     * @param int   $plan_id plan id for this package
     * @param string $gateway payment gateway name
     * @param string $channel channel payment gateway
     * @return boolean
     */
    public static function createInvoice($in)
    {
        global $config, $admin, $ui;
        $date = Lang::dateAndTimeFormat($in['recharged_on'], $in['recharged_time']);
        if ($admin['id'] != $in['admin_id'] && $in['admin_id'] > 0) {
            $_admin = Admin::_info($in['admin_id']);
            // if admin not deleted
            if ($_admin) $admin = $_admin;
        } else {
            $admin['fullname'] = 'Customer';
        }
        $cust = ORM::for_table('tbl_customers')->where('username', $in['username'])->findOne();

        $note = '';
        //print
        $invoice = Lang::pad($config['CompanyName'], ' ', 2) . "\n";
        $invoice .= Lang::pad($config['address'], ' ', 2) . "\n";
        $invoice .= Lang::pad($config['phone'], ' ', 2) . "\n";
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pads("Invoice", $in['invoice'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Date'), $date, ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Sales'), $admin['fullname'], ' ') . "\n";
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pads(Lang::T('Type'), $in['type'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Plan Name'), $in['plan_name'], ' ') . "\n";
        if (!empty($in['note'])) {
            $in['note'] = str_replace("\r", "", $in['note']);
            $tmp = explode("\n", $in['note']);
            foreach ($tmp as $t) {
                if (strpos($t, " : ") === false) {
                    if (!empty($t)) {
                        $note .= "$t\n";
                    }
                } else {
                    $tmp2 = explode(" : ", $t);
                    $invoice .= Lang::pads($tmp2[0], $tmp2[1], ' ') . "\n";
                }
            }
        }
        $taxAmount = round((float)($in['tax_amount'] ?? 0), 2);
        if ($taxAmount > 0) {
            $invoice .= Lang::pads(Lang::T('Subtotal'), Lang::moneyFormat($in['price']), ' ') . "\n";
            $invoice .= Lang::pads(Lang::T('Tax'), Lang::moneyFormat($taxAmount), ' ') . "\n";
        }
        $invoice .= Lang::pads(Lang::T('Total'), Lang::moneyFormat((float)$in['price'] + $taxAmount), ' ') . "\n";
        $method = explode("-", $in['method']);
        $invoice .= Lang::pads($method[0], $method[1], ' ') . "\n";
        if (!empty($note)) {
            $invoice .= Lang::pad("", '=') . "\n";
            $invoice .= Lang::pad($note, ' ', 2) . "\n";
        }
        $invoice .= Lang::pad("", '=') . "\n";
        if ($cust) {
            $invoice .= Lang::pads(Lang::T('Full Name'), $cust['fullname'], ' ') . "\n";
        }
        $invoice .= Lang::pads(Lang::T('Username'), $in['username'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Password'), '**********', ' ') . "\n";
        if ($in['type'] != 'Balance') {
            $invoice .= Lang::pads(Lang::T('Created On'), Lang::dateAndTimeFormat($in['recharged_on'], $in['recharged_time']), ' ') . "\n";
            $invoice .= Lang::pads(Lang::T('Expires On'), Lang::dateAndTimeFormat($in['expiration'], $in['time']), ' ') . "\n";
        }
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pad($config['note'], ' ', 2) . "\n";
        $ui->assign('invoice', $invoice);
        $config['printer_cols'] = 30;
        //whatsapp
        $invoice = Lang::pad($config['CompanyName'], ' ', 2) . "\n";
        $invoice .= Lang::pad($config['address'], ' ', 2) . "\n";
        $invoice .= Lang::pad($config['phone'], ' ', 2) . "\n";
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pads("Invoice", $in['invoice'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Date'), $date, ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Sales'), $admin['fullname'], ' ') . "\n";
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pads(Lang::T('Type'), $in['type'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Plan Name'), $in['plan_name'], ' ') . "\n";
        if (!empty($in['note'])) {
            $invoice .= Lang::pad("", '=') . "\n";
            foreach ($tmp as $t) {
                if (strpos($t, " : ") === false) {
                    if (!empty($t)) {
                        $invoice .= Lang::pad($t, ' ', 2) . "\n";
                    }
                } else {
                    $tmp2 = explode(" : ", $t);
                    $invoice .= Lang::pads($tmp2[0], $tmp2[1], ' ') . "\n";
                }
            }
        }
        if ($taxAmount > 0) {
            $invoice .= Lang::pads(Lang::T('Subtotal'), Lang::moneyFormat($in['price']), ' ') . "\n";
            $invoice .= Lang::pads(Lang::T('Tax'), Lang::moneyFormat($taxAmount), ' ') . "\n";
        }
        $invoice .= Lang::pads(Lang::T('Total'), Lang::moneyFormat((float)$in['price'] + $taxAmount), ' ') . "\n";
        $invoice .= Lang::pads($method[0], $method[1], ' ') . "\n";
        if (!empty($note)) {
            $invoice .= Lang::pad("", '=') . "\n";
            $invoice .= Lang::pad($note, ' ', 2) . "\n";
        }
        $invoice .= Lang::pad("", '=') . "\n";
        if ($cust) {
            $invoice .= Lang::pads(Lang::T('Full Name'), $cust['fullname'], ' ') . "\n";
        }
        $invoice .= Lang::pads(Lang::T('Username'), $in['username'], ' ') . "\n";
        $invoice .= Lang::pads(Lang::T('Password'), '**********', ' ') . "\n";
        if ($in['type'] != 'Balance') {
            $invoice .= Lang::pads(Lang::T('Created On'), Lang::dateAndTimeFormat($in['recharged_on'], $in['recharged_time']), ' ') . "\n";
            $invoice .= Lang::pads(Lang::T('Expires On'), Lang::dateAndTimeFormat($in['expiration'], $in['time']), ' ') . "\n";
        }
        $invoice .= Lang::pad("", '=') . "\n";
        $invoice .= Lang::pad($config['note'], ' ', 2) . "\n";
        $ui->assign('whatsapp', urlencode("```$invoice```"));
        $ui->assign('in', $in);
    }
    public static function tax($price, $tax_rate = 1)
    {
        // Convert tax rate to decimal
        $tax_rate_decimal = $tax_rate / 100;
        $tax = $price * $tax_rate_decimal;
        return $tax;
    }

    private static function provisionCustomer($customer, $plan, string $routerName, $stage, string $expiresAt): void
    {
        if (strtolower((string)$stage) === 'demo') return;
        $deviceFile = self::getDevice($plan);
        try {
            if (!is_file($deviceFile)) {
                throw new RuntimeException(Lang::T('Devices Not Found'));
            }
            require_once $deviceFile;
            $deviceClass = (string)$plan['device'];
            if (!class_exists($deviceClass)) {
                throw new RuntimeException('Configured device driver is unavailable.');
            }
            $device = new $deviceClass();
            if (strcasecmp($deviceClass, 'Radius') === 0) {
                // The RADIUS expiry must match the entitlement we are about
                // to persist. Recomputing from today can shorten an existing
                // subscription when extend_expiry is enabled.
                $device->add_customer($customer, $plan, $expiresAt);
            } else {
                $device->add_customer($customer, $plan);
            }
        } catch (Throwable $error) {
            try {
                Message::sendTelegram(
                    "System Error. Package recharge was not recorded; verify router state before retrying.\n" .
                    "Router: {$routerName}\nCustomer: " . (string)($customer['username'] ?? '') .
                    "\nPlan: " . (string)($plan['name_plan'] ?? '') . "\n" . $error->getMessage()
                );
            } catch (Throwable $notificationError) {
                // A notification failure must not turn a failed provision into a paid recharge.
            }
            throw new RuntimeException('Package provisioning failed: ' . $error->getMessage(), 0, $error);
        }
    }

    public static function getDevice($plan)
    {
        global $DEVICE_PATH;
        if ($plan === false) {
            return "none";
        }
        if (!isset($plan['device'])) {
            return "none";
        }
        if (!empty($plan['device'])) {
            return $DEVICE_PATH . DIRECTORY_SEPARATOR . $plan['device'] . '.php';
        }
        if ($plan['is_radius'] == 1) {
            $plan->device = 'Radius';
            $plan->save();
            return $DEVICE_PATH . DIRECTORY_SEPARATOR . 'Radius' . '.php';
        }
        if ($plan['type'] == 'PPPOE') {
            $plan->device = 'MikrotikPppoe';
            $plan->save();
            return $DEVICE_PATH . DIRECTORY_SEPARATOR . 'MikrotikPppoe' . '.php';
        }
        $plan->device = 'MikrotikHotspot';
        $plan->save();
        return $DEVICE_PATH . DIRECTORY_SEPARATOR . 'MikrotikHotspot' . '.php';
    }
}
