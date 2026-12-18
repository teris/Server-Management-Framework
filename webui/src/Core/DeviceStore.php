<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** B2 push-capable client devices (FCM token). Distinct from CS1 SyncDeviceStore. */
final class DeviceStore
{
    private const PLATFORMS = ['android', 'ios', 'windows', 'linux', 'macos', 'web', 'unknown'];

    public function __construct(private readonly DatabaseManager $database) {}

    /**
     * @return array{id:string,username:string,platform:string,push_enabled:bool,label:string,created_at:int,updated_at:int,last_seen_at:int,token_hint:string}
     */
    public function register(string $username, string $platform, string $pushToken, string $label = '', ?bool $pushEnabled = true): array
    {
        $username = trim($username);
        $platform = strtolower(trim($platform));
        $pushToken = trim($pushToken);
        $label = trim($label);
        if ($username === '' || $pushToken === '' || strlen($pushToken) > 4096) {
            throw new RuntimeException('device_invalid');
        }
        if (!in_array($platform, self::PLATFORMS, true)) {
            throw new RuntimeException('device_invalid');
        }
        if (strlen($label) > 160) {
            $label = substr($label, 0, 160);
        }
        $now = time();
        $existing = $this->findByToken($username, $pushToken);
        if ($existing !== null) {
            $this->database->getConnection()->prepare(
                'UPDATE webui_devices SET platform = ?, push_enabled = ?, label = ?, updated_at = ?, last_seen_at = ? WHERE id = ? AND username = ?'
            )->execute([
                $platform,
                ($pushEnabled ?? true) ? 1 : 0,
                $label !== '' ? $label : $existing['label'],
                $now,
                $now,
                $existing['id'],
                $username,
            ]);
            return $this->getOwned($username, $existing['id']) ?? throw new RuntimeException('device_invalid');
        }
        $id = bin2hex(random_bytes(16));
        $this->database->getConnection()->prepare(
            'INSERT INTO webui_devices (id, username, platform, push_token, push_enabled, label, created_at, updated_at, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $username,
            $platform,
            $pushToken,
            ($pushEnabled ?? true) ? 1 : 0,
            $label,
            $now,
            $now,
            $now,
        ]);
        return $this->getOwned($username, $id) ?? throw new RuntimeException('device_invalid');
    }

    public function delete(string $username, string $id): bool
    {
        $statement = $this->database->getConnection()->prepare(
            'DELETE FROM webui_devices WHERE id = ? AND username = ?'
        );
        $statement->execute([trim($id), trim($username)]);
        return $statement->rowCount() > 0;
    }

    public function setEnabled(string $username, string $id, bool $enabled): bool
    {
        $statement = $this->database->getConnection()->prepare(
            'UPDATE webui_devices SET push_enabled = ?, updated_at = ? WHERE id = ? AND username = ?'
        );
        $statement->execute([$enabled ? 1 : 0, time(), trim($id), trim($username)]);
        return $statement->rowCount() > 0;
    }

    /** @return list<array{id:string,username:string,platform:string,push_enabled:bool,label:string,created_at:int,updated_at:int,last_seen_at:int,token_hint:string}> */
    public function listForUser(string $username): array
    {
        $statement = $this->database->getConnection()->prepare(
            'SELECT id, username, platform, push_token, push_enabled, label, created_at, updated_at, last_seen_at
             FROM webui_devices WHERE username = ? ORDER BY updated_at DESC, id DESC'
        );
        $statement->execute([trim($username)]);
        $out = [];
        foreach ($statement->fetchAll() as $row) {
            if (is_array($row)) {
                $out[] = self::publicRow($row);
            }
        }
        return $out;
    }

    /** @return list<array{id:string,username:string,platform:string,push_token:string,push_enabled:bool,label:string}> */
    public function listPushEnabled(?string $username = null): array
    {
        if ($username !== null && $username !== '') {
            $statement = $this->database->getConnection()->prepare(
                'SELECT id, username, platform, push_token, push_enabled, label FROM webui_devices
                 WHERE push_enabled = 1 AND username = ?'
            );
            $statement->execute([$username]);
        } else {
            $statement = $this->database->getConnection()->query(
                'SELECT id, username, platform, push_token, push_enabled, label FROM webui_devices WHERE push_enabled = 1'
            );
        }
        $out = [];
        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (string) $row['id'],
                'username' => (string) $row['username'],
                'platform' => (string) $row['platform'],
                'push_token' => (string) $row['push_token'],
                'push_enabled' => ((int) $row['push_enabled']) === 1,
                'label' => (string) ($row['label'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array{id:string,username:string,platform:string,push_enabled:bool,label:string,created_at:int,updated_at:int,last_seen_at:int,token_hint:string}|null */
    public function getOwned(string $username, string $id): ?array
    {
        $statement = $this->database->getConnection()->prepare(
            'SELECT id, username, platform, push_token, push_enabled, label, created_at, updated_at, last_seen_at
             FROM webui_devices WHERE id = ? AND username = ? LIMIT 1'
        );
        $statement->execute([trim($id), trim($username)]);
        $row = $statement->fetch();
        return is_array($row) ? self::publicRow($row) : null;
    }

    /** @return array<string,mixed>|null */
    private function findByToken(string $username, string $token): ?array
    {
        $statement = $this->database->getConnection()->prepare(
            'SELECT id, username, platform, push_token, push_enabled, label, created_at, updated_at, last_seen_at
             FROM webui_devices WHERE username = ? AND push_token = ? LIMIT 1'
        );
        $statement->execute([$username, $token]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    /** @param array<string,mixed> $row */
    private static function publicRow(array $row): array
    {
        $token = (string) ($row['push_token'] ?? '');
        $hint = $token === '' ? '' : (substr($token, 0, 6) . '…' . substr($token, -4));
        return [
            'id' => (string) $row['id'],
            'username' => (string) $row['username'],
            'platform' => (string) $row['platform'],
            'push_enabled' => ((int) ($row['push_enabled'] ?? 0)) === 1,
            'label' => (string) ($row['label'] ?? ''),
            'created_at' => (int) ($row['created_at'] ?? 0),
            'updated_at' => (int) ($row['updated_at'] ?? 0),
            'last_seen_at' => (int) ($row['last_seen_at'] ?? 0),
            'token_hint' => $hint,
        ];
    }
}
