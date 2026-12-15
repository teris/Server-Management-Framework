<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Cache-only provider dots for the sidebar; never warms inventory or overview. */
final class ProviderNavStatus
{
    public static function forProviders(DashboardOverview $overview, array $providerIds): array
    {
        $rows = [];
        foreach ($providerIds as $id) {
            if (!is_string($id) || $id === '') {
                continue;
            }
            $cached = $overview->cached($id);
            $health = 'pending';
            $latency = null;
            $error = null;
            if (!empty($cached['pending'])) {
                $health = 'pending';
            } elseif (!($cached['ok'] ?? false)) {
                $health = 'offline';
                $error = is_string($cached['error'] ?? null) && $cached['error'] !== ''
                    ? $cached['error']
                    : (($cached['issues'][0]['key'] ?? null) ?: 'provider_error');
            } else {
                $health = match ($cached['health'] ?? 'healthy') {
                    'danger' => 'danger',
                    'warning' => 'warning',
                    default => 'healthy',
                };
                if (isset($cached['duration_ms']) && is_numeric($cached['duration_ms'])) {
                    $latency = (int) $cached['duration_ms'];
                }
                if (isset($cached['issues'][0]['key']) && is_string($cached['issues'][0]['key'])) {
                    $error = $cached['issues'][0]['key'];
                }
            }
            $rows[] = [
                'id' => $id,
                'health' => $health,
                'latency_ms' => $latency,
                'error' => $error,
            ];
        }
        return $rows;
    }
}
