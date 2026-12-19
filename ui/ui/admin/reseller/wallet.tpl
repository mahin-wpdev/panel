{include file="sections/header.tpl"}
<style>
{literal}
.rw-user-wallet{--rw-ink:#172b4d;--rw-muted:#64748b;--rw-line:#e5eaf1;max-width:1320px;margin:0 auto;color:var(--rw-ink)}
.rw-user-wallet .box{border:1px solid var(--rw-line);border-top:3px solid #2563eb;border-radius:13px;box-shadow:0 4px 16px rgba(15,23,42,.045);overflow:hidden;margin-bottom:18px}
.rw-user-wallet .box-header{padding:15px 18px;background:#fff;border-bottom:1px solid #edf1f6}
.rw-user-wallet .box-title{font-size:16px;font-weight:700;color:var(--rw-ink)}
.rw-user-wallet .box-body{padding:18px;background:#fff}
.rw-user-wallet .btn-group{display:flex;flex-wrap:wrap;gap:8px}
.rw-user-wallet .btn-group>.btn{float:none;border-radius:9px!important;border:1px solid var(--rw-line);font-weight:600;padding:9px 13px}
.rw-user-wallet .info-box{border:1px solid var(--rw-line);border-radius:12px;box-shadow:0 3px 12px rgba(15,23,42,.04);overflow:hidden}
.rw-user-wallet .form-control{border:1px solid #cbd5e1;border-radius:8px;box-shadow:none;min-height:39px}
.rw-user-wallet .form-control:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.rw-user-wallet .btn{border-radius:8px;font-weight:600}
.rw-user-wallet .table-responsive{border:1px solid var(--rw-line);border-radius:10px}
.rw-user-wallet .table{margin-bottom:0}
.rw-user-wallet .table th{background:#f3f6fb;color:#475569;white-space:nowrap;font-size:12px}
.rw-user-wallet .table td,.rw-user-wallet .table th{padding:10px 12px;vertical-align:middle;border-color:#edf1f6}
.rw-user-wallet .box-success{border-top-color:#16a34a}.rw-user-wallet .box-info{border-top-color:#0891b2}
.rw-user-wallet .box-primary{border-top-color:#2563eb}
.rw-user-wallet input[type=checkbox]{accent-color:#2563eb}
@media(max-width:767px){
 .rw-user-wallet .box-body{padding:12px}
 .rw-user-wallet .box-header{padding:13px}
 .rw-user-wallet .btn-group{display:grid;grid-template-columns:1fr 1fr}
 .rw-user-wallet .btn-group>.btn{white-space:normal;font-size:12px;padding:9px 5px}
 .rw-user-wallet .table-responsive{margin-left:-2px;margin-right:-2px}
}
{/literal}
</style>
<div class="rw-user-wallet">
{if $wallet_last_ref}<div class="alert alert-success"><b>New payment reference:</b> <code>{$wallet_last_ref|escape}</code></div>{/if}
<div class="box box-default"><div class="box-header"><h3 class="box-title"><i class="fa fa-dashboard"></i> Payment Dashboard</h3><span class="pull-right text-muted">{if $wallet_gateway_filter neq 'all'}Filtered: {$wallet_gateway_filter|escape}{else}All payment channels{/if}</span></div><div class="box-body">
<div class="btn-group" style="margin:4px 0 12px;flex-wrap:wrap">
<a class="btn {if $wallet_gateway_filter eq 'all'}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/wallet')}">Main Dashboard / All Transactions</a>
<a class="btn {if $wallet_gateway_filter eq 'bkash_personal'}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/wallet&gateway=bkash_personal')}">bKash Personal</a>
<a class="btn {if $wallet_gateway_filter eq 'bkash_merchant'}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/wallet&gateway=bkash_merchant')}">bKash Merchant</a>
<a class="btn {if $wallet_gateway_filter eq 'nagad'}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/wallet&gateway=nagad')}">Nagad</a>
<a class="btn {if $wallet_gateway_filter eq 'rocket'}btn-primary{else}btn-default{/if}" href="{Text::url('reseller/wallet&gateway=rocket')}">Rocket</a>
</div>
</div></div>
<div class="row">
{foreach $gateway_options as $gw=>$label}
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-aqua"><i class="fa fa-credit-card"></i></span><div class="info-box-content"><span class="info-box-text">{$label}</span><span class="info-box-number">{Lang::moneyFormat($gateway_summary[$gw]['success_amount']|default:0)}</span><small>Successful: {$gateway_summary[$gw]['success_count']|default:0} | Pending: {$gateway_summary[$gw]['pending_count']|default:0}</small></div></div></div>
{/foreach}
</div>
<div class="box box-primary"><div class="box-header"><h3 class="box-title">Reseller Wallet</h3></div><div class="box-body">
<div class="row"><div class="col-sm-4"><h4>Balance: {Lang::moneyFormat($wallet['balance'])}</h4></div><div class="col-sm-4"><h4>Reserved: {Lang::moneyFormat($wallet['reserved_balance'])}</h4></div><div class="col-sm-4"><h4>Available: {Lang::moneyFormat($wallet['balance']-$wallet['reserved_balance'])}</h4></div></div>
<div class="alert alert-info">Top-up bonus {$profile['topup_bonus_percent']}%. Example: ৳300 deposit = ৳450 wallet credit. Package debit has no second bonus.</div></div></div>
<div class="row"><div class="col-md-6"><div class="box box-success"><div class="box-header"><h3 class="box-title">Top-up from Admin</h3></div><form method="post" action="{Text::url('reseller/wallet')}"><div class="box-body"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="wallet_action" value="topup"><label>Amount</label><input class="form-control" type="number" min="1" step="0.01" name="amount" required><label>Admin gateway</label><select class="form-control" name="gateway">{foreach $wallet_admin_gateways as $g}{if $g['is_enabled']}<option value="{$g['gateway']}">{$g['display_name']} — {$g['receiver_number']|escape}</option>{/if}{/foreach}</select><button class="btn btn-success">Create top-up reference</button></div></form></div></div>
<div class="col-md-6"><div class="box box-info"><div class="box-header"><h3 class="box-title">Payment Receiver Settings</h3></div><div class="box-body"><p>Manage your bKash Personal, bKash Merchant, Nagad and Rocket receiver accounts separately.</p><a class="btn btn-info btn-block" href="{Text::url('reseller/settings')}"><i class="fa fa-cog"></i> Open Receiver &amp; SMS Settings</a></div></div></div></div>

<div class="box box-primary"><div class="box-header"><h3 class="box-title">Customer payment reference / package recharge</h3></div><form method="post" action="{Text::url('reseller/wallet')}"><div class="box-body row"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="wallet_action" value="intent"><div class="col-md-4"><label>Customer</label><select class="form-control" name="customer_id">{foreach $wallet_customers as $c}<option value="{$c['id']}">{$c['fullname']|escape} ({$c['username']|escape})</option>{/foreach}</select></div><div class="col-md-4"><label>Package</label><select class="form-control" name="plan_id">{foreach $wallet_packages as $p}<option value="{$p['id']}">{$p['name_plan']|escape} — {$p['price']}</option>{/foreach}</select></div><div class="col-md-2"><label>Gateway</label><select class="form-control" name="gateway">{foreach $wallet_gateway_configs as $cfg}{if $cfg['is_enabled']}<option value="{$cfg['gateway']}">{$cfg['gateway']}</option>{/if}{/foreach}</select></div><div class="col-md-2"><button class="btn btn-primary">Create reference</button></div></div></form></div>
<div class="box"><div class="box-header"><h3 class="box-title">Top-ups</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Amount</th><th>Bonus</th><th>Total</th><th>Ref</th><th>Status</th></tr>{foreach $wallet_topups as $t}<tr><td>{$t['created_at']}</td><td>{$t['amount']}</td><td>{$t['bonus_amount']}</td><td>{$t['total_credit']}</td><td>{if $t['payment_reference']}{$t['payment_reference']|escape}{else}{$t['ref_code']|escape}{/if}</td><td>{$t['status']}</td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Customer payments</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Customer</th><th>Amount</th><th>Ref</th><th>Status</th><th>Invoice</th></tr>{foreach $wallet_payments as $p}<tr><td>{$p['created_at']}</td><td>{$p['customer_id']}</td><td>{$p['expected_amount']}</td><td>{$p['ref_code']}</td><td>{$p['status']}</td><td>{$p['invoice']}</td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Wallet ledger</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Type</th><th>Direction</th><th>Amount</th><th>Balance</th><th>Reserved</th></tr>{foreach $wallet_ledger as $l}<tr><td>{$l['created_at']}</td><td>{$l['type']}</td><td>{$l['direction']}</td><td>{$l['amount']}</td><td>{$l['balance_after']}</td><td>{$l['reserved_after']}</td></tr>{/foreach}</table></div></div>
</div>
{include file="sections/footer.tpl"}
