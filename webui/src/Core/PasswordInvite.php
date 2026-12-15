<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * One-time initial-password invites in the WebUI state directory (no mail provider).
 * Plaintext token is returned once; only a SHA-256 digest is stored (0600 files).
 */
final class PasswordInvite
{
    public const TTL_SECONDS = 172800;
    public const MAX_PENDING = 50;

    public static function directory(string $stateDirectory): string
    {
        return rtrim($stateDirectory, '/\\') . DIRECTORY_SEPARATOR . 'password-invites';
    }

    /** @return array{id:string,token:string,username:string,expires_at:int,url:string} */
    public static function issue(string $stateDirectory, string $username, string $actor): array
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $username) || $actor === '') {
            throw new RuntimeException('user_invalid');
        }
        $dir = self::directory($stateDirectory);
        self::ensureDirectory($dir);
        self::purgeExpired($dir);
        $pending = glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [];
        if (count($pending) >= self::MAX_PENDING) {
            throw new RuntimeException('invite_limit');
        }
        $id = bin2hex(random_bytes(16));
        $token = bin2hex(random_bytes(32));
        $expires = time() + self::TTL_SECONDS;
        $payload = [
            'id' => $id,
            'username' => $username,
            'token_hash' => hash('sha256', $token),
            'created_at' => time(),
            'expires_at' => $expires,
            'created_by' => substr($actor, 0, 128),
            'used_at' => null,
        ];
        self::writeAtomic($dir . DIRECTORY_SEPARATOR . $id . '.json', $payload);
        return [
            'id' => $id,
            'token' => $token,
            'username' => $username,
            'expires_at' => $expires,
            'url' => '?route=password-setup&token=' . rawurlencode($token),
        ];
    }

    /** @return array{id:string,username:string,expires_at:int}|null */
    public static function inspect(string $stateDirectory, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $dir = self::directory($stateDirectory);
        if (!is_dir($dir)) {
            return null;
        }
        self::purgeExpired($dir);
        $match = self::findByToken($dir, $token);
        if ($match === null || $match['used_at'] !== null || time() >= (int) $match['expires_at']) {
            return null;
        }
        return [
            'id' => (string) $match['id'],
            'username' => (string) $match['username'],
            'expires_at' => (int) $match['expires_at'],
        ];
    }

    /** Consumes the invite and sets the password; invalid afterwards. */
    public static function consume(string $stateDirectory, string $token, string $password, UserStore $store): string
    {
        $info = self::inspect($stateDirectory, $token);
        if ($info === null) {
            throw new RuntimeException('invite_invalid');
        }
        $dir = self::directory($stateDirectory);
        $path = $dir . DIRECTORY_SEPARATOR . $info['id'] . '.json';
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('invite_unavailable');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('invite_unavailable');
            }
            $raw = @file_get_contents($path);
            if ($raw === false) {
                throw new RuntimeException('invite_invalid');
            }
            $row = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($row)
                || !hash_equals((string) ($row['token_hash'] ?? ''), hash('sha256', $token))
                || ($row['used_at'] ?? null) !== null
                || time() >= (int) ($row['expires_at'] ?? 0)
                || (string) ($row['username'] ?? '') !== $info['username']) {
                throw new RuntimeException('invite_invalid');
            }
            $store->applyInvitePassword($info['username'], $password);
            $row['used_at'] = time();
            self::writeAtomic($path, $row);
            return $info['username'];
        } finally {
            fclose($lock);
            @unlink($path . '.lock');
        }
    }

    private static function findByToken(string $dir, string $token): ?array
    {
        $digest = hash('sha256', $token);
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                continue;
            }
            try {
                $row = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            if (is_array($row) && hash_equals((string) ($row['token_hash'] ?? ''), $digest)) {
                return $row;
            }
        }
        return null;
    }

    private static function purgeExpired(string $dir): void
    {
        $now = time();
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                continue;
            }
            try {
                $row = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                @unlink($file);
                continue;
            }
            if (!is_array($row)) {
                @unlink($file);
                continue;
            }
            $used = $row['used_at'] ?? null;
            $expires = (int) ($row['expires_at'] ?? 0);
            if ($used !== null || $expires <= $now) {
                @unlink($file);
            }
        }
    }

    private static function ensureDirectory(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }
        $mask = umask(0077);
        try {
            if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new RuntimeException('invite_unavailable');
            }
        } finally {
            umask($mask);
        }
        @chmod($dir, 0700);
    }

    private static function writeAtomic(string $path, array $payload): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $temporary = tempnam(dirname($path), '.invite-');
        if ($temporary === false) {
            throw new RuntimeException('invite_unavailable');
        }
        $mask = umask(0077);
        try {
            if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
                throw new RuntimeException('invite_unavailable');
            }
            @chmod($path, 0600);
        } finally {
            umask($mask);
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
