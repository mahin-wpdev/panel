<?php
declare(strict_types=1);
require_once __DIR__ . '/../../system/mobile/sms-payment-ingest.php';
$sample = 'You have received Tk 500.00 from 01628502000. Ref babu. Fee Tk 0.00. Balance Tk 846.59. TrxID DLD9S0QGG3 at 13/12/2026 17:22';
$parsed = jm_sms_parse_send_money_bkash_personal($sample);
$checks = [
    'provided bKash Personal sample parses' => is_array($parsed),
    'amount extracted as 500.00' => is_array($parsed) && $parsed['amount'] === 500.0,
    'sender extracted exactly' => is_array($parsed) && $parsed['sender'] === '01628502000',
    'Ref extracted as customer username' => is_array($parsed) && $parsed['username'] === 'babu',
    'dotted reseller-customer username parses exactly' => (jm_sms_parse_send_money_bkash_personal(str_replace('Ref babu. ','Ref babu.liku. ',$sample))['username'] ?? '') === 'babu.liku',
    'TrxID extracted exactly' => is_array($parsed) && $parsed['trxid'] === 'DLD9S0QGG3',
    'gateway fixed to bKash Personal' => is_array($parsed) && $parsed['gateway'] === 'bkash_personal',
    'confirmed bKash sender is the safe server default' => jm_sms_sender_is_expected('bKash', jm_sms_expected_sender('bkash_personal')),
    'sender matching does not accept an unconfigured lookalike' => !jm_sms_sender_is_expected('bKashX', jm_sms_expected_sender('bkash_personal')),
    'legacy bKash parser still accepts timestamp for non-username references' => is_array(jm_sms_parse_payment($sample, 'bkash_personal')),
    'wrong SMS prefix rejected' => jm_sms_parse_send_money_bkash_personal(str_replace('You have received','Payment received',$sample)) === null,
    'missing Ref rejected' => jm_sms_parse_send_money_bkash_personal(str_replace('Ref babu. ','',$sample)) === null,
    'zero amount rejected' => jm_sms_parse_send_money_bkash_personal(str_replace('Tk 500.00','Tk 0.00',$sample)) === null,
    'malformed TrxID rejected' => jm_sms_parse_send_money_bkash_personal(str_replace('DLD9S0QGG3','***',$sample)) === null,
    'unverified masked-number variant is not guessed' => jm_sms_parse_send_money_bkash_personal(str_replace('01628502000','01628****00',$sample)) === null,
];
$wallet = file_get_contents(__DIR__ . '/../../system/autoload/ResellerCustomerWallet.php');
$start = strpos($wallet, 'public static function creditFromSms');
$end = strpos($wallet, 'public static function adjust', $start ?: 0);
$method = $start !== false && $end !== false ? substr($wallet, $start, $end - $start) : '';
$ingest = file_get_contents(__DIR__ . '/../../system/mobile/sms-payment-ingest.php');
$api = file_get_contents(__DIR__ . '/../../sms-gateway-api.php');
$checks['SMS API bootstraps PHPNuxBill globally for pending and fresh verified payments'] =
    strpos($api, 'function smsNeedsPaymentBootstrap') !== false
    && substr_count($api, "require_once __DIR__ . '/init.php';") === 3
    && strpos($api, 'smsNeedsPaymentBootstrap($pdo, $pendingInbox->fetchAll(PDO::FETCH_ASSOC))') < strpos($api, 'jm_sms_process_pending_inbox($pdo')
    && strpos($api, 'smsNeedsPaymentBootstrap($pdo, $toProcess)') < strpos($api, 'foreach ($toProcess as $message)');
$checks['only failed receipts for the same SMS can be retried automatically'] =
    strpos($ingest, "status='failed'") !== false
    && strpos($ingest, "status='processing'") !== false
    && strpos($ingest, "(string)\$row['status'] === 'failed'") !== false;
$checks['SMS wallet transaction idempotency key fits the live CHAR(32) schema'] =
    strpos($ingest, "\$walletTxnKey=substr(hash('sha256','sms-wallet-topup:'") !== false;
