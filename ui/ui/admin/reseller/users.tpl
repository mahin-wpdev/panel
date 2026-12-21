{include file="sections/header.tpl"}
{if $reseller_form}
{if ($selected_profile && $admin_reseller_profile_enabled) || (!$selected_profile && $admin_reseller_registration_enabled)}
<form class="form-horizontal" method="post" role="form" action="{Text::url('reseller/save')}">
    <input type="hidden" name="csrf_token" value="{$csrf_token}">
    <input type="hidden" name="reseller_id" value="{if $selected_profile}{$selected_profile['id']}{else}0{/if}">
    <div class="row">
        <div class="col-sm-6 col-md-6">
            <div class="panel panel-primary panel-hovered panel-stacked mb30">
                <div class="panel-heading"><i class="fa fa-user"></i> Reseller Administrator Account</div>
                <div class="panel-body">
                    <p class="text-muted">A reseller always uses a native PHPNuxBill <b>Agent</b> account. Create a new Agent, or attach an existing one.</p>
                    <div class="form-group">
                        <label class="col-md-4 control-label">Account source</label>
                        <div class="col-md-8">
                            <select class="form-control" id="account_mode" name="account_mode" onchange="resellerAccountMode(this.value)">
                                <option value="new" {if $selected_agent}disabled{/if}>Create new Agent account</option>
                                <option value="existing" {if $selected_agent}selected{/if}>Use existing Agent account</option>
                            </select>
                        </div>
                    </div>
                    <div id="existing-agent"{if !$selected_agent} style="display:none"{/if}>
                        <div class="form-group">
                            <label class="col-md-4 control-label">Existing Agent</label>
                            <div class="col-md-8">
                                <select class="form-control" name="user_id" {if $selected_agent}disabled{/if}>
                                    <option value="">Select Agent account</option>
                                    {foreach $agents as $agent}<option value="{$agent['id']}" {if $selected_agent && $selected_agent['id']==$agent['id']}selected{/if}>{$agent['fullname']|escape} — {$agent['username']|escape}</option>{/foreach}
                                </select>
                                {if $selected_agent}
                                    <input type="hidden" name="user_id" value="{$selected_agent['id']}">
                                    <p class="help-block">Edit the Agent login identity below. Account role and ownership are protected.</p>
                                    <div class="form-group"><label class="col-md-4 control-label">Username</label><div class="col-md-8"><input class="form-control" name="account_username" value="{$selected_agent['username']|escape}" autocomplete="off"></div></div>
                                    <div class="form-group"><label class="col-md-4 control-label">Full Name</label><div class="col-md-8"><input class="form-control" name="account_fullname" value="{$selected_agent['fullname']|escape}"></div></div>
                                    <div class="form-group"><label class="col-md-4 control-label">Account Phone</label><div class="col-md-8"><input class="form-control" name="account_phone" value="{$selected_agent['phone']|escape}"></div></div>
                                    <div class="form-group"><label class="col-md-4 control-label">Account Email</label><div class="col-md-8"><input type="email" class="form-control" name="account_email" value="{$selected_agent['email']|escape}"></div></div>
                                {/if}
                            </div>
                        </div>
                    </div>
                    <div id="new-agent"{if $selected_agent} style="display:none"{/if}>
                        <div class="form-group"><label class="col-md-4 control-label">Full Name</label><div class="col-md-8"><input type="text" class="form-control" name="fullname" value="{if $selected_agent}{$selected_agent['fullname']|escape}{/if}"></div></div>
                        <div class="form-group"><label class="col-md-4 control-label">Username</label><div class="col-md-8"><input type="text" class="form-control" name="username" value="{if $selected_agent}{$selected_agent['username']|escape}{/if}" autocomplete="off"></div></div>
                        <div class="form-group"><label class="col-md-4 control-label">Password</label><div class="col-md-8"><input type="password" class="form-control" name="password" autocomplete="new-password"><p class="help-block">Minimum 6 characters. Password is stored using PHPNuxBill's secure password hashing.</p></div></div>
                        <div class="form-group"><label class="col-md-4 control-label">Phone</label><div class="col-md-8"><input type="text" class="form-control" name="account_phone" value="{if $selected_agent}{$selected_agent['phone']|escape}{/if}"></div></div>
                        <div class="form-group"><label class="col-md-4 control-label">Email</label><div class="col-md-8"><input type="email" class="form-control" name="account_email" value="{if $selected_agent}{$selected_agent['email']|escape}{/if}"></div></div>
                        <div class="form-group"><div class="col-md-4"><input class="form-control" name="city" placeholder="City"></div><div class="col-md-4"><input class="form-control" name="subdistrict" placeholder="Sub District"></div><div class="col-md-4"><input class="form-control" name="ward" placeholder="Ward"></div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-6">
            <div class="panel panel-primary panel-hovered panel-stacked mb30">
                <div class="panel-heading"><i class="fa fa-handshake-o"></i> Reseller Profile &amp; Access</div>
                <div class="panel-body">
                    <div class="form-group"><label class="col-md-4 control-label">Reseller name</label><div class="col-md-8"><input class="form-control" name="name" value="{if $selected_profile}{$selected_profile['name']|escape}{/if}" placeholder="Display name"></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Reseller code</label><div class="col-md-8"><input class="form-control" name="reseller_code" value="{if $selected_profile}{$selected_profile['reseller_code']|escape}{/if}" placeholder="e.g. shahin"></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Customer suffix</label><div class="col-md-8"><input class="form-control" name="customer_prefix" value="{if $selected_profile}{$selected_profile['customer_prefix']|escape}{/if}" placeholder="e.g. liku"><p class="help-block">New reseller customer usernames become <b>customer.suffix</b>.</p></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Wallet top-up bonus %</label><div class="col-md-8"><input class="form-control" type="number" min="0" max="100" step="0.01" name="topup_bonus_percent" value="{if $selected_profile}{$selected_profile['topup_bonus_percent']|default:0}{else}0{/if}"><p class="help-block">Bonus is credited only when a verified reseller wallet top-up succeeds. Package recharge earns no commission.</p></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Reseller due limit (৳)</label><div class="col-md-8"><input class="form-control" type="number" min="0" max="10000000" step="0.01" name="due_limit" value="{if $selected_profile}{$selected_profile['due_limit']|default:0}{else}0{/if}"><p class="help-block">Maximum negative wallet balance allowed for automatic customer package recharge. Set 0 to disable due/credit.</p></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Profile mobile</label><div class="col-md-8"><input class="form-control" name="mobile" value="{if $selected_profile}{$selected_profile['mobile']|escape}{/if}"></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Profile email</label><div class="col-md-8"><input class="form-control" name="email" value="{if $selected_profile}{$selected_profile['email']|escape}{/if}"></div></div>
                    {if $selected_profile}<div class="form-group"><label class="col-md-4 control-label">Account status</label><div class="col-md-8"><p class="form-control-static">{if $selected_profile['status']=='active'}Active{elseif $selected_profile['status']=='suspended'}Suspended{else}Inactive{/if} <small class="text-muted">Change status from the Reseller list using the dedicated Admin controls.</small></p></div></div>{/if}
                    <div class="form-group"><label class="col-md-4 control-label">Customer approval</label><div class="col-md-8"><div class="checkbox"><label><input type="checkbox" name="auto_approve_customers" value="1" {if $selected_profile && $selected_profile['auto_approve_customers']}checked{/if}> Auto approve new customers</label></div><p class="help-block">Off: admin must approve every new reseller customer. On: new customers are approved automatically.</p></div></div><div class="form-group"><label class="col-md-4 control-label">Allowed notification gateways</label><div class="col-md-8"><div class="checkbox"><label><input type="checkbox" name="allow_whatsapp" value="1" {if !$selected_profile || $selected_profile['allow_whatsapp']}checked{/if}> WhatsApp</label></div><div class="checkbox"><label><input type="checkbox" name="allow_sms" value="1" {if !$selected_profile || $selected_profile['allow_sms']}checked{/if}> SMS</label></div><div class="checkbox"><label><input type="checkbox" name="allow_email" value="1" {if !$selected_profile || $selected_profile['allow_email']}checked{/if}> Email</label></div><p class="help-block">Reseller can only choose the channels enabled here when creating a customer.</p></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Daily email report</label><div class="col-md-8"><div class="checkbox"><label><input type="checkbox" name="daily_report_enabled" value="1" {if $selected_profile && $selected_profile['daily_report_enabled']}checked{/if}> Send daily reseller summary by email</label></div><p class="help-block">Opt-in only. Sent daily at 11:00 PM to the reseller profile email (or Agent account email if profile email is empty). No reports are sent unless enabled.</p></div></div>
                    <div class="form-group"><label class="col-md-4 control-label">Admin notes</label><div class="col-md-8"><textarea class="form-control" name="notes" rows="3">{if $selected_profile}{$selected_profile['notes']|escape}{/if}</textarea></div></div>
                </div>
            </div>
        </div>
    </div>
    <div class="row"><div class="col-md-12"><div class="panel panel-default panel-hovered panel-stacked"><div class="panel-heading">Allowed packages</div><div class="panel-body"><p class="text-muted">Select packages the reseller may use. Individual Admin-set customer prices can be refined from the <a href="{Text::url('reseller/packages')}">Packages</a> section.</p><select class="form-control" name="package_ids[]" multiple size="6">{foreach $plans as $plan}<option value="{$plan['id']}">{$plan['name_plan']|escape} — {Lang::moneyFormat($plan['price'])}</option>{/foreach}</select></div></div></div></div>
    <div class="form-group text-center"><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Save Reseller</button> &nbsp; <a href="{Text::url('reseller/dashboard')}">Cancel</a></div>
