from pathlib import Path
from datetime import datetime
import re
u=Path('/var/www/phpnuxbill/ui/ui/admin/reseller')
stamp=datetime.now().strftime('%Y%m%d-%H%M%S')
names=['dashboard.tpl','wallet.tpl','payment-overview.tpl','wallet-gateway.tpl']
for n in names:
 p=u/n
 p.with_name(n+'.pre-full-restore-'+stamp).write_bytes(p.read_bytes())
# Customer detail summary cards and wallet ledger
p=u/'dashboard.tpl'; s=p.read_text()
anchor='<div class="box box-default"><div class="box-header"><h3 class="box-title">Account Status</h3></div>'
if anchor in s and 'Lifetime Recharge Total' not in s:
 cards="""<div class="row" style="margin-bottom:15px">
<div class="col-sm-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Lifetime Recharge Total</span><span class="info-box-number">{Lang::moneyFormat($customer_recharge_summary['lifetime_recharge_total']|default:0)}</span><small>{$customer_recharge_summary['recharge_count']|default:0} recharges</small></div></div></div>
<div class="col-sm-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Last Recharge</span><span class="info-box-number">{if $last_customer_transaction}{$last_customer_transaction['recharged_on']|escape}{else}—{/if}</span></div></div></div>
<div class="col-sm-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Expiry Warning</span><span class="info-box-number">{if $expiry_warning eq 'expired'}Expired{elseif $expiry_warning eq 'critical'}{$expiry_days_remaining} days left{elseif $expiry_warning eq 'soon'}{$expiry_days_remaining} days left{else}No warning{/if}</span></div></div></div>
<div class="col-sm-3"><div class="info-box"><div class="info-box-content"><span class="info-box-text">Customer Wallet</span><span class="info-box-number">{Lang::moneyFormat($selected_customer['balance'])}</span></div></div></div></div>"""
 s=s.replace(anchor,cards+anchor,1)
needle='{else}No recharge record.</td></tr>{/foreach}</tbody></table></div>{/if}</div></div>'
if needle in s and 'Customer Wallet Ledger' not in s:
 ledger="""{else}No recharge record.</td></tr>{/foreach}</tbody></table></div><hr><h4>Customer Wallet Ledger</h4><div class="table-responsive"><table class="table table-condensed table-bordered"><thead><tr><th>Date</th><th>Operation</th><th>Amount</th><th>Balance Before</th><th>Balance After</th><th>Note</th></tr></thead><tbody>{foreach $customer_wallet_ledger as $entry}<tr><td>{$entry['created_at']|escape}</td><td>{$entry['operation']|escape}</td><td>{Lang::moneyFormat($entry['amount'])}</td><td>{Lang::moneyFormat($entry['customer_balance_before'])}</td><td>{Lang::moneyFormat($entry['customer_balance_after'])}</td><td>{$entry['note']|escape}</td></tr>{foreachelse}<tr><td colspan="6">No wallet activity recorded.</td></tr>{/foreach}</tbody></table></div>{/if}</div></div>"""
 s=s.replace(needle,ledger,1)
