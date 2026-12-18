<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/


class Admin
{

    public static function getID()
    {
        global $db_pass, $config, $isApi;

        $enable_session_timeout = $config['enable_session_timeout'] == 1;
        $session_timeout_duration = $config['session_timeout_duration'] ? intval($config['session_timeout_duration'] * 60) : intval(60 * 60); // Convert minutes to seconds
        if ($isApi) {
            $enable_session_timeout = false;
        }
        if ($enable_session_timeout && !empty($_SESSION['aid']) && !empty($_SESSION['aid_expiration'])) {
            if ($_SESSION['aid_expiration'] > time()) {
                $isValid = self::validateToken($_SESSION['aid'], $_COOKIE['aid']);
                if (!$isValid) {
                    self::removeCookie();
                    _alert(Lang::T('Token has expired. Please log in again.'), 'danger', "admin");
                    return 0;
                }
                // extend timeout duration
                $_SESSION['aid_expiration'] = time() + $session_timeout_duration;

                return self::validatedID($_SESSION['aid']);
            } else {
                // Session expired, log out the user
                self::removeCookie();
                _alert(Lang::T('Session has expired. Please log in again.'), 'danger', "admin");
                return 0;
            }
        } else if (!empty($_SESSION['aid'])) {
            $isValid = self::validateToken($_SESSION['aid'], $_COOKIE['aid']);
            if (!$isValid) {
                self::removeCookie();
                _alert(Lang::T('Token has expired. Please log in again.') . '.'.$_SESSION['aid'], 'danger', "admin");
                return 0;
            }
            return self::validatedID($_SESSION['aid']);
        }
        // Check if the cookie is set and valid
        elseif (isset($_COOKIE['aid'])) {
            $tmp = explode('.', $_COOKIE['aid']);
            $tokenUser = isset($tmp[0]) ? ORM::for_table('tbl_users')->select('user_type')->find_one((int)$tmp[0]) : null;
            $rawTokenTime = (int)($tmp[1] ?? 0);
            // New reseller tokens use microsecond precision to avoid same-second token collisions.
            // Legacy second-based tokens remain valid during their normal cookie lifetime.
            $issuedAt = ($tokenUser && $tokenUser['user_type'] === 'Agent' && $rawTokenTime > 1000000000000)
                ? intdiv($rawTokenTime, 1000000) : $rawTokenTime;
            if (isset($tmp[2]) && hash_equals(sha1("$tmp[0].$tmp[1].$db_pass"), (string)$tmp[2])) {
                // Validate the token in the cookie
                $isValid = self::validateToken($tmp[0], $_COOKIE['aid']);
                if ($isApi) {
                    // Preserve the legacy Admin API behavior, but never bypass reseller session revocation.
                    if (!$tokenUser || $tokenUser['user_type'] !== 'Agent') $isValid = true;
                }
                if (!empty($_COOKIE['aid']) && !$isValid) {
                    self::removeCookie();
                    _alert(Lang::T('Token has expired. Please log in again.') . '..', 'danger', "admin");
                    return 0;
                } else {
                    if (time() - $issuedAt < 86400 * 7) {
                        $_SESSION['aid'] = $tmp[0];
                        if ($enable_session_timeout) {
                            $_SESSION['aid_expiration'] = time() + $session_timeout_duration;
                        }
                        return self::validatedID($tmp[0]);
                    }
                }
            }
        }

        return 0;
    }

    /** Return the access state for an Agent/reseller account without changing its financial records. */
    public static function accountAccessStatus($user): string
    {
        if (is_numeric($user)) $user = ORM::for_table('tbl_users')->find_one((int)$user);
        if (!$user) return 'missing';
        if (($user['user_type'] ?? '') !== 'Agent') return 'active';

        $profile = ORM::for_table('tbl_resellers')->where('user_id', (int)$user['id'])->find_one();
        if (!$profile) return 'unconfigured';
        // tbl_resellers.status='disabled' is the legacy schema value displayed as Inactive.
        // Suspended remains a separate state so unsuspend can restore the prior Active/Inactive state.
        if (($profile['status'] ?? '') === 'suspended') return 'suspended';
        if (($profile['status'] ?? '') === 'disabled') return 'inactive';
        if (($profile['status'] ?? '') !== 'active' || ($user['status'] ?? '') !== 'Active') return 'inactive';
        return 'active';
    }

