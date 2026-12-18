{include file="sections/header.tpl"}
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
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-aqua"><i class="fa fa-credit-card"></i></span><div class="info-box-content"><span class="info-box-text">{if $gw eq 'bkash_personal' || $gw eq 'bkash_merchant'}<img src="{$app_url}/ui/ui/images/gateway/bkash.svg" alt="bKash" style="height:22px;max-width:70px;vertical-align:middle">{elseif $gw eq 'nagad'}<img src="{$app_url}/ui/ui/images/gateway/nagad.svg" alt="Nagad" style="height:22px;max-width:70px;vertical-align:middle">{elseif $gw eq 'rocket'}<img src="{$app_url}/ui/ui/images/gateway/rocket.svg" alt="Rocket" style="height:22px;max-width:70px;vertical-align:middle">{/if} {$label}</span><span class="info-box-number">{Lang::moneyFormat($gateway_summary[$gw]['success_amount']|default:0)}</span><small>Successful: {$gateway_summary[$gw]['success_count']|default:0} | Pending: {$gateway_summary[$gw]['pending_count']|default:0}</small></div></div></div>
{/foreach}
</div>
<div class="box box-primary"><div class="box-header"><h3 class="box-title">Reseller Wallet</h3></div><div class="box-body">
<div class="row"><div class="col-sm-12"><h4>Wallet Balance: {Lang::moneyFormat($wallet['balance'])}</h4></div></div>
<div class="alert alert-info">Top-up bonus {$profile['topup_bonus_percent']}%. Example: ৳300 deposit = ৳450 wallet credit. Package debit has no second bonus.</div></div></div>
<div class="row"><div class="col-md-6"><div class="box box-success"><div class="box-header"><h3 class="box-title">Top-up from Admin</h3></div><form method="post" action="{Text::url('reseller/wallet')}"><div class="box-body"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="wallet_action" value="topup"><label>Amount</label><input class="form-control" type="number" min="1" step="0.01" name="amount" required><label>Admin gateway</label><select class="form-control" name="gateway">{foreach $wallet_admin_gateways as $g}{if $g['is_enabled']}<option value="{$g['gateway']}">{$g['display_name']} — {$g['receiver_number']|escape}</option>{/if}{/foreach}</select><button class="btn btn-success">Create top-up reference</button></div></form></div></div>
<div class="col-md-6"><div class="box box-info"><div class="box-header"><h3 class="box-title">Payment Receiver Settings</h3></div><div class="box-body"><p>Manage your bKash Personal, bKash Merchant, Nagad and Rocket receiver accounts separately.</p><a class="btn btn-info btn-block" href="{Text::url('reseller/settings')}"><i class="fa fa-cog"></i> Open Receiver &amp; SMS Settings</a></div></div></div></div>


<div class="box"><div class="box-header"><h3 class="box-title">Top-ups</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Amount</th><th>Bonus</th><th>Total</th><th>Ref</th><th>Status</th></tr>{foreach $wallet_topups as $t}<tr><td>{$t['created_at']}</td><td>{$t['amount']}</td><td>{$t['bonus_amount']}</td><td>{$t['total_credit']}</td><td>{if $t['payment_reference']}{$t['payment_reference']|escape}{else}{$t['ref_code']|escape}{/if}</td><td>{$t['status']}</td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Customer payments</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Customer</th><th>Amount</th><th>Ref</th><th>Status</th><th>Invoice</th></tr>{foreach $wallet_payments as $p}<tr><td>{$p['created_at']}</td><td>{$p['customer_id']}</td><td>{$p['expected_amount']}</td><td>{$p['ref_code']}</td><td>{$p['status']}</td><td>{$p['invoice']}</td></tr>{/foreach}</table></div></div>

{include file="sections/footer.tpl"}
