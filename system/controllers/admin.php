<?php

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
                    $accountAccess = Admin::accountAccessStatus($d);
                    if ($accountAccess !== 'active') {
                        $reason = $accountAccess === 'suspended' ? 'This reseller account is suspended. Contact an administrator.' : 'This reseller account is inactive or not configured. Contact an administrator.';
                        _log($username . ' blocked login: reseller account ' . $accountAccess, $d['user_type'], $d['id']);
                        _alert($reason, 'danger', 'admin');
                    }
                    if (($d['user_type'] ?? '') === 'Agent') {
                        require_once __DIR__ . '/../autoload/ResellerSecurity.php';
                        if (!ResellerSecurity::loginAllowed($d->as_array())) {
                            ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser((int)$d['id']), (int)$d['id'], 'login_blocked');
                            _alert('Login is blocked by your reseller account security policy. Contact Admin.', 'danger', 'admin');
                        }
                        if (ResellerSecurity::loginChallenge($d->as_array())) {
                            if ($isApi) showResult(false, 'This reseller account requires interactive authenticator verification.');
                            session_regenerate_id(true);
                            ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser((int)$d['id']), (int)$d['id'], 'login_password_accepted_2fa_pending');
                            $_SESSION['pending_2fa_uid'] = (int)$d['id'];
                            $_SESSION['pending_2fa_at'] = time();
                            $_SESSION['pending_2fa_attempts'] = 0;
                            r2(getUrl('admin/verify-2fa'));
                        }
                    }
                    if (Password::_needsRehash($d_pass)) {
                        $d->password = Password::_crypt($password);
                    }
                    if (($d['user_type'] ?? '') === 'Agent') session_regenerate_id(true);
                    $_SESSION['aid'] = $d['id'];
                    $token = Admin::setCookie($d['id']);
                    $d->last_login = date('Y-m-d H:i:s');
                    $d->save();
                    _log($username . ' ' . Lang::T('Login Successful'), $d['user_type'], $d['id']);
                    if (($d['user_type'] ?? '') === 'Agent') { require_once __DIR__ . '/../autoload/ResellerSecurity.php'; ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser((int)$d['id']), (int)$d['id'], 'login_success'); }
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
                    if (($d['user_type'] ?? '') === 'Agent') { require_once __DIR__ . '/../autoload/ResellerSecurity.php'; ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser((int)$d['id']), (int)$d['id'], 'login_failed_password'); }
                    _alert(Lang::T('Invalid Username or Password') . ".", 'danger', "admin");
                }
            } else {
                // Unified login: if this username is not an Admin/Reseller account,
                // try the customer account table using the customer password verifier.
                $customer = ORM::for_table('tbl_customers')->where('username', $username)->find_one();
                $portalHash = $customer ? (string)($customer['portal_password_hash'] ?? '') : '';
                if ($customer && $customer['status'] !== 'Banned' && Password::customerVerify($password, $portalHash, $customer['password'])) {
                    if ($portalHash === '') $customer->portal_password_hash = Password::customerHash($password);
                    session_regenerate_id(true);
                    $_SESSION['uid'] = (int)$customer['id'];
                    $token = User::setCookie($customer['id']);
                    $customer->last_login = date('Y-m-d H:i:s');
                    $customer->save();
                    _log($username . ' ' . Lang::T('Login Successful'), 'User', $customer['id']);
                    if ($isApi) {
                        if ($token) showResult(true, Lang::T('Login Successful'), ['token' => 'u.' . $token]);
                        showResult(false, Lang::T('Invalid Username or Password'));
                    }
                    _alert(Lang::T('Login Successful'), 'success', 'home');
                }
                if ($customer && $customer['status'] === 'Banned') {
                    _alert(Lang::T('This account status') . ' : ' . Lang::T($customer['status']), 'danger', 'login');
                }
                _log($username . ' ' . Lang::T('Failed Login'), 'User');
                _alert(Lang::T('Invalid Username or Password') . ".", 'danger', "admin");
            }
        } else {
            _alert(Lang::T('Invalid Username or Password') . "...", 'danger', "admin");
        }

        break;
    case 'verify-2fa':
        require_once __DIR__ . '/../autoload/ResellerSecurity.php';
        $pendingUid=(int)($_SESSION['pending_2fa_uid']??0);$pendingAt=(int)($_SESSION['pending_2fa_at']??0);
        $pendingUser=$pendingUid?ORM::for_table('tbl_users')->where('user_type','Agent')->find_one($pendingUid):null;
        if(!$pendingUser||!$pendingAt||time()-$pendingAt>300||!ResellerSecurity::loginChallenge($pendingUser->as_array())){unset($_SESSION['pending_2fa_uid'],$_SESSION['pending_2fa_at'],$_SESSION['pending_2fa_attempts']);_alert('Two-factor login request expired. Please sign in again.','danger','admin');}
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!Csrf::check(_post('csrf_token')))_alert('Invalid or expired CSRF token.','danger','admin/verify-2fa');
            $_SESSION['pending_2fa_attempts']=(int)($_SESSION['pending_2fa_attempts']??0)+1;
            if($_SESSION['pending_2fa_attempts']>5){$rid=ResellerSecurity::resellerIdForUser($pendingUid);ResellerSecurity::recordEvent($rid,$pendingUid,'login_failed_2fa','attempt_limit');unset($_SESSION['pending_2fa_uid'],$_SESSION['pending_2fa_at'],$_SESSION['pending_2fa_attempts']);_alert('Too many verification attempts. Sign in again.','danger','admin');}
            $secret=ResellerSecurity::secret($pendingUid);
            if(!$secret||!ResellerSecurity::verify($secret,(string)_post('code'))){ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser($pendingUid),$pendingUid,'login_failed_2fa');_alert('Invalid authenticator code.','danger','admin/verify-2fa');}
            session_regenerate_id(true);$_SESSION['aid_2fa_verified_uid']=$pendingUid;$_SESSION['aid']=$pendingUid;unset($_SESSION['pending_2fa_uid'],$_SESSION['pending_2fa_at'],$_SESSION['pending_2fa_attempts']);
            $token=Admin::setCookie($pendingUid);ResellerSecurity::recordEvent(ResellerSecurity::resellerIdForUser($pendingUid),$pendingUid,'login_success_2fa');
            $pendingUser->last_login=date('Y-m-d H:i:s');$pendingUser->save();_log($pendingUser['username'].' Two-factor login successful',$pendingUser['user_type'],$pendingUid);r2(getUrl('dashboard'),'s','Two-factor verification successful.');
        }
        $ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/admin/login-2fa.tpl');break;
    default:
        run_hook('view_login'); #HOOK
        if(!empty($_SESSION['pending_2fa_uid'])){$ui->assign('csrf_token',Csrf::generateAndStoreToken());$ui->display('admin/admin/login-2fa.tpl');break;}
        $csrf_token = Csrf::generateAndStoreToken();
        $ui->assign('csrf_token', $csrf_token);
        $ui->display('shared/unified-login.tpl');
        break;
}
