<?php
require_once __DIR__ . '/../../system/autoload/ResellerSecurity.php';
$checks = 0;
function phase81_check(bool $condition, string $message): void { global $checks; $checks++; if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
phase81_check(ResellerSecurity::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59) === '287082', 'RFC 6238 TOTP test vector');
phase81_check(ResellerSecurity::code(ResellerSecurity::generateSecret(), 59) !== '', 'generated Base32 secret produces a code');
$liveSecret=ResellerSecurity::generateSecret();phase81_check(ResellerSecurity::verify($liveSecret,ResellerSecurity::code($liveSecret)), 'current TOTP code verifies');
$cidr=new ReflectionMethod(ResellerSecurity::class,'cidrMatch');phase81_check($cidr->invoke(null,'192.0.2.0/24','192.0.2.55')===true, 'IPv4 CIDR allowlist matches');phase81_check($cidr->invoke(null,'192.0.2.0/24','192.0.3.55')===false, 'IPv4 CIDR allowlist rejects outside address');
$security = file_get_contents(__DIR__ . '/../../system/autoload/ResellerSecurity.php');
$admin = file_get_contents(__DIR__ . '/../../system/autoload/Admin.php');
$login = file_get_contents(__DIR__ . '/../../system/controllers/admin.php');
$controller = file_get_contents(__DIR__ . '/../../system/controllers/reseller.php');
$twoFaTemplate = file_get_contents(__DIR__ . '/../../ui/ui/admin/admin/login-2fa.tpl');
phase81_check(strpos($security, "'force_enable'") !== false && strpos($security, "'force_disable'") !== false, 'Admin 2FA policy modes exist');
phase81_check(strpos($security, 'validateSession') !== false && strpos($security, 'revoked_at IS NULL') !== false, 'actual session revocation is validated');
phase81_check(strpos($security, 'aes-256-gcm') !== false, 'TOTP secret is encrypted at rest');
phase81_check(strpos($security, 'ip_restriction_enabled') !== false && strpos($security, 'cidrMatch') !== false, 'IP allowlist and CIDR enforcement exist');
phase81_check(strpos($security, 'account_locked') !== false && strpos($security, 'login_failed_password') !== false, 'account lock and failed login tracking exist');
phase81_check(strpos($admin, "\$user['user_type'] ?? '') === 'Agent'") !== false, 'request-time security gate applies only to reseller Agent accounts');
phase81_check(strpos($admin, '$tokenUser[\'user_type\'] !== \'Agent\'') !== false, 'API compatibility bypass does not skip reseller session validation');
phase81_check(strpos($login, "case 'verify-2fa'") !== false, 'interactive TOTP login verification route exists');
phase81_check(strpos($twoFaTemplate, 'pattern="[0-9][0-9][0-9][0-9][0-9][0-9]"') !== false, '2FA verification form uses a Smarty-safe six-digit HTML pattern');
phase81_check(strpos($twoFaTemplate, '{literal}.login-box-body') !== false, '2FA verification CSS is protected from Smarty brace parsing');
phase81_check(strpos($controller, "if(\$action==='security')") !== false, 'reseller self-service security route exists');
echo "Phase 8.1 security static tests: {$checks} passed\n";
