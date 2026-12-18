<?php
require_once __DIR__ . '/../../system/autoload/ResellerAudit.php';
$checks=0;
function phase82_check(bool $ok,string $message):void{global $checks;$checks++;if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}}
$clean=new ReflectionMethod(ResellerAudit::class,'clean');$clean->setAccessible(true);
$input=['username'=>'reseller1','password'=>'never-log-this','nested'=>['otp'=>'123456','api_token'=>'token-value','gateway_secret'=>'gateway-secret','status'=>'active']];$safe=$clean->invoke(null,$input);
phase82_check($safe['password']==='[REDACTED]','password fields are redacted');
phase82_check($safe['nested']['otp']==='[REDACTED]','OTP fields are redacted');
phase82_check($safe['nested']['api_token']==='[REDACTED]','API token fields are redacted');
phase82_check($safe['nested']['gateway_secret']==='[REDACTED]','gateway secret fields are redacted');
phase82_check($safe['nested']['status']==='active','ordinary values are retained');
$root=dirname(__DIR__,2);$updates=json_decode(file_get_contents($root.'/system/updates.json'),true,512,JSON_THROW_ON_ERROR);
phase82_check(isset($updates['2026.12.19.9']),'audit schema migration is registered');
$joined=implode("\n",$updates['2026.12.19.9']);
phase82_check(strpos($joined,'tbl_reseller_audit_trail')!==false,'append-only audit table exists');
phase82_check(strpos($joined,'trg_reseller_audit_no_update')!==false&&strpos($joined,'trg_reseller_audit_no_delete')!==false,'database triggers block audit update and delete');
$helper=file_get_contents($root.'/system/autoload/ResellerAudit.php');
phase82_check(strpos($helper,'actor_username')!==false&&strpos($helper,'previous_value')!==false&&strpos($helper,'new_value')!==false&&strpos($helper,'ip_address')!==false,'audit records contain actor, old/new values and IP');
$controller=file_get_contents($root.'/system/controllers/reseller.php');
phase82_check(strpos($controller,"if(\$action==='audit')")!==false,'searchable audit dashboard route exists');
phase82_check(strpos($controller,'Only Admin and SuperAdmin may view the reseller audit trail')!==false,'audit dashboard enforces server-side Admin authorization');
phase82_check(strpos($controller,"ResellerAudit::record('reseller.created'")!==false||strpos($controller,'ResellerAudit::record($auditAction')!==false,'reseller creation and edit path writes audit');
phase82_check(strpos($controller,"ResellerAudit::record('wallet.'")!==false,'wallet changes are audited');
phase82_check(strpos($controller,"ResellerAudit::record('payment.approved'")!==false&&strpos($controller,"ResellerAudit::record('payment.rejected'")!==false,'payment approvals and rejections are audited');
$templates=file_get_contents($root.'/system/autoload/ResellerNotificationTemplates.php');
phase82_check(strpos($templates,'content_representation')!==false&&strpos($templates,'sha256')!==false,'template content is represented by fingerprints, not raw secret-like values');
echo "Phase 8.2 audit static tests: {$checks} passed\n";
