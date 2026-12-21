{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header"><h3 class="box-title">Notification Approval & Delivery Logs</h3></div>
 <div class="box-body">
  <h4>Pending Admin Approval <span class="label label-warning">{$notification_pending|@count}</span></h4>
  <p class="text-muted">Admin-originated manual wallet and expiry notifications are held here. No SMS or WhatsApp is submitted until approval.</p>
  {foreach $notification_pending as $n}
   <div class="panel panel-warning">
    <div class="panel-heading"><b>{$n.event_type|escape}</b> · {$n.channel|escape} · {$n.username|default:'Customer'|escape} · {$n.recipient|escape} <span class="pull-right">#{$n.id}</span></div>
    <div class="panel-body">
     <pre style="white-space:pre-wrap;background:transparent;border:0;padding:0">{$n.message_content|escape}</pre>
     <small class="text-muted">Created: {$n.created_at} · Owner reseller ID: {$n.reseller_id|default:'Admin'}</small>
     <form method="post" action="{Text::url('reseller/notification-approvals')}" style="display:inline-block;margin:8px 8px 0 0">
      <input type="hidden" name="csrf_token" value="{$notification_csrf}">
      <input type="hidden" name="notification_id" value="{$n.id}">
      <input type="hidden" name="notification_action" value="approve">
      <button class="btn btn-success btn-sm" onclick="return confirm('Approve and submit this message to the configured gateway?')">Approve & Send</button>
     </form>
     <form method="post" action="{Text::url('reseller/notification-approvals')}" style="display:inline-block;margin-top:8px">
      <input type="hidden" name="csrf_token" value="{$notification_csrf}">
      <input type="hidden" name="notification_id" value="{$n.id}">
      <input type="hidden" name="notification_action" value="reject">
      <button class="btn btn-default btn-sm" onclick="return confirm('Reject this notification?')">Reject</button>
     </form>
    </div>
   </div>
  {foreachelse}<div class="alert alert-success">No notifications are waiting for approval.</div>{/foreach}
  {foreach $reseller_notification_pending as $n}
   <div class="panel panel-warning">
    <div class="panel-heading"><b>Reseller wallet: {$n.event_type|escape}</b> · {$n.channels|escape} · {$n.reseller_name|escape} · {$n.recipient|escape} <span class="pull-right">#{$n.id}</span></div>
    <div class="panel-body"><pre style="white-space:pre-wrap;background:transparent;border:0;padding:0">{$n.message|escape}</pre>
     <form method="post" action="{Text::url('reseller/notification-approvals')}" style="display:inline-block"><input type="hidden" name="csrf_token" value="{$notification_csrf}"><input type="hidden" name="notification_id" value="{$n.id}"><input type="hidden" name="notification_kind" value="reseller"><input type="hidden" name="notification_action" value="approve"><button class="btn btn-success btn-sm" onclick="return confirm('Approve and send this reseller notification?')">Approve & Send</button></form>
     <form method="post" action="{Text::url('reseller/notification-approvals')}" style="display:inline-block"><input type="hidden" name="csrf_token" value="{$notification_csrf}"><input type="hidden" name="notification_id" value="{$n.id}"><input type="hidden" name="notification_kind" value="reseller"><input type="hidden" name="notification_action" value="reject"><button class="btn btn-default btn-sm">Reject</button></form>
    </div>
   </div>
  {/foreach}
  <hr>
  <h4>Recent Delivery Log</h4>
  <div class="table-responsive"><table class="table table-striped table-condensed">
   <thead><tr><th>ID</th><th>Time</th><th>Customer</th><th>Event</th><th>Channel</th><th>Recipient</th><th>Status</th><th>Gateway response</th></tr></thead>
   <tbody>{foreach $notification_logs as $n}<tr><td>{$n.id}</td><td>{$n.created_at}</td><td>{$n.username|default:'-'|escape}</td><td>{$n.event_type|escape}</td><td>{$n.channel|escape}</td><td>{$n.recipient|escape}</td><td><span class="label label-{if $n.status eq 'sent' || $n.status eq 'submitted'}success{elseif $n.status eq 'failed' || $n.status eq 'rejected'}danger{elseif $n.status eq 'pending_approval'}warning{else}default{/if}">{$n.effective_status|default:$n.status|escape}</span></td><td style="max-width:260px;white-space:normal">{$n.effective_result|default:$n.gateway_result|default:'-'|escape}</td></tr>{foreachelse}<tr><td colspan="8" class="text-center text-muted">No delivery history yet.</td></tr>{/foreach}</tbody>
  </table></div>
  <hr><h4>Reseller Notification Delivery Log</h4>
  <div class="table-responsive"><table class="table table-striped table-condensed"><thead><tr><th>ID</th><th>Time</th><th>Reseller</th><th>Event</th><th>Channel</th><th>Status</th><th>Result</th></tr></thead><tbody>
  {foreach $reseller_notification_logs as $n}<tr><td>{$n.id}</td><td>{$n.created_at}</td><td>{$n.reseller_name|escape}</td><td>{$n.event_type|default:'-'|escape}</td><td>{$n.channels|escape}</td><td>{$n.sms_status|escape} / {$n.whatsapp_status|escape}</td><td>{$n.sms_result|default:$n.whatsapp_result|default:'-'|escape}</td></tr>{foreachelse}<tr><td colspan="7" class="text-center text-muted">No reseller notification history.</td></tr>{/foreach}
  </tbody></table></div>
 </div>
</div>
{include file="sections/footer.tpl"}
