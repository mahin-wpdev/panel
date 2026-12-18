{include file="sections/header.tpl"}
<div class="box box-primary"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-history"></i> My SMS History &amp; Delivery Status</h3></div>
<div class="box-body table-responsive"><table class="table table-bordered table-striped"><thead><tr><th>Date</th><th>Type</th><th>Recipient</th><th>Message</th><th>Status</th><th>Gateway response</th></tr></thead><tbody>
{foreach $sms_history_rows as $row}
<tr><td>{$row['sent_at']|escape}</td><td>{$row['message_type']|escape}</td><td>{$row['recipient']|escape}</td><td style="max-width:360px;white-space:pre-wrap">{$row['message_content']|escape}</td><td>{if $row['status']=='Success'}<span class="label label-success">Success</span>{elseif $row['status']=='Queued' || $row['status']=='Submitted to SIM'}<span class="label label-info">{$row['status']|escape}</span>{elseif $row['status']=='Blocked'}<span class="label label-warning">Blocked</span>{else}<span class="label label-danger">{$row['status']|escape}</span>{/if}</td><td>{$row['error_message']|default:'—'|escape}</td></tr>
{foreachelse}<tr><td colspan="6" class="text-center text-muted">No SMS history found.</td></tr>{/foreach}
</tbody></table><p class="text-muted">Success means the Android app reported the SMS sent. Submitted to SIM is not carrier delivery confirmation.</p></div></div>
{include file="sections/footer.tpl"}