    /** Revalidate reseller access on every authenticated request, not only at login. */
    private static function validatedID($id): int
    {
        $id = (int)$id;
        $user = ORM::for_table('tbl_users')->find_one($id);
        if (!$user || self::accountAccessStatus($user) !== 'active') {
            if (isset($_COOKIE['aid'])) self::removeCookie();
            unset($_SESSION['aid'], $_SESSION['aid_expiration']);
            return 0;
        }
        if (($user['user_type'] ?? '') === 'Agent') {
            require_once __DIR__ . '/ResellerSecurity.php';
            if (!ResellerSecurity::enforceRequest($id)) return 0;
        }
        return $id;
    }

    public static function setCookie($aid)
    {
        global $db_pass, $config;
        $enable_session_timeout = $config['enable_session_timeout'] == 1;
        $session_timeout_duration = !empty($config['session_timeout_duration'])
            ? intval($config['session_timeout_duration']) * 60
            : 60 * 60; // Default to 60 minutes when the setting is empty/zero

        if (isset($aid)) {
            $user = ORM::for_table('tbl_users')->select('user_type')->find_one($aid);
            $issuedAt = time();
            $time = ($user && $user['user_type'] === 'Agent')
                ? ($issuedAt * 1000000 + random_int(0, 999999)) : $issuedAt;
            $token = $aid . '.' . $time . '.' . sha1("$aid.$time.$db_pass");

            // Detect the current protocol
            $isSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            // Set cookie with security flags
            setcookie('aid', $token, [
                'expires' => time() + 86400 * 7, // 7 days
                'path' => '/',
                'domain' => '',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax', // or Strict
            ]);

            $_SESSION['aid'] = $aid;

            if ($enable_session_timeout) {
                $_SESSION['aid_expiration'] = $issuedAt + $session_timeout_duration;
            }

            self::upsertToken($aid, $token);
            if ($user && $user['user_type'] === 'Agent') {
                require_once __DIR__ . '/ResellerSecurity.php';
                ResellerSecurity::recordSession((int)$aid, $token);
            }

            return $token;
        }

        return '';
    }

    public static function removeCookie()
    {
        global $_app_stage;
        if (isset($_COOKIE['aid'])) {
            $isSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            setcookie('aid', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'domain' => '',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_destroy();
            session_unset();
            session_start();
            unset($_COOKIE['aid'], $_SESSION['aid']);
        }
    }

    public static function _info($id = 0)
    {
        if (empty($id) && $id == 0) {
            $id = Admin::getID();
        }
        if ($id) {
            return ORM::for_table('tbl_users')->find_one($id);
        } else {
            return null;
        }
    }

    public static function upsertToken($aid, $token)
    {
        $query = ORM::for_table('tbl_users')->findOne($aid);
        $query->login_token = sha1($token);
        $query->save();
    }

    public static function validateToken($aid, $cookieToken)
    {
        global $config;
        $query = ORM::for_table('tbl_users')->select_many('login_token', 'user_type')->findOne($aid);
        if (empty($query)) return false;
        // Reseller session revocation is always enforced, even when general Admin multi-session is enabled.
        if ($query->user_type !== 'Agent' && $config['single_session'] != 'yes') return true;
        $valid = !empty($query->login_token) && $query->login_token === sha1($cookieToken);
        if ($valid && $query->user_type === 'Agent') {
            require_once __DIR__ . '/ResellerSecurity.php';
            $valid = ResellerSecurity::validateSession((int)$aid, (string)$cookieToken);
        }
        return $valid;
    }
}
