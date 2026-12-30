{include file="sections/header.tpl"}
<style>
{literal}
.sms-center{background:#fff;border:1px solid #e8edf3;border-radius:12px;padding:18px;margin-bottom:16px}
.sms-center h2{margin:0 0 5px;font-size:21px;font-weight:650;color:#172033}.sms-center .muted{color:#64748b}
.sms-center-stat{border:1px solid #e8edf3;border-radius:10px;padding:14px;background:#fff}.sms-center-stat strong{display:block;font-size:23px;color:#172033}.sms-center-stat span{font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
.sms-message{min-width:260px;max-width:560px;white-space:normal;overflow-wrap:anywhere}.sms-message pre{white-space:pre-wrap;word-break:break-word;background:transparent;border:0;padding:0;margin:0;font:inherit;color:#334155}
.sms-center .table th{white-space:nowrap;background:#f8fafc;color:#475569}.sms-center .table td{vertical-align:top}.sms-meta{font-size:11px;color:#64748b;margin-top:5px}
@media(max-width:767px){.sms-center{padding:13px}.sms-center .table{min-width:950px}}
{/literal}
</style>
<div class="sms-center">
 <h2><i class="fa fa-comments"></i> Message Center</h2>
 <p class="muted">All incoming and outgoing SMS from Admin and Reseller SIM gateways, plus legacy SMS delivery logs. Newest messages appear first.</p>
</div>
<div class="row">
 <div class="col-sm-4"><div class="sms-center-stat"><span>Incoming SMS</span><strong>{$sms_center_summary.incoming|default:0}</strong></div></div>
 <div class="col-sm-4"><div class="sms-center-stat"><span>Outgoing SIM SMS</span><strong>{$sms_center_summary.outgoing|default:0}</strong></div></div>
 <div class="col-sm-4"><div class="sms-center-stat"><span>Failed outgoing</span><strong>{$sms_center_summary.failed|default:0}</strong></div></div>
</div>
<div class="sms-center" style="margin-top:15px">
 <form method="get" action="{Text::url('')}">
  <input type="hidden" name="_route" value="logs/sms-center">
  <div class="row">
   <div class="col-md-5"><label>Search messages</label><input class="form-control" name="q" value="{$sms_center_q|escape}" placeholder="Phone, message text, reseller, device or status"></div>
   <div class="col-md-2"><label>Owner</label><select class="form-control" name="owner"><option value="all" {if $sms_center_owner=='all'}selected{/if}>Admin + Reseller</option><option value="admin" {if $sms_center_owner=='admin'}selected{/if}>Admin</option><option value="reseller" {if $sms_center_owner=='reseller'}selected{/if}>Reseller</option></select></div>
   <div class="col-md-2"><label>Direction</label><select class="form-control" name="direction"><option value="all" {if $sms_center_direction=='all'}selected{/if}>All SMS</option><option value="incoming" {if $sms_center_direction=='incoming'}selected{/if}>Incoming</option><option value="outgoing" {if $sms_center_direction=='outgoing'}selected{/if}>Outgoing</option></select></div>
   <div class="col-md-3"><label>&nbsp;</label><button class="btn btn-primary btn-block" type="submit"><i class="fa fa-search"></i> Search</button></div>
  </div>
 </form>
 <hr>
 <div class="clearfix" style="margin-bottom:10px"><span class="text-muted">{$sms_center_total} matching messages · Page {$sms_center_page} of {$sms_center_pages}</span><a class="btn btn-default btn-xs pull-right" href="{Text::url('logs/sms-audit')}">SMS Audit Log</a></div>
 <div class="table-responsive">
  <table class="table table-bordered table-hover">
   <thead><tr><th>Date &amp; Time</th><th>Direction</th><th>Owner / Device</th><th>Phone / Sender</th><th>Message</th><th>Status</th></tr></thead>
   <tbody>
   {foreach $sms_center_rows as $row}
    <tr>
     <td style="white-space:nowrap">{$row.message_at|default:'—'|escape}</td>
     <td>{if $row.direction=='incoming'}<span class="label label-info">Incoming</span>{else}<span class="label label-primary">Outgoing</span>{/if}</td>
     <td><strong>{if $row.source_type=='reseller'}Reseller: {$row.reseller_name|default:'Unknown'|escape}{else}Admin{/if}</strong><div class="sms-meta">{$row.device_label|default:'Legacy / external'|escape}{if $row.device_id} · {$row.device_id|escape}{/if}</div></td>
     <td>{$row.contact|escape}</td>
     <td class="sms-message"><pre>{$row.body|escape}</pre>{if $row.detail}<div class="sms-meta">{$row.detail|escape}</div>{/if}{if $row.reference_code}<div class="sms-meta">{$row.reference_code|escape}</div>{/if}</td>
     <td>{$row.status|default:'—'|escape}</td>
    </tr>
   {foreachelse}
    <tr><td colspan="6" class="text-center text-muted" style="padding:28px">No SMS messages match these filters.</td></tr>
   {/foreach}
   </tbody>
  </table>
 </div>
 <div class="clearfix">
  {if $sms_center_page>1}<a class="btn btn-default" href="{Text::url('logs/sms-center')}&amp;page={$sms_center_page-1}&amp;owner={$sms_center_owner|escape}&amp;direction={$sms_center_direction|escape}&amp;q={$sms_center_q|escape}"><i class="fa fa-chevron-left"></i> Previous</a>{/if}
  {if $sms_center_page<$sms_center_pages}<a class="btn btn-default pull-right" href="{Text::url('logs/sms-center')}&amp;page={$sms_center_page+1}&amp;owner={$sms_center_owner|escape}&amp;direction={$sms_center_direction|escape}&amp;q={$sms_center_q|escape}">Next <i class="fa fa-chevron-right"></i></a>{/if}
 </div>
</div>
{include file="sections/footer.tpl"}
