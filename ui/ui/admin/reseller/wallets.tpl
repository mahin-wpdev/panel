{include file="sections/header.tpl"}



<div class="btn-group" style="margin:10px 0">
<a class="btn btn-default" href="{Text::url('reseller/wallets')}">Dashboard / All Transactions</a>
<a class="btn btn-default" href="{Text::url('reseller/wallets')}&amp;gateway=bkash_personal">bKash Personal</a>
<a class="btn btn-default" href="{Text::url('reseller/wallets')}&amp;gateway=bkash_merchant">bKash Merchant</a>
<a class="btn btn-default" href="{Text::url('reseller/wallets')}&amp;gateway=nagad">Nagad</a>
<a class="btn btn-default" href="{Text::url('reseller/wallets')}&amp;gateway=rocket">Rocket</a>
</div>
<div class="row">
{foreach $gateway_options as $gw=>$label}
<div class="col-sm-3"><div class="info-box"><span class="info-box-icon bg-aqua"><i class="fa fa-credit-card"></i></span><div class="info-box-content"><span class="info-box-text">{$label}</span><span class="info-box-number">{Lang::moneyFormat($gateway_summary[$gw]['success_amount']|default:0)}</span><small>Successful: {$gateway_summary[$gw]['success_count']|default:0} | Pending: {$gateway_summary[$gw]['pending_count']|default:0}</small></div></div></div>
{/foreach}
</div>
<div class="box box-info"><div class="box-header"><h3 class="box-title">Admin Payment Receiver Numbers</h3></div><div class="box-body">
{foreach $admin_gateway_settings as $g}<form method="post" action="{Text::url('reseller/wallet-admin-gateway')}" class="form-inline" style="margin:8px 0">
<input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="gateway" value="{$g['gateway']}">
<b>{$g['display_name']|escape}</b> <input class="form-control" name="receiver_number" value="{$g['receiver_number']|escape}" placeholder="Receiver number" required>
<label><input type="checkbox" name="is_enabled" value="1" {if $g['is_enabled']}checked{/if}> Enabled</label> <button class="btn btn-info btn-sm">Save</button>
</form>{/foreach}</div></div>
<div class="box box-warning"><div class="box-header"><h3 class="box-title">Android SMS Gateway Sender IDs</h3></div><div class="box-body">
<p>Set exact sender IDs as displayed on the SIM. Automatic payment credit is disabled when a gateway sender list is empty. Rocket stays in review until its SMS format is verified.</p>
<form method="post" action="{Text::url('reseller/wallet-sms-senders')}"><input type="hidden" name="csrf_token" value="{$csrf_token}">
{foreach $gateway_options as $gw=>$label}
<div class="form-group"><label>{$label}</label><input class="form-control" style="width:100%" name="{$gw}_senders" value="{$admin_sms_senders[$gw]|escape}" placeholder="Exact SMS sender ID(s), comma separated"></div>
{/foreach}<button class="btn btn-warning">Save sender IDs</button></form></div></div>
<div class="box box-primary"><div class="box-header"><h3 class="box-title">Reseller Wallet Management</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Reseller</th><th>Bonus</th><th>Balance</th><th>Reserved</th><th>Available</th><th>Manual adjust</th><th>Bonus rate</th></tr>{foreach $admin_wallet_rows as $w}<tr><td>{$w['name']|escape} ({$w['username']|escape})</td><td>{$w['topup_bonus_percent']}%</td><td>{$w['balance']}</td><td>{$w['reserved_balance']}</td><td>{$w['balance']-$w['reserved_balance']}</td><td><form method="post" action="{Text::url('reseller/wallet-adjust')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="reseller_id" value="{$w['reseller_id']}"><select name="operation"><option value="credit">Deposit + bonus</option><option value="debit">Deduct</option></select><input type="number" step="0.01" min="0.01" name="amount" required placeholder="Amount"><input name="note" placeholder="Note"><button class="btn btn-xs btn-primary">Apply</button></form></td><td><form method="post" action="{Text::url('reseller/wallet-bonus')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="reseller_id" value="{$w['reseller_id']}"><input type="number" min="0" max="100" step="0.01" name="topup_bonus_percent" value="{$w['topup_bonus_percent']}"><button class="btn btn-xs btn-info">Save</button></form></td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Top-up requests</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Reseller</th><th>Gateway</th><th>Deposit</th><th>Bonus</th><th>Ref</th><th>Status</th></tr>{foreach $admin_wallet_topups as $t}<tr><td>{$t['created_at']}</td><td>{$t['reseller_name']|escape}</td><td>{$t['gateway']}</td><td>{$t['amount']}</td><td>{$t['bonus_amount']}</td><td>{if $t['payment_reference']}{$t['payment_reference']|escape}{else}{$t['ref_code']|escape}{/if}</td><td>{$t['status']}</td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Customer payments needing review</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Reseller</th><th>Customer</th><th>Expected</th><th>Paid</th><th>Ref</th><th>Status</th><th>Message</th></tr>{foreach $admin_wallet_review as $p}<tr><td>{$p['created_at']}</td><td>{$p['reseller_name']|escape}</td><td>{$p['customer_username']|escape}</td><td>{$p['expected_amount']}</td><td>{$p['paid_amount']}</td><td>{$p['ref_code']}</td><td>{$p['status']}</td><td>{$p['result_message']|escape}</td></tr>{/foreach}</table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Recent ledger</h3></div><div class="box-body table-responsive"><table class="table table-bordered"><tr><th>Date</th><th>Reseller</th><th>Type</th><th>Direction</th><th>Amount</th><th>Balance</th></tr>{foreach $admin_wallet_ledger as $l}<tr><td>{$l['created_at']}</td><td>{$l['reseller_name']|escape}</td><td>{$l['type']}</td><td>{$l['direction']}</td><td>{$l['amount']}</td><td>{$l['balance_after']}</td></tr>{/foreach}</table></div></div>
{include file="sections/footer.tpl"}
