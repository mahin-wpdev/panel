<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../system/autoload/ResellerWallet.php';
header('Content-Type: application/json; charset=utf-8');
function resellerWalletReply(int $status,array $payload): never { http_response_code($status); echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');resellerWalletReply(405,['success'=>false,'error'=>'METHOD_NOT_ALLOWED']);}
$input=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($input))resellerWalletReply(400,['success'=>false,'error'=>'INVALID_JSON']);
$gateway=strtolower(trim((string)($input['gateway']??$input['payment_method']??$_GET['gateway']??'bkash_personal')));
if(!in_array($gateway,['bkash_personal','bkash_merchant','nagad'],true))resellerWalletReply(400,['success'=>false,'error'=>'UNSUPPORTED_GATEWAY']);
$token=(string)($_SERVER['HTTP_X_WEBHOOK_TOKEN']??'');
$reseller=ResellerWallet::verifyResellerWebhook($gateway,$token);
if(!$reseller)resellerWalletReply(403,['success'=>false,'error'=>'INVALID_RESELLER_WEBHOOK_TOKEN']);
$sms=trim((string)($input['msg']??$input['message']??''));
if($sms==='')resellerWalletReply(400,['success'=>false,'error'=>'EMPTY_SMS']);
$payment=ResellerWallet::parseSms($gateway,$sms);
if(!$payment)resellerWalletReply(422,['success'=>false,'error'=>'SMS_FORMAT_NOT_RECOGNIZED']);
try{
    $result=ResellerWallet::processCustomerPayment($reseller,$gateway,$payment,$sms);
    resellerWalletReply(200,['success'=>true,'data'=>$result]);
}catch(Throwable $e){
    error_log('Reseller wallet webhook rejected for reseller #'.(int)$reseller['id'].': '.substr($e->getMessage(),0,180));
    resellerWalletReply(422,['success'=>false,'error'=>'CUSTOMER_PAYMENT_NOT_PROCESSED','message'=>$e->getMessage()]);
}
