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

    public static function record(DatabaseManager $database, string $owner, string $provider, string $method, string $endpoint, int $status, float $duration): void
    {
        // Request bodies, headers, query strings, credentials and response bodies are never persisted.
        $path = explode('?', $endpoint, 2)[0];
        $database->getConnection()->prepare('INSERT INTO webui_history (id, owner, provider, method, endpoint, status_code, duration_ms, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([bin2hex(random_bytes(16)), $owner, $provider, $method, substr($path, 0, 255), $status, $duration, time()]);
        $statement = $database->getConnection()->prepare('SELECT id FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC');
        $statement->execute([$owner]);
        foreach (array_slice($statement->fetchAll(), 100) as $row) {
            $database->getConnection()->prepare('DELETE FROM webui_history WHERE id = ? AND owner = ?')->execute([$row['id'], $owner]);
        }
    }

    public static function rows(DatabaseManager $database, string $owner): array
    {
        $statement = $database->getConnection()->prepare('SELECT provider, method, endpoint, status_code, duration_ms, created_at FROM webui_history WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT 50');
        $statement->execute([$owner]);
        return $statement->fetchAll();
    }
}
