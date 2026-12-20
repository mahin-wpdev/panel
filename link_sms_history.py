from pathlib import Path
p=Path('/var/www/phpnuxbill/ui/ui/admin/reseller/settings.tpl')
s=p.read_text()
needle='     <p><a href="{Text::url(\'reseller/sms-queue\')}">View SMS Queue &amp; Delivery Status</a></p>'
repl='     <p><a href="{Text::url(\'reseller/sms-queue\')}">View SMS Queue &amp; Delivery Status</a> &nbsp;·&nbsp; <a href="{Text::url(\'reseller/sms-history\')}">View SMS History</a></p>'
if needle not in s: raise SystemExit('SMS queue link not found')
p.write_text(s.replace(needle,repl,1))
