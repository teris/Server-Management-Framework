<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Idempotent retention for high-volume WebUI tables (N16).
 * Defaults are conservative; throttle via setting data_retention_pruned (max 1×/hour).
 */
final class DataRetention
{
    public const ACTIVITY_SECONDS = 7776000;      // 90 days (created_at UTC string)
    public const ASYNC_JOBS_SECONDS = 2592000;    // 30 days finished jobs
    public const NOTIFICATIONS_SECONDS = 5184000; // 60 days
    public const EVENTS_SECONDS = 2592000;        // 30 days
    public const AUDIT_SECONDS = 7776000;         // 90 days
    public const OUTBOX_SECONDS = 1209600;        // 14 days delivered/dead
    public const THROTTLE_SECONDS = 3600;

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

        $activityCutoff = gmdate('Y-m-d H:i:s', $now - self::ACTIVITY_SECONDS);
        $stmt = $pdo->prepare('DELETE FROM webui_activity WHERE created_at < ?');
        $stmt->execute([$activityCutoff]);
        $pruned['webui_activity'] = $stmt->rowCount();

        $stmt = $pdo->prepare(
            "DELETE FROM webui_async_jobs WHERE state IN ('success','error') AND finished_at IS NOT NULL AND finished_at < ?"
        );
        $stmt->execute([$now - self::ASYNC_JOBS_SECONDS]);
        $pruned['webui_async_jobs'] = $stmt->rowCount();

        $notifCutoff = $now - self::NOTIFICATIONS_SECONDS;
        $stmt = $pdo->prepare(
            'DELETE FROM webui_notification_reads WHERE notification_id IN (SELECT id FROM webui_notifications WHERE created_at < ?)'
        );
        $stmt->execute([$notifCutoff]);
        $pruned['webui_notification_reads'] = $stmt->rowCount();
        $stmt = $pdo->prepare('DELETE FROM webui_notifications WHERE created_at < ?');
        $stmt->execute([$notifCutoff]);
        $pruned['webui_notifications'] = $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM webui_events WHERE created_at < ?');
        $stmt->execute([$now - self::EVENTS_SECONDS]);
        $pruned['webui_events'] = $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM webui_audit WHERE created_at < ?');
        $stmt->execute([$now - self::AUDIT_SECONDS]);
        $pruned['webui_audit'] = $stmt->rowCount();

        $stmt = $pdo->prepare(
            "DELETE FROM webui_outbox WHERE state IN ('delivered','dead') AND updated_at < ?"
        );
        $stmt->execute([$now - self::OUTBOX_SECONDS]);
        $pruned['webui_outbox'] = $stmt->rowCount();

        $database->saveSetting('data_retention_pruned', $now);
        return ['pruned' => $pruned, 'ran_at' => $now];
    }

    /** Live facts for ops docs / health (no payloads). */
    public static function status(DatabaseManager $database): array
    {
        $last = (int) $database->setting('data_retention_pruned', 0);
        return [
            'windows_days' => [
                'activity' => (int) (self::ACTIVITY_SECONDS / 86400),
                'async_jobs' => (int) (self::ASYNC_JOBS_SECONDS / 86400),
                'notifications' => (int) (self::NOTIFICATIONS_SECONDS / 86400),
                'events' => (int) (self::EVENTS_SECONDS / 86400),
                'audit' => (int) (self::AUDIT_SECONDS / 86400),
                'outbox' => (int) (self::OUTBOX_SECONDS / 86400),
            ],
            'last_pruned_at' => $last > 0 ? $last : null,
        ];
    }
}
