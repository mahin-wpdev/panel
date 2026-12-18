{include file="sections/header.tpl"}
<div class="box box-primary">
<div class="box-header"><h3 class="box-title">{if $is_reseller_view}My Customer Notification Templates{else}Global Notification Templates{/if}</h3></div>
<form method="post" action="{Text::url('reseller/templates')}">
<div class="box-body">
<input type="hidden" name="csrf_token" value="{$csrf_token}">
<p><a href="{Text::url('reseller/settings&section=notifications')}"><i class="fa fa-arrow-left"></i> Back to Reseller Settings</a></p><p class="text-muted">Templates are selected by customer ownership. Reseller templates override Admin defaults only for that reseller's customers. Available placeholders include [[company]], [[name]], [[username]], [[password]], [[package]], [[price]], [[expired_date]], [[invoice]], [[bills]], [[payment_link]], [[url]], [[phone]].</p>
{foreach $template_keys as $key=>$label}
<div class="panel panel-default">
<div class="panel-heading"><b>{$label|escape}</b> <code>{$key|escape}</code></div>
<div class="panel-body">
{foreach $template_channels as $channel=>$channelLabel}
<div class="form-group">
<label>{$channelLabel} message</label>
{if $is_reseller_view}<select class="form-control" name="template_mode[{$key}][{$channel}]"><option value="inherit" {if $template_modes[$key][$channel] eq 'inherit'}selected{/if}>Use Admin default</option><option value="custom" {if $template_modes[$key][$channel] eq 'custom'}selected{/if}>Use my custom message</option><option value="disabled" {if $template_modes[$key][$channel] eq 'disabled'}selected{/if}>Disable this notification</option></select>{/if}
<textarea class="form-control js-template-counter" rows="3" name="templates[{$key}][{$channel}]">{$template_values[$key][$channel]|default:''|escape}</textarea><small class="text-muted"><span class="js-template-count">0</span> characters</small>
</div>
{/foreach}
</div></div>
{/foreach}
</div>
<div class="box-footer"><button class="btn btn-primary">Save templates</button></div>
</form></div>
<script>
(function(){
 document.querySelectorAll(".js-template-counter").forEach(function(field){
  var counter=field.parentNode.querySelector(".js-template-count");
  var update=function(){if(counter)counter.textContent=field.value.length;};
  field.addEventListener("input",update);update();
 });
})();
</script>
{include file="sections/footer.tpl"}
