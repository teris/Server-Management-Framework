<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * RFC 6238 TOTP (SHA-1, 30s, 6 digits) plus one-time recovery codes.
 * Secrets live only in webui-users.json (mode 0600); never logged.
 */
final class Totp
{
    public const SETTING_KEY = 'auth:totp_enabled';
    public const PERIOD = 30;
    public const DIGITS = 6;
    public const WINDOW = 1;
    public const RECOVERY_COUNT = 8;

    public static function featureEnabled(DatabaseManager $database): bool
    {
        return $database->setting(self::SETTING_KEY, false) === true;
    }

    /** @param array<string,mixed> $record */
    public static function userEnabled(array $record): bool
    {
        return ($record['totp_enabled'] ?? false) === true
            && is_string($record['totp_secret'] ?? null)
            && $record['totp_secret'] !== '';
    }

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes(max(16, $bytes)));
    }

    /** @return list<string> plaintext recovery codes (show once) */
    public static function generateRecoveryCodes(int $count = self::RECOVERY_COUNT): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4)));
        }
        return $codes;
    }

    /** @param list<string> $codes @return list<string> password_hash values */
    public static function hashRecoveryCodes(array $codes): array
    {
        $hashes = [];
        foreach ($codes as $code) {
            if (!is_string($code) || $code === '') {
                continue;
            }
            $hashes[] = password_hash(strtoupper(preg_replace('/\s+/', '', $code) ?? ''), PASSWORD_DEFAULT);
        }
        return $hashes;
    }

    public static function verify(string $secret, string $code, ?int $now = null): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/D', $code)) {
            return false;
        }
        $key = self::base32Decode($secret);
        if ($key === null || $key === '') {
            return false;
        }
        $now ??= time();
        $counter = intdiv($now, self::PERIOD);
        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            if (hash_equals(self::hotp($key, $counter + $offset), $code)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<string> $hashes
     * @return array{ok:bool,hashes:list<string>}
     */
    public static function consumeRecovery(array $hashes, string $code): array
    {
        $normalized = strtoupper(preg_replace('/\s+/', '', $code) ?? '');
        if ($normalized === '' || !preg_match('/^[A-F0-9]{8}$/D', $normalized)) {
            return ['ok' => false, 'hashes' => $hashes];
        }
        $next = [];
        $matched = false;
        foreach ($hashes as $hash) {
            if (!$matched && is_string($hash) && password_verify($normalized, $hash)) {
                $matched = true;
                continue;
            }
            if (is_string($hash)) {
                $next[] = $hash;
            }
        }
        return ['ok' => $matched, 'hashes' => $next];
    }

    public static function provisioningUri(string $secret, string $username, string $issuer = 'SMF WebUI'): string
    {
        $label = rawurlencode($issuer . ':' . $username);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/' . $label . '?' . $query;
    }

    /** Inline SVG QR for authenticator apps (no external image host). */
    public static function provisioningQrSvg(string $secret, string $username, string $issuer = 'SMF WebUI'): string
    {
        return QrSvg::render(self::provisioningUri($secret, $username, $issuer), 4, 4);
    }

    private static function hotp(string $key, int $counter): string
    {
        $bin = pack('N*', 0, $counter);
        $hash = hash_hmac('sha1', $bin, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = (
            ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff)
        ) % (10 ** self::DIGITS);
        return str_pad((string) $value, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }

    private static function base32Decode(string $secret): ?string
    {
        $secret = strtoupper(preg_replace('/\s+/', '', $secret) ?? '');
        if ($secret === '' || preg_match('/[^A-Z2-7]/', $secret) === 1) {
            return null;
        }
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($secret) as $char) {
            $pos = strpos($alphabet, $char);
            if ($pos === false) {
                return null;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }
        return $out;
    }
}
