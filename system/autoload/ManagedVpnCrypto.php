<?php
final class ManagedVpnCrypto
{
    private const KEY_FILE = "/etc/jm-managed-vpn/encryption.key";
    private static function key(): string
    {
        if (!function_exists("sodium_crypto_secretbox")) throw new RuntimeException("VPN encryption unavailable.");
        $key = @file_get_contents(self::KEY_FILE);
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException("VPN encryption key unavailable.");
        return $key;
    }
    public static function encrypt(string $plaintext): array
    {
        if ($plaintext === "") throw new InvalidArgumentException("Empty VPN key.");
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return ["ciphertext" => sodium_crypto_secretbox($plaintext, $nonce, self::key()), "nonce" => $nonce];
    }
    public static function decrypt(string $ciphertext, string $nonce): string
    {
        if (strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException("Invalid VPN key record.");
        $plain = sodium_crypto_secretbox_open($ciphertext, $nonce, self::key());
        if (!is_string($plain)) throw new RuntimeException("VPN key authentication failed.");
        return $plain;
    }
}
