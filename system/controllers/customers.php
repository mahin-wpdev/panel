<?php
require_once __DIR__ . '/../autoload/ResellerAudit.php';
require_once __DIR__ . '/../autoload/ResellerCustomerWallet.php';
require_once __DIR__ . '/../autoload/ManagedVpnCrypto.php';

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/

_admin();
$GLOBALS['admin']=$admin;
if ($admin['user_type'] === 'Agent') {
    r2(getUrl('reseller'), 'e', 'Customer access is available from your reseller dashboard only.');
}
$ui->assign('_title', Lang::T('Customer'));
$ui->assign('_system_menu', 'customers');

$action = $routes['1'];
$ui->assign('_admin', $admin);

if (empty($action)) {
    $action = 'list';
}

// Preserve the administrator's reseller-customer context across native
// View/Edit/Sync/Recharge/Delete flows. The Main Customer menu explicitly
// clears this scope with main=1.
if (in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
    if (_req('main') === '1') {
        unset($_SESSION['admin_customer_scope_reseller']);
    } elseif ($action === 'list' && !empty($_SESSION['admin_customer_scope_reseller'])) {
        $scopeReseller = ORM::for_table('tbl_resellers')->find_one((int) $_SESSION['admin_customer_scope_reseller']);
        if ($scopeReseller) {
            r2(getUrl('reseller/customers/') . $scopeReseller['id']);
        }
        unset($_SESSION['admin_customer_scope_reseller']);
    }
}

$leafletpickerHeader = <<<EOT
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css">
EOT;

