<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class RequestHistory
{
    public static function redact(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 12) return '[redacted]';
        if (is_object($value)) $value = (array) $value;
        if (!is_array($value)) return is_string($value) ? (function_exists('mb_substr')?mb_substr($value, 0, 1000):substr($value,0,1000)) : $value;
        $clean = [];
        foreach (array_slice($value, 0, 100, true) as $key => $item) $clean[$key] = preg_match('/pass|secret|token|authorization|cookie|credential|private|api[_-]?key|session/i', (string) $key) ? '[redacted]' : self::redact($item, $depth + 1);
        return $clean;
    }

    public static function record(DatabaseManager $database, string $owner, string $provider, string $method, string $endpoint, int $status, float $duration): void
    {
        // Request bodies, headers, query strings, credentials and response bodies are never persisted.
        $path = explode('?', $endpoint, 2)[0];
        $database->getConnection()->prepare('INSERT INTO webui_history (id, owner, provider, method, endpoint, status_code, duration_ms, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([bin2hex(random_bytes(16)), $owner, $provider, $method, substr($path, 0, 255), $status, $duration, time()]);
        $statement = $database->getConnection()->prepare('SELECT id FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC');
        $statement->execute([$owner]);
        foreach (array_slice($statement->fetchAll(), 100) as $row) $database->getConnection()->prepare('DELETE FROM webui_history WHERE id = ? AND owner = ?')->execute([$row['id'], $owner]);
    }

    public static function rows(DatabaseManager $database, string $owner): array
    {
        $statement = $database->getConnection()->prepare('SELECT provider, method, endpoint, status_code, duration_ms, created_at FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT 50');
        $statement->execute([$owner]);
        return $statement->fetchAll();
    }
}