# live badge on the customer list branch
s=s.replace('<th>Service</th><th>Status</th><th></th>','<th>Service</th><th>Account</th><th>Live Status</th><th></th>',1)
s=s.replace('<td>{$customer[\'status\']|escape}</td><td><a class="btn btn-xs btn-primary"','<td>{$customer[\'status\']|escape}</td><td><span class="label label-default js-live-status" data-customer-id="{$customer[\'id\']}">Checking…</span></td><td><a class="btn btn-xs btn-primary"',1)
s=s.replace('colspan="6" class="text-center text-muted"','colspan="7" class="text-center text-muted"',1)
marker="{elseif $reseller_screen eq 'customer-view' || $reseller_screen eq 'customer-edit'}"
js="""<script>{literal}(function(){var nodes=[].slice.call(document.querySelectorAll('.js-live-status'));function refresh(){var next=0,active=0;function pump(){while(active<3&&next<nodes.length){(function(node){active++;var id=node.getAttribute('data-customer-id');$.getJSON('{/literal}{Text::url('reseller/live-status/')}{literal}'+encodeURIComponent(id)).done(function(d){var v=d&&d.status?d.status:'Unavailable';node.text(v).removeClass('label-default label-success label-warning label-danger').addClass(v==='Online'?'label-success':(v==='Offline'?'label-warning':'label-danger'));}).fail(function(){node.text('Unavailable').removeClass('label-default').addClass('label-danger');}).always(function(){active--;pump();});})(nodes[next++]);}}pump();}refresh();setInterval(refresh,60000);})();{/literal}</script>"""
if marker in s and 'js-live-status' not in s: s=s.replace(marker,js+marker,1)
s=s.replace('<span class="text-muted">Available: {Lang::moneyFormat($dashboard_wallet_available)}{if $dashboard_wallet_reserved gt 0} · Reserved: {Lang::moneyFormat($dashboard_wallet_reserved)}{/if}</span>','<span class="text-muted">Reseller wallet balance</span>')
s=re.sub(r'<div class="box-footer"><a class="btn btn-primary btn-sm" href=".*?reseller/customers.*?</div></div></div></div>','',s,count=1)
s=re.sub(r'<div class="col-md-4"><div class="box box-success"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-bolt"></i> Quick Actions</h3></div><div class="box-body">.*?</div></div></div>','',s,count=1)
p.write_text(s)
# Wallet: no Reserved/Available, no package payment-reference form, no wallet ledger.
p=u/'wallet.tpl'; s=p.read_text()
s=s.replace('<div class="row"><div class="col-sm-4"><h4>Balance: {Lang::moneyFormat($wallet[\'balance\'])}</h4></div><div class="col-sm-4"><h4>Reserved: {Lang::moneyFormat($wallet[\'reserved_balance\'])}</h4></div><div class="col-sm-4"><h4>Available: {Lang::moneyFormat($wallet[\'balance\']-$wallet[\'reserved_balance\'])}</h4></div></div>','<div class="row"><div class="col-sm-12"><h4>Wallet Balance: {Lang::moneyFormat($wallet[\'balance\'])}</h4></div></div>')
s=re.sub(r'<div class="box box-primary"><div class="box-header"><h3 class="box-title">Customer payment reference / package recharge</h3></div>.*?</form></div>','',s,count=1,flags=re.S)
s=re.sub(r'<div class="box"><div class="box-header"><h3 class="box-title">Wallet ledger</h3></div>.*?</div></div>','',s,count=1,flags=re.S)
p.write_text(s)
# Provider logos
p=u/'payment-overview.tpl'; s=p.read_text()
s=s.replace('<h3>{$s[\'credited\']|default:0}</h3>','<h3>{if $gw eq \'bkash_personal\' || $gw eq \'bkash_merchant\'}<img src="{$app_url}/ui/images/gateway/bkash.svg" alt="bKash" style="height:26px;max-width:80px;vertical-align:middle">{elseif $gw eq \'nagad\'}<img src="{$app_url}/ui/images/gateway/nagad.svg" alt="Nagad" style="height:26px;max-width:80px;vertical-align:middle">{elseif $gw eq \'rocket\'}<img src="{$app_url}/ui/images/gateway/rocket.svg" alt="Rocket" style="height:26px;max-width:80px;vertical-align:middle">{/if} {$s[\'credited\']|default:0}</h3>')
p.write_text(s)
p=u/'wallet-gateway.tpl'; s=p.read_text()
s=s.replace('<p>{$gateway_labels[$gw]|escape} Successful Collection</p>','<p>{if $gw eq \'bkash_personal\' || $gw eq \'bkash_merchant\'}<img src="{$app_url}/ui/images/gateway/bkash.svg" alt="bKash" style="height:24px;max-width:76px;vertical-align:middle">{elseif $gw eq \'nagad\'}<img src="{$app_url}/ui/images/gateway/nagad.svg" alt="Nagad" style="height:24px;max-width:76px;vertical-align:middle">{elseif $gw eq \'rocket\'}<img src="{$app_url}/ui/images/gateway/rocket.svg" alt="Rocket" style="height:24px;max-width:76px;vertical-align:middle">{/if} {$gateway_labels[$gw]|escape} Successful Collection</p>')
p.write_text(s)
print('BACKUP',stamp)
print('customer facts', 'Lifetime Recharge Total' in (u/'dashboard.tpl').read_text())
print('live status badge', 'js-live-status' in (u/'dashboard.tpl').read_text())
print('wallet reserved removed', 'Reserved:' not in (u/'wallet.tpl').read_text())
print('wallet ledger removed', 'Wallet ledger' not in (u/'wallet.tpl').read_text())
print('package reference removed', 'Customer payment reference / package recharge' not in (u/'wallet.tpl').read_text())
print('logos', all(x in (u/'payment-overview.tpl').read_text() and x in (u/'wallet-gateway.tpl').read_text() for x in ['bkash.svg','nagad.svg','rocket.svg']))
print('quick actions removed', 'Quick Actions' not in (u/'dashboard.tpl').read_text())
