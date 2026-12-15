<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class RequestHistory
{
    /** Header and structured field names that must never leave the workbench unmasked. */
    private const SENSITIVE_KEY = '/pass(?:word)?|secret|token|authorization|cookie|set-cookie|credential|private[_-]?key|api[_-]?key|session(?:[_-]?id)?|consumer[_-]?(?:key|secret)|application[_-]?secret|bearer|x-ovh|access[_-]?key|client[_-]?secret|^auth$/i';

    public static function isSensitiveKey(string $key): bool
    {
        return (bool) preg_match(self::SENSITIVE_KEY, $key);
    }

    public static function redact(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 12) {
            return '[redacted]';
        }
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (!is_array($value)) {
            if (!is_string($value)) {
                return $value;
            }
            if (preg_match('/^(?:Bearer|Basic|Token)\\s+\\S+/i', $value) === 1) {
                return '[redacted]';
            }
            return function_exists('mb_substr') ? mb_substr($value, 0, 1000) : substr($value, 0, 1000);
        }
        $clean = [];
        foreach (array_slice($value, 0, 100, true) as $key => $item) {
            $clean[$key] = self::isSensitiveKey((string) $key)
                ? '[redacted]'
                : self::redact($item, $depth + 1);
        }
        return $clean;
    }

    /** Redact map-style headers; also mask Authorization-like values under non-matching keys. */
    public static function redactHeaders(array $headers): array
    {
        $clean = [];
        foreach (array_slice($headers, 0, 100, true) as $key => $value) {
            if (self::isSensitiveKey((string) $key)) {
                $clean[$key] = '[redacted]';
                continue;
            }
            if (is_string($value) && preg_match('/^(?:Bearer|Basic|Token)\\s+\\S+/i', $value) === 1) {
                $clean[$key] = '[redacted]';
                continue;
            }
            $clean[$key] = self::redact($value);
        }
        return $clean;
    }

    /**
     * Persist metadata plus an optional redacted truncated response snapshot for diffs.
     * Request bodies, headers, query strings and credentials are never stored.
     */
    public static function record(
        DatabaseManager $database,
        string $owner,
        string $provider,
        string $method,
        string $endpoint,
        int $status,
        float $duration,
        ?string $redactedSnapshot = null
    ): string {
        $path = explode('?', $endpoint, 2)[0];
        $id = bin2hex(random_bytes(16));
        $database->getConnection()->prepare(
            'INSERT INTO webui_history (id, owner, provider, method, endpoint, status_code, duration_ms, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $owner, $provider, $method, substr($path, 0, 255), $status, $duration, time()]);
        if (is_string($redactedSnapshot) && $redactedSnapshot !== '') {
            $body = strlen($redactedSnapshot) > ResponsePreview::LIMIT
                ? substr($redactedSnapshot, 0, ResponsePreview::LIMIT) . "\n…"
                : $redactedSnapshot;
            try {
                $database->getConnection()->prepare(
                    'INSERT INTO webui_history_snapshots (id, owner, body_text, created_at) VALUES (?, ?, ?, ?)'
                )->execute([$id, $owner, $body, time()]);
            } catch (\PDOException) {
                // Table may be missing until migrate; metadata history still succeeds.
            }
        }
        $statement = $database->getConnection()->prepare('SELECT id FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC');
        $statement->execute([$owner]);
        foreach (array_slice($statement->fetchAll(), 100) as $row) {
            $database->getConnection()->prepare('DELETE FROM webui_history WHERE id = ? AND owner = ?')->execute([$row['id'], $owner]);
            try {
                $database->getConnection()->prepare('DELETE FROM webui_history_snapshots WHERE id = ? AND owner = ?')->execute([$row['id'], $owner]);
            } catch (\PDOException) {
            }
        }
        return $id;
    }

    public static function rows(DatabaseManager $database, string $owner): array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT h.id, h.provider, h.method, h.endpoint, h.status_code, h.duration_ms, h.created_at,'
            . ' CASE WHEN s.id IS NULL THEN 0 ELSE 1 END AS has_snapshot'
            . ' FROM webui_history h LEFT JOIN webui_history_snapshots s ON s.id = h.id AND s.owner = h.owner'
            . ' WHERE h.owner = ? ORDER BY h.created_at DESC, h.id DESC LIMIT 50'
        );
        try {
            $statement->execute([$owner]);
            return $statement->fetchAll();
        } catch (\PDOException) {
            $fallback = $database->getConnection()->prepare(
                'SELECT id, provider, method, endpoint, status_code, duration_ms, created_at FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT 50'
            );
            $fallback->execute([$owner]);
            return array_map(static fn (array $row): array => $row + ['has_snapshot' => 0], $fallback->fetchAll());
        }
    }

    public static function snapshot(DatabaseManager $database, string $owner, string $id): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            return null;
        }
        try {
            $statement = $database->getConnection()->prepare(
                'SELECT body_text FROM webui_history_snapshots WHERE id = ? AND owner = ?'
            );
            $statement->execute([$id, $owner]);
            $value = $statement->fetchColumn();
            return is_string($value) && $value !== '' ? $value : null;
        } catch (\PDOException) {
            return null;
        }
    }
}
