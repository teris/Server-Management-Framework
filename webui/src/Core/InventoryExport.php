<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;

/** Secret-free inventory summary export (CSV/JSON). */
final class InventoryExport
{
    /**
     * @param array<string,array<string,mixed>> $providers dashboard modules
     * @param array<string,array<string,mixed>> $snapshots overview snapshots
     * @return list<array<string,scalar|null>>
     */
    public static function rows(array $providers, array $snapshots, ?DatabaseManager $database = null): array
    {
        $openTicketsTotal = null;
        if ($database !== null) {
            try {
                $openTicketsTotal = (int) $database->getConnection()
                    ->query("SELECT COUNT(*) FROM webui_tickets WHERE status NOT IN ('closed','resolved')")
                    ->fetchColumn();
            } catch (\Throwable) {
                $openTicketsTotal = null;
            }
        }
        $rows = [];
        $first = true;
        foreach ($providers as $id => $module) {
            $runtimeKey = is_string($module['runtime_key'] ?? null) ? $module['runtime_key'] : (string) $id;
            $snap = is_array($snapshots[$id] ?? null) ? $snapshots[$id] : (is_array($snapshots[$runtimeKey] ?? null) ? $snapshots[$runtimeKey] : []);
            $type = ConfigLoader::providerType($runtimeKey);
            $health = 'unknown';
            if (($snap['ok'] ?? null) === true) {
                $health = !empty($snap['issues']) ? 'degraded' : 'ok';
            } elseif (($snap['ok'] ?? null) === false) {
                $health = 'down';
            }
            $metrics = [];
            foreach ($snap['metrics'] ?? [] as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $label = (string) ($m['label'] ?? $m['key'] ?? '');
                $val = $m['value'] ?? null;
                if ($label !== '' && (is_int($val) || is_float($val) || is_string($val))) {
                    $metrics[$label] = $val;
                }
            }
            $rows[] = [
                'runtime_key' => $runtimeKey,
                'provider_type' => $type,
                'display_name' => is_string($module['display_name'] ?? null) ? $module['display_name'] : $type,
                'health' => $health,
                'issue_count' => is_array($snap['issues'] ?? null) ? count($snap['issues']) : 0,
                'open_tickets' => $first ? $openTicketsTotal : null,
                'metrics_json' => $metrics === [] ? null : json_encode($metrics, JSON_THROW_ON_ERROR),
            ];
            $first = false;
        }
        return $rows;
    }

    /** @param list<array<string,scalar|null>> $rows */
    public static function toJson(array $rows): string
    {
        return json_encode(['exported_at' => gmdate('c'), 'rows' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** @param list<array<string,scalar|null>> $rows */
    public static function toCsv(array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }
        $headers = ['runtime_key', 'provider_type', 'display_name', 'health', 'issue_count', 'open_tickets', 'metrics_json'];
        fputcsv($fh, $headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $h) {
                $v = $row[$h] ?? '';
                $line[] = $v === null ? '' : (string) $v;
            }
            fputcsv($fh, $line);
        }
        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);
        return $csv;
    }

    public static function download(string $format, array $rows, DatabaseManager $database, Auth $auth): void
    {
        $format = $format === 'csv' ? 'csv' : 'json';
        $body = $format === 'csv' ? self::toCsv($rows) : self::toJson($rows);
        $database->record($auth->username(), '', 'inventory_exported', $format, true);
        $name = 'smf-inventory-' . gmdate('Ymd-His') . '.' . $format;
        header('Content-Type: ' . ($format === 'csv' ? 'text/csv; charset=utf-8' : 'application/json; charset=utf-8'));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        echo $body;
    }
}
