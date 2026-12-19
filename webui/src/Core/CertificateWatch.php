<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;

/** Aggregates certificate expiry from cached LE / ISPConfig snapshots (no live fan-out). */
final class CertificateWatch
{
    public const CRITICAL_DAYS = 7;
    public const WARNING_DAYS = 14;
    public const SOON_DAYS = 30;

    /**
     * @return list<array{label:string,provider_type:string,runtime_key:string,days_remaining:?int,level:string,url:string}>
     */
    public static function items(?array $providers = null): array
    {
        $out = [];
        $cards = is_array($providers) ? $providers : [];
        foreach ($cards as $id => $module) {
            $runtimeKey = is_string($module['runtime_key'] ?? null) ? $module['runtime_key'] : (string) $id;
            $type = ConfigLoader::providerType($runtimeKey);
            if ($type === 'letsencrypt') {
                $snap = ReadCache::peek('snapshot:' . $runtimeKey);
                if (!is_array($snap)) {
                    continue;
                }
                foreach ($snap['certificates'] ?? [] as $cert) {
                    if (!is_array($cert)) {
                        continue;
                    }
                    $days = isset($cert['days_left']) ? (int) $cert['days_left'] : (isset($cert['days_remaining']) ? (int) $cert['days_remaining'] : null);
                    $level = is_string($cert['level'] ?? null) ? (string) $cert['level'] : self::levelFromDays($days);
                    if (!in_array($level, ['critical', 'warning', 'soon'], true)) {
                        continue;
                    }
                    $name = (string) ($cert['name'] ?? $cert['domain'] ?? '');
                    if ($name === '') {
                        continue;
                    }
                    $out[] = [
                        'label' => $name,
                        'provider_type' => 'letsencrypt',
                        'runtime_key' => $runtimeKey,
                        'days_remaining' => $days,
                        'level' => $level,
                        'url' => DashboardOverview::workspaceUrl($runtimeKey),
                    ];
                }
            }
            if ($type === 'ispconfig') {
                $snap = ReadCache::peek('snapshot:' . $runtimeKey);
                if (!is_array($snap)) {
                    continue;
                }
                foreach ($snap['websites'] ?? [] as $site) {
                    if (!is_array($site)) {
                        continue;
                    }
                    $days = isset($site['ssl_days_remaining']) ? (int) $site['ssl_days_remaining'] : null;
                    if ($days === null && isset($site['ssl_expires_at']) && is_numeric($site['ssl_expires_at'])) {
                        $days = (int) floor(((int) $site['ssl_expires_at'] - time()) / 86400);
                    }
                    $level = self::levelFromDays($days);
                    if (!in_array($level, ['critical', 'warning', 'soon'], true)) {
                        continue;
                    }
                    $label = (string) ($site['domain'] ?? $site['name'] ?? 'ssl');
                    $out[] = [
                        'label' => $label,
                        'provider_type' => 'ispconfig',
                        'runtime_key' => $runtimeKey,
                        'days_remaining' => $days,
                        'level' => $level,
                        'url' => DashboardOverview::workspaceUrl($runtimeKey),
                    ];
                }
            }
        }
        usort($out, static function (array $a, array $b): int {
            $order = ['critical' => 0, 'warning' => 1, 'soon' => 2];
            $byLevel = ($order[$a['level']] ?? 9) <=> ($order[$b['level']] ?? 9);
            if ($byLevel !== 0) {
                return $byLevel;
            }
            return ($a['days_remaining'] ?? 999) <=> ($b['days_remaining'] ?? 999);
        });
        return $out;
    }

    /** @return array{critical:int,warning:int,soon:int,total:int,items:list<array<string,mixed>>} */
    public static function dashboardSummary(?array $providers = null): array
    {
        $items = self::items($providers);
        $critical = $warning = $soon = 0;
        foreach ($items as $row) {
            if ($row['level'] === 'critical') {
                $critical++;
            } elseif ($row['level'] === 'warning') {
                $warning++;
            } else {
                $soon++;
            }
        }
        return [
            'critical' => $critical,
            'warning' => $warning,
            'soon' => $soon,
            'total' => count($items),
            'items' => array_slice($items, 0, 8),
        ];
    }

    public static function publishAlerts(DatabaseManager $database, Auth $auth, ?array $providers = null): void
    {
        $pdo = $database->getConnection();
        $since = time() - 86400;
        foreach (self::items($providers) as $row) {
            $name = $row['label'];
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,253}$/D', $name)) {
                continue;
            }
            $check = $pdo->prepare(
                "SELECT 1 FROM webui_events
                 WHERE type LIKE 'certificate.expiry%' AND target = ? AND created_at >= ? LIMIT 1"
            );
            $check->execute([$name, $since]);
            if ($check->fetchColumn()) {
                continue;
            }
            $type = $row['level'] === 'critical' ? 'certificate.expiry.critical' : 'certificate.expiry';
            EventBus::emit($database, $type, $auth->username(), $row['provider_type'], $name, [
                'detail' => [
                    'days_left' => $row['days_remaining'],
                    'level' => $row['level'],
                    'url' => $row['url'],
                ],
                'url' => $row['url'],
            ]);
        }
    }

    public static function levelFromDays(?int $days): string
    {
        if ($days === null) {
            return 'ok';
        }
        if ($days <= self::CRITICAL_DAYS) {
            return 'critical';
        }
        if ($days <= self::WARNING_DAYS) {
            return 'warning';
        }
        if ($days <= self::SOON_DAYS) {
            return 'soon';
        }
        return 'ok';
    }
}
