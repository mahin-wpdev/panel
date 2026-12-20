<?php
/**
 * Opt-in daily reseller summary. Read-only report: does not alter wallets,
 * commission, customer, recharge, or payment records.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
require_once __DIR__ . '/../init.php';

$options = getopt('', ['dry-run', 'date:']);
$dryRun = array_key_exists('dry-run', $options);
$reportDate = isset($options['date']) ? (string)$options['date'] : date('Y-m-d');
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $reportDate);
if (!$date || $date->format('Y-m-d') !== $reportDate) {
    fwrite(STDERR, "Invalid report date; expected YYYY-MM-DD.\n");
    exit(2);
}
$start = $reportDate . ' 00:00:00';
$end = $reportDate . ' 23:59:59';
$db = ORM::get_db();

$profiles = $db->query("SELECT r.id,r.name,r.email,r.daily_report_enabled,u.email AS account_email,u.username
    FROM tbl_resellers r INNER JOIN tbl_users u ON u.id=r.user_id
    WHERE r.status='active' AND u.status='Active' AND r.daily_report_enabled=1
    ORDER BY r.id")->fetchAll(PDO::FETCH_ASSOC);

$processed = 0;
$sent = 0;
$skipped = 0;
$failed = 0;
foreach ($profiles as $profile) {
    $processed++;
    $to = trim((string)$profile['email']);
    if ($to === '') $to = trim((string)$profile['account_email']);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $skipped++;
        echo 'Reseller #' . (int)$profile['id'] . " skipped: no valid email\n";
        continue;
    }

    $q = $db->prepare('SELECT COUNT(*) FROM tbl_customers WHERE reseller_id=? AND created_at>=? AND created_at<=?');
    $q->execute([(int)$profile['id'], $start, $end]);
    $newCustomers = (int)$q->fetchColumn();

    $q = $db->prepare("SELECT COUNT(*) FROM tbl_customers WHERE reseller_id=? AND status='Active'");
    $q->execute([(int)$profile['id']]);
    $activeCustomers = (int)$q->fetchColumn();

    $q = $db->prepare('SELECT COUNT(*),COALESCE(SUM(price),0) FROM tbl_transactions WHERE owner_reseller_id=? AND recharged_on=?');
    $q->execute([(int)$profile['id'], $reportDate]);
    [$rechargeCount, $rechargeAmount] = $q->fetch(PDO::FETCH_NUM);

    $q = $db->prepare("SELECT COUNT(*),COALESCE(SUM(amount),0) FROM tbl_reseller_wallet_transactions WHERE reseller_id=? AND type='topup_bonus' AND direction='credit' AND created_at>=? AND created_at<=?");
    $q->execute([(int)$profile['id'], $start, $end]);
    [$bonusCount, $bonusAmount] = $q->fetch(PDO::FETCH_NUM);

    $subject = '[' . ($config['CompanyName'] ?? 'ISP') . '] Daily reseller report - ' . $reportDate;
    $body = "Daily Reseller Report\n"
        . 'Reseller: ' . (string)$profile['name'] . "\n"
        . 'Date: ' . $reportDate . "\n\n"
        . "Customer summary\n"
        . 'New customers: ' . $newCustomers . "\n"
        . 'Active customers: ' . $activeCustomers . "\n\n"
        . "Recharge summary\n"
        . 'Recorded recharges: ' . (int)$rechargeCount . "\n"
        . 'Recorded recharge amount: ' . number_format((float)$rechargeAmount, 2) . "\n\n"
        . "Wallet top-up bonus\n"
        . 'Bonus credits: ' . (int)$bonusCount . "\n"
        . 'Bonus amount credited: ' . number_format((float)$bonusAmount, 2) . "\n\n"
        . "This is an automated summary. Figures are read from the reseller-owned transaction and wallet ledgers.\n";

    if ($dryRun) {
        echo 'DRY RUN reseller #' . (int)$profile['id'] . ' -> ' . $to . '; new=' . $newCustomers
            . '; active=' . $activeCustomers . '; recharges=' . (int)$rechargeCount
            . '; recharge_amount=' . number_format((float)$rechargeAmount, 2)
            . '; bonus=' . number_format((float)$bonusAmount, 2) . "\n";
        continue;
    }

    try {
        $sendStartedAt = date('Y-m-d H:i:s');
        Message::sendEmail($to, $subject, $body);
        $delivery = $db->prepare("SELECT status,error_message FROM tbl_message_logs WHERE message_type='Email' AND recipient=? AND sent_at>=? ORDER BY id DESC LIMIT 1");
        $delivery->execute([$to, $sendStartedAt]);
        $deliveryResult = $delivery->fetch(PDO::FETCH_ASSOC);
        if ($deliveryResult && strtolower((string)$deliveryResult['status']) === 'success') {
            $sent++;
            echo 'Reseller #' . (int)$profile['id'] . ' report sent to ' . $to . "\n";
        } else {
            $failed++;
            echo 'Reseller #' . (int)$profile['id'] . ' email delivery failed: ' . (string)($deliveryResult['error_message'] ?? 'No successful email log entry') . "\n";
        }
    } catch (Throwable $e) {
        $failed++;
        error_log('Reseller daily report failed for reseller #' . (int)$profile['id'] . ': ' . $e->getMessage());
        echo 'Reseller #' . (int)$profile['id'] . " failed: " . $e->getMessage() . "\n";
    }
}
if ($dryRun) {
    echo 'Daily reseller reports processed: ' . $processed . ', dry-run: ' . $processed . ', sent: 0, skipped: ' . $skipped . "\n";
} else {
    echo 'Daily reseller reports processed: ' . $processed . ', sent: ' . $sent . ', skipped: ' . $skipped . ', failed: ' . $failed . "\n";
}
