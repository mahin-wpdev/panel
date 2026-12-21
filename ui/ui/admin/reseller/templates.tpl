{include file="sections/header.tpl"}
<div class="box box-primary">
<div class="box-header"><h3 class="box-title">{if $is_reseller_view}আমার গ্রাহক নোটিফিকেশন টেমপ্লেট{else}সবার জন্য নোটিফিকেশন টেমপ্লেট{/if}</h3></div>
<form method="post" action="{Text::url('reseller/templates')}">
<div class="box-body">
<input type="hidden" name="csrf_token" value="{$csrf_token}">
<p class="text-muted">গ্রাহকের মালিকানা অনুযায়ী সংশ্লিষ্ট টেমপ্লেট ব্যবহার হবে। Admin যেসব টেমপ্লেট চালু করে দেবেন, Reseller শুধু সেগুলো সম্পাদনা করতে পারবেন। Reseller-এর নিজস্ব টেমপ্লেট খালি থাকলে Admin-এর টেমপ্লেট ব্যবহার হবে।

ব্যবহারযোগ্য ভেরিয়েবল: [[company]], [[name]], [[username]], [[password]], [[package]], [[price]], [[expired_date]], [[invoice]], [[bills]], [[payment_link]], [[url]], [[phone]], [[amount]], [[balance_before]], [[balance]], [[expiry]], [[note]], [[operation]]। সংশ্লিষ্ট তথ্য পাওয়া গেলে ওয়ালেট ও রিচার্জের বার্তায় সেগুলো স্বয়ংক্রিয়ভাবে বসবে।

SMS বার্তা সংক্ষিপ্ত রাখুন (সম্ভব হলে ১৬০ GSM অক্ষরের মধ্যে)। বিস্তারিত তথ্য WhatsApp বার্তায় লিখুন। SMS ও WhatsApp-এর টেমপ্লেট আলাদাভাবে সংরক্ষণ ও পাঠানো হয়।</p>
{foreach $template_keys as $key=>$label}
<div class="panel panel-default">
<div class="panel-heading"><b>{$label|escape}</b> <code>{$key|escape}</code></div>
<div class="panel-body">
<div class="row" style="margin-bottom:12px">
{foreach $template_channels as $channel=>$channelLabel}
<div class="col-sm-6">
<label class="checkbox-inline">
<input type="hidden" name="channels[{$key}][{$channel}]" value="0"><input type="checkbox" name="channels[{$key}][{$channel}]" value="1" {if $channel_settings[$key][$channel]|default:false}checked{/if} {if $is_reseller_view && !$admin_channel_settings[$key][$channel]}disabled{/if}>
{$channelLabel} চালু
</label>
{if $is_reseller_view && !$admin_channel_settings[$key][$channel]}<small class="text-muted">Admin এই চ্যানেলটি বন্ধ রেখেছেন</small>{/if}
</div>
{/foreach}
</div>
{foreach $template_channels as $channel=>$channelLabel}
<div class="form-group">
<label>{if $channel == 'sms'}SMS বার্তা{else}WhatsApp বার্তা{/if}</label>
<textarea class="form-control sms-template-body" rows="3" maxlength="4000" name="templates[{$key}][{$channel}]">{$template_values[$key][$channel]|default:''|escape}</textarea><small class="text-muted sms-char-count">0 অক্ষর · 1 SMS part</small>
</div>
{/foreach}
</div></div>
{/foreach}
</div>
<div class="box-footer"><button class="btn btn-primary">টেমপ্লেট সংরক্ষণ করুন</button></div>
</form></div>
<script>{literal}
(function(){
 function count(el){var t=el.value||'';var gsm=/^[A-Za-z0-9@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,\-./:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\[\]~|€]*$/;
 var isGsm=gsm.test(t);var n=Array.from(t).length;var single=isGsm?160:70;var multi=isGsm?153:67;var parts=n<=single?1:Math.ceil(n/multi);var label=el.parentNode.querySelector('.sms-char-count');if(label)label.textContent=n+' অক্ষর · '+parts+'টি SMS · '+(isGsm?'GSM-7':'Unicode');}
 document.querySelectorAll('.sms-template-body').forEach(function(el){count(el);el.addEventListener('input',function(){count(el);});});
})();
{/literal}</script>
{include file="sections/footer.tpl"}
