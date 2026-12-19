<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Idempotent retention for high-volume WebUI tables (N16 / G3).
 * Defaults are conservative; admin may override days via settings.
 * Throttle via setting data_retention_pruned (max 1×/hour).
 */
final class DataRetention
{
    public const ACTIVITY_SECONDS = 7776000;      // 90 days (created_at UTC string)
    public const ASYNC_JOBS_SECONDS = 2592000;    // 30 days finished jobs
    public const NOTIFICATIONS_SECONDS = 5184000; // 60 days
    public const EVENTS_SECONDS = 2592000;        // 30 days
    public const AUDIT_SECONDS = 7776000;         // 90 days
    public const OUTBOX_SECONDS = 1209600;        // 14 days delivered/dead
    public const TICKETS_SECONDS = 15552000;      // 180 days closed/resolved
    public const THROTTLE_SECONDS = 3600;

    /** @var array<string,array{setting:string,default_seconds:int,min:int,max:int}> */
    public const WINDOWS = [
        'activity' => ['setting' => 'data_retention_days_activity', 'default_seconds' => self::ACTIVITY_SECONDS, 'min' => 7, 'max' => 730],
        'async_jobs' => ['setting' => 'data_retention_days_async_jobs', 'default_seconds' => self::ASYNC_JOBS_SECONDS, 'min' => 7, 'max' => 365],
        'notifications' => ['setting' => 'data_retention_days_notifications', 'default_seconds' => self::NOTIFICATIONS_SECONDS, 'min' => 7, 'max' => 365],
        'events' => ['setting' => 'data_retention_days_events', 'default_seconds' => self::EVENTS_SECONDS, 'min' => 7, 'max' => 365],
        'audit' => ['setting' => 'data_retention_days_audit', 'default_seconds' => self::AUDIT_SECONDS, 'min' => 30, 'max' => 730],
        'outbox' => ['setting' => 'data_retention_days_outbox', 'default_seconds' => self::OUTBOX_SECONDS, 'min' => 3, 'max' => 90],
        'tickets' => ['setting' => 'data_retention_days_tickets', 'default_seconds' => self::TICKETS_SECONDS, 'min' => 30, 'max' => 730],
    ];

    public static function seconds(DatabaseManager $database, string $window): int
    {
        $meta = self::WINDOWS[$window] ?? null;
        if ($meta === null) {
            return 0;
        }
        $stored = $database->setting($meta['setting'], null);
        if ($stored === null || $stored === '' || !is_numeric($stored)) {
            return $meta['default_seconds'];
        }
        $days = (int) $stored;
        if ($days < $meta['min'] || $days > $meta['max']) {
            return $meta['default_seconds'];
        }
        return $days * 86400;
    }

    /** @return array<string,int> */
    public static function days(DatabaseManager $database): array
    {
        $out = [];
        foreach (self::WINDOWS as $key => $meta) {
            $out[$key] = (int) (self::seconds($database, $key) / 86400);
        }
        return $out;
    }

    /**
     * Persist admin overrides. Invalid values keep previous/default.
     * @param array<string,mixed> $input
     * @return array<string,int> effective days after save
     */
    public static function saveDays(DatabaseManager $database, array $input): array
    {
        foreach (self::WINDOWS as $key => $meta) {
            $raw = $input[$key] ?? null;
            if (!is_numeric($raw)) {
                continue;
            }
            $days = (int) $raw;
            if ($days < $meta['min'] || $days > $meta['max']) {
                continue;
            }
            $database->saveSetting($meta['setting'], $days);
        }
        return self::days($database);
    }

    /** @return array{skipped?:bool,pruned:array<string,int>,ran_at:int} */
    public static function tick(DatabaseManager $database, bool $force = false): array
    {
        $now = time();
        $last = (int) $database->setting('data_retention_pruned', 0);
        if (!$force && $last > 0 && ($now - $last) < self::THROTTLE_SECONDS) {
            return ['skipped' => true, 'pruned' => [], 'ran_at' => $last];
        }

        $pdo = $database->getConnection();
        $pruned = [];

        $activityCutoff = gmdate('Y-m-d H:i:s', $now - self::seconds($database, 'activity'));
        $stmt = $pdo->prepare('DELETE FROM webui_activity WHERE created_at < ?');
        $stmt->execute([$activityCutoff]);
        $pruned['webui_activity'] = $stmt->rowCount();

        $stmt = $pdo->prepare(
            "DELETE FROM webui_async_jobs WHERE state IN ('success','error') AND finished_at IS NOT NULL AND finished_at < ?"
        );
        $stmt->execute([$now - self::seconds($database, 'async_jobs')]);
        $pruned['webui_async_jobs'] = $stmt->rowCount();

        $notifCutoff = $now - self::seconds($database, 'notifications');
        $stmt = $pdo->prepare(
            'DELETE FROM webui_notification_reads WHERE notification_id IN (SELECT id FROM webui_notifications WHERE created_at < ?)'
        );
        $stmt->execute([$notifCutoff]);
        $pruned['webui_notification_reads'] = $stmt->rowCount();
        $stmt = $pdo->prepare('DELETE FROM webui_notifications WHERE created_at < ?');
        $stmt->execute([$notifCutoff]);
        $pruned['webui_notifications'] = $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM webui_events WHERE created_at < ?');
        $stmt->execute([$now - self::seconds($database, 'events')]);
        $pruned['webui_events'] = $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM webui_audit WHERE created_at < ?');
        $stmt->execute([$now - self::seconds($database, 'audit')]);
        $pruned['webui_audit'] = $stmt->rowCount();

        $stmt = $pdo->prepare(
            "DELETE FROM webui_outbox WHERE state IN ('delivered','dead') AND updated_at < ?"
        );
        $stmt->execute([$now - self::seconds($database, 'outbox')]);
        $pruned['webui_outbox'] = $stmt->rowCount();

        // Closed/resolved tickets past retention: messages first, then tickets. Customers without tickets remain.
        $ticketCutoff = $now - self::seconds($database, 'tickets');
        $stmt = $pdo->prepare(
            "DELETE FROM webui_ticket_messages WHERE ticket_id IN (
                SELECT id FROM webui_tickets WHERE status IN ('closed','resolved') AND updated_at < ?
             )"
        );
        try {
            $stmt->execute([$ticketCutoff]);
            $pruned['webui_ticket_messages'] = $stmt->rowCount();
            $stmt = $pdo->prepare(
                "DELETE FROM webui_tickets WHERE status IN ('closed','resolved') AND updated_at < ?"
            );
            $stmt->execute([$ticketCutoff]);
            $pruned['webui_tickets'] = $stmt->rowCount();
        } catch (\Throwable) {
            // Table may be absent on partial migrate; skip.
            $pruned['webui_tickets'] = 0;
        }

        $database->saveSetting('data_retention_pruned', $now);
        return ['pruned' => $pruned, 'ran_at' => $now];
    }

    /** Live facts for ops docs / health / settings UI (no payloads). */
    public static function status(DatabaseManager $database): array
    {
        $last = (int) $database->setting('data_retention_pruned', 0);
        $windows = self::days($database);
        $defaults = [];
        foreach (self::WINDOWS as $key => $meta) {
            $defaults[$key] = (int) ($meta['default_seconds'] / 86400);
        }
        return [
            'windows_days' => $windows,
            'default_days' => $defaults,
            'limits' => array_map(
                static fn (array $meta): array => ['min' => $meta['min'], 'max' => $meta['max']],
                self::WINDOWS
            ),
            'cli' => 'php webui/bin/retention.php',
            'last_pruned_at' => $last > 0 ? $last : null,
        ];
    }
}
