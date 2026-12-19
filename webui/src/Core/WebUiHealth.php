<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Local process health for reverse proxies. Never returns provider credentials,
 * remote API payloads or UI preferences.
 */
final class WebUiHealth
{
    public const PROBE_STALE_SECONDS = 3600;

    public static function isLocalRequest(?string $remoteAddr = null): bool
    {
        $addr = $remoteAddr ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        return in_array($addr, ['127.0.0.1', '::1'], true);
    }

    /** @return array{success:bool,data?:array,error?:string} */
    public static function local(DatabaseManager $database, string $project): array
    {
        try {
            $driver = $database->getDriverType();
            if ($driver === 'sqlite') {
                $check = $database->getConnection()->query('PRAGMA quick_check')->fetchColumn();
                if ($check !== 'ok') {
                    return ['success' => false, 'error' => 'database_unavailable'];
                }
            } else {
                $database->getConnection()->query('SELECT 1')->fetchColumn();
            }
            $schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
            return [
                'success' => true,
                'data' => [
                    'ok' => true,
                    'webui_version' => WebUiVersion::VERSION,
                    'database' => $driver,
                    'schema_version' => (int) ($schema['version'] ?? 0),
                    'cache' => ReadCache::status(),
                    'queues' => self::queueSummary($database) + ['outbox' => EventBus::outboxSummary($database)],
                    'provider_probes' => self::providerProbeSummary($database),
                    'metrics_retention_days' => MetricStore::retentionDays(),
                    'request_id' => class_exists(RequestContext::class) ? RequestContext::id() : null,
                    // Explicit policy for operators and reverse proxies.
                    'access' => 'local-only',
                    // E4 Phase 1: active|standby config flag (no multi-writer).
                    'node_role' => HaRole::current(),
                    'ha' => [
                        'role' => HaRole::current(),
                        'standby_writes' => false,
                        'checklist' => HaRole::sharedDbChecklist($database),
                    ],
                ],
            ];
        } catch (\Throwable) {
            return ['success' => false, 'error' => 'database_unavailable'];
        }
    }

    /** @return array{async_active:int,host_active:int} */
    private static function queueSummary(DatabaseManager $database): array
    {
        $pdo = $database->getConnection();
        $async = 0;
        $host = 0;
        try {
            $async = (int) $pdo->query(
                "SELECT COUNT(*) FROM webui_async_jobs WHERE state IN ('queued','running')"
            )->fetchColumn();
        } catch (\Throwable) {
            $async = 0;
        }
        try {
            $host = (int) $pdo->query(
                "SELECT COUNT(*) FROM webui_host_jobs WHERE state IN ('queued','connecting','running')"
            )->fetchColumn();
        } catch (\Throwable) {
            $host = 0;
        }
        return ['async_active' => $async, 'host_active' => $host];
    }

    /**
     * Stored connection-check rows only – never triggers live provider calls.
     * @return array{ok:int,fail:int,stale:int,total:int}
     */
    private static function providerProbeSummary(DatabaseManager $database): array
    {
        $ok = $fail = $stale = 0;
        $now = time();
        foreach ($database->settingsWithPrefix('connection-check:') as $row) {
            if (!is_array($row) || !isset($row['checked_at'])) {
                continue;
            }
            $checkedAt = (int) $row['checked_at'];
            if ($now - $checkedAt > self::PROBE_STALE_SECONDS) {
                $stale++;
                continue;
            }
            if (($row['ok'] ?? false) === true) {
                $ok++;
            } else {
                $fail++;
            }
        }
        return [
            'ok' => $ok,
            'fail' => $fail,
            'stale' => $stale,
            'total' => $ok + $fail + $stale,
        ];
    }
}
