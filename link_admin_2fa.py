from pathlib import Path
p=Path('/var/www/phpnuxbill/ui/ui/admin/reseller/users.tpl')
s=p.read_text()
old='''<a class="btn btn-xs btn-primary" href="{Text::url('reseller/resellers/')}{$reseller['user_id']}"><i class="fa fa-pencil"></i> Configure</a>'''
new=old+''' <a class="btn btn-xs btn-warning" href="{Text::url('reseller/two-factor/')}{$reseller['id']}"><i class="fa fa-shield"></i> 2FA Policy</a>'''
if old not in s: raise SystemExit('reseller configure link missing')
p.write_text(s.replace(old,new,1))
