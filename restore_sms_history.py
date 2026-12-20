from pathlib import Path
p=Path('/var/www/phpnuxbill/system/controllers/reseller.php')
s=p.read_text()
needle="if($isReseller){\n    $profile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();"
insert="""if($action==='sms-history'){
    if(!$isAdmin&&!$isReseller)_alert('You do not have permission to view message history.','danger','dashboard');
    $scopeProfile=$isReseller?ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one():null;
    if($isReseller&&!$scopeProfile)_alert('Your reseller profile is not active.','danger','dashboard');
    $db=ORM::get_db();$where='';$params=[];
    if($isReseller){$where=" WHERE source_type='reseller' AND reseller_id=? AND LOWER(message_type) NOT LIKE '%whatsapp%'";$params[]=(int)$scopeProfile['id'];}
    else{$where=" WHERE LOWER(message_type) NOT LIKE '%whatsapp%'";}
    $q=trim((string)($_GET['q']??''));$status=trim((string)($_GET['status']??''));
    if($q!==''){$where.=" AND (recipient LIKE ? OR message_content LIKE ? OR message_type LIKE ? OR error_message LIKE ?)";array_push($params,"%$q%","%$q%","%$q%","%$q%");}
    if($status!==''&&in_array($status,['sent','success','queued','failed','error','pending'],true)){$where.=" AND LOWER(status)=?";$params[]=$status;}
    $stmt=$db->prepare("SELECT id,message_type,recipient,message_content,status,error_message,sent_at,source_type,reseller_id FROM tbl_message_logs".$where." ORDER BY id DESC LIMIT 250");$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    $ui->assign('is_reseller_view',$isReseller);$ui->assign('reseller_screen','sms-history');$ui->assign('profile',$scopeProfile);$ui->assign('sms_logs',$rows);$ui->assign('sms_search',$q);$ui->assign('sms_status',$status);
    $ui->display('admin/reseller/sms-history.tpl');return;
}
if($isReseller){
    $profile=ORM::for_table('tbl_resellers')->where('user_id',$admin['id'])->where('status','active')->find_one();"""
if needle not in s: raise SystemExit('route insertion point not found')
s=s.replace(needle,insert,1)
p.write_text(s)
# Add navigation for reseller and admin
h=Path('/var/www/phpnuxbill/ui/ui/admin/header.tpl')
t=h.read_text()
needle='                    <li class="{if $_routes[0] eq \'reseller\' && $_routes[1] eq \'whatsapp-log\'}active{/if}"><a href="{Text::url(\'reseller/whatsapp-log\')}"><i class="fa fa-whatsapp"></i><span>WhatsApp Log</span></a></li>'
repl=needle+'\n                    <li class="{if $_routes[0] eq \'reseller\' && $_routes[1] eq \'sms-history\'}active{/if}"><a href="{Text::url(\'reseller/sms-history\')}"><i class="fa fa-envelope"></i><span>SMS History</span></a></li>'
if needle not in t: raise SystemExit('reseller nav point not found')
t=t.replace(needle,repl,1)
needle2='                                <li><a href="{Text::url(\'reseller/activity\')}"><i class="fa fa-history"></i> Activity Logs</a></li>'
repl2=needle2+'\n                                <li><a href="{Text::url(\'reseller/sms-history\')}"><i class="fa fa-envelope"></i> SMS History</a></li>'
if needle2 not in t: raise SystemExit('admin nav point not found')
t=t.replace(needle2,repl2,1)
h.write_text(t)
