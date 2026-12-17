<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../system/autoload/ResellerWallet.php';
header('Content-Type: application/json; charset=utf-8');
function adminWalletReply(int $status,array $payload): never { http_response_code($status); echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');adminWalletReply(405,['success'=>false,'error'=>'METHOD_NOT_ALLOWED']);}
$input=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($input))adminWalletReply(400,['success'=>false,'error'=>'INVALID_JSON']);
$gateway=strtolower(trim((string)($input['gateway']??$input['payment_method']??$_GET['gateway']??'bkash_personal')));
if(!in_array($gateway,['bkash_personal','bkash_merchant','nagad'],true))adminWalletReply(400,['success'=>false,'error'=>'UNSUPPORTED_GATEWAY']);
$token=(string)($_SERVER['HTTP_X_WEBHOOK_TOKEN']??'');
if(!ResellerWallet::verifyAdminWebhook($gateway,$token))adminWalletReply(403,['success'=>false,'error'=>'INVALID_WEBHOOK_TOKEN']);
$sms=trim((string)($input['msg']??$input['message']??''));
if($sms==='')adminWalletReply(400,['success'=>false,'error'=>'EMPTY_SMS']);
$payment=ResellerWallet::parseSms($gateway,$sms);
if(!$payment)adminWalletReply(422,['success'=>false,'error'=>'SMS_FORMAT_NOT_RECOGNIZED']);
try{
    $result=ResellerWallet::creditTopupByResellerReference($gateway,$payment,$sms);
    if($result===null)$result=ResellerWallet::creditTopupFromSms($gateway,$payment,$sms);
    adminWalletReply(200,['success'=>true,'data'=>$result]);
}catch(Throwable $e){
    error_log('Admin wallet webhook rejected: '.substr($e->getMessage(),0,180));
    adminWalletReply(422,['success'=>false,'error'=>'PAYMENT_NOT_CREDITED','message'=>$e->getMessage()]);
}
