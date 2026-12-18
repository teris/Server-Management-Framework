<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * B2 push outbox: EventBus/NotificationCenter → queued FCM deliveries.
 * Secrets stay in env (SMF_WEBUI_FCM_*); tokens never appear in logs/events.
 */
final class PushOutbox
{
    public const MAX_ATTEMPTS = 8;

    public static function enabled(): bool
    {
        $flag = getenv('SMF_WEBUI_FCM_ENABLED');
        return $flag === '1' || strcasecmp((string) $flag, 'true') === 0;
    }

    /**
     * Enqueue push rows for a new notification (respect mute; quiet hours → delayed).
     * @param array<string,mixed> $body
     */
    public static function enqueueFromNotification(
        DatabaseManager $database,
        string $notificationId,
        string $audience,
        string $type,
        string $severity,
        string $titleKey,
        array $body
    ): int {
        $store = new DeviceStore($database);
        $devices = $audience !== ''
            ? $store->listPushEnabled($audience)
            : $store->listPushEnabled(null);
        if ($devices === []) {
            return 0;
        }
        $queued = 0;
        $now = time();
        $safeBody = RequestHistory::redact($body);
        $json = json_encode($safeBody, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        foreach ($devices as $device) {
            $username = $device['username'];
            $preferences = UiState::preferences($database, $username);
            $muted = NotificationCenter::mutedTypes($preferences);
            if (in_array($type, $muted, true)) {
                continue;
            }
            // D3: per-user push channel flag (default on keeps pre-5.3.4 behaviour).
            if (($preferences['notifications_push'] ?? true) !== true) {
                continue;
            }
            $quiet = NotificationCenter::inQuietHours($preferences);
            $id = bin2hex(random_bytes(16));
            $state = $quiet ? 'pending' : 'pending';
            $next = $quiet ? self::quietResumeAt($preferences, $now) : $now;
            $database->getConnection()->prepare(
                'INSERT INTO webui_push_outbox
                 (id, device_id, username, notification_id, title_key, body_json, severity, state, attempts, next_attempt_at, last_error, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)'
            )->execute([
                $id,
                $device['id'],
                $username,
                substr($notificationId, 0, 32),
                substr($titleKey, 0, 128),
                substr($json, 0, 65000),
                in_array($severity, ['info', 'warning', 'danger'], true) ? $severity : 'info',
                $state,
                $next,
                $quiet ? 'quiet_hours' : '',
                $now,
                $now,
            ]);
            $queued++;
        }
        return $queued;
    }

    /** @return array{processed:int,delivered:int,failed:int,dead:int,skipped:int} */
    public static function tick(DatabaseManager $database, int $limit = 25): array
    {
        $limit = max(1, min(100, $limit));
        $now = time();
        $statement = $database->getConnection()->prepare(
            "SELECT id, device_id, username, notification_id, title_key, body_json, severity, attempts, last_error
             FROM webui_push_outbox
             WHERE state IN ('pending', 'failed') AND next_attempt_at <= ?
             ORDER BY next_attempt_at ASC, id ASC LIMIT ?"
        );
        $statement->execute([$now, $limit]);
        $processed = $delivered = $failed = $dead = $skipped = 0;
        $deviceStore = new DeviceStore($database);

        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $processed++;
            $id = (string) $row['id'];
            $claimed = $database->getConnection()->prepare(
                "UPDATE webui_push_outbox SET state = 'delivering', updated_at = ? WHERE id = ? AND state IN ('pending', 'failed')"
            );
            $claimed->execute([$now, $id]);
            if ($claimed->rowCount() !== 1) {
                continue;
            }

            $preferences = UiState::preferences($database, (string) $row['username']);
            if (NotificationCenter::inQuietHours($preferences)) {
                $resume = self::quietResumeAt($preferences, $now);
                $database->getConnection()->prepare(
                    "UPDATE webui_push_outbox SET state = 'pending', next_attempt_at = ?, last_error = ?, updated_at = ? WHERE id = ?"
                )->execute([$resume, 'quiet_hours', $now, $id]);
                $skipped++;
                continue;
            }

            if (!self::enabled()) {
                $database->getConnection()->prepare(
                    "UPDATE webui_push_outbox SET state = 'dead', last_error = ?, updated_at = ? WHERE id = ?"
                )->execute(['fcm_disabled', $now, $id]);
                $dead++;
                continue;
            }

            $devices = $deviceStore->listPushEnabled((string) $row['username']);
            $device = null;
            foreach ($devices as $candidate) {
                if ($candidate['id'] === (string) $row['device_id']) {
                    $device = $candidate;
                    break;
                }
            }
            if ($device === null || $device['push_token'] === '') {
                $database->getConnection()->prepare(
                    "UPDATE webui_push_outbox SET state = 'dead', last_error = ?, updated_at = ? WHERE id = ?"
                )->execute(['device_missing', $now, $id]);
                $dead++;
                continue;
            }

            $ok = PushDelivery::sendFcm(
                $device['push_token'],
                (string) $row['title_key'],
                (string) $row['severity'],
                (string) $row['body_json'],
                (string) $row['notification_id']
            );
            $attempts = (int) $row['attempts'] + 1;
            if ($ok) {
                $database->getConnection()->prepare(
                    "UPDATE webui_push_outbox SET state = 'delivered', attempts = ?, last_error = '', updated_at = ? WHERE id = ?"
                )->execute([$attempts, $now, $id]);
                $delivered++;
                continue;
            }
            if ($attempts >= self::MAX_ATTEMPTS) {
                $database->getConnection()->prepare(
                    "UPDATE webui_push_outbox SET state = 'dead', attempts = ?, last_error = ?, updated_at = ? WHERE id = ?"
                )->execute([$attempts, 'max_attempts', $now, $id]);
                $dead++;
                continue;
            }
            $backoff = min(3600, (int) (2 ** min(8, $attempts)));
            $database->getConnection()->prepare(
                "UPDATE webui_push_outbox SET state = 'failed', attempts = ?, next_attempt_at = ?, last_error = ?, updated_at = ? WHERE id = ?"
            )->execute([$attempts, $now + $backoff, 'fcm_delivery_failed', $now, $id]);
            $failed++;
        }

        return compact('processed', 'delivered', 'failed', 'dead', 'skipped');
    }

    /** @param array<string,mixed> $preferences */
    private static function quietResumeAt(array $preferences, int $now): int
    {
        $end = is_string($preferences['quiet_hours_end'] ?? null) ? $preferences['quiet_hours_end'] : '';
        if (!preg_match('/^\d{2}:\d{2}$/', $end)) {
            return $now + 900;
        }
        try {
            $tzName = is_string($preferences['quiet_hours_tz'] ?? null) && $preferences['quiet_hours_tz'] !== ''
                ? $preferences['quiet_hours_tz']
                : 'UTC';
            $tz = new \DateTimeZone($tzName);
            $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
            [$h, $m] = array_map('intval', explode(':', $end, 2));
            $resume = $local->setTime($h, $m, 0);
            if ($resume->getTimestamp() <= $now) {
                $resume = $resume->modify('+1 day');
            }
            return $resume->getTimestamp();
        } catch (\Throwable) {
            return $now + 900;
        }
    }
}
