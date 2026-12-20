from pathlib import Path
root=Path('/var/www/phpnuxbill')
p=root/'system/controllers/reseller.php'; s=p.read_text()
needle="if($action==='two-factor'){\n"
route='''if($action==='settings-policy'){
    if(!$isAdmin)_alert('Only Admin can manage reseller settings permissions.','danger','dashboard');
    $rid=(int)($routes[2]??0);$target=ORM::for_table('tbl_resellers')->find_one($rid);
    if(!$target)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/settings-policy/'.$rid),'e','Invalid or expired request token');
        try{ResellerSettings::savePolicies($rid,(int)$admin['id'],(array)($_POST['settings_policy']??[]));_log('Admin updated settings permissions for reseller #'.$rid);r2(getUrl('reseller/settings-policy/'.$rid),'s','Reseller settings permissions saved.');}
        catch(Throwable $e){r2(getUrl('reseller/settings-policy/'.$rid),'e',$e->getMessage());}
    }
    $ui->assign('target_reseller',$target);$ui->assign('settings_sections',ResellerSettings::sections());
    $ui->assign('settings_policies',ResellerSettings::policies($rid));$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/settings-policy.tpl');return;
}

if($action==='two-factor'){
'''
if needle not in s: raise SystemExit('2fa route anchor missing')
s=s.replace(needle,route,1);p.write_text(s)
p=root/'ui/ui/admin/reseller/users.tpl';t=p.read_text()
old='''<a class="btn btn-xs btn-warning" href="{Text::url('reseller/two-factor/')}{$reseller['id']}"><i class="fa fa-shield"></i> 2FA Policy</a>'''
new=old+''' <a class="btn btn-xs btn-info" href="{Text::url('reseller/settings-policy/')}{$reseller['id']}"><i class="fa fa-cog"></i> Settings Access</a> <a class="btn btn-xs btn-default" href="{Text::url('reseller/settings-audit/')}{$reseller['id']}"><i class="fa fa-history"></i> Audit</a>'''
if old not in t: raise SystemExit('2FA link missing')
p.write_text(t.replace(old,new,1))
(root/'ui/ui/admin/reseller/settings-policy.tpl').write_text('''{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title">Reseller Settings Access — {$target_reseller['name']|escape}</h3></div>
 <form method="post" action="{Text::url('reseller/settings-policy/')}{$target_reseller['id']}">
  <input type="hidden" name="csrf_token" value="{$csrf_token}">
  <div class="box-body">
   <p class="text-muted">Admin can allow editing, make a section read-only, or hide it from this reseller. Every policy change is written to the Settings Audit Log.</p>
   <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Settings Section</th><th>Access</th></tr></thead><tbody>
   {foreach $settings_sections as $key=>$label}<tr><td>{$label|escape}</td><td><select class="form-control" name="settings_policy[{$key}]"><option value="enabled" {if $settings_policies[$key] eq 'enabled'}selected{/if}>Enabled — view and edit</option><option value="read_only" {if $settings_policies[$key] eq 'read_only'}selected{/if}>Read only</option><option value="disabled" {if $settings_policies[$key] eq 'disabled'}selected{/if}>Disabled — hidden</option></select></td></tr>{/foreach}
   </tbody></table></div>
  </div>
  <div class="box-footer"><button class="btn btn-primary">Save Settings Access</button> <a class="btn btn-default" href="{Text::url('reseller/resellers')}">Back</a> <a class="btn btn-info" href="{Text::url('reseller/settings-audit/')}{$target_reseller['id']}">View Audit Log</a></div>
 </form>
</div>
{include file="sections/footer.tpl"}
''')
