<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Local process health for reverse proxies. Never returns provider credentials,
 * remote API payloads or UI preferences.
 */
final class WebUiHealth
{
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
                    'metrics_retention_days' => MetricStore::retentionDays(),
                    // Explicit policy for operators and reverse proxies.
                    'access' => 'local-only',
                ],
            ];
        } catch (\Throwable) {
            return ['success' => false, 'error' => 'database_unavailable'];
        }
    }
}
