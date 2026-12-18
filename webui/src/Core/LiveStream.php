<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * B4 optional Server-Sent Events feed (notifications + provider.health).
 * Feature flag: SMF_WEBUI_SSE=1. Fallback remains client polling.
 */
final class LiveStream
{
    public static function enabled(): bool
    {
        $flag = getenv('SMF_WEBUI_SSE');
        return $flag === '1' || strcasecmp((string) $flag, 'true') === 0;
    }

    /** @return list<string> */
    public static function parseChannels(?string $raw): array
    {
        $allowed = ['notifications', 'provider.health'];
        if ($raw === null || trim($raw) === '') {
            return $allowed;
        }
        $parts = array_map('trim', explode(',', $raw));
        $out = [];
        foreach ($parts as $part) {
            if (in_array($part, $allowed, true)) {
                $out[] = $part;
            }
        }
        return $out !== [] ? array_values(array_unique($out)) : $allowed;
    }

    /**
     * Blocking SSE loop. Caller must not have sent other body output.
     * @param list<string> $channels
     */
    public static function stream(
        DatabaseManager $database,
        Auth $auth,
        array $channels,
        int $maxSeconds = 55
    ): never {
        if (!self::enabled()) {
            JsonApi::fail('sse_disabled', 404, 'SSE stream is disabled (set SMF_WEBUI_SSE=1).');
        }
        if (!headers_sent()) {
            header('Content-Type: text/event-stream; charset=UTF-8');
            header('Cache-Control: no-cache, no-store');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');
        }
        // Drop PHP output buffering for progressive flush.
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');

        $username = $auth->username();
        $preferences = UiState::preferences($database, $username);
        $started = time();
        $lastNotification = 0;
        $lastHealth = 0;
        $cursorNotif = is_numeric($_GET['since_notification'] ?? null) ? (int) $_GET['since_notification'] : 0;
        $cursorHealth = is_numeric($_GET['since_health'] ?? null) ? (int) $_GET['since_health'] : 0;

        self::emit('ready', [
            'channels' => $channels,
            'webui_version' => WebUiVersion::VERSION,
            'polling_fallback' => true,
        ]);

        while ((time() - $started) < $maxSeconds) {
            if (connection_aborted()) {
                exit;
            }
            if (in_array('notifications', $channels, true)) {
                foreach (self::newNotifications($database, $username, $preferences, $cursorNotif) as $item) {
                    $cursorNotif = max($cursorNotif, (int) ($item['created_at'] ?? 0));
                    self::emit('notifications', $item);
                    $lastNotification = time();
                }
            }
            if (in_array('provider.health', $channels, true)) {
                foreach (self::newHealthEvents($database, $cursorHealth) as $item) {
                    $cursorHealth = max($cursorHealth, (int) ($item['created_at'] ?? 0));
                    self::emit('provider.health', $item);
                    $lastHealth = time();
                }
            }
            if ((time() - max($started, $lastNotification, $lastHealth)) >= 15) {
                self::emit('ping', ['t' => time()]);
                $lastNotification = time();
            }
            flush();
            usleep(800000);
        }
        self::emit('bye', [
            'since_notification' => $cursorNotif,
            'since_health' => $cursorHealth,
            'reconnect_hint_seconds' => 5,
        ]);
        exit;
    }

    /** @param array<string,mixed> $data */
    private static function emit(string $event, array $data): void
    {
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
        flush();
    }

    /**
     * @param array<string,mixed> $preferences
     * @return list<array<string,mixed>>
     */
    private static function newNotifications(
        DatabaseManager $database,
        string $username,
        array $preferences,
        int $since
    ): array {
        $muted = NotificationCenter::mutedTypes($preferences);
        $statement = $database->getConnection()->prepare(
            "SELECT n.id, n.type, n.severity, n.title_key, n.link, n.provider, n.created_at
             FROM webui_notifications n
             WHERE (n.audience = '' OR n.audience = ?) AND n.created_at > ?
             ORDER BY n.created_at ASC, n.id ASC LIMIT 50"
        );
        $statement->execute([$username, $since]);
        $out = [];
        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string) ($row['type'] ?? '');
            if (in_array($type, $muted, true)) {
                continue;
            }
            $out[] = [
                'id' => (string) $row['id'],
                'type' => $type,
                'severity' => (string) ($row['severity'] ?? 'info'),
                'title_key' => (string) ($row['title_key'] ?? ''),
                'link' => (string) ($row['link'] ?? '?'),
                'provider' => (string) ($row['provider'] ?? ''),
                'created_at' => (int) ($row['created_at'] ?? 0),
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function newHealthEvents(DatabaseManager $database, int $since): array
    {
        $statement = $database->getConnection()->prepare(
            "SELECT id, type, provider, actor, target, payload_json, created_at
             FROM webui_events
             WHERE type = 'provider.health' AND created_at > ?
             ORDER BY created_at ASC, id ASC LIMIT 50"
        );
        $statement->execute([$since]);
        $out = [];
        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $payload = [];
            try {
                $decoded = json_decode((string) ($row['payload_json'] ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
                $payload = is_array($decoded) ? RequestHistory::redact($decoded) : [];
            } catch (\JsonException) {
                $payload = [];
            }
            $out[] = [
                'id' => (string) $row['id'],
                'provider' => (string) ($row['provider'] ?? ''),
                'target' => (string) ($row['target'] ?? ''),
                'payload' => $payload,
                'created_at' => (int) ($row['created_at'] ?? 0),
            ];
        }
        return $out;
    }
}
