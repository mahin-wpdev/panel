<?php
/** JM Broadband expired portal + role-separated settings. */
if (function_exists('register_menu')) {
    register_menu('Expired Portal Settings', true, 'jm_expired_portal_admin', 'SETTINGS', 'fa fa-hourglass-end', '', 'warning', ['Admin','SuperAdmin']);
    $jmAllowResellerPortalMenu = true;
    try {
        $jmResellerPortalFlag = ORM::for_table('tbl_appconfig')->where('setting', 'jm_expired_portal_allow_reseller_overrides')->find_one();
        if ($jmResellerPortalFlag && (string)$jmResellerPortalFlag['value'] !== '1') $jmAllowResellerPortalMenu = false;
    } catch (Throwable $e) { /* Keep the reseller entry available if settings cannot be read. */ }
    if ($jmAllowResellerPortalMenu) register_menu('My Expired Page', true, 'jm_expired_portal_reseller', 'SETTINGS', 'fa fa-life-ring', '', 'info', ['Agent']);
}
if (!function_exists('jm_expired_portal_escape')) {
function jm_expired_portal_escape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function jm_expired_portal_setting(string $k,string $d=''): string { try{$r=ORM::for_table('tbl_appconfig')->where('setting',$k)->find_one();return $r?(string)$r['value']:$d;}catch(Throwable $e){return $d;} }
function jm_expired_portal_save_setting(string $k,string $v): void {$r=ORM::for_table('tbl_appconfig')->where('setting',$k)->find_one();if(!$r){$r=ORM::for_table('tbl_appconfig')->create();$r->setting=$k;}$r->value=$v;$r->save();}
function jm_expired_portal_phone(string $v): string {$v=trim($v);if($v!==''&&!preg_match('/^[0-9+() .-]{6,30}$/D',$v))throw new RuntimeException('Enter a valid phone number.');return $v;}
function jm_expired_portal_valid_cidr(string $cidr): bool {$parts=explode('/',trim($cidr));if(count($parts)!==2||filter_var($parts[0],FILTER_VALIDATE_IP)===false||!ctype_digit($parts[1]))return false;$bits=(int)$parts[1];$max=strpos($parts[0],':')!==false?128:32;return $bits>=0&&$bits<=$max;}
function jm_expired_portal_ip_allowed(string $ip,string $cidr): bool {if(!jm_expired_portal_valid_cidr($cidr))return false;$p=explode('/',trim($cidr));$a=@inet_pton($ip);$b=@inet_pton($p[0]);if($a===false||$b===false||strlen($a)!==strlen($b))return false;$bits=(int)$p[1];$bytes=intdiv($bits,8);$remain=$bits%8;if($bytes>0&&substr($a,0,$bytes)!==substr($b,0,$bytes))return false;if($remain){$mask=(0xff<<(8-$remain))&0xff;if((ord($a[$bytes])&$mask)!==(ord($b[$bytes])&$mask))return false;}return true;}

function jm_expired_portal_global_settings(): array {
 return ['enabled'=>jm_expired_portal_setting('jm_expired_portal_enabled','1'),'title'=>jm_expired_portal_setting('jm_expired_portal_title','Your package has expired'),'message'=>jm_expired_portal_setting('jm_expired_portal_message','Your internet package validity has ended. Recharge to restore your connection.'),'support_name'=>jm_expired_portal_setting('jm_expired_portal_support_name','JM Broadband Support'),'support_phone'=>jm_expired_portal_setting('jm_expired_portal_support_phone'),'whatsapp'=>jm_expired_portal_setting('jm_expired_portal_whatsapp'),'payment_note'=>jm_expired_portal_setting('jm_expired_portal_payment_note',''),'payment_tutorial'=>jm_expired_portal_setting('jm_expired_portal_payment_tutorial',''),'support_hours'=>jm_expired_portal_setting('jm_expired_portal_support_hours',''),'show_customer'=>jm_expired_portal_setting('jm_expired_portal_show_customer','1'),'show_package'=>jm_expired_portal_setting('jm_expired_portal_show_package','1'),'show_expiry'=>jm_expired_portal_setting('jm_expired_portal_show_expiry','1'),'show_amount'=>jm_expired_portal_setting('jm_expired_portal_show_amount','1'),'allow_reseller_overrides'=>jm_expired_portal_setting('jm_expired_portal_allow_reseller_overrides','1'),'allowed_cidr'=>jm_expired_portal_setting('jm_expired_portal_allowed_cidr','10.250.69.0/24'),'accent'=>jm_expired_portal_setting('jm_expired_portal_accent','#f28c28')];
}
function jm_expired_portal_reseller_settings(int $id): array {$p='jm_expired_portal_reseller_'.$id.'_';$a=[];foreach(['support_name','support_phone','whatsapp','payment_note','payment_tutorial','support_hours'] as $k)$a[$k]=jm_expired_portal_setting($p.$k);return $a;}
}

