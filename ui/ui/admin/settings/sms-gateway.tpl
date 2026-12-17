{include file="sections/header.tpl"}
<div class="row">
    <div class="col-xs-12">
        <div class="box box-primary">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-mobile"></i> Android SMS Gateway Settings</h3></div>
            <div class="box-body">
                <p class="text-muted">Register JM SMS Gateway Android devices, issue credentials, assign each device to Admin or a reseller, and control the app handshake interval.</p>
                {if $sms_gateway_issued_credential}
                    <div class="alert alert-success">
                        <h4><i class="fa fa-check-circle"></i> New device credential issued</h4>
                        <p>Copy this token now and enter it in the JM SMS Gateway Android app. For security, the bearer token is displayed only once.</p>
                        <div class="form-group"><label>Device ID</label><input class="form-control" readonly value="{$sms_gateway_issued_credential.device_id|escape}" onclick="this.select()"></div>
                        <div class="form-group"><label>Bearer Token</label><input class="form-control" readonly value="{$sms_gateway_issued_credential.token|escape}" onclick="this.select()"></div>
                    </div>
                {/if}
                <form method="post" action="{Text::url('settings/sms-gateway-post')}" class="form-horizontal">
                    <input type="hidden" name="csrf_token" value="{$csrf_token}">
                    <div class="box box-info">
                        <div class="box-header with-border"><h4 class="box-title">Handshake Interval</h4></div>
                        <div class="box-body">
                            <div class="form-group"><label class="col-sm-3 control-label">App heartbeat</label><div class="col-sm-5"><select class="form-control" name="sms_gateway_heartbeat_minutes">{foreach $sms_gateway_heartbeat_options as $minutes}<option value="{$minutes}" {if $minutes==$_c['sms_gateway_heartbeat_minutes']}selected{/if}>{$minutes} minute(s)</option>{/foreach}</select></div><div class="col-sm-4"><p class="help-block">The app checks in and fetches pending SMS at this interval. Changes apply on its next handshake.</p></div></div>
                            <button class="btn btn-primary" type="submit" name="save_sms_gateway_heartbeat" value="1">Save Handshake Interval</button>
                        </div>
                    </div>
                    <div class="box box-success">
                        <div class="box-header with-border"><h4 class="box-title">Register New Device</h4></div>
                        <div class="box-body">
                            <div class="row"><div class="col-md-5"><label>Device label</label><input class="form-control" name="new_sms_device_label" placeholder="e.g. Office SIM Gateway"></div><div class="col-md-5"><label>Device ID (optional)</label><input class="form-control" name="new_sms_device_id" placeholder="Auto-generate if blank"></div><div class="col-md-2"><label>&nbsp;</label><button class="btn btn-success btn-block" type="submit" name="create_sms_device_credential" value="1">Create Device</button></div></div>
                            <p class="help-block">A new device is assigned to Admin by default. You can assign it to a reseller below.</p>
                        </div>
                    </div>
                    <div class="box box-default">
                        <div class="box-header with-border"><h4 class="box-title">All Registered Devices &amp; Ownership</h4></div>
                        <div class="box-body">
                            {if $sms_gateway_devices}
                                {foreach $sms_gateway_devices as $device}
                                    <div class="well well-sm">
                                        <div class="row">
                                            <div class="col-md-4"><strong>{$device['label']|escape}</strong><br><code>{$device['device_id']|escape}</code><br><small>Last seen: {$device['last_seen_at']|default:'Never'|escape}</small><br>{if $device['is_enabled']}<span class="label label-success">Enabled</span>{else}<span class="label label-default">Disabled</span>{/if} <span class="text-muted">Credential hash stored</span></div>
                                            <div class="col-md-5"><label>Device owner</label><select class="form-control" name="sms_device_owner[{$device['id']}]"><option value="admin" {if $device['owner_type']=='admin'}selected{/if}>Admin</option>{foreach $sms_gateway_resellers as $reseller}<option value="reseller:{$reseller['id']}" {if $device['owner_type']=='reseller' && $device['reseller_id']==$reseller['id']}selected{/if}>Reseller: {$reseller['name']|escape}</option>{/foreach}</select><label class="text-warning" style="margin-top:8px"><input type="checkbox" name="reset_sms_device_installation[{$device['id']}]" value="1"> Reset installation binding (only when moving/reinstalling device)</label></div>
                                            <div class="col-md-3"><label>&nbsp;</label><button class="btn btn-warning btn-block" type="submit" name="rotate_sms_device_credential" value="{$device['id']}" onclick="return confirm('Rotate this device token? The Android app must be updated immediately.');"><i class="fa fa-refresh"></i> Rotate Credential</button></div>
                                        </div>
                                    </div>
                                {/foreach}
                                <button class="btn btn-primary btn-block" type="submit" name="save_sms_device_owners" value="1">Save Device Ownership</button>
                            {else}<div class="alert alert-info">No Android SMS gateway devices registered yet. Create your first device above.</div>{/if}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
{include file="sections/footer.tpl"}
