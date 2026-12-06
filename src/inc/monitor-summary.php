<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/monitor-details.php';

function monitorSummaryMarkup(array $server): void
{
    $state = $server['status'];
    $labels = monitorStatusLabels();
    $tones = ['ok' => 'success', 'warning' => 'warning', 'critical' => 'danger', 'offline' => 'danger'];
    $reasons = [];
    if ($state === 'offline') {
        $reasons[] = [null, 'Der Agent meldet derzeit nicht. Die Werte stammen aus dem letzten Bericht.'];
    } elseif (in_array($state, ['critical', 'warning'], true)) {
        foreach (monitorCheckLabels() as $key => $label) {
            $check = $server['checks'][$key] ?? null;
            if (($check['state'] ?? null) !== $state || in_array($key, $server['disabled'], true)) continue;
            $reasons[] = [$label, trim($check['summary'] ?? '') ?: monitorStateLabel($labels, $state)];
        }
    }
    $rows = monitorSummaryRows($server);
    ?>
    <div class="monitor-card-status" data-status="<?= monitorEscape($state) ?>">
        <span class="monitor-status<?= $reasons ? ' monitor-status-alert' : '' ?> text-<?= monitorEscape($tones[$state] ?? 'body') ?>-emphasis">
            <?php if ($reasons): ?><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><?php endif; ?>
            <?= monitorEscape(monitorStateLabel($labels, $state)) ?>
        </span>
        <?php if ($server['seen']): ?>
            <span class="text-body-secondary small">Bericht <?= monitorEscape(monitorRunTime($server['seen'])) ?></span>
        <?php endif; ?>
    </div>
    <?php if ($reasons): ?>
        <ul class="monitor-card-reasons" data-status="<?= monitorEscape($state) ?>">
            <?php foreach (array_slice($reasons, 0, 2) as [$label, $reason]): ?>
                <li><?php if ($label !== null): ?><strong><?= monitorEscape($label) ?></strong> · <?php endif; ?><?= monitorEscape($reason) ?></li>
            <?php endforeach; ?>
            <?php if (count($reasons) > 2): ?>
                <li>Weitere Meldungen (<?= count($reasons) - 2 ?>) unter „Server verwalten“.</li>
            <?php endif; ?>
        </ul>
    <?php endif; ?>
    <?php if ($rows): ?>
        <dl class="monitor-card-metrics mb-0">
            <?php foreach ($rows as [$name, $value, $hint]): ?>
                <div<?= $hint !== '' ? ' title="' . monitorEscape($hint) . '"' : '' ?>>
                    <dt><?= monitorEscape($name) ?></dt><dd><?= monitorEscape($value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php elseif (!$server['seen']): ?>
        <p class="mb-0 mt-2 text-body-secondary small">Wartet auf den ersten Agentenbericht.</p>
    <?php else: ?>
        <p class="mb-0 mt-2 text-body-secondary small">Keine aktiven Prüfungen mit erkanntem Dienst.</p>
    <?php endif;
}

function monitorMetricRows(mixed $value): array
{
    return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
}

function monitorMetricPair(mixed $current, mixed $limit): string
{
    return (is_numeric($current) ? (string) $current : 'N/A') . ' / '
        . (is_numeric($limit) ? (string) $limit : ($limit === 'unlimited' ? '∞' : 'N/A'));
}

function monitorSummaryRows(array $server): array
{
    $rows = [];
    foreach (monitorCheckLabels() as $key => $label) {
        $check = $server['checks'][$key] ?? null;
        if (!$check || ($check['state'] ?? '') === 'absent' || in_array($key, $server['disabled'], true)) continue;
        $m = is_array($check['metrics'] ?? null) ? $check['metrics'] : [];
        $hint = '';
        $value = monitorStateLabel(monitorStatusLabels(), $check['state'] ?? null, 'N/A');
        if (($check['state'] ?? '') === 'unknown') $value = 'N/A';
        switch ($key) {
            case 'system':
                foreach (['cpu' => 'CPU', 'ram' => 'RAM'] as $metric => $title) {
                    if (isset($m[$metric]) && is_numeric($m[$metric])) $rows[] = [$title, monitorPercentage($m[$metric]), 'Auslastung'];
                }
                continue 2;
            case 'updates':
                if (isset($m['total'])) {
                    $rows[] = ['OS-Updates', monitorMetricCell($m['total']), 'Verfügbare Systemupdates'];
                    $rows[] = ['Sicherheitsupdates', monitorMetricCell($m['security'] ?? 'N/A'), 'Verfügbare Sicherheitsupdates'];
                    continue 2;
                }
                break;
            case 'docker':
                $label = 'Docker-Container';
                if (isset($m['running'], $m['stopped'])) {
                    $value = monitorMetricPair($m['running'], $m['total'] ?? ((int) $m['running'] + (int) $m['stopped']));
                    $hint = 'Laufend / gesamt';
                }
                break;
            case 'cron':
                $label = 'Cronjobs';
                $jobs = monitorMetricRows($m['jobs'] ?? null);
                $timers = array_filter($jobs, static fn(array $job): bool => ($job['kind'] ?? '') === 'timer');
                if (isset($m['cron_total'])) {
                    $active = match ($m['cron_state'] ?? '') { 'active' => $m['cron_total'], 'inactive' => 0, default => null };
                    if ((int) $m['cron_total'] > 0) $rows[] = ['Cronjobs', monitorMetricPair($active, $m['cron_total']), 'Eingeplant bei aktivem Cron-Dienst / gesamt'];
                    if ((int) ($m['timer_total'] ?? 0) > 0) {
                        $running = count(array_filter($timers, static fn(array $job): bool =>
                            in_array($job['state'] ?? '', ['active', 'running', 'activating'], true)));
                        $rows[] = ['systemd-Timer', monitorMetricPair(count($timers) === (int) $m['timer_total'] ? $running : null,
                            $m['timer_total']), 'Aktiv / gesamt'];
                    }
                    continue 2;
                }
                break;
            case 'php':
                $versions = monitorMetricRows($m['versions'] ?? null);
                if ($versions) {
                    foreach ($versions as $version) {
                        $name = $version['version'] ?? '';
                        $label = is_string($name) && preg_match('/^\d+\.\d+$/D', $name) ? 'PHP ' . $name . '-FPM' : 'PHP-FPM';
                        $rows[] = [$label, monitorMetricPair($version['workers'] ?? null, $version['limit'] ?? null), 'Laufende Worker / konfiguriertes Limit'];
                    }
                    continue 2;
                }
                if (isset($m['total'])) $value = $m['total'] . ' Worker';
                elseif (isset($m['active'])) $value = $m['active'] . ' aktiv';
                break;
            case 'mysql':
                if (isset($m['threads_connected'])) {
                    $value = monitorMetricPair($m['threads_connected'], $m['max_connections'] ?? null);
                    $hint = 'Verbindungen / Limit';
                } elseif (!empty($m['ports'])) $value = 'Erreichbar';
                elseif (!empty($m['installed'])) $value = 'Nicht erreichbar';
                break;
            case 'redis':
                if (isset($m['used_memory'])) $value = number_format((float) $m['used_memory'] / 1048576, 1, ',', '.') . ' MiB';
                elseif (!empty($m['ports'])) $value = 'Erreichbar';
                elseif (!empty($m['installed'])) $value = 'Nicht erreichbar';
                break;
            case 'proxmox':
                $guests = array_filter(monitorMetricRows($m['resources'] ?? null), static fn(array $resource): bool =>
                    in_array($resource['type'] ?? '', ['qemu', 'lxc'], true));
                if (isset($m['resources'])) {
                    $value = monitorMetricPair(count(array_filter($guests, static fn(array $resource): bool =>
                        ($resource['state'] ?? '') === 'running')), count($guests));
                    $hint = 'Laufende VMs und Container / gesamt';
                }
                break;
            case 'ftp':
                foreach (monitorMetricRows($m['services'] ?? null) as $service) {
                    if (($service['state'] ?? '') === 'absent') continue;
                    $rows[] = [$service['name'] ?? 'FTP / SFTP', ($service['state'] ?? '') === 'ok' ? 'Erreichbar' :
                        monitorStateLabel(monitorStatusLabels(), $service['state'] ?? null, 'N/A'), ''];
                }
                continue 2;
            case 'disks':
                $mounts = monitorMetricRows($m['mounts'] ?? null);
                if ($mounts) {
                    $value = monitorPercentage(max(array_map(static fn(array $row): float => (float) ($row['used_percent'] ?? 0), $mounts)));
                    $hint = 'Höchste Speicherbelegung · ' . count($mounts) . ' Dateisysteme';
                }
                break;
            case 'certificates':
                $certs = monitorMetricRows($m['certificates'] ?? null);
                if (isset($m['certificates'])) {
                    $valid = count(array_filter($certs, static fn(array $cert): bool => is_numeric($cert['days'] ?? null) && $cert['days'] >= 0));
                    $value = monitorMetricPair($valid, count($certs));
                    $hint = 'Nicht abgelaufen / gesamt';
                }
                break;
            case 'services':
            case 'endpoints':
                $entries = $key === 'services' ? $m['units'] ?? [] : $m['targets'] ?? [];
                if (is_array($entries)) {
                    $running = count(array_filter($entries, static fn($entry): bool => is_array($entry)
                        ? in_array($entry['state'] ?? '', ['ok', 'active'], true) : $entry === 'active'));
                    if ($entries) $value = monitorMetricPair($running, count($entries));
                }
                $hint = 'Erreichbar oder aktiv / geprüft';
                break;
        }
        $rows[] = [$label, $value, $hint];
    }
    return $rows;
}
