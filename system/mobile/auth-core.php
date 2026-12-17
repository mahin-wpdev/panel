<?php
declare(strict_types=1);
/** Mobile-specific authentication helpers; never redefine legacy Password class. */

/** Installation ID helpers. Bound sessions require the same ID on every request. */
function jm_mobile_normalize_device_id($value): string {
    $value=trim((string)$value);
    if($value==='' ) return '';
    if(strlen($value)>64 || !preg_match('/^[A-Za-z0-9._:-]{8,64}$/D',$value)) {
        throw new InvalidArgumentException('Invalid device identifier.');
    }
    return $value;
}
function jm_mobile_request_device_id(array $input=[]): string {
    $value=$input['device_id']??$input['installation_id']??$_SERVER['HTTP_X_DEVICE_ID']??$_GET['device_id']??'';
    return jm_mobile_normalize_device_id($value);
}
function jm_mobile_device_matches(array $session,string $requestDeviceId): bool {
    $bound=trim((string)($session['device_id']??''));
    if($bound==='') return true; // Legacy sessions remain compatible until first device-aware refresh.
    return $requestDeviceId!=='' && hash_equals($bound,$requestDeviceId);
}

function jm_mobile_token(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
function jm_mobile_query(PDO $db, string $sql, array $params=[]): PDOStatement {
    $query=$db->prepare($sql); $query->execute($params); return $query;
}
function jm_mobile_login_attempt_keys(string $username, string $ip): array {
    $identity = strtolower(trim($username));
    return [
        'ip' => hash('sha256', 'ip|' . $identity . '|' . $ip),
        'account' => hash('sha256', 'account|' . $identity),
    ];
}

function jm_mobile_revoke_retired_refresh_session(PDO $db, string $refreshHash): bool {
    $retired = jm_mobile_query($db,
        'SELECT session_id FROM tbl_mobile_auth_retired_refresh
         WHERE refresh_hash=? AND expires_at>CURRENT_TIMESTAMP LIMIT 1',
        [$refreshHash])->fetch(PDO::FETCH_ASSOC);
    if (!$retired) return false;
    jm_mobile_query($db,
        'UPDATE tbl_mobile_auth_sessions SET revoked_at=CURRENT_TIMESTAMP
         WHERE id=? AND revoked_at IS NULL',
        [(int)$retired['session_id']]);
    return true;
}

function jm_mobile_role(array $actor, string $type, ?array $reseller): ?string {
    if ($type==='customer') return ($actor['status'] ?? '') === 'Active' ? 'customer' : null;
    if (($actor['status'] ?? '') !== 'Active') return null;
    $staffRole=(string)$actor['user_type'];
    if ($staffRole==='SuperAdmin') return 'superadmin';
    if ($staffRole==='Admin') return 'admin';
    if ($staffRole==='Agent' && $reseller && $reseller['status']==='active') return 'reseller';
    return null; // fail closed for disabled reseller/unsupported staff roles
}
function jm_mobile_reseller(PDO $db, int $staffId): ?array {
    static $hasTable = null;
    if ($hasTable === null) {
        $hasTable = (bool) jm_mobile_query($db,
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? LIMIT 1',
            ['tbl_resellers'])->fetchColumn();
    }
    if (!$hasTable) return null;
    return jm_mobile_query($db,'SELECT id,status FROM tbl_resellers WHERE user_id=? LIMIT 1',
        [$staffId])->fetch(PDO::FETCH_ASSOC) ?: null;
}
function jm_mobile_session_allowed(PDO $db, array $session): bool {
    $id = (int)($session['actor_id'] ?? 0);
    if ($id < 1) return false;

    if (($session['actor_type'] ?? '') === 'customer') {
        $actor = jm_mobile_query($db,
            'SELECT status FROM tbl_customers WHERE id=? LIMIT 1',
            [$id])->fetch(PDO::FETCH_ASSOC);
        return $actor && $actor['status'] === 'Active';
    }

    if (($session['actor_type'] ?? '') === 'staff') {
        $actor = jm_mobile_query($db,
            'SELECT user_type,status FROM tbl_users WHERE id=? LIMIT 1',
            [$id])->fetch(PDO::FETCH_ASSOC);

        if (!$actor || $actor['status'] !== 'Active') return false;

        if (in_array($actor['user_type'], ['Admin', 'SuperAdmin'], true)) {
            return true;
        }

        if ($actor['user_type'] === 'Agent') {
            $reseller = jm_mobile_reseller($db, $id);
            return $reseller && $reseller['status'] === 'active';
        }
    }

    return false;
}

function jm_mobile_resolve(PDO $db,string $username,string $password): ?array {
    $customer=jm_mobile_query($db,'SELECT id,username,fullname,password,portal_password_hash,status FROM tbl_customers WHERE username=? LIMIT 1',[$username])->fetch(PDO::FETCH_ASSOC);
    $staff=jm_mobile_query($db,'SELECT id,username,fullname,password,user_type,status FROM tbl_users WHERE username=? LIMIT 1',[$username])->fetch(PDO::FETCH_ASSOC);
    $matches=[];
    if ($customer && Password::customerVerify($password, (string)($customer['portal_password_hash'] ?? ''), (string)$customer['password'])) {
        $role=jm_mobile_role($customer,'customer',null);
        if ($role) {
            if (empty($customer['portal_password_hash'])) {
                jm_mobile_query($db,'UPDATE tbl_customers SET portal_password_hash=? WHERE id=?',[Password::customerHash($password),(int)$customer['id']]);
                $customer['portal_password_hash'] = 'migrated';
            }
            $matches[]=['type'=>'customer','actor'=>$customer,'role'=>$role,'reseller_id'=>null];
        }
    }
    $staffPassword = (string)($staff['password'] ?? '');
    $staffPasswordValid = $staffPassword !== '' && (
        (preg_match('/^\$2[aby]\$/', $staffPassword) && password_verify($password, $staffPassword)) ||
        (preg_match('/^[a-f0-9]{40}$/i', $staffPassword) && hash_equals(strtolower($staffPassword), sha1($password)))
    );
    if ($staff && $staffPasswordValid) {
        if (Password::_needsRehash($staffPassword)) {
            jm_mobile_query($db,'UPDATE tbl_users SET password=? WHERE id=?',[Password::_crypt($password),(int)$staff['id']]);
        }
        $reseller=$staff['user_type']==='Agent' ? jm_mobile_reseller($db,(int)$staff['id']) : null;
        $role=jm_mobile_role($staff,'staff',$reseller);
        if ($role) $matches[]=['type'=>'staff','actor'=>$staff,'role'=>$role,'reseller_id'=>($role==='reseller'?(int)$reseller['id']:null)];
    }
    return count($matches)===1 ? $matches[0] : null;
}
function jm_mobile_public_actor(array $identity): array {
    $actor=$identity['actor'];
    return ['id'=>(int)$actor['id'],'username'=>$actor['username'],'name'=>$actor['fullname'],
            'role'=>$identity['role'],'reseller_id'=>$identity['reseller_id']];
}
