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
function jm_expired_portal_global_settings(): array {
 return ['enabled'=>jm_expired_portal_setting('jm_expired_portal_enabled','1'),'title'=>jm_expired_portal_setting('jm_expired_portal_title','Your package has expired'),'message'=>jm_expired_portal_setting('jm_expired_portal_message','Your internet package validity has ended. Recharge to restore your connection.'),'support_name'=>jm_expired_portal_setting('jm_expired_portal_support_name','JM Broadband Support'),'support_phone'=>jm_expired_portal_setting('jm_expired_portal_support_phone'),'whatsapp'=>jm_expired_portal_setting('jm_expired_portal_whatsapp'),'payment_note'=>jm_expired_portal_setting('jm_expired_portal_payment_note','Please recharge using the payment method shared by your reseller. If you have already paid, contact support with your transaction reference.'),'support_hours'=>jm_expired_portal_setting('jm_expired_portal_support_hours',''),'show_customer'=>jm_expired_portal_setting('jm_expired_portal_show_customer','1'),'show_package'=>jm_expired_portal_setting('jm_expired_portal_show_package','1'),'show_expiry'=>jm_expired_portal_setting('jm_expired_portal_show_expiry','1'),'show_amount'=>jm_expired_portal_setting('jm_expired_portal_show_amount','1'),'allow_reseller_overrides'=>jm_expired_portal_setting('jm_expired_portal_allow_reseller_overrides','1'),'accent'=>jm_expired_portal_setting('jm_expired_portal_accent','#2563eb')];
}
function jm_expired_portal_reseller_settings(int $id): array {$p='jm_expired_portal_reseller_'.$id.'_';$a=[];foreach(['support_name','support_phone','whatsapp','payment_note','support_hours'] as $k)$a[$k]=jm_expired_portal_setting($p.$k);return $a;}
}

if (!function_exists('jm_expired_portal_admin')) {
function jm_expired_portal_admin(): void {
 global $admin,$ui;_admin();$actor=$admin??null;if(!in_array((string)($actor['user_type']??''),['Admin','SuperAdmin'],true)){http_response_code(403);exit('Admin access required.');}
 $url=getUrl('plugin/jm_expired_portal_admin');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!Csrf::check((string)($_POST['csrf_token']??''))){r2($url,'e','Security token expired. Refresh and retry.');exit;}
  try{
   $title=trim((string)($_POST['title']??''));$msg=trim((string)($_POST['message']??''));$supportName=trim((string)($_POST['support_name']??'JM Broadband Support'));$note=trim((string)($_POST['payment_note']??''));$hours=trim((string)($_POST['support_hours']??''));$accent=trim((string)($_POST['accent']??'#2563eb'));
   if($title===''||strlen($title)>90||$msg===''||strlen($msg)>500||$supportName===''||strlen($supportName)>80)throw new RuntimeException('Title, description or support name is invalid or too long.');
   if(strlen($note)>700||strlen($hours)>100||!preg_match('/^#[0-9a-fA-F]{6}$/D',$accent))throw new RuntimeException('Check payment instructions, support hours and accent colour.');
   $v=['jm_expired_portal_enabled'=>isset($_POST['enabled'])?'1':'0','jm_expired_portal_title'=>$title,'jm_expired_portal_message'=>$msg,'jm_expired_portal_support_name'=>$supportName,'jm_expired_portal_support_phone'=>jm_expired_portal_phone((string)($_POST['support_phone']??'')),'jm_expired_portal_whatsapp'=>jm_expired_portal_phone((string)($_POST['whatsapp']??'')),'jm_expired_portal_payment_note'=>$note,'jm_expired_portal_support_hours'=>$hours,'jm_expired_portal_show_customer'=>isset($_POST['show_customer'])?'1':'0','jm_expired_portal_show_package'=>isset($_POST['show_package'])?'1':'0','jm_expired_portal_show_expiry'=>isset($_POST['show_expiry'])?'1':'0','jm_expired_portal_show_amount'=>isset($_POST['show_amount'])?'1':'0','jm_expired_portal_allow_reseller_overrides'=>isset($_POST['allow_reseller_overrides'])?'1':'0','jm_expired_portal_accent'=>strtolower($accent)];
   foreach($v as $k=>$value)jm_expired_portal_save_setting($k,$value);r2($url,'s','Expired portal settings saved successfully.');exit;
  }catch(Throwable $e){r2($url,'e',$e->getMessage());exit;}
 }
 $ui->assign('_title','Expired Portal Settings');$ui->assign('_system_menu','settings');$ui->assign('_admin',$actor);$ui->assign('portal_admin_settings',jm_expired_portal_global_settings());$ui->assign('portal_csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/plugin/jm-expired-portal-admin.tpl');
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
  try{$name=trim((string)($_POST['support_name']??''));$note=trim((string)($_POST['payment_note']??''));$hours=trim((string)($_POST['support_hours']??''));if(strlen($name)>80||strlen($note)>700||strlen($hours)>100)throw new RuntimeException('One or more fields are too long.');$p='jm_expired_portal_reseller_'.$id.'_';$v=[$p.'support_name'=>$name,$p.'support_phone'=>jm_expired_portal_phone((string)($_POST['support_phone']??'')),$p.'whatsapp'=>jm_expired_portal_phone((string)($_POST['whatsapp']??'')),$p.'payment_note'=>$note,$p.'support_hours'=>$hours];foreach($v as $k=>$value)jm_expired_portal_save_setting($k,$value);r2($url,'s','Your expired-page details have been saved.');exit;}catch(Throwable $e){r2($url,'e',$e->getMessage());exit;}
 }
 $ui->assign('_title','My Expired Page');$ui->assign('_system_menu','reseller');$ui->assign('_admin',$actor);$ui->assign('portal_reseller_settings',jm_expired_portal_reseller_settings($id));$ui->assign('portal_global_settings',$g);$ui->assign('portal_reseller_name',(string)$profile['name']);$ui->assign('portal_csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/plugin/jm-expired-portal-reseller.tpl');
}
}

