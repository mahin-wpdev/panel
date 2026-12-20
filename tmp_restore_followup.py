from pathlib import Path
import re
u=Path('/var/www/phpnuxbill/ui/ui/admin/reseller')
p=u/'dashboard.tpl'; s=p.read_text()
# Add customer wallet ledger beneath recharge history table.
marker='</tbody></table></div>{/if}</div></div>\n{elseif $reseller_screen eq \'report\'}'
if marker in s and 'Customer Wallet Ledger' not in s:
 ledger='</tbody></table></div><hr><h4>Customer Wallet Ledger</h4><div class="table-responsive"><table class="table table-condensed table-bordered"><thead><tr><th>Date</th><th>Operation</th><th>Amount</th><th>Balance Before</th><th>Balance After</th><th>Note</th></tr></thead><tbody>{foreach $customer_wallet_ledger as $entry}<tr><td>{$entry[\'created_at\']|escape}</td><td>{$entry[\'operation\']|escape}</td><td>{Lang::moneyFormat($entry[\'amount\'])}</td><td>{Lang::moneyFormat($entry[\'customer_balance_before\'])}</td><td>{Lang::moneyFormat($entry[\'customer_balance_after\'])}</td><td>{$entry[\'note\']|escape}</td></tr>{foreachelse}<tr><td colspan="6">No wallet activity recorded.</td></tr>{/foreach}</tbody></table></div>{/if}</div></div>\n{elseif $reseller_screen eq \'report\'}'
 s=s.replace(marker,ledger,1)
# Add polling to customer list branch
marker="{elseif $reseller_screen eq 'customer-view' || $reseller_screen eq 'customer-edit'}"
js="""<script>{literal}(function(){var nodes=[].slice.call(document.querySelectorAll('.js-live-status'));function refresh(){var next=0,active=0;function pump(){while(active<3&&next<nodes.length){(function(node){active++;var id=node.getAttribute('data-customer-id');$.getJSON('{/literal}{Text::url('reseller/live-status/')}{literal}'+encodeURIComponent(id)).done(function(d){var v=d&&d.status?d.status:'Unavailable';node.text(v).removeClass('label-default label-success label-warning label-danger').addClass(v==='Online'?'label-success':(v==='Offline'?'label-warning':'label-danger'));}).fail(function(){node.text('Unavailable').removeClass('label-default').addClass('label-danger');}).always(function(){active--;pump();});})(nodes[next++]);}}pump();}refresh();setInterval(refresh,60000);})();{/literal}</script>"""
if marker in s and 'setInterval(refresh,60000)' not in s: s=s.replace(marker,js+marker,1)
s=s.replace("dashboard:['Reseller Management','Business Overview','Quick Actions']","dashboard:['Reseller Management','Business Overview']")
p.write_text(s)
# Payment gateway logos in the reseller wallet dashboard gateway summaries.
p=u/'wallet.tpl'; s=p.read_text()
s=s.replace('<span class="info-box-text">{$label}</span>','<span class="info-box-text">{if $gw eq \'bkash_personal\' || $gw eq \'bkash_merchant\'}<img src="{$app_url}/ui/images/gateway/bkash.svg" alt="bKash" style="height:22px;max-width:70px;vertical-align:middle">{elseif $gw eq \'nagad\'}<img src="{$app_url}/ui/images/gateway/nagad.svg" alt="Nagad" style="height:22px;max-width:70px;vertical-align:middle">{elseif $gw eq \'rocket\'}<img src="{$app_url}/ui/images/gateway/rocket.svg" alt="Rocket" style="height:22px;max-width:70px;vertical-align:middle">{/if} {$label}</span>')
p.write_text(s)
print('customer ledger restored', 'Customer Wallet Ledger' in (u/'dashboard.tpl').read_text())
print('customer polling', 'setInterval(refresh,60000)' in (u/'dashboard.tpl').read_text())
print('quick action reference removed', 'Quick Actions' not in (u/'dashboard.tpl').read_text())
print('wallet gateway logos', all(x in (u/'wallet.tpl').read_text() for x in ['bkash.svg','nagad.svg','rocket.svg']))
