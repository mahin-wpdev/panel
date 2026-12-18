{include file="sections/header.tpl"}
<div class="box box-primary">
<div class="box-header"><h3 class="box-title">{if $is_reseller_view}My Customer Notification Templates{else}Global Notification Templates{/if}</h3></div>
<form method="post" action="{Text::url('reseller/templates')}">
<div class="box-body">
<input type="hidden" name="csrf_token" value="{$csrf_token}">
<p class="text-muted">Templates are selected by customer ownership. Only templates enabled by Admin are editable; unavailable or blank reseller templates automatically fall back to the Admin default for that customer. Available placeholders include [[company]], [[name]], [[username]], [[password]], [[package]], [[price]], [[expired_date]], [[invoice]], [[bills]], [[payment_link]], [[url]], [[phone]].</p>
{foreach $template_keys as $key=>$label}
<div class="panel panel-default">
<div class="panel-heading"><b>{$label|escape}</b> <code>{$key|escape}</code></div>
<div class="panel-body">
{foreach $template_channels as $channel=>$channelLabel}
<div class="form-group">
<label>{$channelLabel} message</label>
<textarea class="form-control sms-template-body" rows="3" maxlength="4000" name="templates[{$key}][{$channel}]">{$template_values[$key][$channel]|default:''|escape}</textarea><small class="text-muted sms-char-count">0 characters · 1 SMS part</small>
</div>
{/foreach}
</div></div>
{/foreach}
</div>
<div class="box-footer"><button class="btn btn-primary">Save templates</button></div>
</form></div>
<script>{literal}
(function(){
 function count(el){var t=el.value||'';var gsm=/^[A-Za-z0-9@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,\-./:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\[\]~|€]*$/;
 var isGsm=gsm.test(t);var n=Array.from(t).length;var single=isGsm?160:70;var multi=isGsm?153:67;var parts=n<=single?1:Math.ceil(n/multi);var label=el.parentNode.querySelector('.sms-char-count');if(label)label.textContent=n+' characters · '+parts+' SMS part(s) · '+(isGsm?'GSM-7':'Unicode');}
 document.querySelectorAll('.sms-template-body').forEach(function(el){count(el);el.addEventListener('input',function(){count(el);});});
})();
{/literal}</script>
{include file="sections/footer.tpl"}
