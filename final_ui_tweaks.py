from pathlib import Path
root=Path('/var/www/phpnuxbill')
p=root/'ui/ui/admin/reseller/wallets.tpl';s=p.read_text()
old='<span class="info-box-icon bg-aqua"><i class="fa fa-credit-card"></i></span>'
new='''<span class="info-box-icon bg-aqua"><img src="{if $gw eq 'bkash_personal' || $gw eq 'bkash_merchant'}{$app_url}/ui/ui/images/gateway/bkash.svg{elseif $gw eq 'nagad'}{$app_url}/ui/ui/images/gateway/nagad.svg{else}{$app_url}/ui/ui/images/gateway/rocket.svg{/if}" alt="{$label|escape}" style="width:48px;height:48px;object-fit:contain"></span>'''
if old not in s: raise SystemExit('admin payment logo slot missing')
p.write_text(s.replace(old,new,1))
p=root/'ui/ui/admin/header.tpl';s=p.read_text()
s=s.replace("['wallet','wallet-bkash','wallet-nagad','wallet-rocket']","['wallet','wallet-bkash','wallet-nagad','wallet-rocket','payment-overview','payment-all']")
s=s.replace("['wallets','wallet-bkash','wallet-nagad','wallet-rocket']","['wallets','wallet-bkash','wallet-nagad','wallet-rocket','payment-overview','payment-all']")
p.write_text(s)
