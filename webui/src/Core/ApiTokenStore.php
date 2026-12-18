<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * Personal/device API tokens. Plaintext is returned only once at creation.
 * Stored value is SHA-256 hex of the secret (same digest style as sessions).
 */
final class ApiTokenStore
{
    public const SCOPES = ['read', 'sync', 'operate', 'admin'];

    public function __construct(private readonly DatabaseManager $database) {}

    /** @param list<string> $scopes */
    public function create(string $username, string $name, array $scopes, ?int $expiresAt = null): array
    {
        $name = trim($name);
        if ($username === '' || $name === '' || strlen($name) > 160) {
            throw new RuntimeException('api_token_invalid');
        }
        $scopes = array_values(array_unique(array_filter($scopes, static fn ($s) => in_array($s, self::SCOPES, true))));
        if ($scopes === []) {
            throw new RuntimeException('api_token_scopes_required');
        }
        $secret = 'smf_' . bin2hex(random_bytes(24));
        $id = bin2hex(random_bytes(16));
        $prefix = substr($secret, 0, 12);
        $hash = hash('sha256', $secret);
        $now = time();
        $this->database->getConnection()->prepare(
            'INSERT INTO webui_api_tokens (id, username, name, token_prefix, token_hash, scopes_json, created_at, last_used_at, revoked_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?)'
        )->execute([
            $id,
            $username,
            $name,
            $prefix,
            $hash,
            json_encode($scopes, JSON_THROW_ON_ERROR),
            $now,
            $expiresAt,
        ]);
        return [
            'id' => $id,
            'name' => $name,
            'token' => $secret,
            'token_prefix' => $prefix,
            'scopes' => $scopes,
            'created_at' => $now,
            'expires_at' => $expiresAt,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function listForUser(string $username): array
    {
        $statement = $this->database->getConnection()->prepare(
            'SELECT id, name, token_prefix, scopes_json, created_at, last_used_at, revoked_at, expires_at
             FROM webui_api_tokens WHERE username = ? ORDER BY created_at DESC'
        );
        $statement->execute([$username]);
        return array_map([$this, 'mapRow'], $statement->fetchAll());
    }

    public function revoke(string $username, string $id): bool
    {
        $statement = $this->database->getConnection()->prepare(
            'UPDATE webui_api_tokens SET revoked_at = ? WHERE id = ? AND username = ? AND revoked_at IS NULL'
        );
        $statement->execute([time(), $id, $username]);
        return $statement->rowCount() > 0;
    }

    /**
     * @return array{username:string,scopes:list<string>,id:string}|null
     */
    public function authenticate(string $bearer): ?array
    {
        $bearer = trim($bearer);
        if ($bearer === '' || !str_starts_with($bearer, 'smf_') || strlen($bearer) > 128) {
            return null;
        }
        $hash = hash('sha256', $bearer);
        $statement = $this->database->getConnection()->prepare(
            'SELECT id, username, scopes_json, revoked_at, expires_at FROM webui_api_tokens WHERE token_hash = ? LIMIT 1'
        );
        $statement->execute([$hash]);
        $row = $statement->fetch();
        if (!is_array($row) || $row['revoked_at'] !== null) {
            return null;
        }
        if ($row['expires_at'] !== null && (int) $row['expires_at'] < time()) {
            return null;
        }
        $scopes = json_decode((string) $row['scopes_json'], true);
        if (!is_array($scopes)) {
            return null;
        }
        $this->database->getConnection()->prepare(
            'UPDATE webui_api_tokens SET last_used_at = ? WHERE id = ?'
        )->execute([time(), $row['id']]);
        return [
            'id' => (string) $row['id'],
            'username' => (string) $row['username'],
            'scopes' => array_values(array_filter($scopes, static fn ($s) => is_string($s))),
        ];
    }

    /** @param array<string,mixed> $row */
    private function mapRow(array $row): array
    {
        $scopes = json_decode((string) ($row['scopes_json'] ?? '[]'), true);
        return [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'token_prefix' => (string) $row['token_prefix'],
            'scopes' => is_array($scopes) ? array_values($scopes) : [],
            'created_at' => (int) $row['created_at'],
            'last_used_at' => $row['last_used_at'] !== null ? (int) $row['last_used_at'] : null,
            'revoked_at' => $row['revoked_at'] !== null ? (int) $row['revoked_at'] : null,
            'expires_at' => $row['expires_at'] !== null ? (int) $row['expires_at'] : null,
        ];
    }
}