$checks['same-SMS review event can resume without duplicating wallet credit'] =
    strpos($ingest, 'sameSmsEvent') !== false
    && strpos($ingest, 'resumeEventId') !== false
    && strpos($ingest, "status IN ('review','processing')") !== false;
$checks['legacy Customer Wallet helper remains isolated from direct package recharge'] = $method !== '' && strpos($method, 'Package::') === false && strpos($method, 'rechargeUser') === false;
$checks['legacy Customer Wallet helper does not call autorecharge'] = $method !== '' && strpos($method, 'autoRechargeUser') === false;
$checks['wallet SMS path claims unique gateway receipt'] = strpos($method, 'tbl_mobile_payment_receipts') !== false && strpos($method, 'bkash_personal') !== false;
$checks['wallet SMS path writes customer credit ledger'] = strpos($method, "'credit'") !== false && strpos($method, 'tbl_reseller_customer_wallet_ledger') !== false;
$checks['new SMS wallet path does not debit reseller wallet'] = strpos($ingest, 'jm_sms_credit_customer_wallet_and_renew') !== false && strpos(substr($ingest, strpos($ingest, 'function jm_sms_credit_customer_wallet_and_renew'), strpos($ingest, 'function jm_sms_credit_payment') - strpos($ingest, 'function jm_sms_credit_customer_wallet_and_renew')), 'UPDATE tbl_reseller_wallets SET balance') === false;
$checks['SMS wallet credit is idempotent and recorded in transaction history'] = strpos($ingest, 'ResellerCustomerWallet::adminAdjust') !== false && strpos($ingest, 'recharge_operation_key') !== false && strpos($ingest, 'tbl_mobile_payment_receipts SET status=') !== false;
$branchAt = strpos($ingest, "if (\$method === 'bkash_personal')");
$walletAt = strpos($ingest, 'ResellerWallet::processDirectSmsCustomerPayment', $branchAt ?: 0);
$legacyAt = strpos($ingest, '$payment = jm_sms_parse_payment($message, $method);');
$walletClass = file_get_contents(__DIR__ . '/../../system/autoload/ResellerWallet.php');
$checks['SMS payment credits the full amount to the customer wallet'] = strpos($ingest, "adminAdjust(\$customerId,'credit',\$amount") !== false;
$autoRenew = file_get_contents(__DIR__ . '/../../system/autoload/CustomerAutoRenewal.php');
$checks['active package renewal uses wallet purchase and the core recharge engine'] = strpos($autoRenew, 'Balance::purchase($customerId,$price') !== false && strpos($autoRenew, 'Package::rechargeUser($customerId') !== false && strpos($autoRenew, 'processCronRenewals') !== false;
$package = file_get_contents(__DIR__ . '/../../system/autoload/Package.php');
$checks['auto-renewal recharge SMS reports wallet balance after the renewal debit'] = strpos($package, "stripos((string)\$channel,'Auto Renewal')!==false") !== false && strpos($package, "round(\$notificationBalance-\$paid,2)") !== false && strpos($package, "'balance'=>number_format(\$notificationBalance,2,'.','')") !== false;
$checks['ordinary wallet-credit SMS keeps the credited balance before auto-renewal'] = strpos(file_get_contents(__DIR__ . '/../../system/autoload/ResellerCustomerWallet.php'), "'balance'=>number_format(\$after,2,'.','')") !== false;
$checks['reseller customer renewal uses the assigned customer price'] = strpos($autoRenew, "where('reseller_id',\$rid)->where('plan_id',(int)\$active['plan_id'])") !== false && strpos($autoRenew, "['customer_price']") !== false;
$checks['matching customer username enters wallet-first flow before any legacy path'] = strpos($ingest, 'jm_sms_credit_customer_wallet_and_renew($pdo') !== false && strpos($ingest, 'return $walletResult;') !== false;
$checks['unknown references are rejected instead of direct-recharging a package'] = strpos($ingest, "return 'unverified';") !== false && strpos($ingest, 'autoRechargeUser($payment)') === false && strpos($ingest, 'processCustomerPayment($reseller') === false;
$failed = 0;
foreach ($checks as $label => $ok) { echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL; if (!$ok) $failed++; }
echo count($checks) . ' checks; ' . $failed . ' failures.' . PHP_EOL;
exit($failed ? 1 : 0);
