<?php
declare(strict_types=1);
require __DIR__.'/../../system/autoload/Password.php';

$modern = Password::_crypt('Correct Horse Battery');
if (strlen($modern) !== 60 || !Password::_verify('Correct Horse Battery', $modern)) {
    throw new RuntimeException('Staff passwords must use a verifiable bcrypt hash.');
}
if (Password::_verify('wrong', $modern) ||
    !Password::_verify('legacy', sha1('legacy')) ||
    !Password::_needsRehash(sha1('legacy'))) {
    throw new RuntimeException('Wrong passwords must fail and legacy SHA-1 hashes must be upgraded.');
}
$customerHash = Password::customerHash('customer-secret');
if (!Password::customerVerify('customer-secret', $customerHash) || Password::customerVerify('wrong', $customerHash)) {
    throw new RuntimeException('Customer portal hashes must verify without plaintext storage.');
}
if (!Password::customerVerify('legacy-secret', '', 'legacy-secret')) {
    throw new RuntimeException('Legacy customer login must remain available for one-time migration.');
}

$chapId = "01";
$challengeHex = "0102030405060708090a0b0c0d0e0f10";
$chapResponse = "0x" . $chapId . md5(hex2bin($chapId) . 'chap-secret' . hex2bin($challengeHex));
if (!Password::chap_verify('chap-secret', $chapResponse, '0x' . $challengeHex) ||
    Password::chap_verify('wrong-secret', $chapResponse, '0x' . $challengeHex)) {
    throw new RuntimeException('CHAP must accept only a correctly calculated response.');
}
echo "PASS: modern staff/customer hashing, legacy upgrade and CHAP verification\n";
