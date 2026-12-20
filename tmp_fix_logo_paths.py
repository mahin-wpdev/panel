from pathlib import Path
u=Path('/var/www/phpnuxbill/ui/ui/admin/reseller')
for n in ['wallet.tpl','wallet-gateway.tpl','payment-overview.tpl']:
 p=u/n; s=p.read_text().replace('/ui/images/gateway/','/ui/ui/images/gateway/'); p.write_text(s)
print('fixed provider asset URL prefixes')
