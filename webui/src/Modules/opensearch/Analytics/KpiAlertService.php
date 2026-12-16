<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\WebUi\Core\Auth;

/** Evaluate widget KPI thresholds and record deduplicated activity rows (no external gateway). */
final class KpiAlertService
{
    private const DEDUPE_SECONDS = 3600;

    public static function evaluate(array $kpis, array $parameters): array
    {
        if (($parameters['alert_enabled'] ?? false) !== true) {
            return [];
        }
        $kpiKey = $parameters['alert_kpi'] ?? '';
        $op = $parameters['alert_op'] ?? 'gte';
        $threshold = $parameters['alert_value'] ?? null;
        if (!is_string($kpiKey) || $kpiKey === '' || !in_array($op, ['gte', 'lte'], true) || (!is_int($threshold) && !is_float($threshold))) {
            return [];
        }
        $alerts = [];
        foreach ($kpis as $kpi) {
            if (!is_array($kpi) || ($kpi['key'] ?? null) !== $kpiKey) {
                continue;
            }
            $value = $kpi['value'] ?? null;
            if (!is_int($value) && !is_float($value)) {
                continue;
            }
            $hit = $op === 'gte' ? $value >= $threshold : $value <= $threshold;
            if ($hit) {
                $alerts[] = [
                    'kpi' => $kpiKey,
                    'value' => $value,
                    'threshold' => $threshold,
                    'op' => $op,
                    'format' => is_string($kpi['format'] ?? null) ? $kpi['format'] : 'integer',
                ];
            }
        }
        return $alerts;
    }

    /** Persist activity at most once per hour per user/source/widget/kpi when the value is stable. */
    public static function record(SourceRepository $repository, Auth $auth, array $source, string $widget, array $alerts): array
    {
        $out = [];
        foreach ($alerts as $alert) {
            $kpi = $alert['kpi'] ?? '';
            if (!is_string($kpi) || $kpi === '') {
                continue;
            }
            $key = 'analytics_kpi_dedupe:' . $auth->username() . ':' . $source['tenant_id'] . ':' . $source['id'] . ':' . $widget . ':' . $kpi;
            $previous = $repository->database->setting($key, null);
            $now = time();
            $recorded = true;
            if (is_array($previous)
                && is_int($previous['at'] ?? null)
                && $now - (int) $previous['at'] < self::DEDUPE_SECONDS
                && is_numeric($previous['value'] ?? null)
                && abs((float) $previous['value'] - (float) $alert['value']) < 0.5
                && ($previous['op'] ?? null) === ($alert['op'] ?? null)
                && is_numeric($previous['threshold'] ?? null)
                && abs((float) $previous['threshold'] - (float) $alert['threshold']) < 0.0001) {
                $recorded = false;
            }
            if ($recorded) {
                $target = $source['tenant_id'] . ':' . $source['id'] . ':' . $widget . ':' . $kpi;
                $repository->database->record(
                    $auth->username(),
                    'opensearch',
                    'analytics_kpi_threshold',
                    $target,
                    true,
                    [
                        'value' => $alert['value'],
                        'threshold' => $alert['threshold'],
                        'op' => $alert['op'],
                    ]
                );
                $repository->database->saveSetting($key, [
                    'at' => $now,
                    'value' => (float) $alert['value'],
                    'threshold' => (float) $alert['threshold'],
                    'op' => $alert['op'],
                ]);
            }
            $out[] = $alert + ['activity_recorded' => $recorded];
        }
        return $out;
    }
}
