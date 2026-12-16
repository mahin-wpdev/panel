<?php

/**
 *  PHP Mikrotik Billing (https://github.com/hotspotbilling/phpnuxbill/)
 *  by the PHPNuxBill upstream contributors
 **/

class Password
{

    public static function _crypt($password)
    {
        return password_hash((string)$password, PASSWORD_DEFAULT);
    }

    public static function _verify($user_input, $hashed_password)
    {
        $stored = (string)$hashed_password;
        if (preg_match('/^\$2[aby]\$|^\$argon2/i', $stored)) {
            return password_verify((string)$user_input, $stored);
        }
        // Backward compatibility for existing SHA-1 staff hashes.
        return (bool)preg_match('/^[a-f0-9]{40}$/i', $stored)
            && hash_equals(strtolower($stored), sha1((string)$user_input));
    }

    public static function _needsRehash($hashed_password)
    {
        $stored = (string)$hashed_password;
        if (!preg_match('/^\$2[aby]\$|^\$argon2/i', $stored)) {
            return true;
        }
        return password_needs_rehash($stored, PASSWORD_DEFAULT);
    }

    public static function _uverify($user_input, $hashed_password)
    {
        return hash_equals((string)$hashed_password, (string)$user_input);
    }

    public static function customerHash($password)
    {
        return password_hash((string)$password, PASSWORD_DEFAULT);
    }

    public static function customerVerify($user_input, $portal_hash, $legacy_plaintext = null)
    {
        $hash = (string)$portal_hash;
        if ($hash !== '') {
            return password_verify((string)$user_input, $hash);
        }
        return $legacy_plaintext !== null
            && hash_equals((string)$legacy_plaintext, (string)$user_input);
    }

    public static function _gen()
    {
        $pass = substr(str_shuffle(str_repeat('ABCDEFGHIJKLMNPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz@#!123456789', 8)), 0, 8);
        return $pass;
    }

    /**
     * verify CHAP password
     * @param string $realPassword
     * @param string $CHAPassword
     * @param string $CHAPChallenge
     * @return bool
     */
    public static function chap_verify($realPassword, $CHAPassword, $CHAPChallenge)
    {
        $chap = preg_replace('/^0x/i', '', trim((string)$CHAPassword));
        $challenge = preg_replace('/^0x/i', '', trim((string)$CHAPChallenge));
        if (!preg_match('/^[a-f0-9]{34}$/i', $chap) ||
            $challenge === '' || (strlen($challenge) % 2) !== 0 ||
            !preg_match('/^[a-f0-9]+$/i', $challenge)) {
            return false;
        }
        $chapId = substr($chap, 0, 2);
        $identifier = hex2bin($chapId);
        $challengeBytes = hex2bin($challenge);
        if ($identifier === false || $challengeBytes === false) return false;
        $expected = $chapId . md5($identifier . (string)$realPassword . $challengeBytes);
        return hash_equals(strtolower($expected), strtolower($chap));
    }
}
