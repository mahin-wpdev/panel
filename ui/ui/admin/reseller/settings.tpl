{include file="sections/header.tpl"}
{assign var="base_settings_url" value=Text::url('reseller/settings')}
<style>{literal}
.reseller-settings-wrap{display:flex;gap:20px;align-items:flex-start}.reseller-settings-nav{width:225px;flex:0 0 225px;background:#fff;border:1px solid #e8edf3;border-radius:12px;padding:10px}.reseller-settings-nav a{display:flex;align-items:center;gap:10px;padding:11px 12px;margin:2px 0;border-radius:8px;color:#536174;text-decoration:none}.reseller-settings-nav a.active{background:#eef4ff;color:#2458a6;font-weight:600}.reseller-settings-content{min-width:0;flex:1}.reseller-settings-card{background:#fff;border:1px solid #e8edf3;border-radius:12px;margin-bottom:16px;overflow:hidden}.reseller-settings-card .card-head{padding:17px 20px;border-bottom:1px solid #edf1f5;font-weight:700}.reseller-settings-card .card-body{padding:20px}.reseller-settings-muted{color:#78869a;font-size:13px}.reseller-settings-nav .fa{width:18px;text-align:center}@media(max-width:767px){.reseller-settings-wrap{display:block}.reseller-settings-nav{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));margin-bottom:15px}.reseller-settings-nav a{font-size:12px;padding:9px 7px}.reseller-settings-card .card-body{padding:14px}}
{/literal}</style>
<div class="reseller-settings-wrap">
 <nav class="reseller-settings-nav">
  {foreach $settings_sections as $key=>$label}
   {if $settings_policies[$key] neq 'disabled'}
    <a class="{if $settings_section eq $key}active{/if}" href="{Text::url('reseller/settings&section=')}{$key}"><i class="fa {if $key eq 'profile'}fa-user{elseif $key eq 'payment'}fa-credit-card{elseif $key eq 'sms_gateway'}fa-mobile{elseif $key eq 'notifications'}fa-bell{elseif $key eq 'customer_defaults'}fa-users{elseif $key eq 'security'}fa-shield{else}fa-history{/if}"></i>{$label|escape}{if $settings_policies[$key] eq 'read_only'} <small>(Read only)</small>{/if}</a>
   {/if}
  {/foreach}
 </nav>
 <main class="reseller-settings-content">
  <div class="reseller-settings-card">
   <div class="card-head">{if $settings_section eq 'profile'}<i class="fa fa-user"></i> Profile Settings{elseif $settings_section eq 'payment'}<i class="fa fa-credit-card"></i> Payment Receiver Accounts{elseif $settings_section eq 'sms_gateway'}<i class="fa fa-mobile"></i> SMS Gateway Devices{elseif $settings_section eq 'notifications'}<i class="fa fa-bell"></i> Notification Templates{elseif $settings_section eq 'customer_defaults'}<i class="fa fa-users"></i> Customer Defaults{elseif $settings_section eq 'security'}<i class="fa fa-shield"></i> Security Settings{else}<i class="fa fa-history"></i> Settings Activity Log{/if}</div>
   <div class="card-body">
    {if $settings_section eq 'profile'}
     <p class="reseller-settings-muted">Update your business contact details. Reseller code, account status, wallet limits and package permissions remain controlled by Admin.</p>
     <form method="post" action="{Text::url('reseller/settings&section=profile')}">
      <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="profile">
      <div class="form-group"><label>Display / Business Name</label><input class="form-control" name="name" maxlength="45" value="{$profile['name']|escape}" required></div>
      <div class="form-group"><label>Mobile Number</label><input class="form-control" name="mobile" maxlength="32" value="{$profile['mobile']|escape}"></div>
      <div class="form-group"><label>Email Address</label><input class="form-control" type="email" name="email" maxlength="128" value="{$profile['email']|escape}"></div>
      {if $settings_policies['profile'] eq 'enabled'}<button class="btn btn-primary"><i class="fa fa-save"></i> Save Profile</button>{else}<span class="label label-default">Read only by Admin</span>{/if}
     </form>
    {elseif $settings_section eq 'payment'}
     <p class="reseller-settings-muted">Each receiver belongs only to your reseller account. Disabling a gateway prevents new payment intents from using it; existing payment records are retained.</p>
     {foreach $wallet_gateways as $gateway=>$label}
      {assign var="receiver" value=""}{assign var="gateway_enabled" value=0}
      {foreach $wallet_gateway_configs as $cfg}{if $cfg['gateway'] eq $gateway}{assign var="receiver" value=$cfg['receiver_number']}{assign var="gateway_enabled" value=$cfg['is_enabled']}{/if}{/foreach}
      <form method="post" action="{Text::url('reseller/settings&section=payment')}" style="padding:14px 0;border-bottom:1px solid #edf1f5">
       <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="gateway" value="{$gateway|escape}">
       <div class="row"><div class="col-sm-3"><label>{$label|escape}</label><div><small class="text-muted">{if $gateway_enabled}Enabled{else}Disabled{/if}</small></div></div>
        <div class="col-sm-6"><input class="form-control" name="receiver_number" value="{$receiver|escape}" placeholder="Receiver number" {if $settings_policies['payment'] eq 'enabled'}{else}readonly{/if}></div>
        <div class="col-sm-3"><select class="form-control" name="is_enabled" {if $settings_policies['payment'] neq 'enabled'}disabled{/if}><option value="1" {if $gateway_enabled}selected{/if}>Enabled</option><option value="0" {if !$gateway_enabled}selected{/if}>Disabled</option></select></div>
       </div>
       {if $settings_policies['payment'] eq 'enabled'}<div class="text-right" style="margin-top:8px"><button class="btn btn-primary btn-sm">Save {$label|escape}</button></div>{/if}
      </form>
     {/foreach}
    {elseif $settings_section eq 'sms_gateway'}
     <p class="reseller-settings-muted">Only devices assigned to your reseller account are shown. Credentials are stored as hashes and newly rotated tokens are displayed once.</p>
     {if $reseller_sms_issued_credential}<div class="alert alert-success"><b>New device token — copy it now:</b><p><code>{$reseller_sms_issued_credential['token']|escape}</code></p><small>Device: {$reseller_sms_issued_credential['device_id']|escape}</small></div>{/if}
     {foreach $reseller_sms_devices as $device}
      <div class="well well-sm"><div class="row"><div class="col-sm-8"><b>{$device['label']|default:$device['device_id']|escape}</b><br><small class="text-muted">{$device['device_id']|escape} · Last seen: {$device['last_seen_at']|default:'Never'} · {$device['connection_status']|escape}</small></div><div class="col-sm-4 text-right">{if $device['is_enabled']}<span class="label label-success">Enabled</span>{else}<span class="label label-default">Disabled</span>{/if} <span class="label label-{if $device['connection_status'] eq 'Connected'}success{else}default{/if}">{$device['connection_status']|escape}</span></div></div>
       {if $settings_policies['sms_gateway'] eq 'enabled'}<div style="margin-top:10px"><form method="post" action="{Text::url('reseller/settings&section=sms_gateway')}" style="display:inline-block"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="device_id" value="{$device['id']}"><input type="hidden" name="device_action" value="{if $device['is_enabled']}disable{else}enable{/if}"><button class="btn btn-default btn-xs">{if $device['is_enabled']}Disable Device{else}Enable Device{/if}</button></form> <form method="post" action="{Text::url('reseller/settings&section=sms_gateway')}" style="display:inline-block"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="rotate_device_id" value="{$device['id']}"><button class="btn btn-warning btn-xs" onclick="return confirm('Rotate this device token? The old token will stop working immediately.')"><i class="fa fa-refresh"></i> Rotate Credential</button></form></div>{/if}
      </div>
     {foreachelse}<p class="text-muted">No SMS Gateway Device is assigned to your reseller account.</p>{/foreach}
     {if $settings_policies['sms_gateway'] eq 'enabled'}
      <form method="post" action="{Text::url('reseller/settings&section=sms_gateway')}" class="well well-sm" style="margin-top:14px"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="test_sms"><label>Send a test SMS</label><div class="input-group"><input class="form-control" name="test_phone" placeholder="+8801XXXXXXXXX" required><span class="input-group-btn"><button class="btn btn-primary">Test SMS</button></span></div><small class="text-muted">This sends one real SMS through your assigned reseller gateway device.</small></form>
     {/if}
     <p><a href="{Text::url('reseller/sms-queue')}">View SMS Queue &amp; Delivery Status</a> &nbsp;·&nbsp; <a href="{Text::url('reseller/sms-history')}">View SMS History</a></p>
    {elseif $settings_section eq 'notifications'}
     <p class="reseller-settings-muted">Manage your customer SMS, WhatsApp and Email messages. Templates override Admin defaults only for your own customers.</p>
     <a class="btn btn-primary" href="{Text::url('reseller/templates')}"><i class="fa fa-edit"></i> Manage Notification Templates</a>
    {elseif $settings_section eq 'customer_defaults'}
     <p class="reseller-settings-muted">These values are suggested defaults only. Admin-assigned packages and router permissions remain unchanged.</p>
     <form method="post" action="{Text::url('reseller/settings&section=customer_defaults')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="customer_defaults">
      <div class="form-group"><label>Default Service Type</label><select class="form-control" name="default_service_type">{foreach ['PPPoE','Hotspot','Others'] as $type}<option value="{$type}" {if $customer_defaults['default_service_type'] eq $type}selected{/if}>{$type}</option>{/foreach}</select></div>
      <div class="form-group"><label>Preferred Gateway for Customer Payments</label><select class="form-control" name="default_gateway"><option value="">No default</option>{foreach $wallet_gateways as $gateway=>$label}<option value="{$gateway}" {if $customer_defaults['default_gateway'] eq $gateway}selected{/if}>{$label|escape}</option>{/foreach}</select></div>
      <div class="checkbox"><label><input type="checkbox" name="welcome_sms" value="1" {if $customer_defaults['welcome_sms']}checked{/if}> Welcome SMS enabled by default</label></div>
      <div class="checkbox"><label><input type="checkbox" name="welcome_whatsapp" value="1" {if $customer_defaults['welcome_whatsapp']}checked{/if}> Welcome WhatsApp enabled by default</label></div>
      <div class="checkbox"><label><input type="checkbox" name="welcome_email" value="1" {if $customer_defaults['welcome_email']}checked{/if}> Welcome Email enabled by default</label></div>
      <div class="checkbox"><label><input type="checkbox" name="expiry_reminder" value="1" {if $customer_defaults['expiry_reminder']}checked{/if}> Expiry reminders enabled by default</label></div>
      {if $settings_policies['customer_defaults'] eq 'enabled'}<button class="btn btn-primary"><i class="fa fa-save"></i> Save Defaults</button>{else}<span class="label label-default">Read only by Admin</span>{/if}
     </form>
    {elseif $settings_section eq 'security'}
     <div class="well well-sm">
      <h4><i class="fa fa-shield"></i> Two-Factor Authentication</h4>
      <p>Status: {if $two_factor_enabled}<span class="label label-success">Enabled</span>{else}<span class="label label-default">Disabled</span>{/if}
      {if $two_factor_policy eq 'required'} <span class="label label-warning">Required by Admin</span>{elseif $two_factor_policy eq 'disabled'} <span class="label label-default">Managed by Admin</span>{else}<span class="text-muted">Optional</span>{/if}</p>
      {if $two_factor_enabled}
       {if $two_factor_policy neq 'required'}
        <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_disable">
         <div class="form-group"><label>Current Password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
         <div class="form-group"><label>Current Authenticator Code</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div>
         <button class="btn btn-danger btn-sm">Disable 2FA</button>
        </form>
       {else}<p class="text-muted">Admin has required 2FA. Only Admin can remove this requirement.</p>{/if}
      {elseif $two_factor_policy eq 'disabled'}
       <p class="text-muted">Admin has disabled reseller-managed 2FA.</p>
      {elseif $two_factor_setup_secret}
       <p>In your authenticator app, add an account using this secret:</p><p><code>{$two_factor_setup_secret|escape}</code></p>
       <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_confirm">
        <div class="form-group"><label>6-digit authenticator code</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-success btn-sm">Verify &amp; Enable 2FA</button>
       </form>
      {else}
       <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_begin">
        <div class="form-group"><label>Current Password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password" required></div><button class="btn btn-primary btn-sm">Set Up 2FA</button>
       </form>
      {/if}
     </div>
     <p class="reseller-settings-muted">Change your Agent account password. Your current password is required. Password values are never stored in the Settings Audit Log.</p>
     <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="security">
      <div class="form-group"><label>Current Password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
      <div class="form-group"><label>New Password</label><input class="form-control" type="password" name="new_password" minlength="6" autocomplete="new-password" required></div>
      <div class="form-group"><label>Confirm New Password</label><input class="form-control" type="password" name="confirm_password" minlength="6" autocomplete="new-password" required></div>
      {if $settings_policies['security'] eq 'enabled'}<button class="btn btn-primary"><i class="fa fa-key"></i> Change Password</button>{else}<span class="label label-default">Read only by Admin</span>{/if}
     </form>
    {else}
     <p class="reseller-settings-muted">Recent changes to your Reseller Settings. Secret values and credentials are never written to this log.</p>
     <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Date</th><th>Section</th><th>Action</th><th>Actor</th><th>Changes</th></tr></thead><tbody>
      {foreach $settings_audit as $log}<tr><td>{$log['created_at']|escape}</td><td>{$log['section_key']|escape}</td><td>{$log['action']|escape}</td><td>{$log['actor_role']|escape} #{$log['actor_user_id']}</td><td><small>{if $log['before_data']}Before: {$log['before_data']|escape}<br>{/if}{if $log['after_data']}After: {$log['after_data']|escape}{/if}</small></td></tr>{foreachelse}<tr><td colspan="5" class="text-center text-muted">No settings changes recorded yet.</td></tr>{/foreach}
     </tbody></table></div>
    {/if}
   </div>
  </div>
 </main>
</div>
{include file="sections/footer.tpl"}
