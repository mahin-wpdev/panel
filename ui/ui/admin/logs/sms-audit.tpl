{include file="sections/header.tpl"}
<div class="box box-primary"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-shield"></i> SMS Audit Log</h3><div class="box-tools pull-right"><a class="btn btn-default btn-xs" href="{Text::url('logs/message')}">SMS History</a></div></div>
<div class="box-body table-responsive"><table class="table table-bordered table-striped"><thead><tr><th>Date</th><th>Event</th><th>Actor</th><th>Reseller</th><th>Details</th><th>IP</th></tr></thead><tbody>
{foreach $sms_audit_rows as $row}<tr><td>{$row['created_at']|escape}</td><td><code>{$row['event_type']|escape}</code></td><td>{$row['actor_type']|escape} #{$row['actor_id']}</td><td>{if $row['reseller_id']}{$row['reseller_name']|default:'Reseller'|escape} (#{$row['reseller_id']}){else}—{/if}</td><td style="max-width:520px;white-space:pre-wrap;word-break:break-word">{$row['details']|escape}</td><td>{$row['ip_address']|escape}</td></tr>{foreachelse}<tr><td colspan="6" class="text-center text-muted">No SMS audit events recorded yet.</td></tr>{/foreach}
</tbody></table></div></div>
{include file="sections/footer.tpl"}
