{include file="sections/header.tpl"}
<div class="reseller-shell">
<div class="row">
 <div class="col-md-7">
  <div class="box box-primary" id="payment-receiver-accounts"><div class="box-header"><h3 class="box-title"><i class="fa fa-credit-card"></i> Payment Receiver Accounts</h3></div>
   <div class="box-body"><p class="text-muted">এখানে আপনার reseller account-এর প্রতিটি payment gateway-এর receiver number আলাদাভাবে সংরক্ষণ করুন। Admin-এর receiver number থেকে এটি আলাদা।</p>
    {foreach $wallet_gateways as $gateway=>$label}
    <form method="post" action="{Text::url('reseller/settings')}" class="form-horizontal" style="padding:12px 0;border-bottom:1px solid #edf1f5">
     <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="gateway" value="{$gateway|escape}">
     <div class="form-group" style="margin-bottom:8px"><label class="col-sm-4 control-label">{$label|escape}</label><div class="col-sm-6"><input class="form-control" name="receiver_number" value="{foreach $wallet_gateway_configs as $cfg}{if $cfg['gateway']==$gateway}{$cfg['receiver_number']|escape}{/if}{/foreach}" placeholder="Your {$label|escape} account number" required></div><div class="col-sm-2"><button class="btn btn-primary btn-block">Save</button></div></div>
    </form>
    {/foreach}
   </div>
  </div>
 </div>
 <div class="col-md-5">
  <div class="box box-info" id="notification-templates"><div class="box-header"><h3 class="box-title"><i class="fa fa-comments"></i> Notification Templates</h3></div><div class="box-body"><p>SMS এবং WhatsApp message template নিজের মতো করে সেট করুন। Admin-এর default template-এর বদলে আপনার customer-দের জন্য আপনার template ব্যবহার হবে।</p><a class="btn btn-info btn-block" href="{Text::url('reseller/templates')}">Manage Custom SMS &amp; WhatsApp Templates</a></div></div>
  <div class="box box-default" id="sms-gateway-devices">
   <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-mobile"></i> My SMS Gateway Devices &amp; Credentials</h3></div>
   <div class="box-body">
    <p class="text-muted">Here you can see every Android SMS Gateway device assigned to your reseller account. Existing bearer tokens are stored securely as hashes and cannot be viewed again. Rotate a credential to issue a new token.</p>
    {if $reseller_sms_issued_credential}
     <div class="alert alert-success">
      <h4><i class="fa fa-check-circle"></i> New credential issued — copy now</h4>
      <div class="form-group"><label>Device ID</label><input class="form-control" readonly value="{$reseller_sms_issued_credential.device_id|escape}" onclick="this.select()"></div>
      <div class="form-group"><label>Bearer Token</label><input class="form-control" readonly value="{$reseller_sms_issued_credential.token|escape}" onclick="this.select()"></div>
      <small>Paste this token into the JM SMS Gateway Android app. It will not be displayed again.</small>
     </div>
    {/if}
    {if !$reseller_sms_permissions['allow_own_gateway']}<div class="alert alert-warning">Admin has disabled your own SMS gateway device access. {if $reseller_sms_permissions['use_global_gateway']}SMS may use the Admin global gateway fallback when enabled.{else}Ask Admin to enable an SMS gateway for your account.{/if}</div>{/if}
    {if $reseller_sms_devices}
     <div class="row">
      {foreach $reseller_sms_devices as $device}
       <div class="col-md-6">
        <div class="well">
         <h4>{$device['label']|escape}</h4>
         <p><b>Device ID:</b> <code>{$device['device_id']|escape}</code></p>
         <p><b>Credential:</b> <span class="text-success">Configured — secure hash stored</span></p>
         <p><b>Last handshake:</b> {$device['last_seen_at']|default:'Never'|escape}</p>
         <p><b>Status:</b> {if $device['is_enabled']}<span class="label label-success">Enabled</span>{else}<span class="label label-danger">Disabled</span>{/if}</p>
         <form method="post" action="{Text::url('reseller/settings')}">
          <input type="hidden" name="csrf_token" value="{$csrf_token}">
          <input type="hidden" name="rotate_device_id" value="{$device['id']}">
          <button class="btn btn-warning btn-block" type="submit" onclick="return confirm('Rotate this device token? Update the Android app immediately.');"><i class="fa fa-refresh"></i> Rotate Device Credential</button>
         </form>
        </div>
       </div>
      {/foreach}
     </div>
    {else}
     <div class="alert alert-warning"><i class="fa fa-info-circle"></i> No Android SMS Gateway device is assigned to your reseller account. Ask Admin to assign a device from Settings → SMS Gateway Devices.</div>
    {/if}
    <a class="btn btn-default btn-block" href="{Text::url('reseller/sms-queue')}"><i class="fa fa-list"></i> View My SMS Queue</a>
    <a class="btn btn-default btn-block" href="{Text::url('reseller/sms-history')}"><i class="fa fa-history"></i> SMS History &amp; Delivery Status</a>
    <form method="post" action="{Text::url('reseller/sms-test')}" style="margin-top:10px"><input type="hidden" name="csrf_token" value="{$csrf_token}"><button class="btn btn-info btn-block" type="submit">Send Test SMS to My Registered Mobile</button><small class="text-muted">Only available when Admin enables test SMS for your account.</small></form>
   </div>
  </div>
 </div>
</div>
</div>
{include file="sections/footer.tpl"}
