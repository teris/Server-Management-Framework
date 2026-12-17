<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * Optional encrypt-at-rest for DB secrets (webhook HMAC keys).
 * Enable with env SMF_WEBUI_DATA_KEY = 64 hex chars (32 bytes) or base64 of 32 bytes.
 * Prefers libsodium secretbox; falls back to OpenSSL AES-256-GCM.
 * API tokens stay SHA-256 digests only (no reversible storage).
 */
final class SecretAtRest
{
    private const PREFIX_SODIUM = 'enc:v1:';
    private const PREFIX_OPENSSL = 'enc:v1o:';

    public static function isEnabled(): bool
    {
        return self::keyBytes() !== null;
    }

    public static function seal(string $plaintext): string
    {
        $key = self::keyBytes();
        if ($key === null) {
            return $plaintext;
        }
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($plaintext, $nonce, $key);
            return self::PREFIX_SODIUM . self::b64($nonce . $cipher);
        }
        if (function_exists('openssl_encrypt')) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if ($cipher === false) {
                throw new RuntimeException('secret_at_rest_encrypt_failed');
            }
            return self::PREFIX_OPENSSL . self::b64($iv . $tag . $cipher);
        }
        throw new RuntimeException('secret_at_rest_crypto_unavailable');
    }

    public static function open(string $stored): string
    {
        if (str_starts_with($stored, self::PREFIX_SODIUM)) {
            $key = self::requireKey();
            if (!function_exists('sodium_crypto_secretbox_open')) {
                throw new RuntimeException('secret_at_rest_sodium_required');
            }
            $raw = self::unb64(substr($stored, strlen(self::PREFIX_SODIUM)));
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
            if ($plain === false) {
                throw new RuntimeException('secret_at_rest_decrypt_failed');
            }
            return $plain;
        }
        if (str_starts_with($stored, self::PREFIX_OPENSSL)) {
            $key = self::requireKey();
            if (!function_exists('openssl_decrypt')) {
                throw new RuntimeException('secret_at_rest_openssl_required');
            }
            $raw = self::unb64(substr($stored, strlen(self::PREFIX_OPENSSL)));
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $cipher = substr($raw, 28);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
            if ($plain === false) {
                throw new RuntimeException('secret_at_rest_decrypt_failed');
            }
            return $plain;
        }
        return $stored;
    }

    private static function requireKey(): string
    {
        $key = self::keyBytes();
        if ($key === null) {
            throw new RuntimeException('secret_at_rest_key_missing');
        }
        return $key;
    }

    private static function keyBytes(): ?string
    {
        $raw = getenv('SMF_WEBUI_DATA_KEY');
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $raw = trim($raw);
        if (preg_match('/^[0-9a-fA-F]{64}$/D', $raw)) {
            $bin = hex2bin($raw);
            return is_string($bin) && strlen($bin) === 32 ? $bin : null;
        }
        $decoded = base64_decode($raw, true);
        return is_string($decoded) && strlen($decoded) === 32 ? $decoded : null;
    }

    private static function b64(string $raw): string
    {
        if (function_exists('sodium_bin2base64')) {
            return sodium_bin2base64($raw, SODIUM_BASE64_VARIANT_ORIGINAL);
        }
        return base64_encode($raw);
    }

    private static function unb64(string $encoded): string
    {
        if (function_exists('sodium_base642bin')) {
            return sodium_base642bin($encoded, SODIUM_BASE64_VARIANT_ORIGINAL);
        }
        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            throw new RuntimeException('secret_at_rest_decode_failed');
        }
        return $decoded;
    }
}
