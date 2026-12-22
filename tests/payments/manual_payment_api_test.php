<?php
declare(strict_types=1);
require_once __DIR__.'/../../system/mobile/sms-payment-ingest.php';
$api=file_get_contents(__DIR__.'/../../sms-gateway-api.php');
$sample='You have received Tk 500.00 from 01628502000. Ref babu. Fee Tk 0.00. Balance Tk 846.59. TrxID DLD9S0QGG3 at 13/12/2026 17:22';
$parsed=jm_sms_parse_send_money_bkash_personal($sample);
$checks=[
 'manual route exists and authenticates the registered device'=>strpos($api,"'manual-payment'")!==false && strpos($api,'$device=smsAuth($pdo,$deviceId);')!==false,
 'manual provider selection is restricted to supported parsers'=>strpos($api,"['bkash_personal','bkash_merchant','nagad']")!==false,
 'manual SMS must parse a customer reference and positive amount'=>strpos($api,"trim((string)(\$parsed['username']??''))===''")!==false && strpos($api,"(float)(\$parsed['amount']??0)<=0")!==false,
 'manual sender identity is taken from server configuration'=>strpos($api,'$sender=$expected[0]')!==false && strpos($api,"\$body['sender']")===false,
 'manual submission uses the same idempotent payment handler and selected provider'=>strpos($api,'jm_sms_credit_payment($pdo,$deviceId,$localId,$sender,$content,$metadata,$device,$paymentMethod)')!==false && strpos(file_get_contents(__DIR__.'/../../system/mobile/sms-payment-ingest.php'),'$forcedMethod !== null')!==false,
 'manual submission is written to inbox and payment audit'=>strpos($api,'sms.payment.manual.submit')!==false && strpos($api,'tbl_sms_gateway_payment_audit')!==false,
 'successful customer credit immediately invokes active-package auto renewal and reports target customer result'=>strpos($api,'CustomerAutoRenewal::processCronRenewals(1000)')!==false && strpos($api,'customer_renewed')!==false && strpos($api,'renewal_invoice')!==false,
 'automatic SMS wallet-credit notice is deferred until after Auto Renewal'=>strpos(file_get_contents(__DIR__.'/../../system/autoload/ResellerCustomerWallet.php'),"if (stripos(\$note,'Automatic SMS wallet credit') === false)")!==false,
 'manual payment sends wallet-credit notice using the persisted post-renewal balance'=>strpos($api,"'customer_wallet_credit_sms'")!==false && strpos($api,"SELECT balance FROM tbl_customers WHERE id=? LIMIT 1")!==false && strpos($api,"sms-wallet-credit-notice:")!==false,
 'bKash sample yields expected reference, amount and TrxID'=>is_array($parsed) && $parsed['username']==='babu' && $parsed['amount']===500.0 && $parsed['trxid']==='DLD9S0QGG3',
 'invalid or incomplete provider SMS is rejected by parser'=>jm_sms_parse_send_money_bkash_personal(str_replace('Ref babu. ','',$sample))===null,
];
$failed=0;foreach($checks as $name=>$ok){echo ($ok?'PASS':'FAIL').' - '.$name.PHP_EOL;if(!$ok)$failed++;}
echo count($checks).' checks; '.$failed.' failures.'.PHP_EOL;exit($failed?1:0);
