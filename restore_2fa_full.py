from pathlib import Path
root=Path('/var/www/phpnuxbill')
# 1) Admin authentication gate, including existing sessions and remember cookies.
p=root/'system/autoload/Admin.php'; s=p.read_text()
needle='''class Admin
{

    public static function getID()'''
repl='''class Admin
{
    private static function twoFactorRequired($uid)
    {
        global $isApi;
        if (!empty($isApi)) return false;
        require_once __DIR__ . '/ResellerTwoFactor.php';
        try {
            return ResellerTwoFactor::isEnabled((int)$uid) || ResellerTwoFactor::policy((int)$uid) === 'required';
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function holdForTwoFactor($uid)
    {
        if (self::twoFactorRequired($uid) && (int)($_SESSION['aid_2fa_verified_uid'] ?? 0) !== (int)$uid) {
            $_SESSION['pending_2fa_uid'] = (int)$uid;
            $_SESSION['pending_2fa_at'] = time();
            unset($_SESSION['aid'], $_SESSION['aid_expiration']);
            return true;
        }
        return false;
    }

    public static function getID()'''
if needle not in s: raise SystemExit('Admin class anchor missing')
s=s.replace(needle,repl,1)
needle='''        $enable_session_timeout = $config['enable_session_timeout'] == 1;'''
repl='''        if (!empty($_SESSION['aid']) && self::holdForTwoFactor((int)$_SESSION['aid'])) return 0;
        $enable_session_timeout = $config['enable_session_timeout'] == 1;'''
s=s.replace(needle,repl,1)
needle='''                    if (time() - $tmp[1] < 86400 * 7) {
                        $_SESSION['aid'] = $tmp[0];'''
repl='''                    if (time() - $tmp[1] < 86400 * 7) {
                        if (self::holdForTwoFactor((int)$tmp[0])) return 0;
                        $_SESSION['aid'] = $tmp[0];'''
if needle not in s: raise SystemExit('remember cookie anchor missing')
s=s.replace(needle,repl,1); p.write_text(s)

# 2) Admin login: password success enters pending TOTP; verify route completes login.
p=root/'system/controllers/admin.php'; s=p.read_text()
needle='''                if (Password::_verify($password, $d_pass) == true) {
                    if (Password::_needsRehash($d_pass)) {'''
repl='''                if (Password::_verify($password, $d_pass) == true) {
                    require_once __DIR__ . '/../autoload/ResellerTwoFactor.php';
                    $twoFactorOn = ResellerTwoFactor::isEnabled((int)$d['id']) || ResellerTwoFactor::policy((int)$d['id']) === 'required';
                    if ($twoFactorOn) {
                        if ($isApi) showResult(false, 'This account requires interactive authenticator verification.');
                        $_SESSION['pending_2fa_uid'] = (int)$d['id'];
                        $_SESSION['pending_2fa_at'] = time();
                        $_SESSION['pending_2fa_attempts'] = 0;
                        unset($_SESSION['aid'], $_SESSION['aid_expiration'], $_SESSION['aid_2fa_verified_uid']);
                        r2(getUrl('admin/verify-2fa'));
                    }
                    if (Password::_needsRehash($d_pass)) {'''
if needle not in s: raise SystemExit('login password anchor missing')
s=s.replace(needle,repl,1)
needle='''    default:
        run_hook('view_login'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/admin/login.tpl');
        break;'''
