<?php
if (function_exists('register_menu')) {
    register_menu('Reseller Wallet', true, 'reseller_wallets', 'AFTER_PAYMENTGATEWAY', 'ion-cash', '', 'success', ['Admin', 'SuperAdmin', 'Agent']);
}

/**
 * Plugin-owned Reseller Wallet page.
 * Route: ?_route=plugin/reseller_wallets
 * The legacy tbl_users.user_type value is Agent for reseller login accounts.
 * Does not modify PHPNuxBill core files.
 */
if (!function_exists('reseller_wallets')) {
    function reseller_wallets(): void
    {
        global $admin, $ui, $routes;
        _admin();
        require_once __DIR__ . '/../autoload/ResellerWallet.php';
        require_once __DIR__ . '/../autoload/ResellerAccounting.php';
        require_once __DIR__ . '/../autoload/ResellerAudit.php';

        // Admin::_info() returns an Idiorm model (ArrayAccess), not a PHP array.
        // Do not use is_array() here or every authenticated role becomes empty.
        $actor = $admin ?? null;
        $actorId = (int)($actor['id'] ?? 0);
        $role = (string)($actor['user_type'] ?? '');
        $isAdmin = in_array($role, ['Admin', 'SuperAdmin'], true);
        $isReseller = $role === 'Agent'; // Legacy database role used by Reseller accounts.
        if (!$isAdmin && !$isReseller) {
            http_response_code(403);
            exit('You do not have permission to access reseller wallets.');
        }

        $db = ORM::get_db();
        $baseUrl = getUrl('plugin/reseller_wallets');
        $redirect = static function (string $kind, string $message) use ($baseUrl): void {
            r2($baseUrl, $kind, $message);
            exit; // r2() does not exit when a notification message is supplied.
        };
        $profile = null;
        if ($isReseller) {
            $profile = ORM::for_table('tbl_resellers')
                ->where('user_id', $actorId)->find_one();
            if (!$profile) {
                http_response_code(403);
                exit('Your Reseller profile was not found.');
            }
            $resellerId = (int)$profile['id'];
        } else {
            $resellerId = (int)($_GET['reseller_id'] ?? $_POST['reseller_id'] ?? 0);
            if ($resellerId < 1) {
                $first = ORM::for_table('tbl_resellers')->table_alias('r')
                    ->select('r.id')->join('tbl_users', ['r.user_id', '=', 'u.id'], 'u')
                    ->where('u.user_type', 'Agent')->order_by_asc('r.id')->find_one();
                $resellerId = $first ? (int)$first['id'] : 0;
            }
            if ($resellerId > 0) {
                $q = $db->prepare("SELECT r.*,u.username,u.user_type FROM tbl_resellers r
                    INNER JOIN tbl_users u ON u.id=r.user_id
                    WHERE r.id=? AND u.user_type='Agent' LIMIT 1");
                $q->execute([$resellerId]);
                $profile = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        }
        $noResellers = $isAdmin && $resellerId < 1 && !$profile;
        if (!$profile && !$noResellers) {
            http_response_code(404);
            exit('No linked Reseller account was found.');
        }
        if ($noResellers) {
            $profile = ['id'=>0, 'name'=>'', 'reseller_code'=>'—', 'status'=>'unavailable', 'topup_bonus_percent'=>0];
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($noResellers) {
                http_response_code(400);
                exit('Create a Reseller account before performing wallet operations.');
            }
            if (!Csrf::check((string)($_POST['csrf_token'] ?? ''))) {
                $redirect('e', 'Invalid or expired security token. Refresh and retry.');
            }
            if (!$isAdmin) {
                http_response_code(403);
                exit('Only Admin or SuperAdmin can change Reseller wallet settings.');
            }
            $operation = (string)($_POST['wallet_operation'] ?? '');
            try {
                if ($operation === 'topup') {
                    if ((string)($_POST['confirm_topup'] ?? '') !== '1') {
                        throw new RuntimeException('Confirm the wallet top-up before submitting.');
                    }
                    $targetId = filter_var($_POST['reseller_id'] ?? null, FILTER_VALIDATE_INT);
                    $amount = trim((string)($_POST['amount'] ?? ''));
                    $note = trim((string)($_POST['note'] ?? ''));
                    $key = strtolower(trim((string)($_POST['operation_key'] ?? '')));
                    if (!$targetId || (int)$targetId !== $resellerId) {
                        throw new RuntimeException('Selected reseller changed. Refresh and retry.');
                    }
                    if (!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $amount)
                        || (float)$amount <= 0 || (float)$amount > 1000000) {
                        throw new RuntimeException('Enter a valid top-up amount between 0.01 and 1,000,000.');
                    }
                    if ($note === '' || strlen($note) > 255) {
                        throw new RuntimeException('A note of 1 to 255 characters is required.');
                    }
                    if (!preg_match('/^[a-f0-9]{32}$/D', $key)) {
                        throw new RuntimeException('Invalid operation reference. Refresh and retry.');
                    }
                    $result = ResellerWallet::adminCredit($resellerId, $amount, $actorId, $note, $key);
                    $message = !empty($result['duplicate'])
                        ? 'This top-up was already processed. No duplicate credit was made.'
                        : 'Wallet top-up completed. Balance: ' . number_format((float)$result['balance'], 2);
                    $redirect('s', $message);
                }
                if ($operation === 'bonus_rate') {
                    $rateText = trim((string)($_POST['topup_bonus_percent'] ?? ''));
                    if ($resellerId === 1) {
                        throw new RuntimeException('Reseller 1 bonus rate is locked at its existing 50%.');
                    }
                    if (!preg_match('/^(?:100(?:\.00?)?|[0-9]{1,2}(?:\.[0-9]{1,2})?)$/D', $rateText)) {
                        throw new RuntimeException('Bonus percentage must be between 0 and 100.');
                    }
                    $rate = (float)$rateText;
                    $db->beginTransaction();
                    try {
                        $q = $db->prepare('SELECT id,topup_bonus_percent FROM tbl_resellers WHERE id=? FOR UPDATE');
                        $q->execute([$resellerId]);
                        $locked = $q->fetch(PDO::FETCH_ASSOC);
                        if (!$locked) throw new RuntimeException('Reseller not found.');
                        $before = (float)$locked['topup_bonus_percent'];
                        $u = $db->prepare('UPDATE tbl_resellers SET topup_bonus_percent=?,updated_at=NOW() WHERE id=?');
                        $u->execute([number_format($rate, 2, '.', ''), $resellerId]);
                        if (!ResellerAudit::schemaReady()) {
                            throw new RuntimeException('Reseller audit migration is required before changing bonus settings.');
                        }
                        ResellerAudit::record('commission.rate_changed', $resellerId,
                            ['topup_bonus_percent'=>$before], ['topup_bonus_percent'=>$rate]);
                        $db->commit();
                    } catch (Throwable $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        throw $e;
                    }
                    $redirect('s', 'Bonus percentage updated. It applies to future top-ups only.');
                }
                throw new RuntimeException('Unknown wallet operation.');
            } catch (Throwable $e) {
                $redirect('e', $e->getMessage());
            }
        }

        $walletError = '';
        $type = '';
        $from = '';
        $to = '';
        $page = 1;
        $perPage = 20;
        $totalRows = 0;
        $pages = 1;
        $transactions = [];
        $wallet = ['balance'=>0, 'reserved_balance'=>0, 'status'=>'active'];
        $summary = ['total_topup'=>0, 'total_bonus'=>0];
        $pendingProfit = 0;
        try {
            $walletQ = $db->prepare("SELECT w.* FROM tbl_reseller_wallets w WHERE w.reseller_id=? LIMIT 1");
            $walletQ->execute([$resellerId]);
            $wallet = $walletQ->fetch(PDO::FETCH_ASSOC);
            if (!$wallet) {
                $wallet = ['balance'=>0, 'reserved_balance'=>0, 'status'=>'active'];
            }

            $summaryQ = $db->prepare("SELECT
                COALESCE(SUM(CASE WHEN type IN ('manual_deposit','topup_deposit') AND direction='credit' THEN amount ELSE 0 END),0) total_topup,
                COALESCE(SUM(CASE WHEN type='topup_bonus' AND direction='credit' THEN amount ELSE 0 END),0) total_bonus
                FROM tbl_reseller_wallet_transactions WHERE reseller_id=?");
            $summaryQ->execute([$resellerId]);
            $summary = $summaryQ->fetch(PDO::FETCH_ASSOC) ?: ['total_topup'=>0,'total_bonus'=>0];
            $pendingProfit = max(0, ResellerAccounting::available($db, $resellerId));

            $type = trim((string)($_GET['type'] ?? ''));
            $allowedTypes = ['topup','bonus','profit_settlement','customer_payment','adjustment'];
            if ($type !== '' && !in_array($type, $allowedTypes, true)) $type = '';
            $from = trim((string)($_GET['from'] ?? ''));
            $to = trim((string)($_GET['to'] ?? ''));
            foreach (['from'=>$from,'to'=>$to] as $field=>$value) {
                if ($value !== '') {
                    $date = DateTime::createFromFormat('!Y-m-d', $value);
                    if (!$date || $date->format('Y-m-d') !== $value) $redirect('e', 'Invalid transaction date filter.');
                }
            }
            if ($from !== '' && $to !== '' && $from > $to) $redirect('e', 'Start date cannot be after end date.');
            $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
            $offset = ($page - 1) * $perPage;

            $ledgerSql = "SELECT l.id,l.created_at,
                CASE
                  WHEN l.type IN ('manual_deposit','topup_deposit') THEN 'topup'
                  WHEN l.type='topup_bonus' THEN 'bonus'
                  WHEN l.type='package_debit' THEN 'customer_payment'
                  WHEN l.type IN ('manual_deduction','manual_adjustment','package_reserve') THEN 'adjustment'
                  ELSE 'adjustment'
                END AS type,
                l.amount,l.balance_after,l.note
                FROM tbl_reseller_wallet_transactions l WHERE l.reseller_id=?
                UNION ALL
                SELECT CONCAT('S',s.id) id,s.created_at,'profit_settlement' type,s.amount,NULL balance_after,
                  CONCAT('Profit settlement: ',COALESCE(NULLIF(s.reference,''),s.payment_method),CASE WHEN s.note IS NULL OR s.note='' THEN '' ELSE CONCAT(' — ',s.note) END) note
                FROM tbl_reseller_settlements s WHERE s.reseller_id=?";
            $where = [];
            $params = [$resellerId, $resellerId];
            if ($type !== '') { $where[] = 'tx.type=?'; $params[] = $type; }
            if ($from !== '') { $where[] = 'tx.created_at>=?'; $params[] = $from . ' 00:00:00'; }
            if ($to !== '') { $where[] = 'tx.created_at<=?'; $params[] = $to . ' 23:59:59'; }
            $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $countQ = $db->prepare('SELECT COUNT(*) FROM (' . $ledgerSql . ') tx' . $whereSql);
            $countQ->execute($params);
            $totalRows = (int)$countQ->fetchColumn();
            $listQ = $db->prepare('SELECT tx.* FROM (' . $ledgerSql . ') tx' . $whereSql . ' ORDER BY tx.created_at DESC, tx.id DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset);
            $listQ->execute($params);
            $transactions = $listQ->fetchAll(PDO::FETCH_ASSOC);
            $pages = max(1, (int)ceil($totalRows / $perPage));
            if ($page > $pages) {
                $page = $pages;
                $offset = ($page - 1) * $perPage;
                $listQ = $db->prepare('SELECT tx.* FROM (' . $ledgerSql . ') tx' . $whereSql . ' ORDER BY tx.created_at DESC, tx.id DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset);
                $listQ->execute($params);
                $transactions = $listQ->fetchAll(PDO::FETCH_ASSOC);
            }

        } catch (Throwable $e) {
            error_log('Reseller wallet page read failed: ' . $e->getMessage());
            $walletError = 'Wallet information could not be loaded. Please retry.';
            $wallet = ['balance'=>0, 'reserved_balance'=>0, 'status'=>'active'];
            $summary = ['total_topup'=>0, 'total_bonus'=>0];
            $pendingProfit = 0;
            $transactions = [];
            $totalRows = 0;
            $pages = 1;
        }

        $resellers = [];
        if ($isAdmin) {
            $resellers = ORM::for_table('tbl_resellers')->table_alias('r')
                ->select_many('r.id','r.name','r.reseller_code','r.status','r.topup_bonus_percent')
                ->select('u.username')->join('tbl_users',['r.user_id','=','u.id'],'u')
                ->where('u.user_type','Agent')->order_by_asc('r.name')->find_array();
        }
        $ui->assign('_title', 'Reseller Wallet');
        $ui->assign('_system_menu', 'reseller');
        $ui->assign('_admin', $actor);
        $ui->assign('wallet_is_admin', $isAdmin);
        $ui->assign('wallet_error', $walletError);
        $ui->assign('wallet_profile', $profile);
        $ui->assign('wallet_data', $wallet);
        $ui->assign('wallet_summary', $summary);
        $ui->assign('wallet_pending_profit', $pendingProfit);
        $ui->assign('wallet_transactions', $transactions);
        $ui->assign('wallet_type', $type);
        $ui->assign('wallet_from', $from);
        $ui->assign('wallet_to', $to);
        $ui->assign('wallet_page', $page);
        $ui->assign('wallet_pages', $pages);
        $ui->assign('wallet_total_rows', $totalRows);
        $ui->assign('wallet_resellers', $resellers);
        $ui->assign('wallet_operation_key', bin2hex(random_bytes(16)));
        $ui->assign('wallet_csrf_token', Csrf::generateAndStoreToken());
        $ui->assign('wallet_base_url', $baseUrl);
        $ui->display('admin/reseller/plugin-wallets.tpl');
    }
}