if (!function_exists('jm_expired_portal_payment_methods')) {
function jm_expired_portal_payment_methods(array $details): array {
 $methods=[];$labels=['bkash_personal'=>'bKash Personal','bkash_merchant'=>'bKash Merchant','nagad'=>'Nagad','rocket'=>'Rocket'];$rid=(int)($details['reseller_id']??0);$allow=jm_expired_portal_setting('jm_expired_portal_allow_reseller_overrides','1')==='1';
 foreach($labels as $key=>$label){$receiver='';$source='';
  if($allow&&$rid>0){try{$own=ORM::for_table('tbl_reseller_gateway_configs')->where('reseller_id',$rid)->where('gateway',$key)->where('is_enabled',1)->find_one();if($own&&trim((string)$own['receiver_number'])!==''){$receiver=trim((string)$own['receiver_number']);$source='reseller';}}catch(Throwable $e){}}
  if($receiver===''){try{$admin=ORM::for_table('tbl_autopayment_gateway_settings')->where('gateway',$key)->where('is_enabled',1)->find_one();if($admin&&trim((string)$admin['receiver_number'])!==''){$receiver=trim((string)$admin['receiver_number']);$source='admin';}}catch(Throwable $e){}}
  if($receiver!=='')$methods[]=['key'=>$key,'label'=>$label,'receiver'=>$receiver,'source'=>$source];
 }
 return $methods;
}
}