if (!function_exists('jm_expired_portal_admin')) {
function jm_expired_portal_admin(): void {
 global $admin,$ui;_admin();$actor=$admin??null;if(!in_array((string)($actor['user_type']??''),['Admin','SuperAdmin'],true)){http_response_code(403);exit('Admin access required.');}
 $url=getUrl('plugin/jm_expired_portal_admin');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!Csrf::check((string)($_POST['csrf_token']??''))){r2($url,'e','Security token expired. Refresh and retry.');exit;}
  try{
   $title=trim((string)($_POST['title']??''));$msg=trim((string)($_POST['message']??''));$supportName=trim((string)($_POST['support_name']??'JM Broadband Support'));$note=trim((string)($_POST['payment_note']??''));$tutorial=trim((string)($_POST['payment_tutorial']??''));$hours=trim((string)($_POST['support_hours']??''));$cidr=trim((string)($_POST['allowed_cidr']??'10.250.69.0/24'));$accent=trim((string)($_POST['accent']??'#f28c28'));
   if($title===''||strlen($title)>90||$msg===''||strlen($msg)>500||$supportName===''||strlen($supportName)>80)throw new RuntimeException('Title, description or support name is invalid or too long.');
   if(strlen($note)>700||strlen($tutorial)>1200||strlen($hours)>100||!jm_expired_portal_valid_cidr($cidr)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$accent))throw new RuntimeException('Check payment instructions, support hours and accent colour.');
   $v=['jm_expired_portal_enabled'=>isset($_POST['enabled'])?'1':'0','jm_expired_portal_title'=>$title,'jm_expired_portal_message'=>$msg,'jm_expired_portal_support_name'=>$supportName,'jm_expired_portal_support_phone'=>jm_expired_portal_phone((string)($_POST['support_phone']??'')),'jm_expired_portal_whatsapp'=>jm_expired_portal_phone((string)($_POST['whatsapp']??'')),'jm_expired_portal_payment_note'=>$note,'jm_expired_portal_payment_tutorial'=>$tutorial,'jm_expired_portal_support_hours'=>$hours,'jm_expired_portal_show_customer'=>isset($_POST['show_customer'])?'1':'0','jm_expired_portal_show_package'=>isset($_POST['show_package'])?'1':'0','jm_expired_portal_show_expiry'=>isset($_POST['show_expiry'])?'1':'0','jm_expired_portal_show_amount'=>isset($_POST['show_amount'])?'1':'0','jm_expired_portal_allow_reseller_overrides'=>isset($_POST['allow_reseller_overrides'])?'1':'0','jm_expired_portal_allowed_cidr'=>$cidr,'jm_expired_portal_accent'=>strtolower($accent)];
   foreach($v as $k=>$value)jm_expired_portal_save_setting($k,$value);r2($url,'s','Expired portal settings saved successfully.');exit;
  }catch(Throwable $e){r2($url,'e',$e->getMessage());exit;}
 }
 $ui->assign('_title','Expired Portal Settings');$ui->assign('_system_menu','settings');$ui->assign('_admin',$actor);$ui->assign('portal_admin_settings',jm_expired_portal_global_settings());$ui->assign('portal_csrf_token',Csrf::generateAndStoreToken());$ui->assign('portal_preview_url',getUrl('plugin/jm_expired_portal').'&preview=1');$ui->display('admin/plugin/jm-expired-portal-admin.tpl');
}
}
if (!function_exists('jm_expired_portal_reseller')) {
function jm_expired_portal_reseller(): void {
 global $admin,$ui;_admin();$actor=$admin??null;if((string)($actor['user_type']??'')!=='Agent'){http_response_code(403);exit('Reseller access required.');}
 $profile=ORM::for_table('tbl_resellers')->where('user_id',(int)($actor['id']??0))->where('status','active')->find_one();if(!$profile){http_response_code(403);exit('Reseller profile not found.');}
 $id=(int)$profile['id'];$g=jm_expired_portal_global_settings();if($g['allow_reseller_overrides']!=='1'){http_response_code(403);exit('Admin has disabled reseller-specific settings.');}
 $url=getUrl('plugin/jm_expired_portal_reseller');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!Csrf::check((string)($_POST['csrf_token']??''))){r2($url,'e','Security token expired. Refresh and retry.');exit;}
  try{$name=trim((string)($_POST['support_name']??''));$note=trim((string)($_POST['payment_note']??''));$tutorial=trim((string)($_POST['payment_tutorial']??''));$hours=trim((string)($_POST['support_hours']??''));if(strlen($name)>80||strlen($note)>700||strlen($tutorial)>1200||strlen($hours)>100)throw new RuntimeException('One or more fields are too long.');$p='jm_expired_portal_reseller_'.$id.'_';$v=[$p.'support_name'=>$name,$p.'support_phone'=>jm_expired_portal_phone((string)($_POST['support_phone']??'')),$p.'whatsapp'=>jm_expired_portal_phone((string)($_POST['whatsapp']??'')),$p.'payment_note'=>$note,$p.'payment_tutorial'=>$tutorial,$p.'support_hours'=>$hours];foreach($v as $k=>$value)jm_expired_portal_save_setting($k,$value);r2($url,'s','Your expired-page details have been saved.');exit;}catch(Throwable $e){r2($url,'e',$e->getMessage());exit;}
 }
 $ui->assign('_title','My Expired Page');$ui->assign('_system_menu','reseller');$ui->assign('_admin',$actor);$ui->assign('portal_reseller_settings',jm_expired_portal_reseller_settings($id));$ui->assign('portal_global_settings',$g);$ui->assign('portal_reseller_name',(string)$profile['name']);$ui->assign('portal_csrf_token',Csrf::generateAndStoreToken());$ui->assign('portal_preview_url',getUrl('plugin/jm_expired_portal').'&preview=1&reseller_preview=1');$ui->display('admin/plugin/jm-expired-portal-reseller.tpl');
}
}

