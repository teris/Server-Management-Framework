<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * In-app notification inbox fed from EventBus (and live metric alerts).
 * Bodies are always redacted. Mute/quiet hours live in UiState preferences.
 */
final class NotificationCenter
{
    /** Event types / activity actions that become inbox rows. */
    private const MAP = [
        'metric.threshold' => ['severity' => 'warning', 'title_key' => 'notification_metric_threshold', 'link' => '?'],
        'analytics.kpi' => ['severity' => 'warning', 'title_key' => 'notification_analytics_kpi', 'link' => '?route=opensearch'],
        'webhook.test' => ['severity' => 'info', 'title_key' => 'notification_webhook_test', 'link' => '?route=audit&tab=webhooks'],
        'provider.health' => ['severity' => 'danger', 'title_key' => 'notification_provider_health', 'link' => '?route=connections'],
        'certificate.expiry' => ['severity' => 'warning', 'title_key' => 'notification_certificate_expiry', 'link' => '?route=letsencrypt'],
        'certificate.expiry.critical' => ['severity' => 'danger', 'title_key' => 'notification_certificate_expiry', 'link' => '?route=letsencrypt'],
    ];

    /** Types offered in Settings → Notifications mute list (stable order). */
    public const MUTE_TYPES = [
        'metric.threshold',
        'analytics.kpi',
        'webhook.test',
        'provider.health',
        'certificate.expiry',
        'certificate.expiry.critical',
    ];

    /** i18n key for a mute checkbox label (never the raw type id). */
    public static function muteLabelKey(string $type): string
    {
        return 'notifications_mute_' . str_replace('.', '_', $type);
    }

    private const ACTIVITY_ACTIONS = [
        'threshold_exceeded' => 'metric.threshold',
        'analytics_kpi_threshold' => 'analytics.kpi',
    ];

    /**
     * Called from EventBus after a redacted event is stored.
     * @param array<string,mixed> $payload
     */
    public static function ingestFromEvent(
        DatabaseManager $database,
        string $eventId,
        string $type,
        string $actor,
        string $provider,
        string $target,
        array $payload
    ): void {
        $mapped = self::MAP[$type] ?? null;
        if ($mapped === null && ($type === 'activity.success' || $type === 'activity.error')) {
            $action = is_string($payload['action'] ?? null) ? $payload['action'] : '';
            $alias = self::ACTIVITY_ACTIONS[$action] ?? null;
            if ($alias !== null) {
                $mapped = self::MAP[$alias];
                $type = $alias;
            }
        }
        if ($mapped === null) {
            return;
        }
        $audience = '';
        if ($type === 'analytics.kpi' && $actor !== '' && $actor !== 'system') {
            $audience = substr($actor, 0, 128);
        }
        $link = $mapped['link'];
        if (is_string($payload['detail']['url'] ?? null) && str_starts_with($payload['detail']['url'], '?')) {
            $link = substr($payload['detail']['url'], 0, 512);
        } elseif (is_string($payload['url'] ?? null) && str_starts_with($payload['url'], '?')) {
            $link = substr($payload['url'], 0, 512);
        } elseif ($provider !== '' && $type === 'metric.threshold') {
            $link = View::url(\Smf\Sdk\Config\ConfigLoader::providerType($provider));
        }
        self::create(
            $database,
            $audience,
            $type,
            $mapped['severity'],
            $mapped['title_key'],
            [
                'actor' => $actor,
                'provider' => $provider,
                'target' => $target,
                'detail' => $payload['detail'] ?? $payload,
            ],
            $link,
            $provider,
            $eventId
        );
    }