if (!function_exists('jm_expired_portal_render')) {
function jm_expired_portal_render(int $status,array $details=[]): void {
 global $config;http_response_code($status);foreach(['Content-Type: text/html; charset=UTF-8','Cache-Control: no-store, no-cache, must-revalidate, max-age=0','Pragma: no-cache','X-Content-Type-Options: nosniff','X-Frame-Options: DENY','Referrer-Policy: no-referrer',"Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:"] as $h)header($h);
 $g=jm_expired_portal_global_settings();$s=$g;$identified=!empty($details['identified']);
 if($identified&&$g['allow_reseller_overrides']==='1'&&(int)($details['reseller_id']??0)>0){$r=jm_expired_portal_reseller_settings((int)$details['reseller_id']);foreach(['support_name','support_phone','whatsapp','payment_note','support_hours'] as $k)if(trim($r[$k])!=='')$s[$k]=$r[$k];}
 $company=jm_expired_portal_escape($config['CompanyName']??'JM Broadband');$disabled=$g['enabled']!=='1';$titleRaw=$disabled?'সেবা সংক্রান্ত বিজ্ঞপ্তি':$s['title'];if($titleRaw==='Your package has expired')$titleRaw='আপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে';$title=jm_expired_portal_escape($titleRaw);$message=$disabled?'এই স্বয়ংক্রিয় পেজটি সাময়িকভাবে বন্ধ রয়েছে। অনুগ্রহ করে আপনার ইন্টারনেট সেবাদাতার সঙ্গে যোগাযোগ করুন।':$s['message'];if(!$disabled&&$message==='Your internet package validity has ended. Recharge to restore your connection.')$message='আপনার ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। পুনরায় ইন্টারনেট ব্যবহার করতে প্যাকেজ রিচার্জ করুন।';
 $phone=preg_replace('/[^0-9+]/','',(string)$s['support_phone']);$wa=preg_replace('/[^0-9]/','',(string)$s['whatsapp']);$accent=preg_match('/^#[0-9a-fA-F]{6}$/D',(string)$s['accent'])?$s['accent']:'#2563eb';
 $name=jm_expired_portal_escape($details['name']??'গ্রাহক');$username=jm_expired_portal_escape($details['username']??'');$package=jm_expired_portal_escape($details['package']??'ইন্টারনেট প্যাকেজ');$expiry=jm_expired_portal_escape($details['expiry']??'');$amount=jm_expired_portal_escape($details['amount']??'');
 echo '<!doctype html><html lang="bn-BD"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#101d35"><title>'.$title.' | '.$company.'</title><style>

 :root{--accent:'.$accent.';--ink:#182230;--muted:#687586;--line:#e8ebef;--soft:#f7f8fa}
 *{box-sizing:border-box}
 html,body{margin:0;min-height:100%;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:var(--ink)}
 body{min-height:100vh;background:#f5f6f8;display:flex;align-items:center;justify-content:center;padding:36px 18px}
 .shell{width:100%;max-width:620px}
 .top{display:flex;align-items:center;gap:10px;margin:0 0 18px;color:#283445;font-size:14px;font-weight:700}
 .mark{width:34px;height:34px;border-radius:10px;background:#17283f;color:#fff;display:grid;place-items:center;font-size:12px;font-weight:800;letter-spacing:.3px}
 .brand small{display:block;color:#8993a1;font-size:10px;font-weight:600;letter-spacing:1px;text-transform:uppercase;margin-top:2px}
 .card{background:#fff;border:1px solid #e9ecf0;border-radius:17px;overflow:hidden;box-shadow:0 12px 38px rgba(20,32,48,.055)}
 .hero{padding:30px 32px 24px;border-bottom:1px solid var(--line)}
 .eyebrow{font-size:10px;letter-spacing:1.3px;text-transform:uppercase;font-weight:750;color:#8a6a48}
 .title{font-size:clamp(24px,4vw,30px);line-height:1.18;letter-spacing:-.7px;margin:9px 0 9px;font-weight:750;color:#182638}
 .desc{color:var(--muted);font-size:14px;line-height:1.65;margin:0;max-width:500px}
 .content{padding:25px 32px 27px}
 .state{display:flex;gap:8px;align-items:center;color:#8b6038;font-size:11px;font-weight:700;margin:0 0 17px}
 .dot{width:7px;height:7px;border-radius:50%;background:#d18a4e}
 .details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 20px;margin:0 0 25px;border-top:1px solid var(--line)}
 .detail{padding:13px 0 12px;border-bottom:1px solid var(--line);min-width:0}
 .label{display:block;color:#8b95a2;font-size:11px;margin-bottom:5px}
 .value{display:block;color:#263447;font-size:13px;font-weight:650;overflow-wrap:anywhere}
 .amount{color:#91643d}
 .section{font-size:13px;font-weight:750;letter-spacing:-.1px;margin:0 0 13px;color:#263447}
 .steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin:0 0 24px}
 .step-icon{width:34px;height:34px;border-radius:10px;background:#f1f4f8;display:grid;place-items:center;font-size:17px;margin-bottom:8px}
 .gateway-wrap{margin:0 0 22px}.gateway-intro{font-size:12px;color:#758193;line-height:1.6;margin:-5px 0 12px}
 .gateway-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
 .gateway-card{border:1px solid #e7ebf0;border-radius:11px;padding:13px 14px;background:#fff;min-width:0}
 .gateway-head{display:flex;align-items:center;gap:8px;margin-bottom:12px}.gateway-icon{font-size:18px}.gateway-head strong{font-size:12px;color:#253448}.gateway-action{margin-left:auto;font-size:10px;font-weight:700;color:var(--accent);background:#f1f5ff;border-radius:20px;padding:4px 7px}
 .gateway-row{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-top:1px solid #f0f2f5;font-size:11px}.gateway-row span{color:#8290a0}.gateway-row b{color:#2d3b4e;text-align:right;overflow-wrap:anywhere}.gateway-row .gateway-amount{color:#946333}.gateway-row .gateway-ref{font-family:ui-monospace,monospace;color:var(--accent);font-size:12px}
 .gateway-warning{margin:10px 0 0;color:#8a6b42;font-size:11px;line-height:1.6}

 .step{min-width:0}
 .num{width:23px;height:23px;border-radius:7px;background:#f0f2f5;color:#566477;display:grid;place-items:center;font-size:11px;font-weight:750;margin-bottom:8px}
 .step strong{display:block;font-size:12px;margin-bottom:4px;color:#293749}
 .step span{display:block;font-size:11px;color:#7a8593;line-height:1.5}
 .payment{padding:14px 15px;background:#f8f9fa;border:1px solid #eceff2;border-radius:11px;margin-bottom:21px}
 .payment .section{margin-bottom:6px}
 .payment p{margin:0;color:#687586;font-size:12px;line-height:1.65}
 .contact{border-top:1px solid var(--line);padding-top:18px;display:flex;align-items:center;justify-content:space-between;gap:14px}
 .copy strong{display:block;font-size:12px;font-weight:750}
 .copy span{display:block;color:#87919d;font-size:11px;margin-top:4px}
 .actions{display:flex;gap:7px;flex-wrap:wrap}
 .btn{display:inline-flex;align-items:center;justify-content:center;padding:9px 12px;border-radius:8px;text-decoration:none;font-size:11px;font-weight:700;white-space:nowrap}
 .primary{background:var(--accent);color:white}
 .secondary{background:#f0f2f5;color:#344256}
 .foot{text-align:center;color:#9aa3ae;font-size:10px;margin:15px 0 0}
 .foot b{color:#697585;font-weight:650}
 @media(max-width:600px){body{padding:22px 12px;align-items:flex-start}.hero{padding:24px 21px 20px}.content{padding:21px}.steps{grid-template-columns:1fr;gap:13px}.step{display:grid;grid-template-columns:34px 1fr;column-gap:10px;align-items:start}.step-icon{grid-row:span 2;margin:0}.step strong{margin:1px 0 2px}.step span{grid-column:2}.gateway-grid{grid-template-columns:1fr}.contact{align-items:flex-start;flex-direction:column}.actions{width:100%}.btn{flex:1}.details{gap:0 14px}}
 @media(max-width:360px){.details{grid-template-columns:1fr}}

 </style></head><body><main class="shell"><header class="top"><span class="mark">JM</span><span class="brand">'.$company.'<small>গ্রাহক সহায়তা</small></span></header><section class="card"><div class="hero"><div class="eyebrow">ইন্টারনেট সেবা সংক্রান্ত বিজ্ঞপ্তি</div><h1 class="title">'.$title.'</h1><p class="desc">'.jm_expired_portal_escape($message).'</p></div><div class="content">';
 if($identified){echo '<div class="state"><span class="dot"></span> প্যাকেজের মেয়াদ শেষ হয়েছে</div><div class="details">';if($s['show_customer']==='1')echo '<div class="detail"><span class="label">গ্রাহকের নাম</span><strong class="value">'.$name.'</strong></div><div class="detail"><span class="label">ইউজারনেম</span><strong class="value">'.$username.'</strong></div>';if($s['show_package']==='1')echo '<div class="detail"><span class="label">ইন্টারনেট প্যাকেজ</span><strong class="value">'.$package.'</strong></div>';if($s['show_expiry']==='1'&&$expiry!=='')echo '<div class="detail"><span class="label">মেয়াদ শেষ</span><strong class="value">'.$expiry.'</strong></div>';if($s['show_amount']==='1'&&$amount!=='')echo '<div class="detail"><span class="label">প্যাকেজের মূল্য</span><strong class="value amount">৳'.$amount.'</strong></div>';echo '</div>';}else echo '<div class="state"><span class="dot"></span> সংযোগ সাময়িকভাবে বন্ধ রয়েছে</div>';
 echo '<div class="payment"><p>👋 প্রিয় <b>'.$name.'</b>, ⏳ আপনার <b>'.$package.'</b> ইন্টারনেট প্যাকেজের মেয়াদ শেষ হয়েছে। 🌐 সেবা চালু রাখতে অনুগ্রহ করে দ্রুত প্যাকেজটি নবায়ন করুন।</p></div><h2 class="section">💳 পেমেন্ট করার নির্দেশনা</h2><div class="steps"><div class="step"><span class="step-icon">📱</span><div><strong>১. পেমেন্ট মাধ্যম নির্বাচন করুন</strong><span>নিচে আপনার Reseller/Admin চালু করা পেমেন্ট মাধ্যম ও নম্বর দেখুন।</span></div></div><div class="step"><span class="step-icon">💸</span><div><strong>২. নির্ধারিত টাকা পাঠান</strong><span>প্যাকেজের সম্পূর্ণ মূল্য পাঠান এবং Reference ঘরে আপনার ইউজারনেম লিখুন।</span></div></div><div class="step"><span class="step-icon">🧾</span><div><strong>৩. TrxID সংরক্ষণ করুন</strong><span>পেমেন্টের TrxID সংরক্ষণ করুন। পেমেন্ট সফলভাবে যাচাই হলে প্যাকেজ স্বয়ংক্রিয়ভাবে নবায়ন হবে।</span></div></div></div>';
 $methods=$identified?jm_expired_portal_payment_methods($details):[];
 if($methods){echo '<div class="gateway-wrap"><h2 class="section">চালু থাকা পেমেন্ট মাধ্যম</h2><p class="gateway-intro">নিচের নম্বরগুলোতে নির্ধারিত পরিমাণ পাঠান। প্রতিটি পেমেন্টে রেফারেন্স ঘরে অবশ্যই আপনার PPPoE Username লিখুন।</p><div class="gateway-grid">';foreach($methods as $m){$isMerchant=$m['key']==='bkash_merchant';$action=$isMerchant?'পেমেন্ট':'সেন্ড মানি';$symbol=$m['key']==='bkash_personal'?'🩷':($isMerchant?'💳':($m['key']==='nagad'?'🟠':'🟣'));echo '<div class="gateway-card"><div class="gateway-head"><span class="gateway-icon">'.$symbol.'</span><strong>'.jm_expired_portal_escape($m['label']).'</strong><span class="gateway-action">'.$action.'</span></div><div class="gateway-row"><span>📱 পেমেন্ট নম্বর</span><b>'.jm_expired_portal_escape($m['receiver']).'</b></div><div class="gateway-row"><span>💰 পাঠানোর পরিমাণ</span><b class="gateway-amount">৳'.jm_expired_portal_escape($amount).'</b></div><div class="gateway-row"><span>📝 রেফারেন্সে লিখুন</span><b class="gateway-ref">'.jm_expired_portal_escape($username).'</b></div></div>';}echo '</div><p class="gateway-warning">⚠️ Reference-এ আপনার ইউজারনেম হুবহু লিখুন। ভুল Reference দিলে পেমেন্ট শনাক্ত হতে দেরি হতে পারে। টাকা পাঠানোর আগে নম্বর ও পরিমাণ মিলিয়ে নিন।</p></div>';}
 elseif($identified)echo '<div class="payment"><h2 class="section">পেমেন্ট মাধ্যম পাওয়া যায়নি</h2><p>এই মুহূর্তে কোনো পেমেন্ট মাধ্যম চালু ও কনফিগার করা নেই। টাকা পাঠানোর আগে আপনার Reseller বা Admin-এর সঙ্গে যোগাযোগ করুন।</p></div>';
 $paymentNote=trim((string)$s['payment_note']);if($paymentNote==='Please recharge using the payment method shared by your reseller. If you have already paid, contact support with your transaction reference.')$paymentNote='আপনার Reseller-এর দেওয়া চালু পেমেন্ট মাধ্যমে নির্ধারিত টাকা পাঠান। ইতোমধ্যে পেমেন্ট করে থাকলে TrxID-সহ সাপোর্টে যোগাযোগ করুন।';if($paymentNote!=='')echo '<div class="payment"><h2 class="section">অতিরিক্ত নির্দেশনা</h2><p>'.nl2br(jm_expired_portal_escape($paymentNote)).'</p></div>';
 echo '<div class="contact"><div class="copy"><strong>'.jm_expired_portal_escape($s['support_name']??'JM Broadband Support').'</strong><span>'.($s['support_hours']!==''?'সহায়তার সময়: '.jm_expired_portal_escape($s['support_hours']):'সহায়তার জন্য আপনার সেবাদাতার সঙ্গে যোগাযোগ করুন।').'</span></div><div class="actions">';if($phone!=='')echo '<a class="btn secondary" href="tel:'.jm_expired_portal_escape($phone).'">কল করুন</a>';if($wa!=='')echo '<a class="btn primary" href="https://wa.me/'.jm_expired_portal_escape($wa).'" target="_blank" rel="noopener noreferrer">WhatsApp</a>';echo '</div></div></div></section><p class="foot"><b>'.$company.'</b> · আমাদের সঙ্গে থাকার জন্য ধন্যবাদ</p></main></body></html>';exit;
}
}

if (!function_exists('jm_expired_portal')) {
function jm_expired_portal(): void {
 $ip=(string)($_SERVER['REMOTE_ADDR']??'');$n=ip2long($ip);$pool=ip2long('10.250.69.0');if($n===false||$pool===false||(($n&0xFFFFFF00)!==$pool))jm_expired_portal_render(403);
 try{$router=ORM::for_table('tbl_routers')->where('name','Archer-C80')->where('enabled','1')->find_one();if(!$router)jm_expired_portal_render(503);$client=Mikrotik::getClient($router['ip_address'],$router['username'],$router['password']);$req=new \PEAR2\Net\RouterOS\Request('/ppp/active/print');$req->setArgument('.proplist','name,service,address');$req->setQuery(\PEAR2\Net\RouterOS\Query::where('address',$ip));$records=$client->sendSync($req)->getAllOfType(\PEAR2\Net\RouterOS\Response::TYPE_DATA);$pppoe='';foreach($records as $rec)if((string)$rec->getProperty('address')===$ip&&(string)$rec->getProperty('service')==='pppoe'){$pppoe=(string)$rec->getProperty('name');break;}if($pppoe==='')jm_expired_portal_render(200);$c=ORM::for_table('tbl_customers')->where('pppoe_username',$pppoe)->find_one();if(!$c)$c=ORM::for_table('tbl_customers')->where('username',$pppoe)->find_one();if(!$c)jm_expired_portal_render(200);$r=ORM::for_table('tbl_user_recharges')->where('customer_id',(int)$c['id'])->where('status','off')->where_lte('expiration',date('Y-m-d'))->order_by_desc('expiration')->order_by_desc('id')->find_one();$pkg=$r?(string)$r['namebp']:'ইন্টারনেট প্যাকেজ';$exp=$r?date('d M Y',strtotime((string)$r['expiration'])):'';$amt='';if($r){$p=ORM::for_table('tbl_plans')->find_one((int)$r['plan_id']);$price=$p?(float)$p['price']:0.0;$customerResellerId=(int)($c['reseller_id']??0);if($customerResellerId>0){$rp=ORM::for_table('tbl_reseller_packages')->where('reseller_id',$customerResellerId)->where('plan_id',(int)$r['plan_id'])->where('status',1)->find_one();if($rp&&isset($rp['customer_price'])&&(float)$rp['customer_price']>0)$price=(float)$rp['customer_price'];}if($price>0)$amt=number_format($price,2);}jm_expired_portal_render(200,['identified'=>true,'name'=>(string)$c['fullname'],'username'=>(string)((isset($c['pppoe_username'])&&trim((string)$c['pppoe_username'])!=='')?$c['pppoe_username']:$c['username']),'package'=>$pkg,'expiry'=>$exp,'amount'=>$amt,'reseller_id'=>(int)($c['reseller_id']??0)]);}catch(Throwable $e){error_log('JM expired portal lookup failed ('.get_class($e).')');jm_expired_portal_render(200);}
}
}
