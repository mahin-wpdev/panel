{include file="sections/header.tpl"}
<div class="box box-primary">
<div class="box-header"><h3 class="box-title">{if $is_reseller_view}My Customer Notification Templates{else}Global Notification Templates{/if}</h3></div>
<form method="post" action="{Text::url('reseller/templates')}">
<div class="box-body">
<input type="hidden" name="csrf_token" value="{$csrf_token}">
<p class="text-muted">Templates are selected by customer ownership. Reseller templates override Admin defaults only for that reseller's customers. Available placeholders include [[company]], [[name]], [[username]], [[password]], [[package]], [[price]], [[expired_date]], [[invoice]], [[bills]], [[payment_link]], [[url]], [[phone]].</p>
{foreach $template_keys as $key=>$label}
<div class="panel panel-default">
<div class="panel-heading"><b>{$label|escape}</b> <code>{$key|escape}</code></div>
<div class="panel-body">
{foreach $template_channels as $channel=>$channelLabel}
<div class="form-group">
<label>{$channelLabel} message</label>
<textarea class="form-control" rows="3" name="templates[{$key}][{$channel}]">{$template_values[$key][$channel]|default:''|escape}</textarea>
</div>
{/foreach}
</div></div>
{/foreach}
</div>
<div class="box-footer"><button class="btn btn-primary">Save templates</button></div>
</form></div>
{include file="sections/footer.tpl"}