repl='''    case 'verify-2fa':
        require_once __DIR__ . '/../autoload/ResellerTwoFactor.php';
        $pendingUid = (int)($_SESSION['pending_2fa_uid'] ?? 0);
        $pendingAt = (int)($_SESSION['pending_2fa_at'] ?? 0);
        if (!$pendingUid || !$pendingAt || time() - $pendingAt > 300 || !ResellerTwoFactor::isEnabled($pendingUid)) {
            unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
            _alert('Two-factor login request expired or is not configured. Please sign in again.', 'danger', 'admin');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check(_post('csrf_token'))) _alert('Invalid or expired CSRF token.', 'danger', 'admin/verify-2fa');
            $_SESSION['pending_2fa_attempts'] = (int)($_SESSION['pending_2fa_attempts'] ?? 0) + 1;
            if ($_SESSION['pending_2fa_attempts'] > 5) {
                unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
                _alert('Too many verification attempts. Please sign in again.', 'danger', 'admin');
            }
            $secret = ResellerTwoFactor::secret($pendingUid);
            if (!$secret || !ResellerTwoFactor::verify($secret, (string)_post('code'))) _alert('Invalid authenticator code.', 'danger', 'admin/verify-2fa');
            session_regenerate_id(true);
            $_SESSION['aid_2fa_verified_uid'] = $pendingUid;
            $_SESSION['aid'] = $pendingUid;
            unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
            Admin::setCookie($pendingUid);
            $user = ORM::for_table('tbl_users')->find_one($pendingUid);
            if ($user) { $user->last_login = date('Y-m-d H:i:s'); $user->save(); _log($user['username'] . ' Two-factor login successful', $user['user_type'], $pendingUid); }
            r2(getUrl('dashboard'), 's', 'Two-factor verification successful.');
        }
        $ui->assign('csrf_token', Csrf::generateAndStoreToken());
        $ui->display('admin/admin/login-2fa.tpl');
        break;
    default:
        run_hook('view_login'); #HOOK
        if (!empty($_SESSION['pending_2fa_uid'])) {
            $ui->assign('csrf_token', Csrf::generateAndStoreToken());
            $ui->display('admin/admin/login-2fa.tpl');
            break;
        }
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/admin/login.tpl');
        break;'''
if needle not in s: raise SystemExit('login default anchor missing')
s=s.replace(needle,repl,1); p.write_text(s)