if (!function_exists('jm_expired_portal_payment_methods')) {
function jm_expired_portal_payment_methods(array $details): array {
 $methods=[];$labels=['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket'];$rid=(int)($details['reseller_id']??0);
 foreach($labels as $key=>$label){$receiver='';$source='';
  if($rid>0){try{$own=ORM::for_table('tbl_reseller_gateway_configs')->where('reseller_id',$rid)->where('gateway',$key)->where('is_enabled',1)->find_one();if($own&&trim((string)$own['receiver_number'])!==''){$receiver=trim((string)$own['receiver_number']);$source='reseller';}}catch(Throwable $e){}}else{try{$admin=ORM::for_table('tbl_autopayment_gateway_settings')->where('gateway',$key)->where('is_enabled',1)->find_one();if($admin&&trim((string)$admin['receiver_number'])!==''){$receiver=trim((string)$admin['receiver_number']);$label=trim((string)($admin['display_name']??''))?:$label;$source='admin';}}catch(Throwable $e){}}
  if($receiver!=='')$methods[]=['key'=>$key,'label'=>$label,'receiver'=>$receiver,'source'=>$source];
 }
 return $methods;
}
}

if (!function_exists('jm_expired_portal_render')) {
function jm_expired_portal_render(int $status,array $details=[]): void {
 global $config;http_response_code($status);foreach(['Content-Type: text/html; charset=UTF-8','Cache-Control: no-store, no-cache, must-revalidate, max-age=0','Pragma: no-cache','X-Content-Type-Options: nosniff','X-Frame-Options: DENY','Referrer-Policy: no-referrer',"Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:"] as $h)header($h);
 $g=jm_expired_portal_global_settings();$s=$g;$identified=!empty($details['identified']);$previewMode=!empty($details['preview']);$resellerId=(int)($details['reseller_id']??0);
 if($identified&&$resellerId>0){$own=jm_expired_portal_reseller_settings($resellerId);if($g['allow_reseller_overrides']==='1')$s=array_merge($s,$own);else foreach(['support_name','support_phone','whatsapp','payment_note','payment_tutorial','support_hours'] as $k)$s[$k]='';}
 $companyRaw=trim((string)($config['CompanyName']??'JM Broadband'));if($identified&&$resellerId>0&&trim((string)($details['reseller_name']??''))!=='')$companyRaw=trim((string)$details['reseller_name']);if($companyRaw==='')$companyRaw='Internet Service';$company=jm_expired_portal_escape($companyRaw);$brandMarkRaw=function_exists('mb_substr')?mb_strtoupper(mb_substr($companyRaw,0,2,'UTF-8'),'UTF-8'):strtoupper(substr($companyRaw,0,2));$brandMark=jm_expired_portal_escape($brandMarkRaw);$disabled=$g['enabled']!=='1';$titleRaw=$disabled?'সেবা সংক্রান্ত বিজ্ঞপ্তি':$s['title'];if($titleRaw==='Your package has expired')$titleRaw='আপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে';$title=jm_expired_portal_escape($titleRaw);$message=$disabled?'এই স্বয়ংক্রিয় পেজটি সাময়িকভাবে বন্ধ রয়েছে। অনুগ্রহ করে আপনার ইন্টারনেট সেবাদাতার সঙ্গে যোগাযোগ করুন।':$s['message'];if(!$disabled&&$message==='Your internet package validity has ended. Recharge to restore your connection.')$message='আপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। পুনরায় ইন্টারনেট ব্যবহার করতে প্যাকেজ রিচার্জ করুন।';
 if(!$identified){foreach(['support_name','support_phone','whatsapp','payment_note','payment_tutorial','support_hours'] as $k)$s[$k]='';}$supportNameRaw=trim((string)($s['support_name']??''));if($supportNameRaw==='')$supportNameRaw=$identified?($resellerId>0?trim((string)($details['reseller_name']??'')):'JM Broadband Support'):$company;$phone=$identified?preg_replace('/[^0-9+]/','',(string)$s['support_phone']):'';$wa=$identified?preg_replace('/[^0-9]/','',(string)$s['whatsapp']):'';$accent=preg_match('/^#[0-9a-fA-F]{6}$/D',(string)$s['accent'])?$s['accent']:'#f28c28';
 $name=jm_expired_portal_escape($details['name']??'গ্রাহক');$username=jm_expired_portal_escape($details['username']??'');$package=jm_expired_portal_escape($details['package']??'ইন্টারনেট প্যাকেজ');$expiry=jm_expired_portal_escape($details['expiry']??'');$amount=jm_expired_portal_escape($details['amount']??'');
 echo '<!doctype html><html lang="bn-BD"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#101d35"><title>'.$title.' | '.$company.'</title><style>

 :root{--accent:' .$accent.';--ink:#202938;--muted:#748092;--line:#e9edf2;--soft:#f7f8fa;--accent-soft:#fff4e8}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:var(--ink);-webkit-font-smoothing:antialiased}
body{min-height:100vh;background:linear-gradient(180deg,#fbfbfc 0%,#f3f5f7 100%);display:flex;align-items:center;justify-content:center;padding:42px 18px}
.shell{width:100%;max-width:650px}
.top{display:flex;align-items:center;gap:11px;margin:0 0 16px;padding:0 4px;color:#273447;font-size:14px;font-weight:750}
.mark{width:38px;height:38px;flex:0 0 38px;border-radius:12px;background:#fff;border:1px solid #e9edf2;color:var(--accent);display:grid;place-items:center;font-size:12px;font-weight:850;letter-spacing:.2px;box-shadow:0 3px 10px rgba(24,35,50,.04)}
.brand{letter-spacing:-.2px}.brand small{display:block;color:#8a94a2;font-size:10px;font-weight:650;letter-spacing:.65px;margin-top:3px}
.card{background:#fff;border:1px solid #e8ecf1;border-radius:20px;overflow:hidden;box-shadow:0 18px 55px rgba(25,38,55,.07)}
.hero{position:relative;padding:31px 34px 27px;border-bottom:1px solid var(--line);background:linear-gradient(115deg,#fff 0%,#fff 72%,#fffaf5 100%)}
.hero:before{content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--accent)}
.eyebrow{display:inline-flex;align-items:center;gap:7px;font-size:10px;letter-spacing:.7px;font-weight:800;color:#a36b37;background:#fff5ea;border:1px solid #f8e5d1;border-radius:30px;padding:6px 10px}
.title{font-size:clamp(23px,4vw,29px);line-height:1.25;letter-spacing:-.75px;margin:13px 0 8px;font-weight:780;color:#202b3b}
.desc{color:#687587;font-size:13px;line-height:1.75;margin:0;max-width:510px}
.content{padding:27px 34px 29px}
.state{display:flex;gap:8px;align-items:center;color:#a16b37;font-size:11px;font-weight:750;margin:0 0 15px}
.dot{width:8px;height:8px;border-radius:50%;background:#e39a4f;box-shadow:0 0 0 4px #fff3e5}
.details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin:0 0 24px;border:0}
.detail{padding:12px 14px;border:1px solid #edf0f3;border-radius:11px;background:#fbfcfd;min-width:0}
.label{display:block;color:#8b95a3;font-size:10px;font-weight:600;margin-bottom:6px}
.value{display:block;color:#263447;font-size:13px;font-weight:700;overflow-wrap:anywhere}
.amount{color:#b56b25}
.section{font-size:13px;font-weight:800;letter-spacing:-.15px;margin:0 0 13px;color:#263447}
.steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin:0 0 24px}
.step-icon{width:34px;height:34px;border-radius:10px;background:#f1f4f8;display:grid;place-items:center;font-size:17px;margin-bottom:8px}
.gateway-wrap{margin:0 0 25px;padding:18px;border:1px solid #e6ebf1;border-radius:16px;background:linear-gradient(145deg,#fbfcfe 0%,#f5f7fa 100%);box-shadow:0 5px 18px rgba(30,45,65,.045)}
.section{display:flex;align-items:center;gap:8px;font-size:14px;font-weight:850;letter-spacing:-.2px;margin:0 0 15px;color:#202d40}
.section-title{padding-bottom:12px;border-bottom:1px solid #e5eaf0}
.section span{width:29px;height:29px;display:grid;place-items:center;border-radius:9px;background:#fff0df;font-size:15px}
.copy-line{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:12px 0;border-top:1px solid #f0e5d9}
.copy-line:first-of-type{border-top:0}
.copy-line>span{font-size:11px;font-weight:700;color:#6f7d8e;flex:0 0 auto}
.copy-value{display:flex;align-items:center;justify-content:flex-end;gap:8px;min-width:0}
.copy-value b{font-size:13px;overflow-wrap:anywhere;text-align:right}
.copy-value .gateway-ref{font-family:ui-monospace,SFMono-Regular,monospace;color:#a45e20}
.gateway-number{border-top:1px solid #edf0f4;padding:10px 0 0;margin-top:2px}
.gateway-number .copy-value{gap:7px}
.gateway-number .copy-value b{font-size:13px;color:#263447}

.gateway-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}
.gateway-card{border:1px solid #e9edf2;border-radius:13px;padding:14px;background:#fff;min-width:0;transition:border-color .18s,box-shadow .18s}
.gateway-card:hover{border-color:#f0c89f;box-shadow:0 6px 18px rgba(37,48,64,.055)}
.gateway-head{display:flex;align-items:center;gap:8px;margin-bottom:11px}
.gateway-icon{font-size:17px}
.gateway-head strong{font-size:12px;color:#253448;font-weight:800}
.gateway-action{margin-left:auto;font-size:9px;font-weight:800;color:#a66a32;background:#fff4e8;border-radius:20px;padding:5px 8px;white-space:nowrap}
.gateway-row{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-top:1px solid #f0f2f5;font-size:11px}
.gateway-row span{color:#8290a0}
.gateway-row b{color:#2d3b4e;text-align:right;overflow-wrap:anywhere;font-size:12px}
.gateway-row .gateway-amount{color:#a96528}
.gateway-row .gateway-ref{font-family:ui-monospace,SFMono-Regular,monospace;color:var(--accent);font-size:12px}
.payment-summary{padding:17px 19px 15px;margin:0 0 22px;border:1px solid #f0d5b8;border-radius:15px;background:linear-gradient(135deg,#fff8ef 0%,#fff 100%);box-shadow:0 6px 20px rgba(177,111,48,.07)}
.payment-summary .section{margin-bottom:5px}.payment-summary .section span{background:#ffe9d1}
.gateway-tools{display:flex;gap:7px;flex-wrap:wrap;margin-top:10px}
.copy-btn{flex:0 0 auto;border:1px solid #f0d0ad;background:#fff7ed;border-radius:8px;padding:7px 10px;color:#a45e20;font-size:10px;font-weight:850;cursor:pointer;white-space:nowrap;transition:background .15s,border-color .15s,transform .15s}
.copy-btn:hover{background:#fff4e8;border-color:#f0c99f;color:#985c26}
.copy-btn:active{transform:scale(.98)}
.gateway-warning{margin:10px 0 0;color:#8a6b42;font-size:11px;line-height:1.6}
.preview-banner{margin-top:15px;padding:11px 13px;border-radius:10px;background:#fff5e9;border:1px solid #f3dfc8;color:#875522;font-size:11px;font-weight:700;line-height:1.6}
.price-missing{margin:0 0 18px;padding:13px 15px;background:#fff8ed;border:1px solid #f1dfc5;border-radius:11px;color:#805d32;font-size:12px;line-height:1.6}
.step{min-width:0}
.num{width:23px;height:23px;border-radius:7px;background:#f0f2f5;color:#566477;display:grid;place-items:center;font-size:11px;font-weight:750;margin-bottom:8px}
.step strong{display:block;font-size:12px;margin-bottom:4px;color:#293749}
.step span{display:block;font-size:11px;color:#7a8593;line-height:1.5}
.payment{padding:15px 16px;background:#fafbfc;border:1px solid #eceff2;border-radius:12px;margin-bottom:20px}
.payment .section{margin-bottom:7px}
.payment p{margin:0;color:#687586;font-size:12px;line-height:1.7}
.contact{border-top:1px solid var(--line);padding-top:20px;display:flex;align-items:center;justify-content:space-between;gap:14px}
.copy strong{display:block;font-size:12px;font-weight:800;color:#2b3748}
.copy span{display:block;color:#87919d;font-size:11px;margin-top:5px}
.actions{display:flex;gap:8px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:9px;text-decoration:none;font-size:11px;font-weight:800;white-space:nowrap;transition:filter .15s,transform .15s}
.btn:hover{filter:brightness(.97);transform:translateY(-1px)}
.primary{background:var(--accent);color:white;box-shadow:0 4px 10px rgba(210,125,46,.18)}
.secondary{background:#f1f3f6;color:#344256;border:1px solid #e8ebef}
.foot{text-align:center;color:#9aa3ae;font-size:10px;margin:16px 0 0}
.foot b{color:#697585;font-weight:750}
@media(max-width:600px){body{padding:22px 12px;align-items:flex-start}.shell{max-width:480px}.top{margin-bottom:13px}.hero{padding:25px 21px 22px}.content{padding:22px 20px 23px}.steps{grid-template-columns:1fr;gap:13px}.step{display:grid;grid-template-columns:34px 1fr;column-gap:10px;align-items:start}.step-icon{grid-row:span 2;margin:0}.step strong{margin:1px 0 2px}.step span{grid-column:2}.gateway-grid{grid-template-columns:1fr}.contact{align-items:flex-start;flex-direction:column}.actions{width:100%}.btn{flex:1}.details{gap:8px}.detail{padding:11px 12px}}
@media(max-width:600px){.gateway-wrap{padding:15px 13px}.payment-summary{padding:15px 14px}.copy-line{align-items:flex-start;gap:8px}.copy-value{max-width:68%}.copy-value b{font-size:12px}.gateway-card{padding:13px}}
@media(max-width:370px){.details{grid-template-columns:1fr}.content{padding-left:16px;padding-right:16px}.gateway-card{padding:12px}.copy-line>span{font-size:10px}.copy-btn{padding:7px 8px}}
</style></head><body><main class="shell"><header class="top"><span class="mark">'.$brandMark.'</span><span class="brand">'.$company.'<small>গ্রাহক সহায়তা</small></span></header><section class="card"><div class="hero"><div class="eyebrow">ইন্টারনেট সেবা সংক্রান্ত বিজ্ঞপ্তি</div><h1 class="title">'.$title.'</h1><p class="desc">'.jm_expired_portal_escape($message).'</p>'.($previewMode?'<div class="preview-banner">PREVIEW MODE · গ্রাহক/প্যাকেজের তথ্য ডেমো; প্রদর্শিত Gateway নম্বরগুলো আপনার বাস্তব সেটিংস থেকে এসেছে—এই Preview থেকে পেমেন্ট করবেন না।</div>':'').'</div><div class="content">';
 if($identified){echo '<div class="state"><span class="dot"></span> প্যাকেজের মেয়াদ শেষ হয়েছে</div><div class="details">';if($s['show_customer']==='1')echo '<div class="detail"><span class="label">গ্রাহকের নাম</span><strong class="value">'.$name.'</strong></div><div class="detail"><span class="label">ইউজারনেম</span><strong class="value">'.$username.'</strong></div>';if($s['show_package']==='1')echo '<div class="detail"><span class="label">ইন্টারনেট প্যাকেজ</span><strong class="value">'.$package.'</strong></div>';if($s['show_expiry']==='1'&&$expiry!=='')echo '<div class="detail"><span class="label">মেয়াদ শেষ</span><strong class="value">'.$expiry.'</strong></div>';if($s['show_amount']==='1'&&$amount!=='')echo '<div class="detail"><span class="label">প্যাকেজের মূল্য</span><strong class="value amount">৳'.$amount.'</strong></div>';echo '</div>';}else echo '<div class="state"><span class="dot"></span> সংযোগ সাময়িকভাবে বন্ধ রয়েছে</div>';
 if($identified&&!$disabled){
 $methods=$identified?jm_expired_portal_payment_methods($details):[];
 if($methods){$amt=jm_expired_portal_escape($amount);$ref=jm_expired_portal_escape($username);echo '<section class="payment-summary"><h2 class="section"><span>💳</span> পেমেন্টের তথ্য</h2><div class="copy-line"><span>💰 পাঠানোর পরিমাণ</span><div class="copy-value"><b class="gateway-amount">'.($amount!==''?'৳'.$amt:'মূল্য পাওয়া যায়নি').'</b>';if($amount!=='')echo '<button type="button" class="copy-btn" data-copy="'.$amt.'" aria-label="পাঠানোর পরিমাণ কপি">কপি</button>';echo '</div></div><div class="copy-line"><span>📝 Reference</span><div class="copy-value"><b class="gateway-ref">'.$ref.'</b><button type="button" class="copy-btn" data-copy="'.$ref.'" aria-label="Reference কপি">কপি</button></div></div></section><section class="gateway-wrap"><h2 class="section section-title"><span>📲</span> আপনার পেমেন্ট মাধ্যম</h2><div class="gateway-grid">';foreach($methods as $m){$isMerchant=$m['key']==='bkash_merchant';$action=$isMerchant?'Payment':'Send Money';$symbol=$m['key']==='bkash_personal'?'🩷':($isMerchant?'💳':($m['key']==='nagad'?'🟠':'🟣'));$recv=jm_expired_portal_escape($m['receiver']);echo '<div class="gateway-card"><div class="gateway-head"><span class="gateway-icon">'.$symbol.'</span><strong>'.jm_expired_portal_escape($m['label']).'</strong><span class="gateway-action">'.$action.'</span></div><div class="copy-line gateway-number"><span>📱 যে নম্বরে পাঠাবেন</span><div class="copy-value"><b>'.$recv.'</b><button type="button" class="copy-btn" data-copy="'.$recv.'" aria-label="নম্বর কপি">কপি</button></div></div></div>';}echo '</div></section>';}
 elseif($identified&&$amount==='')echo '<div class="price-missing"><strong>প্যাকেজের মূল্য কনফিগার করা নেই।</strong><br>ভুল পরিমাণে টাকা পাঠাবেন না। আপনার নিজস্ব '.($resellerId>0?'Reseller':'Admin').' এর সঙ্গে যোগাযোগ করুন।</div>';elseif($identified&&!$previewMode)echo '<div class="payment"><h2 class="section">পেমেন্ট মাধ্যম পাওয়া যায়নি</h2><p>আপনার নিজস্ব '.($resellerId>0?'Reseller':'Admin').' কোনো চালু পেমেন্ট নম্বর কনফিগার করেননি। অন্য কারও নম্বরে টাকা পাঠাবেন না।</p></div>';
 $tutorial=trim((string)($s['payment_tutorial']??''));if($tutorial!=='')echo '<div class="payment"><h2 class="section">💳 পেমেন্ট টিউটোরিয়াল</h2><p>'.nl2br(jm_expired_portal_escape($tutorial)).'</p></div>';$paymentNote=trim((string)($s['payment_note']??''));if($paymentNote==='Please recharge using the payment method shared by your reseller. If you have already paid, contact support with your transaction reference.')$paymentNote='';if($paymentNote!=='')echo '<div class="payment"><h2 class="section">অতিরিক্ত নির্দেশনা</h2><p>'.nl2br(jm_expired_portal_escape($paymentNote)).'</p></div>'; }
 echo '<div class="contact"><div class="copy"><strong>'.jm_expired_portal_escape($supportNameRaw).'</strong><span>'.($s['support_hours']!==''?'সহায়তার সময়: '.jm_expired_portal_escape($s['support_hours']):'সহায়তার জন্য আপনার সেবাদাতার সঙ্গে যোগাযোগ করুন।').'</span></div><div class="actions">';if($phone!=='')echo '<a class="btn secondary" href="tel:'.jm_expired_portal_escape($phone).'">কল করুন</a>';if($wa!=='')echo '<a class="btn primary" href="https://wa.me/'.jm_expired_portal_escape($wa).'" target="_blank" rel="noopener noreferrer">WhatsApp</a>';echo '</div></div></div></section><p class="foot"><b>'.$company.'</b> · আমাদের সঙ্গে থাকার জন্য ধন্যবাদ</p></main><script>document.addEventListener("click",async function(e){var b=e.target.closest("[data-copy]");if(!b)return;var v=b.getAttribute("data-copy")||"";try{if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(v);}else{var t=document.createElement("textarea");t.value=v;t.style.position="fixed";t.style.opacity="0";document.body.appendChild(t);t.select();document.execCommand("copy");t.remove();}var old=b.textContent;b.textContent="কপি হয়েছে ✓";setTimeout(function(){b.textContent=old;},1400);}catch(err){b.textContent="ম্যানুয়ালি কপি করুন";}});</script></body></html>';exit;
}
}

if (!function_exists('jm_expired_portal')) {
function jm_expired_portal(): void {
 global $admin;
 $preview=isset($_GET['preview'])&&(string)$_GET['preview']==='1';
 if($preview){
  $actor=$admin??null;$role=(string)($actor['user_type']??'');
  if(in_array($role,['Admin','SuperAdmin'],true)){
   jm_expired_portal_render(200,['identified'=>true,'preview'=>true,'name'=>'Demo Customer','username'=>'demo.user','package'=>'100 Mbps Demo Package','expiry'=>date('d-M-Y'),'amount'=>'500.00','reseller_id'=>0]);
  }
  if($role==='Agent'&&(string)($_GET['reseller_preview']??'')==='1'){
   $profile=ORM::for_table('tbl_resellers')->where('user_id',(int)($actor['id']??0))->where('status','active')->find_one();
   if(!$profile){http_response_code(403);exit('Reseller preview access required.');}
   jm_expired_portal_render(200,['identified'=>true,'preview'=>true,'name'=>'Demo Customer','username'=>'demo.customer','package'=>'Demo Internet Package','expiry'=>date('d-M-Y'),'amount'=>'500.00','reseller_id'=>(int)$profile['id'],'reseller_name'=>(string)$profile['name']]);
  }
  http_response_code(403);exit('Portal preview access required.');
 }
 $ip=(string)($_SERVER['REMOTE_ADDR']??'');
 $cidr=jm_expired_portal_setting('jm_expired_portal_allowed_cidr','10.250.69.0/24');
 if(!jm_expired_portal_ip_allowed($ip,$cidr))jm_expired_portal_render(403);
 try{
  $c=null;$pppoe='';
  // Exact static PPPoE IP mapping can identify a disconnected customer safely.
  $fixed=ORM::for_table('tbl_customers')->where('pppoe_ip',$ip)->where('service_type','PPPoE')->where_null('archived_at')->limit(2)->find_many();
  if(count($fixed)===1){$c=$fixed[0];$pppoe=trim((string)($c['pppoe_username']??''));if($pppoe==='')$pppoe=(string)$c['username'];}
  // Dynamic IP accounts are resolvable only while RouterOS still reports an active PPPoE session.
  if(!$c){
   $router=ORM::for_table('tbl_routers')->where('name','Archer-C80')->where('enabled',1)->find_one();
   if($router){$client=Mikrotik::getClient($router['ip_address'],$router['username'],$router['password']);$req=new \PEAR2\Net\RouterOS\Request('/ppp/active/print');$req->setArgument('.proplist','name,service,address');$req->setQuery(\PEAR2\Net\RouterOS\Query::where('address',$ip));$records=$client->sendSync($req)->getAllOfType(\PEAR2\Net\RouterOS\Response::TYPE_DATA);foreach($records as $rec)if((string)$rec->getProperty('address')===$ip&&(string)$rec->getProperty('service')==='pppoe'){$pppoe=(string)$rec->getProperty('name');break;}}
   if($pppoe!==''){$c=ORM::for_table('tbl_customers')->where('pppoe_username',$pppoe)->where_null('archived_at')->find_one();if(!$c)$c=ORM::for_table('tbl_customers')->where('username',$pppoe)->where_null('archived_at')->find_one();}
  }
  if(!$c)jm_expired_portal_render(200);
  $recharge=ORM::for_table('tbl_user_recharges')->where('customer_id',(int)$c['id'])->where('status','off')->where_lte('expiration',date('Y-m-d'))->order_by_desc('expiration')->order_by_desc('id')->find_one();
  if(!$recharge)jm_expired_portal_render(200);
  $package=(string)$recharge['namebp'];$expiry=date('d-M-Y',strtotime((string)$recharge['expiration']));$amount='';$planId=(int)$recharge['plan_id'];$rid=(int)($c['reseller_id']??0);
  if($rid>0){
   // Reseller customers must have an active assigned package and its own customer price.
   $rp=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$rid)->where('plan_id',$planId)->where('status',1)->find_one();
   if($rp&&isset($rp['customer_price'])&&(float)$rp['customer_price']>0)$amount=number_format((float)$rp['customer_price'],2,'.','');
  }else{
   $plan=ORM::for_table('tbl_plans')->find_one($planId);
   if($plan&&(float)$plan['price']>0)$amount=number_format((float)$plan['price'],2,'.','');
  }
  $resellerName='';if($rid>0){$rpProfile=ORM::for_table('tbl_resellers')->find_one($rid);if($rpProfile)$resellerName=(string)$rpProfile['name'];}
  jm_expired_portal_render(200,['identified'=>true,'name'=>(string)$c['fullname'],'username'=>(string)((trim((string)($c['pppoe_username']??''))!=='')?$c['pppoe_username']:$c['username']),'package'=>$package,'expiry'=>$expiry,'amount'=>$amount,'reseller_id'=>$rid,'reseller_name'=>$resellerName]);
 }catch(Throwable $e){error_log('JM expired portal lookup failed ('.get_class($e).')');jm_expired_portal_render(200);}
}
}
