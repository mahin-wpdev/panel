{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-envelope"></i> SMS Delivery History</h3><p class="text-muted">Admin view across all Admin and reseller-originated SMS messages. Message content is shown for delivery troubleshooting.</p></div>
 <div class="box-body">
  <div class="row">
   <div class="col-sm-3"><div class="small-box bg-aqua"><div class="inner"><h3>{$sms_admin_summary['total_count']|default:0}</h3><p>Matching Messages</p></div></div></div>
   <div class="col-sm-3"><div class="small-box bg-green"><div class="inner"><h3>{$sms_admin_summary['sent_count']|default:0}</h3><p>Sent / Delivered</p></div></div></div>
   <div class="col-sm-3"><div class="small-box bg-red"><div class="inner"><h3>{$sms_admin_summary['failed_count']|default:0}</h3><p>Failed</p></div></div></div>
   <div class="col-sm-3"><div class="small-box bg-yellow"><div class="inner"><h3>{$sms_admin_summary['pending_count']|default:0}</h3><p>Queued / Pending</p></div></div></div>
  </div>
  <form method="get" action="{Text::url('reseller/sms-history')}" class="form-inline">
   <input type="hidden" name="_route" value="reseller/sms-history">
   <input class="form-control" name="q" value="{$sms_admin_search|escape}" placeholder="Recipient, content, type or error">
   <select class="form-control" name="status"><option value="all">All statuses</option>{foreach ['sent','success','delivered','queued','pending','failed','error'] as $st}<option value="{$st}" {if $sms_admin_status==$st}selected{/if}>{$st|capitalize}</option>{/foreach}</select>
   <select class="form-control" name="source"><option value="all">All sources</option><option value="admin" {if $sms_admin_source=='admin'}selected{/if}>Admin</option><option value="reseller" {if $sms_admin_source=='reseller'}selected{/if}>Reseller</option></select>
   <select class="form-control" name="reseller_id"><option value="0">All resellers</option>{foreach $sms_admin_resellers as $r}<option value="{$r['id']}" {if $sms_admin_reseller==$r['id']}selected{/if}>{$r['name']|escape}</option>{/foreach}</select>
   <button class="btn btn-primary"><i class="fa fa-search"></i> Filter</button> <a class="btn btn-default" href="{Text::url('reseller/sms-history')}">Reset</a>
  </form>
  <hr>
  <div class="table-responsive"><table class="table table-bordered table-striped"><thead><tr><th>Date</th><th>Source / Reseller</th><th>Type</th><th>Recipient</th><th>Message</th><th>Status</th><th>Error / Delivery Result</th></tr></thead><tbody>
  {foreach $sms_admin_rows as $m}<tr><td>{$m['sent_at']|escape}</td><td>{if $m['source_type']=='reseller'}Reseller: {$m['reseller_name']|default:'Unknown'|escape} ({$m['reseller_username']|default:'—'|escape}){else}Admin{/if}</td><td>{$m['message_type']|escape}</td><td>{$m['recipient']|escape}</td><td style="min-width:220px;max-width:420px;white-space:pre-wrap;overflow-wrap:anywhere">{$m['message_content']|escape}</td><td>{if in_array($m['status']|lower,['sent','success','delivered'])}<span class="label label-success">{$m['status']|escape}</span>{elseif in_array($m['status']|lower,['failed','error'])}<span class="label label-danger">{$m['status']|escape}</span>{else}<span class="label label-warning">{$m['status']|escape}</span>{/if}</td><td>{$m['error_message']|default:'—'|escape}</td></tr>{foreachelse}<tr><td colspan="7" class="text-center">No SMS history found.</td></tr>{/foreach}
  </tbody></table></div><p class="text-muted">Latest 500 matching records. This page is read-only; it does not retry or alter message delivery.</p>
 </div>
</div>
{include file="sections/footer.tpl"}