# 3) Reseller settings TOTP self-service and Admin control route.
p=root/'system/controllers/reseller.php'; s=p.read_text()
s=s.replace("require_once __DIR__ . '/../autoload/ResellerSettings.php';","require_once __DIR__ . '/../autoload/ResellerSettings.php';\nrequire_once __DIR__ . '/../autoload/ResellerTwoFactor.php';",1)
needle='''if($action==='whatsapp-log'){'''
adminroute='''if($action==='two-factor'){
    if(!$isAdmin)_alert('Only Admin can manage reseller two-factor policy.','danger','dashboard');
    $rid=(int)($routes[2]??0);$target=ORM::for_table('tbl_resellers')->find_one($rid);
    if(!$target)r2(getUrl('reseller/resellers'),'e','Reseller was not found.');
    $targetUser=(int)$target['user_id'];
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!Csrf::check(_post('csrf_token')))r2(getUrl('reseller/two-factor/'.$rid),'e','Invalid or expired request token');
        try{
            $mode=(string)_post('policy_mode');
            ResellerTwoFactor::setPolicy($targetUser,(int)$admin['id'],$mode);
            _log('Admin changed reseller #'.$rid.' two-factor policy to '.$mode);
            r2(getUrl('reseller/two-factor/'.$rid),'s','Two-factor policy updated.');
        }catch(Throwable $e){r2(getUrl('reseller/two-factor/'.$rid),'e',$e->getMessage());}
    }
    $ui->assign('target_reseller',$target);$ui->assign('two_factor_enabled',ResellerTwoFactor::isEnabled($targetUser));
    $ui->assign('two_factor_policy',ResellerTwoFactor::policy($targetUser));$ui->assign('csrf_token',Csrf::generateAndStoreToken());
    $ui->display('admin/reseller/two-factor-admin.tpl');return;
}

if($action==='whatsapp-log'){'''
if needle not in s: raise SystemExit('reseller admin route anchor missing')
s=s.replace(needle,adminroute,1)
# Insert self-service actions into settings POST handler before security password handler.
needle='''                }elseif($settingsAction==='security'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');'''
repl='''                }elseif($settingsAction==='two_factor_begin'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='disabled')throw new RuntimeException('Admin has disabled reseller-managed two-factor authentication.');
                    $agent=ORM::for_table('tbl_users')->find_one((int)$admin['id']);
                    if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');
                    $_SESSION['reseller_2fa_setup']=['secret'=>ResellerTwoFactor::generateSecret(),'expires'=>time()+600];
                    r2(getUrl('reseller/settings&section=security'),'s','Scan or enter the secret in your authenticator app, then verify the current code.');
                }elseif($settingsAction==='two_factor_confirm'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='disabled')throw new RuntimeException('Admin has disabled reseller-managed two-factor authentication.');
                    $setup=$_SESSION['reseller_2fa_setup']??null;
                    if(!$setup||empty($setup['secret'])||(int)$setup['expires']<time())throw new RuntimeException('Authenticator setup expired. Start again.');
                    if(!ResellerTwoFactor::verify($setup['secret'],(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');
                    ResellerTwoFactor::enable((int)$admin['id'],$setup['secret']);$_SESSION['aid_2fa_verified_uid']=(int)$admin['id'];unset($_SESSION['reseller_2fa_setup']);
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','security','two_factor_enabled',null,['enabled'=>true]);
                    r2(getUrl('reseller/settings&section=security'),'s','Two-factor authentication enabled.');
                }elseif($settingsAction==='two_factor_disable'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');
                    if(ResellerTwoFactor::policy((int)$admin['id'])==='required')throw new RuntimeException('Admin requires two-factor authentication; contact Admin to disable the policy.');
                    $agent=ORM::for_table('tbl_users')->find_one((int)$admin['id']);
                    if(!$agent||!Password::_verify((string)_post('current_password'),$agent['password']))throw new RuntimeException('Current password is incorrect.');
                    $secret=ResellerTwoFactor::secret((int)$admin['id']);
                    if(!$secret||!ResellerTwoFactor::verify($secret,(string)_post('code')))throw new RuntimeException('Authenticator code is invalid.');
                    ResellerTwoFactor::disable((int)$admin['id']);unset($_SESSION['aid_2fa_verified_uid']);
                    ResellerSettings::audit($rid,(int)$admin['id'],'reseller','security','two_factor_disabled',['enabled'=>true],['enabled'=>false]);
                    r2(getUrl('reseller/settings&section=security'),'s','Two-factor authentication disabled.');
                }elseif($settingsAction==='security'){
                    if(!ResellerSettings::canEdit($rid,'security'))throw new RuntimeException('Security settings are read-only or disabled.');'''
if needle not in s: raise SystemExit('settings security branch missing')
s=s.replace(needle,repl,1)
# Assign 2FA state on security view.
needle='''        $ui->assign('customer_defaults',ResellerSettings::defaults($rid));$ui->assign('settings_audit',ResellerSettings::recentAudit($rid,100));'''
repl='''        $ui->assign('customer_defaults',ResellerSettings::defaults($rid));$ui->assign('settings_audit',ResellerSettings::recentAudit($rid,100));
        $ui->assign('two_factor_enabled',ResellerTwoFactor::isEnabled((int)$admin['id']));$ui->assign('two_factor_policy',ResellerTwoFactor::policy((int)$admin['id']));
        $setupState=$_SESSION['reseller_2fa_setup']??null;if($setupState&&(int)($setupState['expires']??0)<time()){unset($_SESSION['reseller_2fa_setup']);$setupState=null;}
        $ui->assign('two_factor_setup_secret',$setupState['secret']??'');'''
if needle not in s: raise SystemExit('settings assignment anchor missing')
s=s.replace(needle,repl,1); p.write_text(s)

