{include file="sections/header.tpl"}
<div class="box box-primary">
<div class="box-header"><h3 class="box-title">Android SMS Gateway Queue</h3><div class="box-tools"><a class="btn btn-default btn-xs" href="{Text::url('reseller/wallets')}">Payment Dashboard</a></div></div>
<div class="box-body">
<div class="row">
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-blue"><i class="fa fa-clock-o"></i></span><div class="info-box-content"><span class="info-box-text">Queued</span><span class="info-box-number">{$queue_counts['queued']|default:0}</span></div></div></div>
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-yellow"><i class="fa fa-refresh"></i></span><div class="info-box-content"><span class="info-box-text">Leased / Sending</span><span class="info-box-number">{$queue_counts['leased']|default:0}</span></div></div></div>
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-red"><i class="fa fa-exclamation-triangle"></i></span><div class="info-box-content"><span class="info-box-text">Failed (retryable)</span><span class="info-box-number">{$queue_counts['failed']|default:0}</span></div></div></div>
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-purple"><i class="fa fa-user-secret"></i></span><div class="info-box-content"><span class="info-box-text">Manual review</span><span class="info-box-number">{$queue_counts['manual_review']|default:0}</span></div></div></div>
</div>
<div class="table-responsive"><table class="table table-bordered table-striped">
<thead><tr><th>Created</th><th>Recipient</th><th>Message</th><th>Device</th><th>Owner</th><th>Status</th><th>Attempts</th><th>Error / Action</th></tr></thead><tbody>
{foreach $queue_rows as $q}
<tr><td>{$q['created_at']}</td><td>{$q['recipient']|escape}</td><td style="max-width:280px;white-space:pre-wrap">{$q['message_content']|escape}</td><td><code>{$q['device_id']|escape}</code></td><td>{if $q['owner_type']=='reseller'}Own reseller device{else}Admin global fallback{/if}</td><td><span class="label {if $q['status']=='manual_review'}label-danger{elseif $q['status']=='failed'}label-warning{elseif $q['status']=='queued'}label-info{else}label-default{/if}">{$q['status']|escape}</span></td><td>{$q['attempts']}</td><td>{$q['error_message']|escape}
{if $q['status']=='manual_review'}<form method="post" action="{Text::url('reseller/sms-queue-retry')}" onsubmit="return confirm('Retry this uncertain SMS? Only do this after confirming it was not delivered.');"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="id" value="{$q['id']|escape}"><button class="btn btn-xs btn-warning">Admin-confirmed retry</button></form>{/if}
</td></tr>
{foreachelse}<tr><td colspan="8" class="text-center text-muted">No pending or failed SMS operations.</td></tr>{/foreach}
</tbody></table></div>
<p class="text-muted">Confirmed delivery failures are automatically retried at the next handshake. Uncertain SIM submissions are held for Admin review to avoid duplicate SMS. Retrying a manual-review item should only happen after confirming it was not delivered.</p>
</div></div>
{include file="sections/footer.tpl"}
