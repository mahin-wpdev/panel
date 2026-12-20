from pathlib import Path
p=Path('/var/www/phpnuxbill/ui/ui/admin/reseller/settlements.tpl')
s=p.read_text()
s=s.replace(".settlement-tag.tag-profit_earned{background:#dcfce7;color:#15803d}",".settlement-tag.tag-profit_earned,.settlement-tag.tag-topup_bonus{background:#dcfce7;color:#15803d}")
s=s.replace("$entry['entry_type']=='profit_earned'","in_array($entry['entry_type'],['profit_earned','topup_bonus'])")
p.write_text(s)