    /**
     * @param array<string,mixed> $body
     */
    public static function create(
        DatabaseManager $database,
        string $audience,
        string $type,
        string $severity,
        string $titleKey,
        array $body,
        string $link = '?',
        string $provider = '',
        ?string $sourceEventId = null
    ): string {
        $id = bin2hex(random_bytes(16));
        $json = json_encode(RequestHistory::redact($body), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $database->getConnection()->prepare(
            'INSERT INTO webui_notifications
             (id, audience, type, severity, title_key, body_json, link, provider, source_event_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            substr($audience, 0, 128),
            substr($type, 0, 96),
            in_array($severity, ['info', 'warning', 'danger'], true) ? $severity : 'info',
            substr($titleKey, 0, 128),
            substr($json, 0, 65000),
            substr($link !== '' ? $link : '?', 0, 512),
            substr($provider, 0, 32),
            $sourceEventId,
            time(),
        ]);
        // B2: fan-out to push-enabled devices (Quiet Hours / mute respected in PushOutbox).
        try {
            PushOutbox::enqueueFromNotification(
                $database,
                $id,
                substr($audience, 0, 128),
                substr($type, 0, 96),
                in_array($severity, ['info', 'warning', 'danger'], true) ? $severity : 'info',
                substr($titleKey, 0, 128),
                is_array($body) ? $body : []
            );
        } catch (\Throwable) {
            // Inbox row remains authoritative if push tables are mid-migration.
        }
        return $id;
    }

    /** @return array{items:list<array<string,mixed>>,unread:int,quiet:bool,toastable:bool,channels:array<string,array<string,mixed>>} */
    public static function feed(DatabaseManager $database, Auth $auth, array $preferences, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $username = $auth->username();
        $quiet = self::inQuietHours($preferences);
        $muted = self::mutedTypes($preferences);
        $statement = $database->getConnection()->prepare(
            "SELECT n.id, n.audience, n.type, n.severity, n.title_key, n.body_json, n.link, n.provider, n.source_event_id, n.created_at,
                    r.read_at
             FROM webui_notifications n
             LEFT JOIN webui_notification_reads r ON r.notification_id = n.id AND r.username = ?
             WHERE (n.audience = '' OR n.audience = ?)
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT ?"
        );
        $statement->execute([$username, $username, $limit * 2]);
        $items = [];
        $unread = 0;
        foreach ($statement->fetchAll() as $row) {
            $type = (string) $row['type'];
            if (self::isMuted($type, $muted)) {
                continue;
            }
            $body = [];
            try {
                $decoded = json_decode((string) $row['body_json'], true, 16, JSON_THROW_ON_ERROR);
                $body = is_array($decoded) ? RequestHistory::redact($decoded) : [];
            } catch (\Throwable) {
                $body = [];
            }
            $read = $row['read_at'] !== null;
            if (!$read) {
                $unread++;
            }
            $items[] = [
                'id' => $row['id'],
                'type' => $type,
                'severity' => $row['severity'],
                'title_key' => $row['title_key'],
                'title' => t((string) $row['title_key']),
                'body' => $body,
                'link' => $row['link'],
                'provider' => $row['provider'],
                'source_event_id' => $row['source_event_id'],
                'created_at' => (int) $row['created_at'],
                'read' => $read,
            ];
            if (count($items) >= $limit) {
                break;
            }
        }

        return [
            'items' => $items,
            'unread' => $unread,
            'quiet' => $quiet,
            'toastable' => !$quiet && ($preferences['notifications_toasts'] ?? true) === true,
            'channels' => self::channels($database, $preferences),
        ];
    }

    public static function markRead(DatabaseManager $database, string $username, string $id): bool
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id) || $username === '') {
            return false;
        }
        $exists = $database->getConnection()->prepare(
            "SELECT 1 FROM webui_notifications WHERE id = ? AND (audience = '' OR audience = ?) LIMIT 1"
        );
        $exists->execute([$id, $username]);
        if ($exists->fetchColumn() === false) {
            return false;
        }
        $driver = $database->getDriverType();
        $now = time();
        if ($driver === 'mysql') {
            $database->getConnection()->prepare(
                'INSERT INTO webui_notification_reads (notification_id, username, read_at) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)'
            )->execute([$id, $username, $now]);
        } else {
            $database->getConnection()->prepare(
                'INSERT INTO webui_notification_reads (notification_id, username, read_at) VALUES (?, ?, ?)
                 ON CONFLICT (notification_id, username) DO UPDATE SET read_at = excluded.read_at'
            )->execute([$id, $username, $now]);
        }
        return true;
    }

    public static function markAllRead(DatabaseManager $database, string $username): int
    {
        $statement = $database->getConnection()->prepare(
            "SELECT id FROM webui_notifications WHERE audience = '' OR audience = ? ORDER BY created_at DESC LIMIT 100"
        );
        $statement->execute([$username]);
        $count = 0;
        foreach ($statement->fetchAll() as $row) {
            if (self::markRead($database, $username, (string) $row['id'])) {
                $count++;
            }
        }
        return $count;
    }

    /** Mark unread inbox items for one provider runtime key as read (acknowledge issues). */
    public static function markProviderRead(DatabaseManager $database, string $username, string $provider): int
    {
        if ($username === '' || $provider === '') {
            return 0;
        }
        $statement = $database->getConnection()->prepare(
            "SELECT id FROM webui_notifications
             WHERE (audience = '' OR audience = ?) AND provider = ?
             ORDER BY created_at DESC LIMIT 200"
        );
        $statement->execute([$username, $provider]);
        $count = 0;
        foreach ($statement->fetchAll() as $row) {
            if (self::markRead($database, $username, (string) $row['id'])) {
                $count++;
            }
        }
        return $count;
    }

    /** @param array<string,mixed> $preferences */
    public static function inQuietHours(array $preferences): bool
    {
        $start = $preferences['quiet_hours_start'] ?? '';
        $end = $preferences['quiet_hours_end'] ?? '';
        if (!is_string($start) || !is_string($end) || $start === '' || $end === '') {
            return false;
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
            return false;
        }
        $tzName = is_string($preferences['quiet_hours_tz'] ?? null) && $preferences['quiet_hours_tz'] !== ''
            ? $preferences['quiet_hours_tz']
            : 'UTC';
        try {
            $tz = new \DateTimeZone($tzName);
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $now = new \DateTimeImmutable('now', $tz);
        $current = $now->format('H:i');
        if ($start === $end) {
            return false;
        }
        if ($start < $end) {
            return $current >= $start && $current < $end;
        }
        // Overnight window (e.g. 22:00–06:00).
        return $current >= $start || $current < $end;
    }

    /** @param array<string,mixed> $preferences @return list<string> */
    public static function mutedTypes(array $preferences): array
    {
        $muted = $preferences['notifications_muted'] ?? [];
        if (!is_array($muted)) {
            return [];
        }
        $out = [];
        foreach ($muted as $item) {
            if (is_string($item) && preg_match('/^[a-z][a-z0-9._*-]{0,95}$/D', $item)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * D3 channel capability info (no secrets): what the server can deliver and what this user enabled.
     * Inbox is always on; e-mail and webhook relay are delivered with the daily digest.
     * @param array<string,mixed> $preferences
     * @return array<string,array<string,mixed>>
     */
    public static function channels(DatabaseManager $database, array $preferences): array
    {
        $webhooks = false;
        try {
            $webhooks = WebhookStore::enabledMatching($database, NotificationDigest::EVENT_TYPE) !== [];
        } catch (\Throwable) {
            $webhooks = false;
        }
        return [
            'inbox' => ['available' => true, 'enabled' => true, 'delivery' => 'immediate'],
            'push' => [
                'available' => PushOutbox::enabled(),
                'enabled' => ($preferences['notifications_push'] ?? true) === true,
                'delivery' => 'immediate',
            ],
            'email' => [
                'available' => MailDelivery::enabled($database),
                'enabled' => ($preferences['notifications_email'] ?? false) === true,
                'delivery' => 'digest',
                'settings' => 'mail_delivery',
            ],
            'webhook' => [
                'available' => $webhooks,
                'enabled' => ($preferences['notifications_webhook'] ?? false) === true,
                'delivery' => 'digest',
                'event' => NotificationDigest::EVENT_TYPE,
            ],
            'digest' => [
                'available' => true,
                'enabled' => ($preferences['notifications_digest'] ?? false) === true,
                'time' => is_string($preferences['notifications_digest_time'] ?? null) ? $preferences['notifications_digest_time'] : '08:00',
            ],
        ];
    }

    /** @param list<string> $muted */
    public static function isMuted(string $type, array $muted): bool
    {
        foreach ($muted as $pattern) {
            if ($pattern === $type || $pattern === '*') {
                return true;
            }
            if (str_ends_with($pattern, '*') && str_starts_with($type, substr($pattern, 0, -1))) {
                return true;
            }
        }
        return false;
    }
}