# 4) Security UI: setup, confirm and disable controls.
p=root/'ui/ui/admin/reseller/settings.tpl'; s=p.read_text()
needle='''    {elseif $settings_section eq 'security'}
     <p class="reseller-settings-muted">Change your Agent account password. Your current password is required. Password values are never stored in the Settings Audit Log.</p>'''
repl='''    {elseif $settings_section eq 'security'}
     <div class="well well-sm">
      <h4><i class="fa fa-shield"></i> Two-Factor Authentication</h4>
      <p>Status: {if $two_factor_enabled}<span class="label label-success">Enabled</span>{else}<span class="label label-default">Disabled</span>{/if}
      {if $two_factor_policy eq 'required'} <span class="label label-warning">Required by Admin</span>{elseif $two_factor_policy eq 'disabled'} <span class="label label-default">Managed by Admin</span>{else}<span class="text-muted">Optional</span>{/if}</p>
      {if $two_factor_enabled}
       {if $two_factor_policy neq 'required'}
        <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_disable">
         <div class="form-group"><label>Current Password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
         <div class="form-group"><label>Current Authenticator Code</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div>
         <button class="btn btn-danger btn-sm">Disable 2FA</button>
        </form>
       {else}<p class="text-muted">Admin has required 2FA. Only Admin can remove this requirement.</p>{/if}
      {elseif $two_factor_policy eq 'disabled'}
       <p class="text-muted">Admin has disabled reseller-managed 2FA.</p>
      {elseif $two_factor_setup_secret}
       <p>In your authenticator app, add an account using this secret:</p><p><code>{$two_factor_setup_secret|escape}</code></p>
       <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_confirm">
        <div class="form-group"><label>6-digit authenticator code</label><input class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><button class="btn btn-success btn-sm">Verify &amp; Enable 2FA</button>
       </form>
      {else}
       <form method="post" action="{Text::url('reseller/settings&section=security')}"><input type="hidden" name="csrf_token" value="{$csrf_token}"><input type="hidden" name="settings_action" value="two_factor_begin">
        <div class="form-group"><label>Current Password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password" required></div><button class="btn btn-primary btn-sm">Set Up 2FA</button>
       </form>
      {/if}
     </div>
     <p class="reseller-settings-muted">Change your Agent account password. Your current password is required. Password values are never stored in the Settings Audit Log.</p>'''
if needle not in s: raise SystemExit('security UI anchor missing')
s=s.replace(needle,repl,1); p.write_text(s)

# 5) Admin 2FA policy page.
(root/'ui/ui/admin/reseller/two-factor-admin.tpl').write_text('''{include file="sections/header.tpl"}
<div class="box box-primary">
 <div class="box-header with-border"><h3 class="box-title">Two-Factor Policy — {$target_reseller['name']|escape}</h3></div>
 <div class="box-body">
  <p>Authenticator status: {if $two_factor_enabled}<span class="label label-success">Configured</span>{else}<span class="label label-default">Not configured</span>{/if}</p>
  <p>Current policy: <b>{$two_factor_policy|escape}</b></p>
  <form method="post" action="{Text::url('reseller/two-factor/')}{$target_reseller['id']}">
   <input type="hidden" name="csrf_token" value="{$csrf_token}">
   <div class="form-group"><label>Admin Policy</label><select class="form-control" name="policy_mode">
    <option value="optional" {if $two_factor_policy eq 'optional'}selected{/if}>Optional — reseller controls own 2FA</option>
    <option value="required" {if $two_factor_policy eq 'required'}selected{/if} {if !$two_factor_enabled}disabled{/if}>Required — force 2FA at login (must be configured first)</option>
    <option value="disabled" {if $two_factor_policy eq 'disabled'}selected{/if}>Disabled — force 2FA off and remove authenticator</option>
   </select></div>
   <button class="btn btn-primary">Save Policy</button>
   <a class="btn btn-default" href="{Text::url('reseller/resellers')}">Back</a>
  </form>
 </div>
</div>
{include file="sections/footer.tpl"}
''')
