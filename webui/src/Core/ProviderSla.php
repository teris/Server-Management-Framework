<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Probe uptime from MetricStore probe_ok samples (+ short connection-history fallback). */
final class ProviderSla
{
    public const MIN_SAMPLES_24H = 3;
    public const MIN_SAMPLES_7D = 5;

    /** @var array<string, array{uptime_24h:?float,uptime_7d:?float,samples_24h:int,samples_7d:int,enough_24h:bool,enough_7d:bool}> */
    private static array $memo = [];

    /**
     * @return array{uptime_24h:?float,uptime_7d:?float,samples_24h:int,samples_7d:int,enough_24h:bool,enough_7d:bool}
     */
    public static function forRuntimeKey(DatabaseManager $database, string $runtimeKey): array
    {
        if (isset(self::$memo[$runtimeKey])) {
            return self::$memo[$runtimeKey];
        }
        $cacheKey = 'provider-sla-v1:' . $runtimeKey;
        $cached = ReadCache::remember($cacheKey, static function () use ($database, $runtimeKey): array {
            $now = time();
            $s24 = self::aggregate($database, $runtimeKey, $now - 86400, $now);
            $s7 = self::aggregate($database, $runtimeKey, $now - 604800, $now);
            if ($s24['samples'] < self::MIN_SAMPLES_24H) {
                $fallback = self::fromHistory($database, $runtimeKey, $now - 86400);
                if ($fallback['samples'] > $s24['samples']) {
                    $s24 = $fallback;
                }
            }
            if ($s7['samples'] < self::MIN_SAMPLES_7D) {
                $fallback = self::fromHistory($database, $runtimeKey, $now - 604800);
                if ($fallback['samples'] > $s7['samples']) {
                    $s7 = $fallback;
                }
            }
            return [
                'ok' => true,
                'uptime_24h' => $s24['samples'] >= self::MIN_SAMPLES_24H ? $s24['pct'] : null,
                'uptime_7d' => $s7['samples'] >= self::MIN_SAMPLES_7D ? $s7['pct'] : null,
                'samples_24h' => $s24['samples'],
                'samples_7d' => $s7['samples'],
                'enough_24h' => $s24['samples'] >= self::MIN_SAMPLES_24H,
                'enough_7d' => $s7['samples'] >= self::MIN_SAMPLES_7D,
            ];
        });
        unset($cached['ok']);
        /** @var array{uptime_24h:?float,uptime_7d:?float,samples_24h:int,samples_7d:int,enough_24h:bool,enough_7d:bool} $cached */
        return self::$memo[$runtimeKey] = $cached;
    }

    public static function recordProbe(DatabaseManager $database, string $runtimeKey, bool $ok, ?float $durationMs = null): void
    {
        $values = ['probe_ok' => $ok ? 1.0 : 0.0];
        if ($durationMs !== null && $durationMs >= 0) {
            $values['latency_ms'] = $durationMs;
        }
        try {
            MetricStore::write($database, $runtimeKey, time(), $values);
        } catch (\Throwable) {
            // Metrics table may be unavailable mid-migrate.
        }
        unset(self::$memo[$runtimeKey]);
    }

    /** @return array{samples:int,pct:?float} */
    private static function aggregate(DatabaseManager $database, string $runtimeKey, int $from, int $to): array
    {
        try {
            // MySQL 8+: cap runaway remote scans so one Connections card cannot saturate FPM.
            $hint = $database->getDriverType() === 'mysql' ? '/*+ MAX_EXECUTION_TIME(8000) */ ' : '';
            $stmt = $database->getConnection()->prepare(
                "SELECT {$hint}COUNT(*) AS n, SUM(metric_value) AS ok_sum
                 FROM webui_metrics WHERE provider = ? AND metric = ? AND sampled_at >= ? AND sampled_at <= ?"
            );
            $stmt->execute([$runtimeKey, 'probe_ok', $from, $to]);
            $row = $stmt->fetch() ?: ['n' => 0, 'ok_sum' => 0];
            $n = (int) ($row['n'] ?? 0);
            if ($n <= 0) {
                return ['samples' => 0, 'pct' => null];
            }
            $ok = (float) ($row['ok_sum'] ?? 0);
            return ['samples' => $n, 'pct' => round(100.0 * $ok / $n, 1)];
        } catch (\Throwable) {
            return ['samples' => 0, 'pct' => null];
        }
    }

    /** @return array{samples:int,pct:?float} */
    private static function fromHistory(DatabaseManager $database, string $runtimeKey, int $from): array
    {
        $history = Connections::history($database, $runtimeKey);
        $n = 0;
        $ok = 0;
        foreach ($history as $row) {
            if (($row['checked_at'] ?? 0) < $from) {
                continue;
            }
            $n++;
            if (!empty($row['ok'])) {
                $ok++;
            }
        }
        if ($n <= 0) {
            return ['samples' => 0, 'pct' => null];
        }
        return ['samples' => $n, 'pct' => round(100.0 * $ok / $n, 1)];
    }
}
