<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Optional Prometheus text exposition for local scrapers. No PII, secrets or provider payloads.
 */
final class PrometheusMetrics
{
    public static function render(DatabaseManager $database, string $project): string
    {
        $health = WebUiHealth::local($database, $project);
        $lines = [
            '# HELP smf_webui_up 1 when local health succeeds',
            '# TYPE smf_webui_up gauge',
            'smf_webui_up ' . (($health['success'] ?? false) ? '1' : '0'),
        ];
        if (!($health['success'] ?? false)) {
            return implode("\n", $lines) . "\n";
        }
        $data = $health['data'];
        $schema = (int) ($data['schema_version'] ?? 0);
        $cache = is_array($data['cache'] ?? null) ? $data['cache'] : [];
        $queues = is_array($data['queues'] ?? null) ? $data['queues'] : [];
        $probes = is_array($data['provider_probes'] ?? null) ? $data['provider_probes'] : [];

        $lines[] = '# HELP smf_webui_schema_version current SQL schema version';
        $lines[] = '# TYPE smf_webui_schema_version gauge';
        $lines[] = 'smf_webui_schema_version ' . $schema;

        $lines[] = '# HELP smf_webui_cache_hits read-cache hits since process counters started';
        $lines[] = '# TYPE smf_webui_cache_hits counter';
        $lines[] = 'smf_webui_cache_hits ' . (int) ($cache['hits'] ?? 0);

        $lines[] = '# HELP smf_webui_cache_misses read-cache misses since process counters started';
        $lines[] = '# TYPE smf_webui_cache_misses counter';
        $lines[] = 'smf_webui_cache_misses ' . (int) ($cache['misses'] ?? 0);

        $lines[] = '# HELP smf_webui_cache_entries current cached JSON entries';
        $lines[] = '# TYPE smf_webui_cache_entries gauge';
        $lines[] = 'smf_webui_cache_entries ' . (int) ($cache['entries'] ?? 0);

        $lines[] = '# HELP smf_webui_queue_jobs active background jobs by kind';
        $lines[] = '# TYPE smf_webui_queue_jobs gauge';
        $lines[] = 'smf_webui_queue_jobs{kind="async"} ' . (int) ($queues['async_active'] ?? 0);
        $lines[] = 'smf_webui_queue_jobs{kind="host"} ' . (int) ($queues['host_active'] ?? 0);

        $lines[] = '# HELP smf_webui_provider_probes stored connection-check summary (no live probes)';
        $lines[] = '# TYPE smf_webui_provider_probes gauge';
        $lines[] = 'smf_webui_provider_probes{result="ok"} ' . (int) ($probes['ok'] ?? 0);
        $lines[] = 'smf_webui_provider_probes{result="fail"} ' . (int) ($probes['fail'] ?? 0);
        $lines[] = 'smf_webui_provider_probes{result="stale"} ' . (int) ($probes['stale'] ?? 0);

        $lines[] = '# HELP smf_webui_metrics_retention_days MetricStore retention window';
        $lines[] = '# TYPE smf_webui_metrics_retention_days gauge';
        $lines[] = 'smf_webui_metrics_retention_days ' . (int) ($data['metrics_retention_days'] ?? MetricStore::retentionDays());

        return implode("\n", $lines) . "\n";
    }
}
