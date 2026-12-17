<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Per-request correlation id for structured logs. Never logs secrets or bodies.
 */
final class RequestContext
{
    private static ?string $id = null;

    public static function id(): string
    {
        if (self::$id !== null) {
            return self::$id;
        }
        $incoming = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
        if (is_string($incoming) && preg_match('/^[A-Za-z0-9._-]{8,128}$/', $incoming) === 1) {
            self::$id = $incoming;
        } else {
            self::$id = bin2hex(random_bytes(16));
        }
        return self::$id;
    }

    /** Clear cached id between isolated contract runs in the same PHP process. */
    public static function reset(): void
    {
        self::$id = null;
    }

    public static function bindHeader(): void
    {
        header('X-Request-Id: ' . self::id());
    }

    /**
     * @param array<string, scalar|null> $fields
     */
    public static function log(string $event, array $fields = []): void
    {
        $safe = [
            'event' => $event,
            'request_id' => self::id(),
        ];
        foreach ($fields as $key => $value) {
            if (!is_string($key) || $key === '' || preg_match('/pass|secret|token|key|cookie|authorization/i', $key) === 1) {
                continue;
            }
            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $safe[$key] = $value;
            } elseif (is_string($value)) {
                $safe[$key] = strlen($value) > 200 ? substr($value, 0, 200) . '…' : $value;
            }
        }
        error_log('smf-webui ' . json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
