{include file="sections/header.tpl"}
<div class="box box-primary">
  <div class="box-header with-border">
    <h3 class="box-title"><i class="fa fa-envelope"></i> SMS History</h3>
    <div class="box-tools"><span class="text-muted">Latest 250 records</span></div>
  </div>
  <div class="box-body">
    <form method="get" class="form-inline" style="margin-bottom:15px">
      <input type="hidden" name="_route" value="reseller/sms-history">
      <div class="form-group"><input class="form-control" name="q" value="{$sms_search|escape}" placeholder="Search number, message or error"></div>
      <div class="form-group"><select class="form-control" name="status"><option value="">All statuses</option>{foreach ['sent','success','queued','failed','error','pending'] as $st}<option value="{$st}" {if $sms_status eq $st}selected{/if}>{$st|capitalize}</option>{/foreach}</select></div>
      <button class="btn btn-primary">Filter</button> <a class="btn btn-default" href="{Text::url('reseller/sms-history')}">Reset</a>
    </form>
    <div class="table-responsive">
      <table class="table table-bordered table-striped">
        <thead><tr><th>Date</th>{if !$is_reseller_view}<th>Owner</th>{/if}<th>Recipient</th><th>Status</th><th>Message</th><th>Error</th></tr></thead>
        <tbody>
        {foreach $sms_logs as $log}
          <tr>
            <td>{$log['sent_at']|escape}</td>
            {if !$is_reseller_view}<td>{if $log['source_type'] eq 'reseller'}Reseller #{$log['reseller_id']}{else}Admin{/if}</td>{/if}
            <td>{$log['recipient']|escape}</td>
            <td><span class="label {if in_array(strtolower($log['status']),['sent','success'])}label-success{elseif in_array(strtolower($log['status']),['failed','error'])}label-danger{else}label-warning{/if}">{$log['status']|escape}</span></td>
            <td style="max-width:420px;white-space:pre-wrap">{$log['message_content']|escape}</td>
            <td>{$log['error_message']|default:'-'|escape}</td>
          </tr>
        {foreachelse}
          <tr><td colspan="{if $is_reseller_view}5{else}6{/if}" class="text-center text-muted">No SMS history found.</td></tr>
        {/foreach}
        </tbody>
      </table>
    </div>
    <p class="text-muted">Reseller accounts can only see their own SMS records. Admin accounts can see all owners' SMS records.</p>
  </div>
</div>
{include file="sections/footer.tpl"}
