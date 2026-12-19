<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * Registered client devices for CS1 Connection Sync (X25519 sealed-box recipients).
 */
final class SyncDeviceStore
{
    public const ALG = 'x25519-sealedbox-v1';

    public function __construct(private readonly DatabaseManager $database) {}

    /**
     * @return array{device_id:string,username:string,platform:string,public_key:string,algorithm:string,created_at:int,updated_at:int}
     */
    public function register(string $username, string $deviceId, string $platform, string $publicKeyB64): array
    {
        $deviceId = trim($deviceId);
        $platform = strtolower(trim($platform));
        $publicKeyB64 = trim($publicKeyB64);
        if ($username === '' || $deviceId === '' || strlen($deviceId) > 64) {
            throw new RuntimeException('sync_device_invalid');
        }
        if (!preg_match('/^[a-z0-9._-]{1,32}$/D', $platform)) {
            throw new RuntimeException('sync_device_invalid');
        }
        $raw = base64_decode($publicKeyB64, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new RuntimeException('sync_device_invalid');
        }
        // Re-encode to canonical base64 without whitespace.
        $publicKeyB64 = base64_encode($raw);
        $now = time();
        $existing = $this->get($deviceId);
        if ($existing !== null && $existing['username'] !== $username) {
            throw new RuntimeException('sync_device_forbidden');
        }
        if ($existing !== null) {
            $this->database->getConnection()->prepare(
                'UPDATE webui_sync_devices SET platform = ?, public_key = ?, algorithm = ?, updated_at = ? WHERE device_id = ? AND username = ?'
            )->execute([$platform, $publicKeyB64, self::ALG, $now, $deviceId, $username]);
            return $this->get($deviceId) ?? throw new RuntimeException('sync_device_invalid');
        }
        $this->database->getConnection()->prepare(
            'INSERT INTO webui_sync_devices (device_id, username, platform, public_key, algorithm, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$deviceId, $username, $platform, $publicKeyB64, self::ALG, $now, $now]);
        return $this->get($deviceId) ?? throw new RuntimeException('sync_device_invalid');
    }

    /**
     * @return array{device_id:string,username:string,platform:string,public_key:string,algorithm:string,created_at:int,updated_at:int}|null
     */
    public function get(string $deviceId): ?array
    {
        $deviceId = trim($deviceId);
        if ($deviceId === '') {
            return null;
        }
        $statement = $this->database->getConnection()->prepare(
            'SELECT device_id, username, platform, public_key, algorithm, created_at, updated_at
             FROM webui_sync_devices WHERE device_id = ? LIMIT 1'
        );
        $statement->execute([$deviceId]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        return [
            'device_id' => (string) $row['device_id'],
            'username' => (string) $row['username'],
            'platform' => (string) $row['platform'],
            'public_key' => (string) $row['public_key'],
            'algorithm' => (string) $row['algorithm'],
            'created_at' => (int) $row['created_at'],
            'updated_at' => (int) $row['updated_at'],
        ];
    }

    public function publicKeyBytes(string $deviceId): ?string
    {
        $row = $this->get($deviceId);
        if ($row === null) {
            return null;
        }
        $raw = base64_decode($row['public_key'], true);
        return is_string($raw) && strlen($raw) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES ? $raw : null;
    }

    /**
     * Client Apps (Manage/Monitor) that registered for Connection Sync (CS1).
     * @return list<array{device_id:string,username:string,platform:string,algorithm:string,created_at:int,updated_at:int}>
     */
    public function listForUser(string $username): array
    {
        $statement = $this->database->getConnection()->prepare(
            'SELECT device_id, username, platform, algorithm, created_at, updated_at
             FROM webui_sync_devices WHERE username = ? ORDER BY updated_at DESC, device_id ASC'
        );
        $statement->execute([trim($username)]);
        $out = [];
        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'device_id' => (string) $row['device_id'],
                'username' => (string) $row['username'],
                'platform' => (string) $row['platform'],
                'algorithm' => (string) $row['algorithm'],
                'created_at' => (int) $row['created_at'],
                'updated_at' => (int) $row['updated_at'],
            ];
        }
        return $out;
    }

    public function deleteForUser(string $username, string $deviceId): bool
    {
        $statement = $this->database->getConnection()->prepare(
            'DELETE FROM webui_sync_devices WHERE device_id = ? AND username = ?'
        );
        $statement->execute([trim($deviceId), trim($username)]);
        return $statement->rowCount() > 0;
    }
}