</form>
{else}
<div class="alert alert-warning">{if $selected_profile}Admin has disabled Reseller Profile editing. The profile remains viewable and existing account/security controls are unaffected.{else}Admin has disabled Reseller Registration. New reseller accounts cannot be created or attached.{/if}</div>
{/if}
{if $selected_profile && $admin_reseller_profile_enabled}
<div class="panel panel-info panel-hovered panel-stacked mb30">
    <div class="panel-heading"><i class="fa fa-shield"></i> Per-reseller Permission Overrides</div>
    <div class="panel-body">
        <p class="text-muted">These permissions are Admin-controlled. The Global column is the maximum boundary; an individual Allowed override never activates a feature while Global is Disabled. Inherit follows the global setting.</p>
        <form method="post" action="{Text::url('reseller/settings-overrides')}">
            <input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="reseller_id" value="{$selected_profile['id']}">
            <div class="table-responsive"><table class="table table-bordered table-condensed"><thead><tr><th>Permission</th><th>Global boundary</th><th>Individual override</th><th>Effective permission</th></tr></thead><tbody>
            {foreach $reseller_setting_keys as $setting}
                {if !$setting['admin_only']}
                <tr>
                    <td>{$setting['label']|escape} <small class="text-muted">({$setting['key']|escape})</small>{if $setting['availability']=='reserved'} <span class="label label-default">Reserved</span>{/if}</td>
                    <td>{if $reseller_setting_permission_states[$setting['key']]['global_enabled']}<span class="label label-success">Allowed</span>{else}<span class="label label-danger">Disabled</span>{/if}</td>
                    <td><select class="form-control input-sm" name="overrides[{$setting['key']}]"><option value="inherit" {if $reseller_setting_override_states[$setting['key']]=='inherit'}selected{/if}>Inherited</option><option value="on" {if $reseller_setting_override_states[$setting['key']]=='on'}selected{/if}>Allowed</option><option value="off" {if $reseller_setting_override_states[$setting['key']]=='off'}selected{/if}>Disabled</option></select></td>
                    <td>{if $reseller_setting_permission_states[$setting['key']]['effective_enabled']}<span class="label label-success">Allowed</span>{else}<span class="label label-danger">Disabled</span>{/if}{if $reseller_setting_permission_states[$setting['key']]['blocked_by_global']} <small class="text-danger">Blocked by Global OFF</small>{elseif $reseller_setting_permission_states[$setting['key']]['override_state']=='Disabled'} <small class="text-muted">Disabled by individual override</small>{elseif $reseller_setting_permission_states[$setting['key']]['override_state']=='Inherited'} <small class="text-muted">Inherited</small>{/if}</td>
                </tr>
                {/if}
            {/foreach}
            </tbody></table></div>
            <button class="btn btn-info" type="submit"><i class="fa fa-save"></i> Save Reseller Permissions</button>
        </form>
    </div>
