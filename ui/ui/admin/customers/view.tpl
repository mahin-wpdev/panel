{include file="sections/header.tpl"}{literal}<style>@media(max-width:767px){body.sidebar-mini .content-wrapper,body.sidebar-mini .right-side,body.sidebar-mini .main-footer{margin-left:0!important;width:100%!important}body.sidebar-mini section.content{padding:10px!important}.box-body{padding:12px!important}}</style>{/literal}

<div class="row">
    <div class="col-sm-4 col-md-4">
        <div class="box box-{if $d['status']=='Active'}primary{else}danger{/if}">
            <div class="box-body box-profile">
                <img class="profile-user-img img-responsive img-circle"
                    {if $d['photo'] && strpos($d['photo'], 'default') === false}
                    onclick="window.location.href = '{$app_url}/{$UPLOAD_PATH}{$d['photo']}'"
                    src="{$app_url}/{$UPLOAD_PATH}{$d['photo']}.thumb.jpg"
                    {else}
                    src="{$app_url}/system/uploads/admin.default.png"
                    {/if}
                    onerror="this.onerror=null;this.src='{$app_url}/system/uploads/admin.default.png';" alt="avatar">
                <h3 class="profile-username text-center">{$d['fullname']}</h3>
                <ul class="list-group list-group-unbordered">
                    <li class="list-group-item">
                        <b>{Lang::T('Status')}</b> <span
                            class="pull-right {if $d['status'] !='Active'}bg-red{/if}">&nbsp;{Lang::T($d['status'])}&nbsp;</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Username')}</b> <span class="pull-right">{$d['username']}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Phone Number')}</b> <span class="pull-right">{$d['phonenumber']}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Email')}</b> <span class="pull-right">{$d['email']}</span>
                    </li>
                    <li class="list-group-item">{Lang::nl2br($d['address'])}</li>
                    <li class="list-group-item">
                        <b>{Lang::T('City')}</b> <span class="pull-right">{$d['city']}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('District')}</b> <span class="pull-right">{$d['district']}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('State')}</b> <span class="pull-right">{$d['state']}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Zip')}</b> <span class="pull-right">{$d['zip']}</span>
                    </li>
                    {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="list-group-item">
                            <b>{Lang::T('Password')}</b> <input type="password" value="{$d['password']}"
                                style=" border: 0px; text-align: right;" class="pull-right"
                                onmouseleave="this.type = 'password'" onmouseenter="this.type = 'text'"
                                onclick="this.select()">
                        </li>
                    {/if}
                    {if $d['pppoe_username'] != ''}
                        <li class="list-group-item">
                            <b>PPPOE {Lang::T('Username')}</b> <span class="pull-right">{$d['pppoe_username']}</span>
                        </li>
                    {/if}
                    {if $d['pppoe_password'] != '' && in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="list-group-item">
                            <b>PPPOE {Lang::T('Password')}</b> <input type="password" value="{$d['pppoe_password']}"
                                style=" border: 0px; text-align: right;" class="pull-right"
                                onmouseleave="this.type = 'password'" onmouseenter="this.type = 'text'"
                                onclick="this.select()">
                        </li>
                    {/if}
                    {if $d['pppoe_ip'] != ''}
                        <li class="list-group-item">
                            <b>{Lang::T('PPPoE Remote IP')}</b> <span class="pull-right">{$d['pppoe_ip']}</span>
                        </li>
                    {/if}
                    {if $managed_vpn_router_credentials && in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                        <li class="list-group-item">
                            <b><i class="fa fa-shield"></i> Managed VPN RouterOS Credentials</b>
                            {foreach $managed_vpn_router_credentials as $vpnRouter}
                                <div style="margin-top:12px;padding:10px;border:1px solid #e5e7eb;border-radius:8px;">
                                    <strong>{$vpnRouter.name|escape}</strong>
                                    <div class="text-muted" style="font-size:12px;">Site #{$vpnRouter.id} · {$vpnRouter.lan_cidr|escape} · {$vpnRouter.status|escape|capitalize}</div>
                                    <div style="margin-top:6px;">Username: <code>{$vpnRouter.routeros_username|escape}</code></div>
                                    {if $vpnRouter.routeros_password}
                                        <div style="display:flex;gap:6px;align-items:center;margin-top:6px;">
                                            <input type="password" readonly value="{$vpnRouter.routeros_password|escape}" class="form-control input-sm" style="max-width:190px;" onclick="this.select()">
                                            <button type="button" class="btn btn-default btn-xs" onclick="var p=this.previousElementSibling;p.type=p.type==='password'?'text':'password';this.textContent=p.type==='password'?'Show':'Hide';">Show</button>
                                            <button type="button" class="btn btn-default btn-xs" onclick="var p=this.parentNode.querySelector('input');p.type='text';p.select();document.execCommand('copy');p.type='password';this.textContent='Copied';">Copy</button>
                                        </div>
                                    {else}
                                        <div class="text-muted" style="font-size:12px;margin-top:6px;">Credentials will be generated when the customer generates the MikroTik setup command.</div>
                                    {/if}
                                    <div class="text-muted" style="font-size:11px;margin-top:5px;">RouterOS permission: full</div>
                                </div>
                            {/foreach}
                        </li>
                    {/if}
                    <!--Customers Attributes view start -->
                    {if $customFields}
                        {foreach $customFields as $customField}
                            <li class="list-group-item">
                                <b>{$customField.field_name}</b> <span class="pull-right">
                                    {if strpos($customField.field_value, ':0') === false}
                                        {$customField.field_value}
                                    {else}
                                        <b>{Lang::T('Paid')}</b>
                                    {/if}
                                </span>
                            </li>
                        {/foreach}
                    {/if}
                    <!--Customers Attributes view end -->
                    <li class="list-group-item">
                        <b>{Lang::T('Service Type')}</b> <span class="pull-right">{Lang::T($d['service_type'])}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Account Type')}</b> <span class="pull-right">{Lang::T($d['account_type'])}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Balance')}</b> <span class="pull-right">{Lang::moneyFormat($d['balance'])}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Created On')}</b> <span
                            class="pull-right">{Lang::dateTimeFormat($d['created_at'])}</span>
                    </li>
                    <li class="list-group-item">
                        <b>{Lang::T('Last Login')}</b> <span
                            class="pull-right">{Lang::dateTimeFormat($d['last_login'])}</span>
                    </li>
                    {if $d['coordinates']}
                        <li class="list-group-item">
                            <b>{Lang::T('Coordinates')}</b> <span class="pull-right">
                                <i class="glyphicon glyphicon-road"></i> <a style="color: black;"
                                    href="https://www.google.com/maps/dir//{$d['coordinates']}/"
                                    target="_blank">{Lang::T('Get Directions')}</a>
                            </span>
                            <div id="map" style="width: '100%'; height: 100px;"></div>
                        </li>
                    {/if}
                </ul>
                <div class="row">
                    <div class="col-xs-4">
                        <a href="{Text::url('customers/delete/', $d['id'], '&token=', $csrf_token)}" id="{$d['id']}"
                            class="btn btn-danger btn-block btn-sm"
                            onclick="return ask(this, '{Lang::T('Delete')}?')"><span class="fa fa-trash"></span></a>
                    </div>
                    <div class="col-xs-8">
                        <a href="{Text::url('customers/edit/', $d['id'], '&token=', $csrf_token)}"
                            class="btn btn-warning btn-sm btn-block">{Lang::T('Edit')}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-8 col-md-8">
        <div class="box box-warning">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-credit-card"></i> Customer Wallet Management</h3></div>
            <div class="box-body">
                <p class="text-muted">Admin-only wallet adjustment. Add or remove balance with a required reason; each operation is audited.</p>
                <div class="row">
                    <div class="col-md-6">
                        <form method="post" action="{Text::url('customers/wallet-adjust/', $d['id'])}">
                            <input type="hidden" name="csrf_token" value="{$csrf_token}">
                            <input type="hidden" name="operation_key" value="{$customer_wallet_credit_key}">
                            <input type="hidden" name="operation" value="credit">
                            <div class="form-group"><label>Add balance</label><input class="form-control" type="number" name="amount" min="0.01" step="0.01" required></div>
                            <div class="form-group"><label>Reason</label><input class="form-control" name="note" maxlength="255" required></div>
                            <button class="btn btn-success"><i class="fa fa-plus"></i> Add Balance</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <form method="post" action="{Text::url('customers/wallet-adjust/', $d['id'])}">
                            <input type="hidden" name="csrf_token" value="{$csrf_token}">
                            <input type="hidden" name="operation_key" value="{$customer_wallet_debit_key}">
                            <input type="hidden" name="operation" value="debit">
                            <div class="form-group"><label>Remove balance</label><input class="form-control" type="number" name="amount" min="0.01" step="0.01" required></div>
                            <div class="form-group"><label>Reason</label><input class="form-control" name="note" maxlength="255" required></div>
                            <button class="btn btn-warning" onclick="return confirm('Remove this amount from customer wallet?')"><i class="fa fa-minus"></i> Remove Balance</button>
                        </form>
                    </div>
                </div>
                <hr><h4>Recent Admin Adjustments</h4>
                <div class="table-responsive"><table class="table table-condensed table-bordered"><thead><tr><th>Date</th><th>Operation</th><th>Amount</th><th>Before</th><th>After</th><th>Reason</th></tr></thead><tbody>
                {foreach $customer_wallet_adjustments as $entry}<tr><td>{$entry['created_at']|escape}</td><td>{$entry['operation']|escape}</td><td>{Lang::moneyFormat($entry['amount'])}</td><td>{Lang::moneyFormat($entry['balance_before'])}</td><td>{Lang::moneyFormat($entry['balance_after'])}</td><td>{$entry['note']|escape}</td></tr>{foreachelse}<tr><td colspan="6">No Admin adjustments yet.</td></tr>{/foreach}
                </tbody></table></div>
            </div>
        </div>
        {if isset($arivoUsage)}
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">Monthly RADIUS Usage ({$arivoUsage.month|escape})</h3>
            </div>
            <div class="box-body">
                {if $arivoUsage.available}
                <div class="row text-center">
                    <div class="col-xs-4"><b>Download</b><h4>{$arivoUsage.download_gb|escape} GB</h4></div>
                    <div class="col-xs-4"><b>Upload</b><h4>{$arivoUsage.upload_gb|escape} GB</h4></div>
                    <div class="col-xs-4"><b>Total</b><h4>{$arivoUsage.total_gb|escape} GB</h4></div>
                </div>
                {else}
                <div class="alert alert-warning">Accounting unavailable for this customer.</div>
                {/if}
                <small class="text-muted">{$arivoUsage.note|escape}</small>
            </div>
        </div>
        {/if}
        <div class="box box-info">
            <div class="form-group" style="max-width:320px;margin:12px 0;">
                <label for="customer-history-view">{Lang::T('History Type')}</label>
                <select id="customer-history-view" class="form-control" onchange="window.location.href=this.value">
                    <option value="{Text::url('customers/view/', $d['id'], '/order')}" {if $v=='order'}selected{/if}>30 {Lang::T('Order History')}</option>
                    <option value="{Text::url('customers/view/', $d['id'], '/activation')}" {if $v=='activation'}selected{/if}>30 {Lang::T('Activation History')}</option>
                </select>
            </div>
            <div class="table-responsive" style="background-color: white;">
                <table id="datatable" class="table table-bordered table-striped">
                    {if Lang::arrayCount($activation)}
                        <thead>
                            <tr>
                                <th>{Lang::T('Invoice')}</th>
                                <th>{Lang::T('Username')}</th>
                                <th>{Lang::T('Plan Name')}</th>
                                <th>{Lang::T('Plan Price')}</th>
                                <th>{Lang::T('Type')}</th>
                                <th>{Lang::T('Created On')}</th>
                                <th>{Lang::T('Expires On')}</th>
                                <th>{Lang::T('Method')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach $activation as $ds}
                                <tr onclick="window.location.href = '{Text::url('plan/view/', $ds['id'])}'"
                                    style="cursor:pointer;">
                                    <td>{$ds['invoice']}</td>
                                    <td>{$ds['username']}</td>
                                    <td>{$ds['plan_name']}</td>
                                    <td>{Lang::moneyFormat($ds['price'])}</td>
                                    <td>{$ds['type']}</td>
                                    <td class="text-success">
                                        {Lang::dateAndTimeFormat($ds['recharged_on'],$ds['recharged_time'])}
                                    </td>
                                    <td class="text-danger">{Lang::dateAndTimeFormat($ds['expiration'],$ds['time'])}</td>
                                    <td>{$ds['method']}</td>
                                </tr>
                            {/foreach}
                        </tbody>
                    {/if}
                    {if Lang::arrayCount($order)}
                        <thead>
                            <tr>
                                <th>{Lang::T('Plan Name')}</th>
                                <th>{Lang::T('Gateway')}</th>
                                <th>{Lang::T('Routers')}</th>
                                <th>{Lang::T('Type')}</th>
                                <th>{Lang::T('Plan Price')}</th>
                                <th>{Lang::T('Created On')}</th>
                                <th>{Lang::T('Expires On')}</th>
                                <th>{Lang::T('Date Done')}</th>
                                <th>{Lang::T('Method')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach $order as $ds}
                                <tr>
                                    <td>{$ds['plan_name']}</td>
                                    <td>{$ds['gateway']}</td>
                                    <td>{$ds['routers']}</td>
                                    <td>{$ds['payment_channel']}</td>
                                    <td>{Lang::moneyFormat($ds['price'])}</td>
                                    <td class="text-primary">{Lang::dateTimeFormat($ds['created_date'])}</td>
                                    <td class="text-danger">{Lang::dateTimeFormat($ds['expired_date'])}</td>
                                    <td class="text-success">{if $ds['status']!=1}{Lang::dateTimeFormat($ds['paid_date'])}{/if}
                                    </td>
                                    <td>{if $ds['status']==1}{Lang::T('UNPAID')}
                                        {elseif $ds['status']==2}{Lang::T('PAID')}
                                        {elseif $ds['status']==3}{$_L['FAILED']}
                                        {elseif $ds['status']==4}{Lang::T('CANCELED')}
                                        {elseif $ds['status']==5}{Lang::T('UNKNOWN')}
                                        {/if}</td>
                                </tr>
                            {/foreach}
                        </tbody>
                    {/if}
                </table>
            </div>
            {include file="pagination.tpl"}
        </div>
        <div class="row">
            {foreach $packages as $package}
                <div class="col-md-6">
                    <div class="box box-{if $package['status']=='on'}success{else}danger{/if}">
                        <div class="box-body box-profile">
                            <h4 class="text-center">{$package['type']} - {$package['namebp']} <span
                                    api-get-text="{Text::url('autoload/customer_is_active/')}{$package['username']}/{$package['plan_id']}"></span>
                            </h4>
                            <ul class="list-group list-group-unbordered">
                                <li class="list-group-item">
                                    {Lang::T('Active')} <span class="pull-right">{if
                        $package['status']=='on'}yes{else}no
                                    {/if}</span>
                            </li>
                            <li class="list-group-item">
                                {Lang::T('Type')} <span class="pull-right">
                                    {if $package['prepaid'] eq yes}Prepaid{else}<b>{Lang::T('Postpaid')}</b>{/if}</span>
                            </li>
                            <li class="list-group-item">
                                {Lang::T('Bandwidth')} <span class="pull-right">
                                    {$package['name_bw']}</span>
                            </li>
                            <li class="list-group-item">
                                {Lang::T('Created On')} <span
                                    class="pull-right">{Lang::dateAndTimeFormat($package['recharged_on'],$package['recharged_time'])}</span>
                            </li>
                            <li class="list-group-item">
                                {Lang::T('Expires On')} <span class="pull-right">{Lang::dateAndTimeFormat($package['expiration'],
                        $package['time'])}</span>
                            </li>
                            {if in_array($_admin['user_type'],['SuperAdmin','Admin'])}
                            <li class="list-group-item">
                                <form method="post" action="{Text::url('customers/update-expiry/', $d['id'])}" class="form">
                                    <input type="hidden" name="csrf_token" value="{$csrf_token}">
                                    <input type="hidden" name="recharge_id" value="{$package['id']}">
                                    <label>Change Expiry Date &amp; Time</label>
                                    <div class="row">
                                        <div class="col-xs-7">
                                            <input type="date" name="expiration" class="form-control input-sm" value="{$package['expiration']|escape}" required>
                                        </div>
                                        <div class="col-xs-5">
                                            <input type="time" name="expiry_time" class="form-control input-sm" value="{substr($package['time'],0,5)|escape}" required>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-warning btn-sm btn-block" style="margin-top:8px" onclick="return confirm('Update this package expiry date and time?')">
                                        <i class="fa fa-calendar"></i> Update Expiry
                                    </button>
                                </form>
                            </li>
                            {/if}
                            <li class="list-group-item">
                                {$package['routers']} <span class="pull-right">{$package['method']}</span>
                            </li>
                        </ul>
                        <div class="row">
                            <div class="col-xs-4">
                                <a href="{Text::url('customers/deactivate/', $d['id'],'/',$package['plan_id'], '&token=', $csrf_token)}"
                                    id="{$d['id']}" class="btn btn-danger btn-block btn-sm"
                                    onclick="return ask(this, '{Lang::T('This will deactivate Customer Plan, and make it expired')}')">{Lang::T('Deactivate')}</a>
                            </div>
                            <div class="col-xs-8">
                                <a href="{Text::url('customers/recharge/', $d['id'], '/', $package['plan_id'], '&token=', $csrf_token)}"
                                    class="btn btn-success btn-sm btn-block">{Lang::T('Recharge')}</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            {/foreach}
        </div>
    </div>
</div>
<hr>
<div class="row">
    <div class="col-xs-6 col-md-3">
        <a href="{Text::url('customers/list')}" class="btn btn-primary btn-sm btn-block">{Lang::T('Back')}</a>
    </div>
    <div class="col-xs-6 col-md-3">
        <a href="{Text::url('customers/sync/', $d['id'], '&token=', $csrf_token)}"
            onclick="return ask(this, '{Lang::T('This will sync Customer to Mikrotik')}?')"
            class="btn btn-info btn-sm btn-block">{Lang::T('Sync')}</a>
    </div>
    <div class="col-xs-6 col-md-3">
        <a href="{Text::url('message/send/', $d['id'], '&token=', $csrf_token)}"
            class="btn btn-success btn-sm btn-block">
            {Lang::T('Send Message')}
        </a>
    </div>
    <div class="col-xs-6 col-md-3">
        <a href="{Text::url('customers/login/', $d['id'], '&token=', $csrf_token)}" target="_blank"
            class="btn btn-warning btn-sm btn-block">
            {Lang::T('Login as Customer')}
        </a>
    </div>
</div>

{if $d['coordinates']}
    {literal}
        <script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
        <script>
            function setupMap(lat, lon) {
                var map = L.map('map').setView([lat, lon], 17);
                L.tileLayer('https://{s}.google.com/vt/lyrs=m&hl=en&x={x}&y={y}&z={z}&s=Ga', {
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                    maxZoom: 20
            }).addTo(map);
            var marker = L.marker([lat, lon]).addTo(map);
            }
            window.onload = function() {
                {/literal}setupMap({$d['coordinates']});{literal}
            }
        </script>
    {/literal}
{/if}
<div class="row"><div class="col-md-12"><div class="box box-info"><div class="box-header"><h3 class="box-title"><i class="fa fa-plug"></i> ONU / Fiber Network</h3></div><div class="box-body">{if $customerOnu}<table class="table table-bordered"><tr><th>OLT</th><th>PON / ONU</th><th>MAC</th><th>Status</th><th>RX / TX</th><th>Last Seen</th></tr><tr><td>{$customerOnu['olt_id']}</td><td>{$customerOnu['slot_number']}/{$customerOnu['pon_port']} / {$customerOnu['onu_id']}</td><td>{$customerOnu['mac_address']}</td><td>{$customerOnu['status']}</td><td>{$customerOnu['rx_power']} / {$customerOnu['tx_power']} dBm</td><td>{$customerOnu['last_seen']}</td></tr></table>{else}<form class="form-inline" method="post" action="{Text::url('customers/assign-onu/', $d['id'])}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><label>Assign discovered ONU: </label> <select class="form-control" name="onu_id" required><option value="">Select ONU</option>{foreach $unassignedOnus as $onu}<option value="{$onu['id']}">{$onu['name']} — PON {$onu['slot_number']}/{$onu['pon_port']}, ONU {$onu['onu_id']} — {$onu['mac_address']}</option>{/foreach}</select> <button class="btn btn-primary">Assign ONU</button></form>{/if}</div></div></div></div>
<div class="row"><div class="col-md-12"><div class="box box-primary"><div class="box-header"><h3 class="box-title"><i class="fa fa-area-chart"></i> Traffic Monitor & Total Data Usage</h3><span class="pull-right text-muted">Auto refresh: 1 second</span></div><div class="box-body"><div id="traffic-state" class="text-muted">Connecting to MikroTik monitor…</div><div id="traffic-data" class="row" style="display:none"><div class="col-md-3"><b>Accounting Download</b><div id="total-download">—</div></div><div class="col-md-3"><b>Accounting Upload</b><div id="total-upload">—</div></div><div class="col-md-3"><b>Accounting Total</b><div id="total-usage">—</div></div><div class="col-md-3"><b>Live Status</b><div id="traffic-status">—</div></div><div class="col-md-3"><b>Current Download</b><div id="download-speed">—</div></div><div class="col-md-3"><b>Current Upload</b><div id="upload-speed">—</div></div><div class="col-md-3"><b>Interface Total Usage</b><div id="session-total">—</div></div><div class="col-md-3"><b>Connection Uptime</b><div id="session-uptime">—</div></div></div></div></div></div></div>
<div class="box box-default"><div class="box-header"><h3 class="box-title">Live Bandwidth Graph</h3></div><div class="box-body"><canvas id="traffic-chart" height="100"></canvas></div></div><script src="https://cdn.jsdelivr.net/npm/chart.js"></script><script>{literal}(function () {
    var chart = null, busy = false, timer = null, points = 60;
    var endpoint = '{/literal}{Text::url('customers/traffic/')}{$d['id']}{literal}';
    function byId(id) { return document.getElementById(id); }
    function text(id, value) { var n = byId(id); if (n) n.textContent = value == null || value === '' ? '—' : String(value); }
    function draw(data) {
        if (!window.Chart || !byId('traffic-chart')) return;
        if (!chart) chart = new Chart(byId('traffic-chart').getContext('2d'), {
            type: 'line', data: { labels: [], datasets: [
                { label: 'Download Mbps', data: [], borderColor: '#16a36a', backgroundColor: 'rgba(22,163,106,.08)', fill: true, tension: .32, pointRadius: 0, borderWidth: 2 },
                { label: 'Upload Mbps', data: [], borderColor: '#3286d8', backgroundColor: 'rgba(50,134,216,.06)', fill: true, tension: .32, pointRadius: 0, borderWidth: 2 }
            ] }, options: { responsive: true, maintainAspectRatio: false, animation: false, interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { position: 'bottom' } }, scales: { x: { display: true, grid: { display: false } }, y: { beginAtZero: true, title: { display: true, text: 'Mbps' } } } }
        });
        var d = chart.data; d.labels.push(new Date().toLocaleTimeString());
        d.datasets[0].data.push((Number(data.download_bps) || 0) / 1000000);
        d.datasets[1].data.push((Number(data.upload_bps) || 0) / 1000000);
        while (d.labels.length > points) { d.labels.shift(); d.datasets.forEach(function (set) { set.data.shift(); }); }
        chart.update('none');
    }
    function schedule() { if (timer) clearTimeout(timer); timer = setTimeout(loadTraffic, document.hidden ? 3000 : 1000); }
    function loadTraffic() {
        if (busy || document.hidden) { schedule(); return; }
        busy = true;
        fetch(endpoint, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error('Traffic request failed'); return r.json(); })
            .then(function (x) {
                text('total-download', x.total_download); text('total-upload', x.total_upload); text('total-usage', x.total_usage);
                text('traffic-status', x.connected === true ? 'Online' : (x.connected === false ? 'Offline' : 'Unavailable'));
                text('download-speed', x.download_speed); text('upload-speed', x.upload_speed); text('session-total', x.session_total); text('session-uptime', x.uptime);
                if (byId('traffic-data')) byId('traffic-data').style.display = 'block';
                if (byId('traffic-state')) byId('traffic-state').textContent = x.accounting_available ? 'Live monitor and accounting updated.' : 'Live monitor updated; accounting data unavailable.';
                draw(x);
            })
            .catch(function () { if (byId('traffic-state')) byId('traffic-state').textContent = 'Traffic monitor temporarily unavailable; retrying automatically.'; })
            .finally(function () { busy = false; schedule(); });
    }
    document.addEventListener('visibilitychange', function () { if (!document.hidden && !busy) loadTraffic(); });
    loadTraffic();
}());{/literal}</script>
{include file="sections/footer.tpl"}
