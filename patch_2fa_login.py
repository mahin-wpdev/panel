from pathlib import Path
admin=Path('/var/www/phpnuxbill/system/autoload/Admin.php')
s=admin.read_text()
# Add helper and gate for session/cookie-based logins.
needle='class Admin\n{\n'
helper='''class Admin
{
    private static function requiresInteractiveTwoFactor($uid)
    {
        global $isApi;
        if (!empty($isApi)) return false;
        require_once __DIR__ . '/ResellerTwoFactor.php';
        try {
            return ResellerTwoFactor::isEnabled((int)$uid) || ResellerTwoFactor::policy((int)$uid) === 'required';
        } catch (Throwable $e) {
            // Fail closed if a configured 2FA policy cannot be read.
            return true;
        }
    }
'''
if needle not in s: raise SystemExit('Admin class anchor missing')
s=s.replace(needle,helper,1)
needle='''        if ($enable_session_timeout && !empty($_SESSION['aid']) && !empty($_SESSION['aid_expiration'])) {'''
replacement='''        if (!empty($_SESSION['aid']) && self::requiresInteractiveTwoFactor((int)$_SESSION['aid']) && (int)($_SESSION['aid_2fa_verified_uid'] ?? 0) !== (int)$_SESSION['aid']) {
            $_SESSION['pending_2fa_uid'] = (int)$_SESSION['aid'];
            $_SESSION['pending_2fa_at'] = time();
            unset($_SESSION['aid'], $_SESSION['aid_expiration']);
            return 0;
        }
        if ($enable_session_timeout && !empty($_SESSION['aid']) && !empty($_SESSION['aid_expiration'])) {'''
if needle not in s: raise SystemExit('Admin session anchor missing')
s=s.replace(needle,replacement,1)
needle='''                    if (time() - $tmp[1] < 86400 * 7) {
                        $_SESSION['aid'] = $tmp[0];'''
replacement='''                    if (time() - $tmp[1] < 86400 * 7) {
                        if (self::requiresInteractiveTwoFactor((int)$tmp[0])) {
                            $_SESSION['pending_2fa_uid'] = (int)$tmp[0];
                            $_SESSION['pending_2fa_at'] = time();
                            return 0;
                        }
                        $_SESSION['aid'] = $tmp[0];'''
if needle not in s: raise SystemExit('Admin cookie anchor missing')
s=s.replace(needle,replacement,1)
admin.write_text(s)

ctl=Path('/var/www/phpnuxbill/system/controllers/admin.php')
s=ctl.read_text()
needle='''                if (Password::_verify($password, $d_pass) == true) {
                    if (Password::_needsRehash($d_pass)) {'''
replacement='''                if (Password::_verify($password, $d_pass) == true) {
                    require_once __DIR__ . '/../autoload/ResellerTwoFactor.php';
                    $needsTwoFactor = ResellerTwoFactor::isEnabled((int)$d['id']) || ResellerTwoFactor::policy((int)$d['id']) === 'required';
                    if ($needsTwoFactor) {
                        if ($isApi) showResult(false, 'This account requires interactive authenticator verification.');
                        $_SESSION['pending_2fa_uid'] = (int)$d['id'];
                        $_SESSION['pending_2fa_at'] = time();
                        $_SESSION['pending_2fa_attempts'] = 0;
                        unset($_SESSION['aid'], $_SESSION['aid_expiration'], $_SESSION['aid_2fa_verified_uid']);
                        r2(getUrl('admin/verify-2fa'));
                    }
                    if (Password::_needsRehash($d_pass)) {'''
if needle not in s: raise SystemExit('login success anchor missing')
s=s.replace(needle,replacement,1)
needle='''    default:
        run_hook('view_login'); #HOOK
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('admin/admin/login.tpl');
        break;'''
replacement='''    case 'verify-2fa':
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
            if (!$secret || !ResellerTwoFactor::verify($secret, (string)_post('code'))) {
                _alert('Invalid authenticator code.', 'danger', 'admin/verify-2fa');
            }
            session_regenerate_id(true);
            $_SESSION['aid'] = $pendingUid;
            $_SESSION['aid_2fa_verified_uid'] = $pendingUid;
            unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
            $token = Admin::setCookie($pendingUid);
            $user = ORM::for_table('tbl_users')->find_one($pendingUid);
            if ($user) {
                $user->last_login = date('Y-m-d H:i:s');
                $user->save();
                _log($user['username'] . ' Two-factor login successful', $user['user_type'], $pendingUid);
            }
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
s=s.replace(needle,replacement,1)
ctl.write_text(s)
