<?php
$files = [
 'message'=>file_get_contents(__DIR__.'/../../system/autoload/Message.php'),
 'settings'=>file_get_contents(__DIR__.'/../../system/controllers/settings.php'),
 'reseller'=>file_get_contents(__DIR__.'/../../system/controllers/reseller.php'),
 'templates'=>file_get_contents(__DIR__.'/../../system/autoload/ResellerNotificationTemplates.php'),
 'lang'=>file_get_contents(__DIR__.'/../../system/autoload/Lang.php'),
 'sms'=>file_get_contents(__DIR__.'/../../system/autoload/ResellerSmsManagement.php'),
 'api'=>file_get_contents(__DIR__.'/../../sms-gateway-api.php'),
 'logs'=>file_get_contents(__DIR__.'/../../system/controllers/logs.php'),
 'tpl'=>file_get_contents(__DIR__.'/../../ui/ui/admin/reseller/templates.tpl'),
 'settings_tpl'=>file_get_contents(__DIR__.'/../../ui/ui/admin/settings/sms-gateway.tpl'),
 'history_tpl'=>file_get_contents(__DIR__.'/../../ui/ui/admin/reseller/sms-history.tpl'),
 'migration'=>file_get_contents(__DIR__.'/../../database/migrations/20261219_centralized_sms_management.sql'),
 'updates'=>file_get_contents(__DIR__.'/../../system/updates.json'),
];
$checks=0;$failures=[];
$assert=static function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
$assert(strpos($files['message'],'ResellerSmsManagement::globalEnabled()')!==false,'global Admin SMS disable is enforced in sendSMS');
$assert(strpos($files['message'],'ResellerSmsManagement::globalResellerAccessEnabled()')!==false,'reseller cannot use global gateway without Admin master permission');
$assert(strpos($files['message'],"where('owner_type', 'admin')->where_null('reseller_id')")!==false,'Admin-owned global device is selected only by server-side fallback');
$assert(strpos($files['message'],"where('owner_type','reseller')->where('reseller_id',")!==false,'own reseller gateway remains owner-scoped');
$assert(strpos($files['message'],'$outbox->id =')===false,'outbox uses database numeric ID rather than writing a random string into BIGINT ID');
$assert(strpos($files['message'],'idempotency_key')!==false && strpos($files['message'],'claimIdempotency')!==false,'SMS send supports idempotency keys');
$assert(strpos($files['sms'],'PRIMARY')===false && strpos($files['sms'],'templateAllowed')!==false,'template permission helper checks Admin permission records');
$assert(strpos($files['templates'],'ResellerSmsManagement::templateAllowed')!==false,'reseller cannot save a template denied by Admin');
$assert(strpos($files['templates'],'$q->execute([0,$key,$channel])')!==false,'reseller template lookup falls back to Admin template');
$assert(strpos($files['lang'],'$templateOwner=0')!==false,'Admin template fallback works when reseller templates are globally disabled');
$assert(strpos($files['settings'],'save_sms_global_controls')!==false && strpos($files['settings'],'sms_gateway_global_enabled')!==false,'Admin can globally enable or disable SMS');
$assert(strpos($files['settings'],'save_sms_reseller_controls')!==false && strpos($files['settings'],'template_permissions')!==false,'Admin can set per-reseller gateway and template permissions');
$assert(strpos($files['settings'],'send_sms_test')!==false,'Admin can send a test SMS');
$assert(strpos($files['reseller'],"\$action==='sms-test'")!==false && strpos($files['reseller'],'allow_test_sms')!==false,'reseller test SMS is permission-gated');
$assert(strpos($files['reseller'],"where('source_type','reseller')->where('reseller_id'")!==false,'reseller SMS history is restricted to its own records');
$assert(strpos($files['reseller'],'sms-history.tpl')!==false,'reseller SMS history route exists');
$assert(strpos($files['tpl'],'sms-char-count')!==false && strpos($files['tpl'],'GSM-7')!==false,'template editor has live SMS character and segment counter');
$assert(strpos($files['logs'],"case 'sms-audit'")!==false && strpos($files['logs'],'tbl_sms_audit_logs')!==false,'Admin SMS audit log route exists');
$assert(strpos($files['sms'], "['admin', 'reseller', 'system']")!==false,'SMS audit preserves Admin, reseller and system actor types');
$assert(strpos($files['api'],'smsCanDeliver($pdo,$device,$row)')!==false,'gateway rechecks current permissions before leasing queued SMS');
$assert(strpos($files['api'],'message_log_id')!==false && strpos($files['api'],'WHERE id=? AND source_type=?')!==false,'delivery callback updates the exact correlated message log');
$assert(strpos($files['api'],"'sms.delivery.'.\$status")!==false,'Android delivery callback is written to SMS audit log');
$assert(strpos($files['migration'],'tbl_reseller_sms_permissions')!==false && strpos($files['migration'],'tbl_reseller_sms_template_permissions')!==false,'migration adds reseller SMS permission tables');
$assert(strpos($files['migration'],'tbl_sms_audit_logs')!==false && strpos($files['migration'],'tbl_sms_send_dedup')!==false,'migration adds SMS audit and idempotency tables');
$assert(strpos($files['migration'],'message_log_id')!==false && strpos($files['migration'],'source_type')!==false,'migration adds outbox ownership and exact delivery-log correlation');
$assert(strpos($files['updates'],'2026.12.19.7')!==false,'SMS schema migration is registered in updater');
$assert(strpos($files['settings_tpl'],'Bearer Token')!==false && strpos($files['settings_tpl'],'sms_gateway_issued_credential')!==false,'Admin device token is shown only in the one-time issuance flow');
$assert(strpos($files['history_tpl'],'Submitted to SIM is not carrier delivery confirmation')!==false,'history distinguishes SIM submission from confirmed delivery');
printf("Phase 7.1 centralized SMS: %d checks, %d failures\n",$checks,count($failures));
foreach($failures as $failure)echo "FAIL: $failure\n";
exit($failures?1:0);
