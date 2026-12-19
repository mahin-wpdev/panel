{include file="sections/header.tpl"}
<div class="row"><div class="col-xs-12">
<div class="box box-primary"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-credit-card"></i> Unified Admin Payment Management</h3><div class="pull-right"><a class="btn btn-default btn-sm" href="{Text::url('reseller/payment-overview')}">SMS Gateway Inbox</a></div></div>
<div class="box-body">
<div class="row">
<div class="col-sm-2"><div class="small-box bg-aqua"><div class="inner"><h3>{$payment_summary['total']}</h3><p>Filtered payments</p></div></div></div>
<div class="col-sm-2"><div class="small-box bg-yellow"><div class="inner"><h3>{$payment_summary['pending']}</h3><p>Pending / Review</p></div></div></div>
<div class="col-sm-2"><div class="small-box bg-green"><div class="inner"><h3>{$payment_summary['paid']}</h3><p>Paid</p></div></div></div>
<div class="col-sm-2"><div class="small-box bg-red"><div class="inner"><h3>{$payment_summary['rejected']}</h3><p>Rejected</p></div></div></div>
<div class="col-sm-2"><div class="small-box bg-gray"><div class="inner"><h3>{$payment_summary['reversed']}</h3><p>Reversed</p></div></div></div>
</div>
<form method="get" action=""><input type="hidden" name="_route" value="reseller/payment-review"><div class="row">
<div class="col-md-2 col-sm-4"><label>Search</label><input class="form-control" name="search" value="{$payment_filters['search']|escape}" placeholder="Name, username, TrxID..."></div>
<div class="col-md-2 col-sm-4"><label>From</label><input class="form-control" type="date" name="from" value="{$payment_filters['from']|escape}"></div>
<div class="col-md-2 col-sm-4"><label>To</label><input class="form-control" type="date" name="to" value="{$payment_filters['to']|escape}"></div>
<div class="col-md-2 col-sm-4"><label>Reseller</label><select class="form-control" name="reseller_id"><option value="0">All Resellers</option>{foreach $payment_resellers as $rr}<option value="{$rr['id']}" {if $payment_filters['reseller_id']==$rr['id']}selected{/if}>{$rr['name']|escape} ({$rr['username']|escape})</option>{/foreach}</select></div>
<div class="col-md-2 col-sm-4"><label>Payment Type</label><select class="form-control" name="payment_type">{foreach $payment_categories as $pk=>$pv}<option value="{$pk}" {if $payment_filters['payment_type']==$pk}selected{/if}>{$pv|escape}</option>{/foreach}</select></div>
<div class="col-md-2 col-sm-4"><label>&nbsp;</label><button class="btn btn-primary btn-block">Apply Filters</button><a class="btn btn-default btn-block" href="{Text::url('reseller/payment-review')}">Clear</a></div>
</div></form>
</div></div>
<div class="box box-info"><div class="box-header"><h3 class="box-title">Payment Records ({$payment_rows|@count})</h3><p class="text-muted">All records are read from existing gateway, reseller wallet, customer wallet and invoice records. Actions append audit/ledger entries; they never delete payment history.</p></div>
<div class="box-body table-responsive"><table class="table table-bordered table-striped table-condensed">
<thead><tr><th>Payment Time</th><th>Category / Type</th><th>Reseller</th><th>Customer</th><th>Username</th><th>Sender Number</th><th>Amount</th><th>Transaction ID</th><th>Reference</th><th>Status</th><th>Invoice</th><th>Admin Actions</th></tr></thead><tbody>
{foreach $payment_rows as $row}
<tr>
<td>{$row['payment_time']|default:$row['created_at']|escape}</td>
<td><strong>{$payment_categories[$row['payment_category']]|default:$row['payment_category']|escape}</strong><br><small>{$row['transaction_kind']|escape}</small></td>
<td>{$row['reseller_name']|default:'—'|escape}</td><td>{$row['customer_name']|default:'—'|escape}</td><td>{$row['customer_username']|default:'—'|escape}</td>
<td>{$row['sender_number']|default:'—'|escape}</td><td>{Lang::moneyFormat($row['amount'])}</td><td>{$row['transaction_id']|default:'—'|escape}</td><td>{$row['reference']|default:'—'|escape}</td>
<td>{if $row['duplicate_detected']}<span class="label label-danger">Duplicate TrxID</span><br>{/if}{if $row['status']=='paid'||$row['status']=='credited'||$row['status']=='completed'||$row['status']=='recharged'}<span class="label label-success">{$row['status']|escape}</span>{elseif $row['status']=='reversed'}<span class="label label-default">Reversed</span>{elseif $row['status']=='pending'||$row['status']=='review'||$row['status']=='expired'||$row['status']=='unverified'||$row['status']=='processing'}<span class="label label-warning">{$row['status']|escape}</span>{else}<span class="label label-danger">{$row['status']|escape}</span>{/if}</td>
<td>{if $row['invoice']}{if $row['invoice_id']}<a href="{Text::url('plan/view/')}{$row['invoice_id']}" target="_blank">{$row['invoice']|escape}</a>{else}{$row['invoice']|escape}{/if}{else}—{/if}</td>
<td style="min-width:310px">
{if (in_array($row['source_type'],['reseller_topup','reseller_customer_payment','core_gateway']) && (in_array($row['status'],['pending','review','expired']) || ($row['source_type']=='reseller_customer_payment' && $row['status']=='paid'))) || ($row['source_type']=='sms_inbox' && $row['sms_parseable'] && in_array($row['status'],['pending','unverified','failed']))}
<details><summary class="btn btn-xs btn-success">Manual Verify / Approve</summary><form method="post" action="{Text::url('reseller/payment-approve')}" style="margin-top:8px" onsubmit="return confirm('Verify this payment and apply the related wallet credit or package recharge?');">
<input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="source_type" value="{$row['source_type']}"><input type="hidden" name="source_id" value="{$row['id']}"><input type="hidden" name="confirm_payment_action" value="1">
<label>Gateway</label><select class="form-control input-sm" name="gateway" required>{foreach $payment_gateways as $gk=>$gl}<option value="{$gk}" {if $row['gateway_key']==$gk}selected{/if}>{$gl}</option>{/foreach}</select>
<label>Transaction ID</label><input class="form-control input-sm" name="transaction_id" maxlength="100" value="{$row['transaction_id']|escape}" required>
<label>Sender Number</label><input class="form-control input-sm" name="sender_number" maxlength="32" value="{$row['sender_number']|escape}" required>
<label>Verified Amount</label><input class="form-control input-sm" name="amount" type="number" min="0.01" step="0.01" value="{$row['amount']}" required>
<label>Reference</label><input class="form-control input-sm" name="reference" value="{$row['reference']|escape}">
<label>Verification Reason / Evidence</label><input class="form-control input-sm" name="reason" maxlength="255" placeholder="Bank statement / SMS evidence" required>
<button class="btn btn-success btn-xs" style="margin-top:6px">Confirm Approval</button></form></details>
{if in_array($row['status'],['pending','review','expired','unverified'])}<form method="post" action="{Text::url('reseller/payment-reject')}" style="margin-top:6px" onsubmit="return confirm('Reject this pending payment?');"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="source_type" value="{$row['source_type']}"><input type="hidden" name="source_id" value="{$row['id']}"><input type="hidden" name="confirm_payment_reject" value="1"><input class="form-control input-sm" name="reason" placeholder="Required rejection reason" required><button class="btn btn-danger btn-xs" style="margin-top:4px">Reject</button></form>{/if}
{elseif $row['source_type']=='sms_inbox' && $row['status']=='review'}
{if $row['receipt_reconcile_available']}
<details><summary class="btn btn-xs btn-warning">Reconcile uncertain receipt</summary><p class="help-block">Check customer service/package and billing transactions first. These actions change receipt status only; they do not credit money or recharge a package.</p>
<form method="post" action="{Text::url('reseller/payment-reconcile')}" onsubmit="return confirm('Confirm that the existing billing outcome is already credited? No new credit will be made.');"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="source_id" value="{$row['id']}"><input type="hidden" name="receipt_outcome" value="credited"><input type="hidden" name="confirm_receipt_reconcile" value="1"><input class="form-control input-sm" name="reason" maxlength="255" placeholder="Evidence: invoice / transaction ID" required><button class="btn btn-success btn-xs" style="margin-top:4px">Mark already credited</button></form>
<form method="post" action="{Text::url('reseller/payment-reconcile')}" style="margin-top:6px" onsubmit="return confirm('Confirm no wallet credit or package recharge was applied? This unlocks manual approval.');"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="source_id" value="{$row['id']}"><input type="hidden" name="receipt_outcome" value="failed"><input type="hidden" name="confirm_receipt_reconcile" value="1"><input class="form-control input-sm" name="reason" maxlength="255" placeholder="Evidence: no credit / no recharge found" required><button class="btn btn-danger btn-xs" style="margin-top:4px">Confirm not credited</button></form></details>
{/if}
{elseif $row['source_type']=='sms_inbox' && $row['status']=='processing'}<small class="text-warning">Billing worker state is uncertain. Automatic retry and Admin reconciliation are blocked until the worker outcome is independently verified.</small>
{elseif (($row['source_type']=='reseller_topup' && $row['status']=='credited') || ($row['source_type']=='send_money' && $row['status']=='completed') || (($row['source_type']=='core_gateway'||$row['source_type']=='core_transaction') && $row['transaction_kind']=='customer_wallet_topup' && $row['status']=='paid'))}
<details><summary class="btn btn-xs btn-warning">Reverse Payment</summary><form method="post" action="{Text::url('reseller/payment-reverse')}" style="margin-top:8px" onsubmit="return confirm('This will create a compensating ledger adjustment. Continue?');"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="source_type" value="{$row['source_type']}"><input type="hidden" name="source_id" value="{$row['id']}"><input type="hidden" name="operation_key" value="{$row['operation_key']}"><input type="hidden" name="confirm_payment_reversal" value="1"><input class="form-control input-sm" name="reason" maxlength="255" placeholder="Required reversal reason" required><button class="btn btn-warning btn-xs" style="margin-top:4px">Record Reversal</button></form></details>
{elseif $row['transaction_kind']=='customer_package_payment' && ($row['status']=='paid'||$row['status']=='recharged')}
<small class="text-muted">Package already activated. Reversal requires service/expiry reconciliation; balance-only reversal is blocked.</small>
{else}<small class="text-muted">No action available for this historical record.</small>{/if}
</td></tr>
{foreachelse}<tr><td colspan="12" class="text-center">No payment records match the selected filters.</td></tr>{/foreach}
</tbody></table></div></div>
<div class="alert alert-info"><strong>Financial safety:</strong> Duplicate gateway TrxIDs are checked across payment sources. Wallet reversals require sufficient unreserved/remaining funds, use unique source and idempotency constraints, and append compensating ledger entries. Package-payment reversals are blocked here because they require network service/expiry reconciliation. No payment record is deleted. Results are capped at the latest 1,000 matching rows per dashboard request.</div>
</div></div>
{include file="sections/footer.tpl"}