</div>
{/if}
{else}
<div class="row" style="margin-bottom:15px"><div class="col-sm-6"><div class="form-group" style="max-width:300px;margin:0"><label for="reseller-status-filter">Reseller Status</label><select id="reseller-status-filter" class="form-control" onchange="window.location.href=this.value"><option value="{Text::url('reseller/resellers')}" {if $reseller_status_filter!='suspended'}selected{/if}>All Resellers</option><option value="{Text::url('reseller/resellers')}&amp;status=suspended" {if $reseller_status_filter=='suspended'}selected{/if}>Suspended Resellers</option></select></div></div><div class="col-sm-6 text-right">{if $admin_reseller_registration_enabled}<a class="btn btn-primary" href="{Text::url('reseller/resellers/add')}"><i class="fa fa-plus"></i> Add Reseller</a>{else}<span class="text-muted">Reseller Registration disabled by Admin</span>{/if}</div></div>
{if $reseller_status_filter=='suspended'}<div class="alert alert-warning">Showing suspended reseller accounts only.</div>{/if}
<div class="panel panel-default panel-hovered panel-stacked mb30">
    <div class="panel-heading"><i class="fa fa-users"></i> Existing Resellers</div>
    <div class="panel-body table-responsive">
        <table class="table table-bordered table-hover"><thead><tr><th>Reseller</th><th>Agent username</th><th>Customers</th><th>Unapproved</th><th>Approval Mode</th><th>Status</th><th></th></tr></thead><tbody>
        {foreach $resellers as $reseller}<tr><td>{$reseller['name']|escape}</td><td>{$reseller['username']|escape}</td><td>{$reseller['customer_count']}</td><td>{if $reseller['pending_count']>0}<span class="label label-warning">{$reseller['pending_count']} pending</span>{else}<span class="label label-success">0</span>{/if}</td><td>{if $reseller['auto_approve_customers']}Auto{else}Admin approval{/if}</td><td>{if $reseller['status']=='active'}<span class="label label-success">Active</span>{elseif $reseller['status']=='suspended'}<span class="label label-danger">Suspended</span>{else}<span class="label label-default">Inactive</span>{/if}</td><td class="text-right"><a class="btn btn-xs btn-info" href="{Text::url('reseller/profile/')}{$reseller['id']}"><i class="fa fa-user"></i> Profile</a> <a class="btn btn-xs btn-warning" href="{Text::url('reseller/profile/')}{$reseller['id']}#security"><i class="fa fa-shield"></i> Security</a> <a class="btn btn-xs btn-success" href="{Text::url('reseller/customers/')}{$reseller['id']}"><i class="fa fa-users"></i> View Customers</a> {if $reseller['pending_count']>0}<a class="btn btn-xs btn-warning" href="{Text::url('reseller/customers/')}{$reseller['id']}&approval=pending"><i class="fa fa-clock-o"></i> Review Pending</a>{/if} {if $admin_reseller_profile_enabled}<a class="btn btn-xs btn-primary" href="{Text::url('reseller/resellers/')}{$reseller['user_id']}"><i class="fa fa-pencil"></i> Configure</a>{else}<span class="text-muted">Profile editing disabled</span>{/if} <form method="post" action="{Text::url('reseller/status')}" style="display:inline-block"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="reseller_id" value="{$reseller['id']}">{if $reseller['status']=='active'}<button class="btn btn-xs btn-warning" name="status_action" value="deactivate" type="submit" onclick="return confirm('Deactivate this reseller account?')">Deactivate</button> <button class="btn btn-xs btn-danger" name="status_action" value="suspend" type="submit" onclick="return confirm('Suspend this reseller account?')">Suspend</button>{elseif $reseller['status']=='suspended'}<button class="btn btn-xs btn-success" name="status_action" value="unsuspend" type="submit" onclick="return confirm('Unsuspend this reseller account?')">Unsuspend</button>{else}<button class="btn btn-xs btn-success" name="status_action" value="activate" type="submit" onclick="return confirm('Activate this reseller account?')">Activate</button> <button class="btn btn-xs btn-danger" name="status_action" value="suspend" type="submit" onclick="return confirm('Suspend this reseller account?')">Suspend</button>{/if}</form></td></tr>{foreachelse}<tr><td colspan="7" class="text-center text-muted">No reseller profile exists yet.</td></tr>{/foreach}
        </tbody></table>
    </div>
</div>
{/if}
{literal}<script>function resellerAccountMode(mode){document.getElementById('new-agent').style.display=mode==='new'?'block':'none';document.getElementById('existing-agent').style.display=mode==='existing'?'block':'none';}</script>{/literal}
{include file="sections/footer.tpl"}
