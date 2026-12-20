from pathlib import Path
p=Path('/var/www/phpnuxbill/system/controllers/reseller.php')
s=p.read_text()
old="$ui->assign('sms_logs',$rows);$ui->assign('sms_search',$q);$ui->assign('sms_status',$status);"
new="$ui->assign('sms_logs',$rows);$ui->assign('sms_search',$q);$ui->assign('sms_status',$status);$ui->assign('sms_status_options',['sent','success','queued','failed','error','pending']);"
if old not in s: raise SystemExit('assign needle missing')
p.write_text(s.replace(old,new,1))
p=Path('/var/www/phpnuxbill/ui/ui/admin/reseller/sms-history.tpl')
s=p.read_text().replace("{foreach ['sent','success','queued','failed','error','pending'] as $st}","{foreach $sms_status_options as $st}")
p.write_text(s)
