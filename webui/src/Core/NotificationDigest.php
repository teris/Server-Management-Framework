<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * D3 daily notification digest (worker tick). Per user with notifications_digest enabled:
 * aggregates unread, non-muted inbox rows since the last digest into ONE inbox notification
 * (type notification.digest, audience = user). Optional extra channels per user preference:
 *  - email:   one plain-text mail via MailDelivery (Settings or SMF_WEBUI_MAIL_*), only if the account has an address
 *  - webhook: one EventBus event notification.digest (reaches enabled webhook endpoints)
 * No schema change: last-run state is a webui_settings row per user.
 */
final class NotificationDigest
{
    public const TYPE = 'notification.digest';
    public const EVENT_TYPE = 'notification.digest';
    private const SETTING_PREFIX = 'notification_digest:';

    /**
     * True when the user-local clock passed the digest time and no digest ran today.
     * @param array<string,mixed> $preferences
     */
    public static function due(array $preferences, int $now, ?string $lastDate): bool
    {
        if (($preferences['notifications_digest'] ?? false) !== true) {
            return false;
        }
        [$localDate, $localTime] = self::localParts($preferences, $now);
        $time = is_string($preferences['notifications_digest_time'] ?? null) ? $preferences['notifications_digest_time'] : '08:00';
        return $localTime >= $time && $lastDate !== $localDate;
    }

    /**
     * @param array<string,mixed> $preferences
     * @return array{0:string,1:string} local Y-m-d and H:i
     */
    private static function localParts(array $preferences, int $now): array
    {
        $name = is_string($preferences['quiet_hours_tz'] ?? null) && $preferences['quiet_hours_tz'] !== ''
            ? $preferences['quiet_hours_tz'] : 'UTC';
        try {
            $tz = new \DateTimeZone($name);
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        return [$local->format('Y-m-d'), $local->format('H:i')];
    }

    /**
     * Unread, non-muted rows for the user newer than $since, grouped by type.
     * @param array<string,mixed> $preferences
     * @return array{total:int,types:array<string,int>,severity:string}
     */
    public static function aggregate(DatabaseManager $database, string $username, array $preferences, int $since): array
    {
        $statement = $database->getConnection()->prepare(
            "SELECT n.type, n.severity, COUNT(*) AS c
             FROM webui_notifications n
             LEFT JOIN webui_notification_reads r ON r.notification_id = n.id AND r.username = ?
             WHERE (n.audience = '' OR n.audience = ?) AND n.created_at > ? AND n.type <> ? AND r.read_at IS NULL
             GROUP BY n.type, n.severity"
        );
        $statement->execute([$username, $username, $since, self::TYPE]);
        $muted = NotificationCenter::mutedTypes($preferences);
        $types = [];
        $total = 0;
        $rank = ['info' => 0, 'warning' => 1, 'danger' => 2];
        $worst = 'info';
        foreach ($statement->fetchAll() as $row) {
            $type = (string) $row['type'];
            if (NotificationCenter::isMuted($type, $muted)) {
                continue;
            }
            $count = (int) $row['c'];
            $types[$type] = ($types[$type] ?? 0) + $count;
            $total += $count;
            $severity = (string) $row['severity'];
            if (($rank[$severity] ?? 0) > $rank[$worst]) {
                $worst = $severity;
            }
        }
        ksort($types);
        return ['total' => $total, 'types' => $types, 'severity' => $worst];
    }

    /**
     * @return array{users:int,digests:int,mails:int,webhooks:int,deferred:int}
     */
    public static function tick(DatabaseManager $database, ?UserStore $users = null, ?int $now = null): array
    {
        $now ??= time();
        $result = ['users' => 0, 'digests' => 0, 'mails' => 0, 'webhooks' => 0, 'deferred' => 0];
        $accounts = null;
        foreach (array_keys($database->settingsWithPrefix('preferences:')) as $key) {
            $username = substr((string) $key, strlen('preferences:'));
            if ($username === '' || strlen($username) > 128) {
                continue;
            }
            $preferences = UiState::preferences($database, $username);
            if (($preferences['notifications_digest'] ?? false) !== true) {
                continue;
            }
            $result['users']++;
            $state = $database->setting(self::SETTING_PREFIX . $username, []);
            $state = is_array($state) ? $state : [];
            $lastDate = is_string($state['date'] ?? null) ? $state['date'] : null;
            if (!self::due($preferences, $now, $lastDate)) {
                continue;
            }
            if (NotificationCenter::inQuietHours($preferences)) {
                $result['deferred']++;
                continue;
            }
            $since = is_int($state['at'] ?? null) ? $state['at'] : $now - 86400;
            $summary = self::aggregate($database, $username, $preferences, $since);
            [$localDate] = self::localParts($preferences, $now);
            if ($summary['total'] > 0) {
                NotificationCenter::create(
                    $database,
                    $username,
                    self::TYPE,
                    $summary['severity'],
                    'notification_digest',
                    ['total' => $summary['total'], 'types' => $summary['types'], 'since' => $since],
                    '?'
                );
                $result['digests']++;
                if (($preferences['notifications_email'] ?? false) === true && MailDelivery::enabled($database)) {
                    $accounts ??= self::accounts($users);
                    $address = (string) ($accounts[$username]['email'] ?? '');
                    if ($address !== '' && MailDelivery::send($address, t('notification_digest'), self::mailBody($summary), $database)) {
                        $result['mails']++;
                    }
                }
                if (($preferences['notifications_webhook'] ?? false) === true) {
                    try {
                        EventBus::emit($database, self::EVENT_TYPE, $username, '', $username, [
                            'total' => $summary['total'],
                            'types' => $summary['types'],
                        ]);
                        $result['webhooks']++;
                    } catch (\Throwable) {
                        // Webhook relay must not block the inbox digest.
                    }
                }
            }
            $database->saveSetting(self::SETTING_PREFIX . $username, ['date' => $localDate, 'at' => $now]);
        }
        return $result;
    }

    /** @return array<string,array<string,mixed>> */
    private static function accounts(?UserStore $users): array
    {
        try {
            $users ??= new UserStore(getenv('SMF_WEBUI_USERS_FILE') ?: dirname(__DIR__, 3) . '/config/webui-users.json');
            return $users->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @param array{total:int,types:array<string,int>,severity:string} $summary */
    private static function mailBody(array $summary): string
    {
        $lines = [t('notification_digest_mail_intro', ['count' => (string) $summary['total']]), ''];
        foreach ($summary['types'] as $type => $count) {
            $lines[] = '- ' . $type . ': ' . $count;
        }
        $lines[] = '';
        $lines[] = t('notification_digest_mail_footer');
        return implode("\n", $lines);
    }
}
