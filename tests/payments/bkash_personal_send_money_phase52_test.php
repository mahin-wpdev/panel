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
$checks['wallet SMS path does not call package recharge'] = $method !== '' && strpos($method, 'Package::') === false && strpos($method, 'rechargeUser') === false;
$checks['wallet SMS path does not call autorecharge'] = $method !== '' && strpos($method, 'autoRechargeUser') === false;
$checks['wallet SMS path claims unique gateway receipt'] = strpos($method, 'tbl_mobile_payment_receipts') !== false && strpos($method, 'bkash_personal') !== false;
$checks['wallet SMS path writes customer credit ledger'] = strpos($method, "'credit'") !== false && strpos($method, 'tbl_reseller_customer_wallet_ledger') !== false;
$checks['wallet SMS path writes reseller debit ledger'] = strpos($method, "'customer_wallet_credit','debit'") !== false && strpos($method, 'tbl_reseller_wallet_transactions') !== false;
$checks['wallet SMS path commits receipt and both ledgers atomically'] = strpos($method, '$db->commit()') !== false && strpos($method, 'tbl_sms_gateway_payment_audit') !== false;
$branchAt = strpos($ingest, "if (\$method === 'bkash_personal')");
$walletAt = strpos($ingest, 'ResellerCustomerWallet::creditFromSms', $branchAt ?: 0);
$legacyAt = strpos($ingest, '$payment = jm_sms_parse_payment($message, $method);');
$checks['matching customer username is wallet-credited before legacy payment flow'] = $branchAt !== false && $walletAt !== false && $legacyAt !== false && $branchAt < $walletAt && $walletAt < $legacyAt;
$checks['non-customer references retain legacy gateway flow'] = $legacyAt !== false && strpos($ingest, 'autoRechargeUser($payment)', $legacyAt) !== false;
$failed = 0;
foreach ($checks as $label => $ok) { echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL; if (!$ok) $failed++; }
echo count($checks) . ' checks; ' . $failed . ' failures.' . PHP_EOL;
exit($failed ? 1 : 0);
