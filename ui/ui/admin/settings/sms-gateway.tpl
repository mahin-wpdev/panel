{include file="sections/header.tpl"}
<style>
{literal}
.sms-hub{background:#fff;border:1px solid #e7ebf0;border-radius:12px;padding:20px;margin-bottom:18px;box-shadow:0 2px 8px rgba(15,23,42,.035)}
.sms-hub h2{font-size:21px;font-weight:650;margin:0 0 6px;color:#172033}.sms-hub p{color:#64748b;margin:0}
.sms-panel{border:1px solid #e7ebf0;border-radius:11px;box-shadow:none;margin-bottom:16px}.sms-panel>.box-header{border-bottom:1px solid #edf0f4;padding:14px 17px}.sms-panel>.box-body{padding:17px}.sms-stat{border:1px solid #e7ebf0;border-radius:10px;padding:16px;background:#fff}.sms-stat strong{display:block;font-size:24px;color:#172033}.sms-stat span{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
{/literal}
</style>
<div class="sms-hub">
 <h2><i class="fa fa-mobile"></i> JM SMS Gateway</h2><p>Manage Android devices, delivery access and gateway integration from one place.</p>

</div>
{if $sms_gateway_section=='overview'}
<div class="row"><div class="col-sm-4"><div class="sms-stat"><span>Online devices</span><strong>{$sms_gateway_online_count}</strong></div></div><div class="col-sm-4"><div class="sms-stat"><span>Offline devices</span><strong>{$sms_gateway_offline_count}</strong></div></div><div class="col-sm-4"><div class="sms-stat"><span>Disabled devices</span><strong>{$sms_gateway_disabled_count}</strong></div></div></div>
<div class="sms-panel box"><div class="box-body"><h4>Gateway overview</h4><p class="text-muted">Register Android devices, configure global access, assign reseller permissions, or copy the API URL into the JM SMS Gateway app.</p><p style="margin-top:14px"><a class="btn btn-primary" href="{Text::url('settings/sms-gateway')}&amp;section=devices">Manage devices</a> <a class="btn btn-default" href="{Text::url('settings/sms-gateway')}&amp;section=api">View API setup</a></p></div></div>
{/if}
{if $sms_gateway_section=='api'}
                <div class="box box-info">
                    <div class="box-header with-border"><h4 class="box-title"><i class="fa fa-link"></i> JM SMS Gateway API URL</h4></div>
                    <div class="box-body">
                        <div class="form-group">
                            <label for="jm-sms-api-base-url">API Base URL (enter this in the Android app)</label>
                            <input id="jm-sms-api-base-url" class="form-control" type="url" readonly value="{$sms_gateway_api_base_url|escape}" onclick="this.select()">
                            <p class="help-block">Click the field to select the complete URL. Use this base URL in JM SMS Gateway → Settings → API URL. Do not append an endpoint path.</p>
                        </div>
                        <div class="row">
                            <div class="col-sm-6"><strong>Handshake</strong><br><code>{$sms_gateway_api_base_url|escape}/handshake?device_id=DEVICE_ID</code></div>
                            <div class="col-sm-6"><strong>Incoming SMS</strong><br><code>{$sms_gateway_api_base_url|escape}/incoming</code></div>
                            <div class="col-sm-6" style="margin-top:10px"><strong>Outgoing SMS queue</strong><br><code>{$sms_gateway_api_base_url|escape}/outbox?device_id=DEVICE_ID&amp;limit=20</code></div>
                            <div class="col-sm-6" style="margin-top:10px"><strong>Delivery status</strong><br><code>{$sms_gateway_api_base_url|escape}/outbox/ID/status</code></div>
                        </div>
                    </div>
                </div>
{/if}
{if $sms_gateway_section=='devices' && $sms_gateway_issued_credential}
                    <div class="alert alert-success">
                        <h4><i class="fa fa-check-circle"></i> New device credential issued</h4>
                        <p>Copy this token now and enter it in the JM SMS Gateway Android app. For security, the bearer token is displayed only once.</p>
                        <div class="form-group"><label>Device ID</label><input class="form-control" readonly value="{$sms_gateway_issued_credential.device_id|escape}" onclick="this.select()"></div>
                        <div class="form-group"><label>Bearer Token</label><input class="form-control" readonly value="{$sms_gateway_issued_credential.token|escape}" onclick="this.select()"></div>
                    </div>
                {/if}
{if $sms_gateway_section=='devices' || $sms_gateway_section=='policies'}
                <form method="post" action="{Text::url('settings/sms-gateway-post')}" class="form-horizontal">
                    <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="sms_gateway_return_section" value="{$sms_gateway_section}">
{if $sms_gateway_section=='policies'}
                    <div class="box sms-panel box-info">
                        <div class="box-header with-border"><h4 class="box-title">Handshake Interval</h4></div>
                        <div class="box-body">
                            <div class="form-group"><label class="col-sm-3 control-label">App heartbeat</label><div class="col-sm-5"><select class="form-control" name="sms_gateway_heartbeat_minutes">{foreach $sms_gateway_heartbeat_options as $minutes}<option value="{$minutes}" {if $minutes==$_c['sms_gateway_heartbeat_minutes']}selected{/if}>{$minutes} minute(s)</option>{/foreach}</select></div><div class="col-sm-4"><p class="help-block">The app checks in and fetches pending SMS at this interval. Changes apply on its next handshake.</p></div></div>
                            <button class="btn btn-primary" type="submit" name="save_sms_gateway_heartbeat" value="1">Save Handshake Interval</button>
                        </div>
                    </div>
{/if}
{if $sms_gateway_section=='devices'}
                    <div class="box sms-panel box-success">
                        <div class="box-header with-border"><h4 class="box-title">Register New Device</h4></div>
                        <div class="box-body">
                            <div class="row"><div class="col-md-5">{if $admin_android_device_name_enabled}<label>Device name</label><input class="form-control" name="new_sms_device_label" maxlength="120" placeholder="e.g. Office SIM Gateway">{else}<label>Device name</label><input class="form-control" value="JM SMS Gateway" disabled><small class="text-muted">Device naming is disabled by Admin.</small>{/if}</div><div class="col-md-5"><label>Device ID (optional)</label><input class="form-control" name="new_sms_device_id" placeholder="Auto-generate if blank"></div><div class="col-md-2"><label>&nbsp;</label><button class="btn btn-success btn-block" type="submit" name="create_sms_device_credential" value="1">Create Device</button></div></div>
                            <p class="help-block">A new device is assigned to Admin by default. You can assign it to a reseller below.</p>
                        </div>
                    </div>
                    <div class="box box-default">
                        <div class="box-header with-border"><h4 class="box-title">All Registered Devices &amp; Live Status</h4></div>
                        <div class="box-body">
                            <p class="help-block">
                                <span class="label label-success">Online: {$sms_gateway_online_count}</span>
                                <span class="label label-danger">Offline: {$sms_gateway_offline_count}</span>
                                <span class="label label-default">Disabled: {$sms_gateway_disabled_count}</span>
                                &nbsp; Status uses the last authenticated app heartbeat. A device is Online for up to {$sms_gateway_status_window_minutes} minutes after its last heartbeat.
                            </p>
                            {if $sms_gateway_devices}
                                {foreach $sms_gateway_devices as $device}
                                    <div class="well well-sm">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <strong>{$device['label']|escape}</strong><br>
                                                <code>{$device['device_id']|escape}</code><br>
                                                <span class="label label-{$device['status_class']|escape}">{$device['status_label']|escape}</span>
                                                <small>Last heartbeat: {$device['last_seen_at']|default:'Never'|escape}</small><br>
                                                <small>App version: {$device['app_version']|default:'Unknown'|escape} (code {$device['app_version_code']|default:'—'|escape}) · Reported: {$device['app_version_seen_at']|default:'Never'|escape}</small><br>
                                                <small>Queued: {$device['pending_outgoing']} · Failed: {$device['failed_outgoing']} · Incoming: {$device['incoming_count']}</small><br>
                                                <span class="text-muted">Credential hash stored</span>
                                            </div>
                                            <div class="col-md-5">{if $admin_android_device_name_enabled}<label>Device name</label><input class="form-control" name="sms_device_label[{$device['id']}]" value="{$device['label']|escape}" maxlength="120">{else}<label>Device name</label><input class="form-control" value="{$device['label']|escape}" disabled><small class="text-muted">Name editing is disabled by Admin.</small>{/if}<label style="margin-top:8px">Device owner</label><select class="form-control" name="sms_device_owner[{$device['id']}]"><option value="admin" {if $device['owner_type']=='admin'}selected{/if}>Admin</option>{foreach $sms_gateway_resellers as $reseller}<option value="reseller:{$reseller['id']}" {if $device['owner_type']=='reseller' && $device['reseller_id']==$reseller['id']}selected{/if}>Reseller: {$reseller['name']|escape}</option>{/foreach}</select><label class="text-warning" style="margin-top:8px"><input type="checkbox" name="reset_sms_device_installation[{$device['id']}]" value="1"> Reset installation binding (only when moving/reinstalling device)</label></div>
                                            <div class="col-md-3"><label>&nbsp;</label><button class="btn btn-warning btn-block" type="submit" name="rotate_sms_device_credential" value="{$device['id']}" onclick="return confirm('Rotate this device token? The Android app must be updated immediately.');"><i class="fa fa-refresh"></i> Rotate Credential</button><button class="btn btn-danger btn-block" style="margin-top:8px" type="submit" name="remove_sms_device" value="{$device['id']}" onclick="return confirm('Remove this device? Its token will be revoked immediately. Historical SMS and payment audit records will be retained. Devices with queued SMS or unresolved payment reviews cannot be removed.');"><i class="fa fa-trash"></i> Remove Device</button></div>
                                        </div>
                                    </div>
                                {/foreach}
                                {if $admin_android_device_name_enabled}<button class="btn btn-info btn-block" type="submit" name="save_sms_device_names" value="1">Save Device Names</button>{/if}<button class="btn btn-primary btn-block" type="submit" name="save_sms_device_owners" value="1">Save Device Ownership</button>
                            {else}<div class="alert alert-info">No Android SMS gateway devices registered yet. Create your first device above.</div>{/if}
                        </div>
                    </div>
{/if}
                </form>
{/if}

{if $sms_gateway_section=='policies'}
<div class="box sms-panel box-warning">
 <div class="box-header with-border"><h4 class="box-title">Global SMS Gateway Policy</h4></div>
 <form method="post" action="{Text::url('settings/sms-gateway-post')}">
  <div class="box-body">
   <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="sms_gateway_return_section" value="policies">
   <input type="hidden" name="sms_gateway_global_enabled" value="0"><div class="checkbox"><label><input type="checkbox" name="sms_gateway_global_enabled" value="1" {if $sms_global_enabled}checked{/if}> Enable global SMS sending</label></div>
   <input type="hidden" name="sms_gateway_allow_reseller_global" value="0"><div class="checkbox"><label><input type="checkbox" name="sms_gateway_allow_reseller_global" value="1" {if $sms_global_reseller_access}checked{/if}> Allow approved resellers to use the Admin-owned global gateway as fallback</label></div>
   <p class="help-block">When global SMS sending is disabled, neither Admin nor Resellers can send SMS. Resellers never receive Admin gateway credentials.</p>
  </div>
  <div class="box-footer"><button class="btn btn-warning" type="submit" name="save_sms_global_controls" value="1">Save Global SMS Policy</button></div>
 </form>
</div>
{/if}

{if $sms_gateway_section=='resellers'}
<div class="box sms-panel box-info">
 <div class="box-header with-border"><h4 class="box-title">Reseller SMS Gateway &amp; Template Permissions</h4></div>
 <div class="box-body">
  <form method="get" action="{Text::url('')}"><input type="hidden" name="_route" value="settings/sms-gateway"><input type="hidden" name="section" value="resellers"><div class="row"><div class="col-md-6"><label>Select reseller</label><select class="form-control" name="reseller_id" required><option value="">Choose reseller</option>{foreach $sms_permission_resellers as $r}<option value="{$r['id']}" {if $sms_permission_reseller_id==$r['id']}selected{/if}>{$r['name']|escape} ({$r['reseller_code']|escape})</option>{/foreach}</select></div><div class="col-md-2"><label>&nbsp;</label><button class="btn btn-info btn-block">Load</button></div></div></form>
  {if $sms_permission_reseller}
  <hr>
  <form method="post" action="{Text::url('settings/sms-gateway-post')}">
   <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="sms_gateway_return_section" value="resellers"><input type="hidden" name="reseller_id" value="{$sms_permission_reseller_id}">
   <h4>{$sms_permission_reseller['name']|escape}</h4>
   <input type="hidden" name="allow_own_gateway" value="0"><div class="checkbox"><label><input type="checkbox" name="allow_own_gateway" value="1" {if $sms_reseller_permissions['allow_own_gateway']}checked{/if}> Allow this reseller's own Android SMS gateway device</label></div>
   <input type="hidden" name="use_global_gateway" value="0"><div class="checkbox"><label><input type="checkbox" name="use_global_gateway" value="1" {if $sms_reseller_permissions['use_global_gateway']}checked{/if}> Allow Admin-owned global gateway fallback</label></div>
   <input type="hidden" name="allow_test_sms" value="0"><div class="checkbox"><label><input type="checkbox" name="allow_test_sms" value="1" {if $sms_reseller_permissions['allow_test_sms']}checked{/if}> Allow reseller test SMS to its registered mobile number</label></div>
   <h4>Allowed customer notification templates</h4>
   <div class="row">{foreach $sms_template_keys as $key=>$label}<div class="col-md-6"><div class="checkbox"><label><input type="hidden" name="template_permissions[{$key}]" value="0"><input type="checkbox" name="template_permissions[{$key}]" value="1" {if $sms_template_permissions[$key]}checked{/if}> {$label|escape} <code>{$key|escape}</code></label></div></div>{/foreach}</div>
   <button class="btn btn-primary" type="submit" name="save_sms_reseller_controls" value="1">Save Reseller SMS Permissions</button>
  </form>
  {/if}
 </div>
</div>
{/if}

{if $sms_gateway_section=='diagnostics'}
<div class="box sms-panel box-info">
 <div class="box-header with-border"><h4 class="box-title">Admin: Test a Reseller SIM</h4></div>
 <form method="post" action="{Text::url('settings/sms-gateway-post')}">
  <div class="box-body">
   <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="sms_gateway_return_section" value="diagnostics">
   <div class="row"><div class="col-md-5"><label>Reseller</label><select class="form-control" name="test_reseller_id" required><option value="">Select reseller</option>{foreach $sms_gateway_resellers as $r}<option value="{$r['id']}">{$r['name']|escape} ({$r['reseller_code']|escape}) · {$r['sms_device_status']|escape} — {$r['sms_device_label']|escape}</option>{/foreach}</select></div>
   <div class="col-md-5"><label>Test phone number</label><input class="form-control" name="test_reseller_phone" required maxlength="24" placeholder="01XXXXXXXXX"></div><div class="col-md-2"><label>&nbsp;</label><button class="btn btn-info btn-block" type="submit" name="send_reseller_sms_test" value="1">Test Reseller SIM</button></div></div>
   <p class="help-block">Uses only the selected reseller's own enabled, recently-online SIM. Test SMS permission and gateway permissions must be enabled by Admin.</p>
  </div>
 </form>
</div>
<div class="box sms-panel box-default">
 <div class="box-header with-border"><h4 class="box-title">Send Test SMS</h4></div>
 <form method="post" action="{Text::url('settings/sms-gateway-post')}">
  <div class="box-body"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="sms_gateway_return_section" value="diagnostics"><div class="form-group"><label>Test phone number</label><input class="form-control" name="test_sms_phone" required maxlength="24" placeholder="01XXXXXXXXX"></div><p class="help-block">Sends one test message through the Admin-owned gateway. Credentials are never shown here after initial issuance.</p></div>
  <div class="box-footer"><button class="btn btn-default" type="submit" name="send_sms_test" value="1">Send Test SMS</button></div>
 </form>
<p><a href="{Text::url('logs/sms-audit')}">View SMS Audit Log</a> · <a href="{Text::url('logs/message')}">View SMS History</a></p>
</div>
{/if}
{include file="sections/footer.tpl"}
