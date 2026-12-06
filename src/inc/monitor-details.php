<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

function monitorEscape(mixed $value): string
{
    return htmlspecialchars(monitorMetricCell($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function monitorCheckLabels(): array
{
    return ['system' => 'System', 'updates' => 'Updates', 'php' => 'PHP-FPM', 'mysql' => 'MySQL',
        'redis' => 'Redis', 'ftp' => 'FTP / SFTP', 'docker' => 'Docker', 'cron' => 'Cronjobs und Timer',
        'proxmox' => 'Proxmox', 'endpoints' => 'HTTP / TLS', 'disks' => 'Dateisysteme', 'services' => 'Dienste',
        'certificates' => 'Zertifikate'];
}

function monitorStatusLabels(): array
{
    return ['ok' => 'In Ordnung', 'warning' => 'Warnung', 'critical' => 'Kritisch', 'offline' => 'Offline',
        'pending' => 'Wartet', 'unknown' => 'Unbekannt', 'absent' => 'Nicht erkannt'];
}

function monitorStateLabel(array $labels, mixed $state, string $fallback = 'Unbekannt'): string
{
    return is_string($state) ? ($labels[$state] ?? $fallback) : $fallback;
}

function monitorNextRun(array $job): string
{
    $upcoming = $job['upcoming'] ?? [];
    $upcoming = is_array($upcoming) ? $upcoming : [];
    $next = $job['next'] ?? null;
    $now = time();
    foreach (array_merge([$next], $upcoming) as $time) {
        if (is_int($time) && $time > $now) return monitorRunTime($time);
    }
    if (is_int($next) && $next > 0) return 'Termin vorbei · warte auf Messung';
    return ($job['state'] ?? '') === 'running' ? 'Lauf aktiv' : '–';
}

function monitorReportMarkup(array $server): void
{
    $labels = monitorCheckLabels();
    $states = monitorStatusLabels();
    $checks = array_filter($server['checks'], static fn(array $check): bool => ($check['state'] ?? '') !== 'absent');
    ?>
    <p class="mb-2"><strong><?= monitorEscape(monitorStateLabel($states, $server['status'])) ?></strong>
        <?php if ($server['os']): ?> · <?= monitorEscape($server['os']) ?><?php endif; ?>
        <?php if ($server['seen']): ?> · Letzter Bericht <?= monitorEscape(monitorRunTime($server['seen'])) ?><?php endif; ?>
    </p>
    <?php if ($server['status'] === 'offline'): ?>
        <p class="alert alert-warning">Der Agent meldet derzeit nicht. Angezeigt wird der letzte empfangene Bericht.</p>
    <?php endif; ?>
    <?php if (isset($checks['docker'])): ?>
        <div class="dashboard-panel mt-3">
            <h3 class="fs-6 mb-1"><i class="bi bi-box-seam" aria-hidden="true"></i> Docker</h3>
            <p class="mb-0"><?= monitorEscape($checks['docker']['summary']) ?></p>
        </div>
    <?php endif; ?>
    <?php
    $missingDetails = array_filter(['docker', 'cron'], static fn(string $key): bool =>
        isset($checks[$key]) && ($checks[$key]['state'] ?? '') !== 'absent'
        && !isset($checks[$key]['metrics']['detail_version']));
    ?>
    <?php if ($missingDetails): ?>
        <p class="small text-body-secondary">Für <?= monitorEscape(implode(' und ', array_map(
            static fn(string $key): string => $labels[$key], $missingDetails))) ?> liegt noch kein Detailbericht vor.</p>
    <?php endif; ?>
    <?php if ($checks): ?>
        <?php monitorResourceDetails($checks); ?>
        <details class="mt-3 border rounded-3 p-3" data-monitor-detail="Checkstatus">
            <summary><strong>Alle Checks</strong></summary>
            <div class="table-responsive mt-2"><table class="table table-sm align-middle mb-0">
                <thead><tr><th scope="col">Check</th><th scope="col">Status</th><th scope="col">Letzte Messung</th></tr></thead>
                <tbody>
                <?php foreach ($checks as $key => $check): ?>
                    <tr><th scope="row"><?= monitorEscape($labels[$key] ?? $key) ?></th>
                        <td><?= monitorEscape(monitorStateLabel($states, $check['state'])) ?></td>
                        <td><?= monitorEscape($check['summary']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    <?php endif;
}

function monitorMetricCell(mixed $value): string
{
    return is_scalar($value) ? (string) $value : '–';
}

function monitorRunTime(mixed $timestamp): string
{
    if (!is_int($timestamp) || $timestamp <= 0) return '–';
    $date = new DateTimeImmutable('@' . $timestamp);
    return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d.m.Y H:i T');
}

function monitorPercentage(mixed $value): string
{
    return (is_int($value) || is_float($value)) ? number_format($value, 1, ',', '.') . ' %' : '–';
}

function monitorResourceDetails(array $checks): void
{
    $docker = $checks['docker']['metrics'] ?? [];
    $cron = $checks['cron']['metrics'] ?? [];
    $details = [];
    if (!empty($docker['containers']) && is_array($docker['containers'])) {
        $states = ['running'=>'Läuft', 'exited'=>'Beendet', 'created'=>'Erstellt', 'paused'=>'Pausiert',
            'restarting'=>'Startet neu', 'dead'=>'Fehler', 'removing'=>'Wird entfernt'];
        $health = ['healthy'=>'In Ordnung', 'unhealthy'=>'Fehler', 'starting'=>'Startet', 'none'=>'Ohne Healthcheck'];
        $rows = [];
        foreach ($docker['containers'] as $entry) {
            if (!is_array($entry)) continue;
            $rows[] = [$entry['name'] ?? null, $entry['engine'] ?? 'System', $entry['image'] ?? null, monitorStateLabel($states, $entry['state'] ?? null, monitorMetricCell($entry['state'] ?? null)),
                monitorStateLabel($health, $entry['health'] ?? null, '–'), monitorRunTime($entry['started'] ?? null),
                monitorRunTime($entry['finished'] ?? null), $entry['exit_code'] ?? null,
                $entry['restarts'] ?? null, $entry['restart_policy'] ?? null];
        }
        $count = count($rows);
        $total = $docker['total'] ?? $count;
        $details[] = ['Docker-Container', ['Container', 'Docker-Daemon', 'Image', 'Status', 'Healthcheck', 'Letzter Start', 'Letztes Ende',
            'Exit-Code', 'Neustarts', 'Neustartregel'], $rows, $total > $count ? "Zeigt $count von $total Containern." : ''];
    }
    if (!empty($docker['engines']) && is_array($docker['engines']) && empty($docker['containers'])) {
        $rows = [];
        foreach ($docker['engines'] as $engine) {
            if (is_array($engine)) $rows[] = [$engine['engine'] ?? null, $engine['summary'] ?? null];
        }
        if ($rows) $details[] = ['Docker-Daemons', ['Daemon', 'Meldung'], $rows, ''];
    }
    if (!empty($cron['jobs']) && is_array($cron['jobs'])) {
        $states = ['configured'=>'Eingeplant', 'active'=>'Aktiv', 'inactive'=>'Inaktiv', 'failed'=>'Fehler',
            'running'=>'Läuft gerade', 'activating'=>'Startet', 'deactivating'=>'Wird beendet'];
        $cronRows = [];
        $timerRows = [];
        foreach ($cron['jobs'] as $entry) {
            if (!is_array($entry)) continue;
            $state = monitorStateLabel($states, $entry['state'] ?? '');
            $last = monitorRunTime($entry['last'] ?? null);
            $next = monitorNextRun($entry);
            if (($entry['kind'] ?? '') === 'timer') {
                $serviceResult = $entry['service_result'] ?? null;
                $schedule = $entry['schedule'] ?? null;
                if (is_string($schedule) && str_contains($schedule, 'next_elapse=')) {
                    preg_match_all('/\b(On[A-Za-z]+=[^;{}]+?)\s*;/', $schedule, $parts);
                    $schedule = implode(' · ', $parts[1]);
                }
                $timerRows[] = [$entry['name'] ?? null, $entry['source'] ?? null, $state, $schedule,
                    $last, $next, $serviceResult === 'success' ? 'Erfolgreich' : $serviceResult];
            } else {
                $source = monitorMetricCell($entry['source'] ?? null);
                if (isset($entry['line']) && is_int($entry['line'])) $source .= ':' . $entry['line'];
                $cronRows[] = [$entry['name'] ?? null, $source, $entry['user'] ?? null, $state,
                    $entry['schedule'] ?? null, $last === '–' ? 'Kein Start im Journal' : $last, $next];
            }
        }
        if ($cronRows) {
            $note = 'Nächster Termin laut Zeitplan. Der letzte Start ist nur sichtbar, wenn er im Cron-Journal steht.';
            if (is_int($cron['cron_total'] ?? null) && $cron['cron_total'] > count($cronRows)) {
                $note .= ' Zeigt ' . count($cronRows) . ' von ' . $cron['cron_total'] . ' Cronjobs.';
            }
            $details[] = ['Cronjobs', ['Aufgabe', 'Quelle', 'Benutzer', 'Status', 'Zeitplan', 'Letzter Start',
                'Nächster Termin'], $cronRows, $note];
        }
        if ($timerRows) {
            $note = 'Der letzte Start und der nächste Termin stammen aus systemd. Das Dienstresultat gibt den zuletzt gemeldeten Zustand des zugehörigen Dienstes an.';
            $details[] = ['systemd-Timer', ['Timer', 'Dienst', 'Status', 'Zeitplan', 'Letzter Start', 'Nächster Termin',
                'Dienstresultat'], $timerRows, $note];
        }
    }
    if (!empty($cron['heartbeats']) && is_array($cron['heartbeats'])) {
        $rows = [];
        foreach ($cron['heartbeats'] as $heartbeat) {
            if (!is_array($heartbeat)) continue;
            $rows[] = [$heartbeat['name'] ?? null, monitorRunTime($heartbeat['last'] ?? null),
                ($heartbeat['state'] ?? '') === 'ok' ? 'Aktuell' : 'Fehlt oder verspätet'];
        }
        $details[] = ['Cron-Heartbeats', ['Aufgabe', 'Letzte Bestätigung', 'Status'], $rows, ''];
    }
    foreach ([
        'disks' => ['Dateisysteme', 'mounts', ['Pfad', 'Speicher belegt', 'Inodes belegt', 'Frei (GiB)'],
            static fn(array $row) => [$row['mount'] ?? null, monitorPercentage($row['used_percent'] ?? null),
                monitorPercentage($row['inode_percent'] ?? null), $row['free_gib'] ?? null]],
        'updates' => ['Verfügbare Pakete', 'packages', ['Paket', 'Version', 'Sicherheitsupdate'],
            static fn(array $row) => [$row['package'] ?? null, $row['version'] ?? null, !empty($row['security']) ? 'Ja' : '–']],
        'ftp' => ['Dateiübertragung', 'services', ['Dienst', 'Port', 'Prüfung'],
            static fn(array $row) => [$row['name'] ?? null, $row['port'] ?? null, $row['detail'] ?? null]],
    ] as $key => [$title, $metric, $headings, $cells]) {
        $values = $checks[$key]['metrics'][$metric] ?? [];
        if (is_array($values) && $values) {
            $rows = array_map($cells, array_filter(array_slice($values, 0, 150), 'is_array'));
            if ($rows) $details[] = [$title, $headings, $rows, ''];
        }
    }
    $versions = $checks['php']['metrics']['versions'] ?? [];
    if (is_array($versions) && $versions) {
        $rows = [];
        foreach ($versions as $version) {
            if (!is_array($version)) continue;
            $value = $version['version'] ?? null;
            $name = is_string($value) && preg_match('/^\d+\.\d+$/D', $value) ? 'PHP ' . $value . '-FPM' : 'PHP-FPM';
            $rows[] = [$name, $version['workers'] ?? null, $version['limit'] ?? null,
                match ($version['running'] ?? null) { true => 'Läuft', false => 'Inaktiv', default => 'Unbekannt' }];
        }
        if ($rows) $details[] = ['PHP-FPM-Versionen', ['Version', 'Laufende Worker', 'Konfiguriertes Limit', 'Dienstzustand'],
            $rows, 'Das Limit basiert auf den gelesenen Pool- und Dienstkonfigurationen.'];
    }
    $pools = $checks['php']['metrics']['pools'] ?? [];
    if (is_array($pools) && $pools) {
        $rows = [];
        foreach (array_slice($pools, 0, 100) as $pool) {
            if (is_string($pool)) $rows[] = [$pool, null, null, null, null];
            elseif (is_array($pool)) $rows[] = [$pool['pool'] ?? null, $pool['active'] ?? null, $pool['idle'] ?? null,
                $pool['total'] ?? null, $pool['queue'] ?? null];
        }
        if ($rows) $details[] = ['PHP-FPM-Pools', ['Pool', 'Aktiv', 'Leerlauf', 'Gesamt', 'Warteschlange'], $rows, ''];
    }
    foreach ($details as [$title, $headings, $rows, $note]): ?>
        <details class="mt-3 border rounded-3 p-3" data-monitor-detail="<?= monitorEscape($title) ?>"<?= $title === 'Docker-Container' || $title === 'Cronjobs' ? ' open' : '' ?>>
            <summary><strong><?= monitorEscape($title) ?></strong> <span class="text-body-secondary">(<?= count($rows) ?>)</span></summary>
            <?php if ($note !== ''): ?><p class="small text-body-secondary mt-2 mb-0"><?= monitorEscape($note) ?></p><?php endif; ?>
            <?php if (count($rows) > 10): ?>
                <label class="form-label mt-3 mb-0">Einträge filtern
                    <input type="search" class="form-control form-control-sm" data-monitor-filter>
                </label>
            <?php endif; ?>
            <div class="table-responsive mt-2" style="max-height: 24rem;">
                <table class="table table-sm align-middle mb-0">
                    <thead class="sticky-top"><tr><?php foreach ($headings as $heading): ?><th scope="col"><?= monitorEscape($heading) ?></th><?php endforeach; ?></tr></thead>
                    <tbody><?php foreach ($rows as $row): ?>
                        <tr><?php foreach ($row as $value): ?><td><?= monitorEscape(monitorMetricCell($value)) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
        </details>
    <?php endforeach;
}