switch ($action) {
    case 'csv':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }

        $cs = ORM::for_table('tbl_customers')
            ->where_null('reseller_id')
            ->select('tbl_customers.id', 'id')
            ->select('tbl_customers.username', 'username')
            ->select('fullname')
            ->select('address')
            ->select('phonenumber')
            ->select('email')
            ->select('balance')
            ->select('service_type')
            ->order_by_asc('tbl_customers.id')
            ->find_array();

        $h = false;
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header("Content-type: text/csv");
        header('Content-Disposition: attachment;filename="phpnuxbill_customers_' . date('Y-m-d_H_i') . '.csv"');
        header('Content-Transfer-Encoding: binary');

        $headers = [
            'id',
            'username',
            'fullname',
            'address',
            'phonenumber',
            'email',
            'balance',
            'service_type',
        ];

        if (!$h) {
            echo '"' . implode('","', $headers) . "\"\n";
            $h = true;
        }

        foreach ($cs as $c) {
            $row = [
                $c['id'],
                $c['username'],
                $c['fullname'],
                $c['address'],
                $c['phonenumber'],
                $c['email'],
                $c['balance'],
                $c['service_type'],
            ];
            echo '"' . implode('","', $row) . "\"\n";
        }
        break;
        //case csv-prepaid can be moved later to (plan.php)  php file dealing with prepaid users
    case 'csv-prepaid':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }

        $cs = ORM::for_table('tbl_customers')
            ->where_null('tbl_customers.reseller_id')
            ->select('tbl_customers.id', 'id')
            ->select('tbl_customers.username', 'username')
            ->select('fullname')
            ->select('address')
            ->select('phonenumber')
            ->select('email')
            ->select('balance')
            ->select('service_type')
            ->select('namebp')
            ->select('routers')
            ->select('status')
            ->select('method', 'Payment')
            ->left_outer_join('tbl_user_recharges', array('tbl_customers.id', '=', 'tbl_user_recharges.customer_id'))
            ->order_by_asc('tbl_customers.id')
            ->find_array();

        $h = false;
        set_time_limit(-1);
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header("Content-type: text/csv");
        header('Content-Disposition: attachment;filename="phpnuxbill_prepaid_users' . date('Y-m-d_H_i') . '.csv"');
        header('Content-Transfer-Encoding: binary');

        $headers = [
            'id',
            'username',
            'fullname',
            'address',
            'phonenumber',
            'email',
            'balance',
            'service_type',
            'namebp',
            'routers',
            'status',
            'Payment'
        ];

        if (!$h) {
            echo '"' . implode('","', $headers) . "\"\n";
            $h = true;
        }

        foreach ($cs as $c) {
            $row = [
                $c['id'],
                $c['username'],
                $c['fullname'],
                $c['address'],
                $c['phonenumber'],
                $c['email'],
                $c['balance'],
                $c['service_type'],
                $c['namebp'],
                $c['routers'],
                $c['status'],
                $c['Payment']
            ];
            echo '"' . implode('","', $row) . "\"\n";
        }
        break;
    case 'add':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent', 'Sales'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $ui->assign('xheader', $leafletpickerHeader);
        run_hook('view_add_customer'); #HOOK
        $ui->assign('csrf_token',  Csrf::generateAndStoreToken());
        $ui->display('admin/customers/add.tpl');
        break;
    case 'recharge':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin', 'Agent', 'Sales'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $id_customer = (int)($routes['2'] ?? 0);
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/view/') . $id_customer, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        if ($id_customer < 1 || !ORM::for_table('tbl_customers')->find_one($id_customer)) {
            r2(getUrl('customers/list'), 'e', Lang::T('Customer not found'));
        }
        // All Admin recharge entry points now use the single validated recharge workflow.
        r2(getUrl('plan/recharge/') . $id_customer, 's', 'Select the package and payment method to continue.');
        break;
    case 'deactivate':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $id_customer = $routes['2'];
        $plan_id = $routes['3'];
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/view/') . $id_customer, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $b = ORM::for_table('tbl_user_recharges')->where('customer_id', $id_customer)->where('plan_id', $plan_id)->find_one();
        if ($b) {
            $p = ORM::for_table('tbl_plans')->where('id', $b['plan_id'])->find_one();
            if ($p) {
                $p = ORM::for_table('tbl_plans')->where('id', $b['plan_id'])->find_one();
                $c = User::_info($id_customer);
                $dvc = Package::getDevice($p);
                if ($_app_stage != 'demo') {
                    if (file_exists($dvc)) {
                        require_once $dvc;
                        (new $p['device'])->remove_customer($c, $p);
                    } else {
                        new Exception(Lang::T("Devices Not Found"));
                    }
                }
                $b->status = 'off';
                $b->expiration = date('Y-m-d');
                $b->time = date('H:i:s');
                $b->save();
                _log('Admin ' . $admin['username'] . ' Deactivate ' . $b['namebp'] . ' for ' . $b['username'], 'User', $b['customer_id']);
                Message::sendTelegram('Admin ' . $admin['username'] . ' Deactivate ' . $b['namebp'] . ' for u' . $b['username']);
                r2(getUrl('customers/view/') . $id_customer, 's', 'Success deactivate customer to Mikrotik');
            }
        }
        r2(getUrl('customers/view/') . $id_customer, 'e', 'Cannot find active plan');
        break;
    case 'sync':
        $id_customer = $routes['2'];
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/view/') . $id_customer, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $bs = ORM::for_table('tbl_user_recharges')->where('customer_id', $id_customer)->where('status', 'on')->findMany();
        if ($bs) {
            $routers = [];
            foreach ($bs as $b) {
                $c = ORM::for_table('tbl_customers')->find_one($id_customer);
                $p = ORM::for_table('tbl_plans')->where('id', $b['plan_id'])->find_one();
                if ($p) {
                    $routers[] = $b['routers'];
                    $dvc = Package::getDevice($p);
                    if ($_app_stage != 'demo') {
                        if (file_exists($dvc)) {
                            require_once $dvc;
                            if (method_exists($dvc, 'sync_customer')) {
                                (new $p['device'])->sync_customer($c, $p);
                            }else{
                                (new $p['device'])->add_customer($c, $p);
                            }
                        } else {
                            new Exception(Lang::T("Devices Not Found"));
                        }
                    }
                }
            }
            r2(getUrl('customers/view/') . $id_customer, 's', 'Sync success to ' . implode(", ", $routers));
        }
        r2(getUrl('customers/view/') . $id_customer, 'e', 'Cannot find active plan');
        break;
    case 'login':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $id = $routes['2'];
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/view/') . $id, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $customer = ORM::for_table('tbl_customers')->find_one($id);
        if ($customer) {
            $_SESSION['uid'] = $id;
            User::setCookie($id);
            _alert("You are logging in as $customer[fullname],<br>don't logout just close tab.", 'info', "home", 10);
        }
        _alert(Lang::T('Customer not found'), 'danger', "customers");
        break;
    case 'assign-onu':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', 'dashboard');
        }
        $customerId = (int)$routes['2'];
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) {
            r2(getUrl('customers/view/') . $customerId, 'e', Lang::T('Invalid or Expired CSRF Token') . '.');
        }
        $customer = ORM::for_table('tbl_customers')->find_one($customerId);
        $onu = ORM::for_table('tbl_onus')->find_one((int)_post('onu_id'));
        if (!$customer || !$onu) r2(getUrl('customers/view/') . $customerId, 'e', 'Customer or ONU not found');
        if (!empty($onu['customer_id']) && (int)$onu['customer_id'] !== $customerId) r2(getUrl('customers/view/') . $customerId, 'e', 'ONU is already assigned to another customer');
        $onu->customer_id=$customerId; $onu->updated_at=date('Y-m-d H:i:s'); $onu->save();
        _log('ONU assigned #'.$onu->id.' customer #'.$customerId);
        r2(getUrl('customers/view/') . $customerId, 's', 'ONU assigned to customer');
        break;
    case 'auto-renewal':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
            _alert(Lang::T('You do not have permission to change auto renewal'), 'danger', 'dashboard');
        }
        $customerId = (int)($routes['2'] ?? 0);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) {
            r2(getUrl('customers/view/') . $customerId, 'e', 'Invalid or expired request token.');
        }
        $renewal = (string)_post('auto_renewal');
        if (!in_array($renewal, ['0', '1'], true)) {
            r2(getUrl('customers/view/') . $customerId, 'e', 'Invalid auto renewal setting.');
        }
        $customer = ORM::for_table('tbl_customers')->find_one($customerId);
        if (!$customer) r2(getUrl('customers/list'), 'e', 'Customer not found.');
        $customer->auto_renewal = (int)$renewal;
        $customer->save();
        _log('Admin #' . (int)$admin['id'] . ' set auto renewal=' . $renewal . ' for customer #' . $customerId);
        r2(getUrl('customers/view/') . $customerId, 's', $renewal === '1' ? 'Auto Renewal enabled.' : 'Auto Renewal disabled.');
        break;
    case 'wallet-adjust':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
            _alert(Lang::T('You do not have permission to adjust customer wallets'), 'danger', 'dashboard');
        }
        $customerId = (int)$routes['2'];
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) {
            r2(getUrl('customers/view/') . $customerId, 'e', 'Invalid or expired request token.');
        }
        try {
            $result = ResellerCustomerWallet::adminAdjust(
                $customerId, (string)_post('operation'), (string)_post('amount'),
                (int)$admin['id'], (string)_post('note'), (string)_post('operation_key')
            );
            _log('Admin #' . (int)$admin['id'] . ' adjusted customer wallet #' . $customerId . ' operation ' . (string)_post('operation'));
            r2(getUrl('customers/view/') . $customerId, 's',
                $result['duplicate'] ? 'This wallet adjustment was already applied.' : 'Customer wallet updated. New balance: ' . number_format($result['balance'], 2));
        } catch (Throwable $e) {
            r2(getUrl('customers/view/') . $customerId, 'e', $e->getMessage());
        }
        break;
    case 'update-expiry':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
            _alert(Lang::T('You do not have permission to edit customer expiry'), 'danger', 'dashboard');
        }
        $customerId = (int)$routes['2'];
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::check(_post('csrf_token'))) {
            r2(getUrl('customers/view/') . $customerId, 'e', 'Invalid or expired request token.');
        }
        try {
            $customer = ORM::for_table('tbl_customers')->find_one($customerId);
            $rechargeId = (int)_post('recharge_id');
            $recharge = ORM::for_table('tbl_user_recharges')
                ->where('id', $rechargeId)->where('customer_id', $customerId)->find_one();
            if (!$customer || !$recharge) throw new RuntimeException('Customer package not found.');

            $dateInput = trim((string)_post('expiration'));
            $timeInput = trim((string)_post('expiry_time'));
            $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $dateInput);
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (!$dateObj || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $dateObj->format('Y-m-d') !== $dateInput) {
                throw new InvalidArgumentException('Please enter a valid expiry date.');
            }
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $timeInput)) {
                throw new InvalidArgumentException('Please enter a valid expiry time.');
            }
            if (strlen($timeInput) === 5) $timeInput .= ':00';
            $newExpiry = $dateInput . ' ' . $timeInput;
            if (strtotime($newExpiry) === false || strtotime($newExpiry) <= time()) {
                throw new InvalidArgumentException('New expiry must be in the future.');
            }

            $plan = ORM::for_table('tbl_plans')->find_one((int)$recharge['plan_id']);
            if (!$plan) throw new RuntimeException('Package plan not found.');
            $oldDate = (string)$recharge['expiration'];
            $oldTime = (string)$recharge['time'];

            $recharge->expiration = $dateInput;
            $recharge->time = $timeInput;
            $recharge->status = 'on';
            $recharge->save();

            try {
                $deviceFile = Package::getDevice($plan);
                if ($_app_stage !== 'demo') {
                    if (!is_file($deviceFile)) throw new RuntimeException(Lang::T('Devices Not Found'));
                    require_once $deviceFile;
                    $deviceClass = (string)$plan['device'];
                    $device = new $deviceClass();
                    if (strtolower($deviceClass) === 'radius') {
                        $device->add_customer($customer, $plan, $newExpiry);
                    } elseif (method_exists($device, 'add_customer')) {
                        $device->add_customer($customer, $plan);
                    } else {
                        throw new RuntimeException('Selected network device cannot sync this customer.');
                    }
                }
            } catch (Throwable $provisionError) {
                $recharge->expiration = $oldDate;
                $recharge->time = $oldTime;
                $recharge->save();
                throw new RuntimeException('Expiry was not changed because network sync failed: ' . $provisionError->getMessage(), 0, $provisionError);
            }

            _log('Admin #' . (int)$admin['id'] . ' changed expiry for customer #' . $customerId . ' package #' . $rechargeId . ' from ' . $oldDate . ' ' . $oldTime . ' to ' . $newExpiry, $admin['user_type'], $admin['id']);
            try {
                if (!class_exists('CustomerEventNotifications')) require_once __DIR__ . '/../autoload/CustomerEventNotifications.php';
                CustomerEventNotifications::notify($customerId, 'customer_expiry_updated', [
                    'expiry' => $newExpiry,
                    'balance' => number_format((float)$customer['balance'], 2, '.', ''),
                    'amount' => number_format(0, 2, '.', ''),
                    'note' => 'Admin manually edited package expiry',
                    'approval_required' => true
                ], 'admin-expiry-edit:' . $rechargeId . ':' . $dateInput . ':' . $timeInput);
            } catch (Throwable $notifyError) {
                error_log('[Customer notification] admin expiry edit: ' . $notifyError->getMessage());
            }
            r2(getUrl('customers/view/') . $customerId, 's', 'Package expiry updated to ' . $newExpiry . '.');
        } catch (Throwable $e) {
            r2(getUrl('customers/view/') . $customerId, 'e', $e->getMessage());
        }
        break;
    case 'traffic':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) { http_response_code(403); header('Content-Type: application/json'); echo json_encode(['error'=>'Forbidden']); exit; }
        $customer = ORM::for_table('tbl_customers')->find_one((int)$routes['2']);
        if (!$customer) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['error'=>'Customer not found']); exit; }
        header('Content-Type: application/json'); echo json_encode(CustomerTraffic::json($customer)); exit;
    case 'viewu':
        $customer = ORM::for_table('tbl_customers')->where('username', $routes['2'])->find_one();
    case 'view':
        $id = $routes['2'];
        run_hook('view_customer'); #HOOK
        if (!$customer) {
            $customer = ORM::for_table('tbl_customers')->find_one($id);
        }
        if ($customer) {
            // Fetch the Customers Attributes values from the tbl_customer_custom_fields table
            $customFields = ORM::for_table('tbl_customers_fields')
                ->where('customer_id', $customer['id'])
                ->find_many();
            $v = $routes['3'];
            if (empty($v)) {
                $v = 'activation';
            }
            switch ($v) {
                case 'order':
                    $v = 'order';
                    $query = ORM::for_table('tbl_payment_gateway')->where('user_id', $customer['id'])->order_by_desc('id');
                    $order = Paginator::findMany($query);

                    if (empty($order) || $order < 5) {
                        $query = ORM::for_table('tbl_payment_gateway')->where('username', $customer['username'])->order_by_desc('id');
                        $order = Paginator::findMany($query);
                    }

                    $ui->assign('order', $order);
                    break;
                case 'activation':
                    $query = ORM::for_table('tbl_transactions')->where('user_id', $customer['id'])->order_by_desc('id');
                    $activation = Paginator::findMany($query);

                    if (empty($activation) || $activation < 5) {
                        $query = ORM::for_table('tbl_transactions')->where('username', $customer['username'])->order_by_desc('id');
                        $activation = Paginator::findMany($query);
                    }

                    $ui->assign('activation', $activation);
                    break;
            }
            $customerPackages = User::_billing($customer['id']);
            $now = new DateTimeImmutable('now');
            foreach ($customerPackages as $customerPackage) {
                $expiryValue = trim((string) $customerPackage['expiration']);
                $expiryTime = trim((string) ($customerPackage['time'] ?? ''));
                $expiryAt = null;
                if ($expiryValue !== '' && $expiryValue !== '0000-00-00') {
                    $timePart = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $expiryTime) ? $expiryTime : '23:59:59';
                    if (strlen($timePart) === 5) {
                        $timePart .= ':00';
                    }
                    $parsedExpiry = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr($expiryValue, 0, 10) . ' ' . $timePart);
                    if ($parsedExpiry instanceof DateTimeImmutable) {
                        $expiryAt = $parsedExpiry;
                    }
                }
                $isExpired = $expiryAt instanceof DateTimeImmutable && $expiryAt < $now;
                $planEnabled = strtolower(trim((string) $customerPackage['status'])) === 'on';
                $customerPackage['service_status'] = $isExpired ? 'Expired' : ($planEnabled ? 'Active' : 'Inactive');
            }
            $ui->assign('packages', $customerPackages);
            $routerCredentials = [];
            if (in_array($admin['user_type'], ['SuperAdmin', 'Admin'], true)) {
                $routerQuery = ORM::get_db()->prepare('SELECT id,name,lan_cidr,vpn_address,routeros_username,routeros_password_ciphertext,routeros_password_nonce,status,provisioning_state FROM tbl_managed_vpn_sites WHERE customer_id=? ORDER BY id DESC');
                $routerQuery->execute([(int)$customer['id']]);
                foreach ($routerQuery->fetchAll(PDO::FETCH_ASSOC) as $routerRow) {
                    $routerRow['routeros_password'] = '';
                    if (!empty($routerRow['routeros_password_ciphertext']) && !empty($routerRow['routeros_password_nonce'])) {
                        try { $routerRow['routeros_password'] = ManagedVpnCrypto::decrypt($routerRow['routeros_password_ciphertext'], $routerRow['routeros_password_nonce']); }
                        catch (Throwable $credentialError) { error_log('[Managed VPN] RouterOS credential decrypt failed for site #'.(int)$routerRow['id'].': '.$credentialError->getMessage()); }
                    }
                    unset($routerRow['routeros_password_ciphertext'], $routerRow['routeros_password_nonce']);
                    $routerCredentials[] = $routerRow;
                }
            }
            $ui->assign('managed_vpn_router_credentials', $routerCredentials);
            $ui->assign('customerOnu', ORM::for_table('tbl_onus')->where('customer_id', $customer['id'])->find_one());
            $ui->assign('unassignedOnus', ORM::for_table('tbl_onus')->table_alias('o')->select_many('o.*','olt.name')->left_outer_join('tbl_olts',['o.olt_id','=','olt.id'],'olt')->where_null('o.customer_id')->order_by_desc('o.updated_at')->find_many());
            $ui->assign('v', $v);
            $ui->assign('d', $customer);
            $ui->assign('customFields', $customFields);
            $ui->assign('xheader', $leafletpickerHeader);
            $ui->assign('csrf_token',  Csrf::generateAndStoreToken());
            ResellerCustomerWallet::ensureAdminLedger(ORM::get_db());
            $walletAdjustmentQuery = ORM::get_db()->prepare('SELECT * FROM tbl_customer_wallet_adjustments WHERE customer_id=? ORDER BY id DESC LIMIT 20');
            $walletAdjustmentQuery->execute([(int)$customer['id']]);
            $ui->assign('customer_wallet_credit_key', bin2hex(random_bytes(16)));
            $ui->assign('customer_wallet_debit_key', bin2hex(random_bytes(16)));
            $ui->assign('customer_wallet_adjustments', $walletAdjustmentQuery->fetchAll(PDO::FETCH_ASSOC));
            $ui->display('admin/customers/view.tpl');
        } else {
            r2(getUrl('customers/list'), 'e', Lang::T('Account Not Found'));
        }
        break;
    case 'edit':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $id = $routes['2'];
        run_hook('edit_customer'); #HOOK
        $d = ORM::for_table('tbl_customers')->find_one($id);
        // Fetch the Customers Attributes values from the tbl_customers_fields table
        $customFields = ORM::for_table('tbl_customers_fields')
            ->where('customer_id', $id)
            ->find_many();
        if ($d) {
            if (isset($routes['3']) && $routes['3'] == 'deletePhoto') {
                if ($d['photo'] != '' && strpos($d['photo'], 'default') === false) {
                    if (file_exists($UPLOAD_PATH . $d['photo']) && strpos($d['photo'], 'default') === false) {
                        unlink($UPLOAD_PATH . $d['photo']);
                        if (file_exists($UPLOAD_PATH . $d['photo'] . '.thumb.jpg')) {
                            unlink($UPLOAD_PATH . $d['photo'] . '.thumb.jpg');
                        }
                    }
                    $d->photo = '/user.default.jpg';
                    $d->save();
                    $ui->assign('notify_t', 's');
                    $ui->assign('notify', 'You have successfully deleted the photo');
                } else {
                    $ui->assign('notify_t', 'e');
                    $ui->assign('notify', 'No photo found to delete');
                }
            }
            $ui->assign('d', $d);
        $ui->assign('customer_list_title', 'Main ISP Customers');
        $ui->assign('customer_list_url', Text::url('customers'));
        $ui->assign('reseller_customer_view', false);
            $ui->assign('statuses', ORM::for_table('tbl_customers')->getEnum("status"));
            $ui->assign('customFields', $customFields);
            $ui->assign('xheader', $leafletpickerHeader);
            $ui->assign('csrf_token',  Csrf::generateAndStoreToken());
            $ui->display('admin/customers/edit.tpl');
        } else {
            r2(getUrl('customers/list'), 'e', Lang::T('Account Not Found'));
        }
        break;

    case 'delete':
        if (!in_array($admin['user_type'], ['SuperAdmin', 'Admin'])) {
            _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
        }
        $id = $routes['2'];
        $csrf_token = _req('token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/view/') . $id, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        run_hook('delete_customer'); #HOOK
        $c = ORM::for_table('tbl_customers')->find_one($id);
        if ($c) {
            $auditResellerId=(int)($c['reseller_id']??0);$auditCustomerBefore=[];
            if($auditResellerId>0){if(!ResellerAudit::schemaReady())r2(getUrl('customers/view/').$id,'e','Reseller audit migration is required before deleting a reseller-owned customer.');$auditCustomerBefore=ResellerAudit::snapshot('tbl_customers','id',(int)$id,['id','username','fullname','status','approval_status','balance','reseller_id','archived_at']);}
            // Delete the associated Customers Attributes records from tbl_customer_custom_fields table
            ORM::for_table('tbl_customers_fields')->where('customer_id', $id)->delete_many();
            //Delete active package
            $turs = ORM::for_table('tbl_user_recharges')->where('username', $c['username'])->find_many();
            foreach ($turs as $tur) {
                $p = ORM::for_table('tbl_plans')->find_one($tur['plan_id']);
                if ($p) {
                    $dvc = Package::getDevice($p);
                    if ($_app_stage != 'demo') {
                        if (file_exists($dvc)) {
                            require_once $dvc;
                            $p['plan_expired'] = 0;
                            (new $p['device'])->remove_customer($c, $p);
                        } else {
                            new Exception(Lang::T("Devices Not Found"));
                        }
                    }
                }
                try {
                    $tur->delete();
                } catch (Exception $e) {
                }
            }
            $c->delete();
            $stillExists=ORM::for_table('tbl_customers')->find_one($id);if($stillExists)throw new RuntimeException('Customer deletion failed; the audit entry was not recorded as successful.');
            if($auditResellerId>0)ResellerAudit::record('customer.deleted',$auditResellerId,$auditCustomerBefore,['deleted'=>true],['customer_id'=>(int)$id]);
            r2(getUrl('customers/list'), 's', Lang::T('User deleted Successfully'));
        }
        break;

    case 'add-post':

        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/add'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $username = alphanumeric(_post('username'), ":+_.@-");
        $fullname = _post('fullname');
        $password = trim(_post('password'));
        $pppoe_username = trim(_post('pppoe_username'));
        $pppoe_password = trim(_post('pppoe_password'));
        $pppoe_ip = trim(_post('pppoe_ip'));
        $email = _post('email');
        $address = _post('address');
        $phonenumber = _post('phonenumber');
        $service_type = _post('service_type');
        $account_type = _post('account_type');
        $coordinates = _post('coordinates');
        //post Customers Attributes
        $custom_field_names = (array) $_POST['custom_field_name'];
        $custom_field_values = (array) $_POST['custom_field_value'];
        //additional information
        $city = _post('city');
        $district = _post('district');
        $state = _post('state');
        $zip = _post('zip');

        run_hook('add_customer'); #HOOK
        $msg = '';
        if (Validator::Length($username, 55, 2) == false) {
            $msg .= 'Username should be between 3 to 54 characters' . '<br>';
        }
        if (Validator::Length($fullname, 36, 1) == false) {
            $msg .= 'Full Name should be between 2 to 25 characters' . '<br>';
        }
        if (!Validator::Length($password, 36, 2)) {
            $msg .= 'Password should be between 3 to 35 characters' . '<br>';
        }

        $d = ORM::for_table('tbl_customers')->where('username', $username)->find_one();
        if ($d) {
            $msg .= Lang::T('Account already axist') . '<br>';
        }
        if ($msg == '') {
            $d = ORM::for_table('tbl_customers')->create();
            $d->username = $username;
            $d->password = $password;
            $d->portal_password_hash = Password::customerHash($password);
            $d->pppoe_username = $pppoe_username;
            $d->pppoe_password = $pppoe_password;
            $d->pppoe_ip = $pppoe_ip;
            $d->email = $email;
            $d->account_type = $account_type;
            $d->fullname = $fullname;
            $d->address = $address;
            $d->created_by = $admin['id'];
            $d->phonenumber = Lang::phoneFormat($phonenumber);
            $d->service_type = $service_type;
            $d->auto_renewal = isset($_POST['auto_renewal']) ? 1 : 0;
            $d->coordinates = $coordinates;
            $d->city = $city;
            $d->district = $district;
            $d->state = $state;
            $d->zip = $zip;
            $d->save();

            // Retrieve the customer ID of the newly created customer
            $customerId = $d->id();
            // Save Customers Attributes details
            if (!empty($custom_field_names) && !empty($custom_field_values)) {
                $totalFields = min(count($custom_field_names), count($custom_field_values));
                for ($i = 0; $i < $totalFields; $i++) {
                    $name = $custom_field_names[$i];
                    $value = $custom_field_values[$i];

                    if (!empty($name)) {
                        $customField = ORM::for_table('tbl_customers_fields')->create();
                        $customField->customer_id = $customerId;
                        $customField->field_name = $name;
                        $customField->field_value = $value;
                        $customField->save();
                    }
                }
            }

            // Send welcome message
            if (isset($_POST['send_welcome_message']) && $_POST['send_welcome_message'] == true) {
                $ownerId=(int)($d['reseller_id']??0);
                $welcomeMessage = Lang::getNotifText('welcome_message',$ownerId,'sms');
                $welcomeWhatsapp = Lang::getNotifText('welcome_message',$ownerId,'whatsapp');
                foreach (['[[company]]'=>$config['CompanyName'],'[[name]]'=>$d['fullname'],'[[username]]'=>$d['username'],'[[password]]'=>$d['password'],'[[url]]'=>APP_URL.'/?_route=login'] as $placeholder=>$value) {
                    $welcomeMessage=str_replace($placeholder,$value,$welcomeMessage);
                    $welcomeWhatsapp=str_replace($placeholder,$value,$welcomeWhatsapp);
                }

                $emailSubject = "Welcome to " . $config['CompanyName'];

                $channels = [
                    'sms' => [
                        'enabled' => isset($_POST['sms']),
                        'method' => [Message::class, 'sendSMS'],
                        'args' => [$d['phonenumber'], $welcomeMessage, Message::customerOwnershipContext($d)]
                    ],
                    'whatsapp' => [
                        'enabled' => isset($_POST['wa']),
                        'method' => [Message::class, 'sendWhatsapp'],
                        'args' => [$d['phonenumber'], $welcomeWhatsapp, Message::customerOwnershipContext($d)]
                    ],
                    'email' => [
                        'enabled' => isset($_POST['mail']),
                        'method' => 'Message::sendEmail',
                        'args' => [$d['email'], $emailSubject, $welcomeMessage, $d['email'], Message::customerOwnershipContext($d)]
                    ]
                ];

                foreach ($channels as $channel => $message) {
                    if ($message['enabled']) {
                        try {
                            call_user_func_array($message['method'], $message['args']);
                        } catch (Throwable $e) {
                            // Log the error and handle the failure
                            _log("Failed to send welcome message via $channel: " . $e->getMessage());
                        }
                    }
                }
            }
            r2(getUrl('customers/list'), 's', Lang::T('Account Created Successfully'));
        } else {
            r2(getUrl('customers/add'), 'e', $msg);
        }
        break;

    case 'edit-post':
        $id = _post('id');
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            r2(getUrl('customers/edit/') . $id, 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
        }
        $username = alphanumeric(_post('username'), ":+_.@-");
        $fullname = _post('fullname');
        $account_type = _post('account_type');
        $password = trim(_post('password'));
        $pppoe_username = trim(_post('pppoe_username'));
        $pppoe_password = trim(_post('pppoe_password'));
        $pppoe_ip = trim(_post('pppoe_ip'));
        $email = _post('email');
        $address = _post('address');
        $phonenumber = Lang::phoneFormat(_post('phonenumber'));
        $service_type = _post('service_type');
        $coordinates = _post('coordinates');
        $status = _post('status');
        //additional information
        $city = _post('city');
        $district = _post('district');
        $state = _post('state');
        $zip = _post('zip');
        run_hook('edit_customer'); #HOOK
        $msg = '';
        if (Validator::Length($username, 55, 2) == false) {
            $msg .= 'Username should be between 3 to 54 characters' . '<br>';
        }
        if (Validator::Length($fullname, 36, 1) == false) {
            $msg .= 'Full Name should be between 2 to 25 characters' . '<br>';
        }

        $c = ORM::for_table('tbl_customers')->find_one($id);

        if (!$c) {
            $msg .= Lang::T('Data Not Found') . '<br>';
        }

        //lets find user Customers Attributes using id
        $customFields = ORM::for_table('tbl_customers_fields')
            ->where('customer_id', $id)
            ->find_many();

        $oldusername = $c['username'];
        $oldPppoeUsername = $c['pppoe_username'];
        $oldPppoePassword = $c['pppoe_password'];
        $oldPppoeIp = $c['pppoe_ip'];
        $oldPassPassword = $c['password'];
        $userDiff = false;
        $pppoeDiff = false;
        $passDiff = false;
        $pppoeIpDiff = false;
        if ($oldusername != $username) {
            if (ORM::for_table('tbl_customers')->where('username', $username)->find_one()) {
                $msg .= Lang::T('Username already used by another customer') . '<br>';
            }
            if (ORM::for_table('tbl_customers')->where('pppoe_username', $username)->find_one()) {
                $msg .= Lang::T('Username already used by another pppoe username customer') . '<br>';
            }
            $userDiff = true;
        }
        if ($oldPppoeUsername != $pppoe_username) {
            // if(!empty($pppoe_username)){
            //     if(ORM::for_table('tbl_customers')->where('pppoe_username', $pppoe_username)->find_one()){
            //         $msg.= Lang::T('PPPoE Username already used by another customer') . '<br>';
            //     }
            //     if(ORM::for_table('tbl_customers')->where('username', $pppoe_username)->find_one()){
            //         $msg.= Lang::T('PPPoE Username already used by another customer') . '<br>';
            //     }
            // }
            $pppoeDiff = true;
        }

        if ($oldPppoeIp != $pppoe_ip) {
            $pppoeIpDiff = true;
        }
        if ($password != '' && $oldPassPassword != $password) {
            $passDiff = true;
        }

        if ($msg == '') {
            if (!empty($_FILES['photo']['name']) && file_exists($_FILES['photo']['tmp_name'])) {
                if (function_exists('imagecreatetruecolor')) {
                    $hash = md5_file($_FILES['photo']['tmp_name']);
                    $subfolder = substr($hash, 0, 2);
                    $folder = $UPLOAD_PATH . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR;
                    if (!file_exists($folder)) {
                        mkdir($folder);
                    }
                    $folder = $UPLOAD_PATH . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR . $subfolder . DIRECTORY_SEPARATOR;
                    if (!file_exists($folder)) {
                        mkdir($folder);
                    }
                    $imgPath = $folder . $hash . '.jpg';
                    if (!file_exists($imgPath)) {
                        File::resizeCropImage($_FILES['photo']['tmp_name'], $imgPath, 1600, 1600, 100);
                    }
                    if (!file_exists($imgPath . '.thumb.jpg')) {
                        if (_post('faceDetect') == 'yes') {
                            try {
                                $detector = new svay\FaceDetector();
                                $detector->setTimeout(5000);
                                $detector->faceDetect($imgPath);
                                $detector->cropFaceToJpeg($imgPath . '.thumb.jpg', false);
                            } catch (Exception $e) {
                                File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                            } catch (Throwable $e) {
                                File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                            }
                        } else {
                            File::makeThumb($imgPath, $imgPath . '.thumb.jpg', 200);
                        }
                    }
                    if (file_exists($imgPath)) {
                        if ($c['photo'] != '' && strpos($c['photo'], 'default') === false) {
                            if (file_exists($UPLOAD_PATH . $c['photo'])) {
                                unlink($UPLOAD_PATH . $c['photo']);
                                if (file_exists($UPLOAD_PATH . $c['photo'] . '.thumb.jpg')) {
                                    unlink($UPLOAD_PATH . $c['photo'] . '.thumb.jpg');
                                }
                            }
                        }
                        $c->photo = '/photos/' . $subfolder . '/' . $hash . '.jpg';
                    }
                    if (file_exists($_FILES['photo']['tmp_name'])) unlink($_FILES['photo']['tmp_name']);
                } else {
                    r2(getUrl('settings/app'), 'e', 'PHP GD is not installed');
                }
            }
            if ($userDiff) {
                $c->username = $username;
            }
            if ($password != '') {
                $c->password = $password;
                $c->portal_password_hash = Password::customerHash($password);
            }
            $c->pppoe_username = $pppoe_username;
            $c->pppoe_password = $pppoe_password;
            $c->pppoe_ip = $pppoe_ip;
            $c->fullname = $fullname;
            $c->email = $email;
            $c->account_type = $account_type;
            $c->address = $address;
            $c->status = $status;
            $c->auto_renewal = isset($_POST['auto_renewal']) ? 1 : 0;
            $c->phonenumber = $phonenumber;
            $c->service_type = $service_type;
            $c->coordinates = $coordinates;
            $c->city = $city;
            $c->district = $district;
            $c->state = $state;
            $c->zip = $zip;
            $c->save();


            // Update Customers Attributes values in tbl_customers_fields table
            foreach ($customFields as $customField) {
                $fieldName = $customField['field_name'];
                if (isset($_POST['custom_fields'][$fieldName])) {
                    $customFieldValue = $_POST['custom_fields'][$fieldName];
                    $customField->set('field_value', $customFieldValue);
                    $customField->save();
                }
            }

            // Add new Customers Attributess
            if (isset($_POST['custom_field_name']) && isset($_POST['custom_field_value'])) {
                $newCustomFieldNames = $_POST['custom_field_name'];
                $newCustomFieldValues = $_POST['custom_field_value'];

                // Check if the number of field names and values match
                if (count($newCustomFieldNames) == count($newCustomFieldValues)) {
                    $numNewFields = count($newCustomFieldNames);

                    for ($i = 0; $i < $numNewFields; $i++) {
                        $fieldName = $newCustomFieldNames[$i];
                        $fieldValue = $newCustomFieldValues[$i];

                        // Insert the new Customers Attributes
                        $newCustomField = ORM::for_table('tbl_customers_fields')->create();
                        $newCustomField->set('customer_id', $id);
                        $newCustomField->set('field_name', $fieldName);
                        $newCustomField->set('field_value', $fieldValue);
                        $newCustomField->save();
                    }
                }
            }

            // Delete Customers Attributess
            if (isset($_POST['delete_custom_fields'])) {
                $fieldsToDelete = $_POST['delete_custom_fields'];
                foreach ($fieldsToDelete as $fieldName) {
                    // Delete the Customers Attributes with the given field name
                    ORM::for_table('tbl_customers_fields')
                        ->where('field_name', $fieldName)
                        ->where('customer_id', $id)
                        ->delete_many();
                }
            }

            if ($userDiff || $pppoeDiff || $pppoeIpDiff || $passDiff) {
                $turs = ORM::for_table('tbl_user_recharges')->where('customer_id', $c['id'])->findMany();
                foreach ($turs as $tur) {
                    $p = ORM::for_table('tbl_plans')->find_one($tur['plan_id']);
                    $dvc = Package::getDevice($p);
                    if ($_app_stage != 'demo') {
                        // if has active package
                        if ($tur['status'] == 'on') {
                            if (file_exists($dvc)) {
                                require_once $dvc;
                                if ($userDiff) {
                                    (new $p['device'])->change_username($p, $oldusername, $username);
                                }
                                if ($pppoeDiff && $tur['type'] == 'PPPOE') {
                                    if (empty($oldPppoeUsername) && !empty($pppoe_username)) {
                                        // admin just add pppoe username
                                        (new $p['device'])->change_username($p, $username, $pppoe_username);
                                    } else if (empty($pppoe_username) && !empty($oldPppoeUsername)) {
                                        // admin want to use customer username
                                        (new $p['device'])->change_username($p, $oldPppoeUsername, $username);
                                    } else {
                                        // regular change pppoe username
                                        (new $p['device'])->change_username($p, $oldPppoeUsername, $pppoe_username);
                                    }
                                }
                                (new $p['device'])->add_customer($c, $p);
                            } else {
                                new Exception(Lang::T("Devices Not Found"));
                            }
                        }
                    }
                    $tur->username = $username;
                    $tur->save();
                }
            }
            r2(getUrl('customers/view/') . $id, 's', 'User Updated Successfully');
        } else {
            r2(getUrl('customers/edit/') . $id, 'e', $msg);
        }
        break;

    default:
        run_hook('list_customers'); #HOOK
        $search = _req('search');
        $order = _req('order', 'username');
        $filter = _req('filter', 'Active');
        $orderby = _req('orderby', 'asc');
        $order_pos = [
            'username' => 0,
            'created_at' => 8,
            'balance' => 3,
            'status' => 7
        ];

        $append_url = "&order=" . urlencode($order) . "&filter=" . urlencode($filter) . "&orderby=" . urlencode($orderby);

        if ($search != '') {
            $like = '%' . $search . '%';
            $query = ORM::for_table('tbl_customers')
                ->where_null('reseller_id')
                ->whereRaw("(username LIKE ? OR fullname LIKE ? OR address LIKE ? OR phonenumber LIKE ? OR email LIKE ?) AND status = ?",
                    [$like, $like, $like, $like, $like, $filter]);
        } else {
            $query = ORM::for_table('tbl_customers');
            $query->where_null('reseller_id')->where("status", $filter);
        }
        if ($order == 'lastname') {
            $query->order_by_expr("SUBSTR(fullname, INSTR(fullname, ' ')) $orderby");
        } else {
            if ($orderby == 'asc') {
                $query->order_by_asc($order);
            } else {
                $query->order_by_desc($order);
            }
        }
        if (_post('export', '') == 'csv') {
            $csrf_token = _post('csrf_token');
            if (!Csrf::check($csrf_token)) {
                r2(getUrl('customers'), 'e', Lang::T('Invalid or Expired CSRF Token') . ".");
            }
            $d = $query->findMany();
            $h = false;
            set_time_limit(-1);
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header("Content-type: text/csv");
            header('Content-Disposition: attachment;filename="phpnuxbill_customers_' . $filter . '_' . date('Y-m-d_H_i') . '.csv"');
            header('Content-Transfer-Encoding: binary');

            $headers = [
                'id',
                'username',
                'fullname',
                'address',
                'phonenumber',
                'email',
                'balance',
                'service_type',
            ];
            $fp = fopen('php://output', 'wb');
            if (!$h) {
                fputcsv($fp, $headers, ";");
                $h = true;
            }
            foreach ($d as $c) {
                $row = [
                    $c['id'],
                    $c['username'],
                    $c['fullname'],
                    str_replace("\n", " ", $c['address']),
                    $c['phonenumber'],
                    $c['email'],
                    $c['balance'],
                    $c['service_type'],
                ];
                fputcsv($fp, $row, ";");
            }
            fclose($fp);
            die();
        }
        $d = Paginator::findMany($query, ['search' => $search], 30, $append_url);

        // Resolve package and service status on the server for the current page.
        // This avoids the old per-row AJAX placeholder which could remain blank
        // when the asynchronous autoload request failed.
        $mainCustomerIds = [];
        foreach ($d ?: [] as $customerRow) {
            $mainCustomerIds[] = (int) $customerRow['id'];
        }
        $activeRechargeByCustomer = [];
        if ($mainCustomerIds) {
            $activeRechargeRows = ORM::for_table('tbl_user_recharges')
                ->where_in('customer_id', $mainCustomerIds)
                ->where('status', 'on')
                ->order_by_desc('id')
                ->find_array();
            foreach ($activeRechargeRows as $activeRechargeRow) {
                $customerId = (int) $activeRechargeRow['customer_id'];
                if (!isset($activeRechargeByCustomer[$customerId])) {
                    $activeRechargeByCustomer[$customerId] = $activeRechargeRow;
                }
            }
        }
        // Resolve real router session status for the current page.
        $liveGroups = [];
        foreach ($d ?: [] as $customerRow) {
            $cid=(int)$customerRow['id']; $customerRow->live_status='Unknown';
            $active=$activeRechargeByCustomer[$cid]??null; if(!$active) continue;
            $plan=ORM::for_table('tbl_plans')->find_one((int)$active['plan_id']); if(!$plan) continue;
            $class=trim((string)($plan['device']??''));
            if($class==='') $class=((int)($plan['is_radius']??0)===1)?'Radius':(strtoupper((string)($plan['type']??''))==='PPPOE'?'MikrotikPppoe':'MikrotikHotspot');
            $key=$class.':'.(string)$plan['routers']; $liveGroups[$key]['class']=$class; $liveGroups[$key]['router']=(string)$plan['routers']; $liveGroups[$key]['customers'][]=$customerRow;
        }
        $liveChecks=0;
        foreach($liveGroups as $group) {
            if($liveChecks>=50) break;
            $file=__DIR__.'/../devices/'.$group['class'].'.php'; if($group['class']===''||!is_file($file)) continue;
            try {
                require_once $file; ini_set('default_socket_timeout','5'); $device=new $group['class'](); $batch=null;
                if(method_exists($device,'online_customers')) { $liveChecks++; $batch=$device->online_customers($group['customers'],$group['router']); }
                foreach($group['customers'] as $customerRow) {
                    if(is_array($batch)) { $v=$batch[(int)$customerRow['id']]??null; $customerRow->live_status=$v===true?'Online':($v===false?'Offline':'Unknown'); }
                    elseif(method_exists($device,'online_customer')&&$liveChecks<50) { $liveChecks++; $v=$device->online_customer($customerRow,$group['router']); $customerRow->live_status=$v===true?'Online':($v===false?'Offline':'Unknown'); }
                }
            } catch(Throwable $e) { foreach($group['customers'] as $customerRow) $customerRow->live_status='Unknown'; }
        }
        $now = new DateTimeImmutable('now');
        foreach ($d ?: [] as $customerRow) {
            $customerId = (int) $customerRow['id'];
            $activeRecharge = $activeRechargeByCustomer[$customerId] ?? null;
            $customerRow->package_name = $activeRecharge ? (string) $activeRecharge['namebp'] : '';
            $customerRow->package_expiry = '—';
            $customerRow->service_status = 'No Package';
            $customerRow->service_status_class = 'default';
            if ($activeRecharge) {
                $expiryDate = trim((string) ($activeRecharge['expiration'] ?? ''));
                $expiryTime = trim((string) ($activeRecharge['time'] ?? ''));
                $expiryAt = null;
                if ($expiryDate !== '' && $expiryDate !== '0000-00-00') {
                    $timePart = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $expiryTime) ? $expiryTime : '23:59:59';
                    if (strlen($timePart) === 5) $timePart .= ':00';
                    $parsedExpiry = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr($expiryDate, 0, 10) . ' ' . $timePart);
                    if ($parsedExpiry instanceof DateTimeImmutable) $expiryAt = $parsedExpiry;
                }
                $customerRow->package_expiry = ($expiryDate !== '' && $expiryDate !== '0000-00-00')
                    ? trim($expiryDate . ' ' . $expiryTime) : '—';
                $accountStatus = strtolower(trim((string) $customerRow['status']));
                if ($accountStatus !== 'active') {
                    $customerRow->service_status = ucfirst($accountStatus ?: 'inactive');
                    $customerRow->service_status_class = 'danger';
                } elseif ($expiryAt instanceof DateTimeImmutable && $expiryAt < $now) {
                    $customerRow->service_status = 'Expired';
                    $customerRow->service_status_class = 'danger';
                } else {
                    $customerRow->service_status = 'Active';
                    $customerRow->service_status_class = 'success';
                }
            } else {
                $accountStatus = strtolower(trim((string) $customerRow['status']));
                if ($accountStatus !== 'active') {
                    $customerRow->service_status = ucfirst($accountStatus ?: 'inactive');
                    $customerRow->service_status_class = 'danger';
                }
            }
        }
        $ui->assign('d', $d);
        $ui->assign('statuses', ORM::for_table('tbl_customers')->getEnum("status"));
        $ui->assign('filter', $filter);
        $ui->assign('search', $search);
        $ui->assign('order', $order);
        $ui->assign('order_pos', $order_pos[$order]);
        $ui->assign('orderby', $orderby);
        $ui->assign('csrf_token',  Csrf::generateAndStoreToken());
        $ui->display('admin/customers/list.tpl');
        break;
}
