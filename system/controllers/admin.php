<?php

require_once __DIR__ . '/../autoload/ResellerSettings.php';
/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Expires: Tue, 01 Jan 2000 00:00:00 GMT");
header("Pragma: no-cache");

if (Admin::getID()) {
    r2(getUrl('dashboard'), "s", Lang::T("You are already logged in"));
}

if (isset($routes['1'])) {
    $do = $routes['1'];
} else {
    $do = 'login-display';
}

switch ($do) {
    case 'post':
        $username = _post('username');
        $password = _post('password');
        //csrf token
        $csrf_token = _post('csrf_token');
        if (!Csrf::check($csrf_token)) {
            _alert(Lang::T('Invalid or Expired CSRF Token') . ".", 'danger', "admin");
        }
        run_hook('admin_login'); #HOOK
        if ($username != '' and $password != '') {
            $d = ORM::for_table('tbl_users')->where('username', $username)->find_one();
            if ($d) {
                $d_pass = $d['password'];
                if (Password::_verify($password, $d_pass) == true) {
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
                    if (Password::_needsRehash($d_pass)) {
                        $d->password = Password::_crypt($password);
                    }
                    $_SESSION['aid'] = $d['id'];
                    $token = Admin::setCookie($d['id']);
                    $d->last_login = date('Y-m-d H:i:s');
                    $d->save();
                    _log($username . ' ' . Lang::T('Login Successful'), $d['user_type'], $d['id']);
                    if ($isApi) {
                        if ($token) {
                            showResult(true, Lang::T('Login Successful'), ['token' => "a." . $token]);
                        } else {
                            showResult(false, Lang::T('Invalid Username or Password'));
                        }
                    }
                    _alert(Lang::T('Login Successful'), 'success', "dashboard");
                } else {
                    _log($username . ' ' . Lang::T('Failed Login'), $d['user_type']);
                    _alert(Lang::T('Invalid Username or Password') . ".", 'danger', "admin");
                }
            } else {
                _alert(Lang::T('Invalid Username or Password') . "..", 'danger', "admin");
            }
        } else {
            _alert(Lang::T('Invalid Username or Password') . "...", 'danger', "admin");
        }

        break;
    case 'verify-2fa':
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
        break;
}
