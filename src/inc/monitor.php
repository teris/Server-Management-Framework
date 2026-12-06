<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../core/FrameworkServices.php';
require_once __DIR__ . '/monitor-details.php';
require_once __DIR__ . '/monitor-summary.php';
$monitor = FrameworkServices::monitoring();
$monitored = array_column($monitor->servers(), null, 'id');
$requested = $_GET['server'] ?? null;
$server = is_string($requested) ? ($monitored[$requested] ?? null) : null;
if ($requested !== null && $server === null) {
    http_response_code(404);
    echo '<p class="alert alert-warning">Server nicht gefunden. <a href="?option=monitor">Zur Serverübersicht</a></p>';
    return;
}
$checkLabels = monitorCheckLabels();
$installationControls = static function (): void { ?>
        <p id="monitor-feedback" class="mt-2 mb-0" role="status"></p>
        <div id="monitor-install" class="mt-3" hidden>
            <label for="monitor-command" class="form-label">Installationsbefehl für den Linux-Server</label>
            <textarea id="monitor-command" class="form-control font-monospace mb-2" rows="4" readonly
                spellcheck="false" autocapitalize="off" autocomplete="off"></textarea>
            <button type="button" class="btn dashboard-primary-button" id="monitor-copy">Befehl kopieren</button>
            <p class="mt-2">Der Befehl enthält den Agentenschlüssel.</p>
            <details>
                <summary>Manuelle Installation</summary>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a class="btn btn-outline-secondary" id="monitor-config">agent.json herunterladen</a>
                    <a class="btn btn-outline-secondary" href="api/monitor.php?download=agent">Installationsskript herunterladen</a>
                </div>
                <p class="mt-2 mb-0"><code>sudo sh framework-agent.sh agent.json</code></p>
            </details>
        </div>
<?php };
?>
<section class="dashboard-intro">
    <div><h1><?= monitorEscape($server['name'] ?? 'Servermonitor') ?></h1>
        <p id="monitor-live-status">Messwerte werden automatisch aktualisiert.</p></div>
    <?php if ($server): ?>
        <a class="btn btn-outline-secondary" href="?option=monitor"><i class="bi bi-arrow-left" aria-hidden="true"></i> Serverübersicht</a>
    <?php else: ?>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($pluginManager->getModule('portainer')): ?>
                <a class="btn btn-outline-secondary" href="?option=portainer">Portainer</a>
            <?php endif; ?>
            <a class="btn dashboard-primary-button" href="#monitor-controls" data-monitor-add>Server anbinden</a>
        </div>
    <?php endif; ?>
</section>
<?php if (!$server): ?>
    <?php if (!$monitored): ?><p class="dashboard-panel">Es wurde noch kein Monitoring-Agent eingerichtet.</p><?php endif; ?>
    <div class="monitor-server-grid">
        <?php foreach ($monitored as $entry): ?>
            <article class="dashboard-panel monitor-server-card">
                <h2><i class="bi bi-server" aria-hidden="true"></i> <?= monitorEscape($entry['name']) ?></h2>
                <div data-monitor-summary="<?= monitorEscape($entry['id']) ?>">
                    <?php monitorSummaryMarkup($entry); ?>
                </div>
                <a class="btn btn-outline-secondary btn-sm align-self-start mt-auto"
                   href="?option=monitor&amp;server=<?= rawurlencode($entry['id']) ?>">Server verwalten</a>
            </article>
        <?php endforeach; ?>
    </div>
    <details class="dashboard-panel mt-3" id="monitor-controls">
        <summary>Server anbinden</summary>
        <form data-agent-action="create" class="d-flex flex-wrap gap-2 mt-3">
            <label class="visually-hidden" for="agent-name">Servername</label>
            <input id="agent-name" class="form-control w-auto" name="name" maxlength="80" placeholder="Servername" required>
            <button type="submit" class="btn dashboard-primary-button">Agent registrieren</button>
        </form>
        <?php $installationControls(); ?>
    </details>
    <details class="dashboard-panel mt-2">
        <summary>ISPConfig-Webhosting</summary>
        <?php $hosting = $monitor->hosting(); ?>
        <dl class="dashboard-details">
            <div><dt>PHP</dt><dd><?= monitorEscape($hosting['php']) ?></dd></div>
            <div><dt>Datenbank-Antwortzeit</dt><dd><?= monitorEscape($hosting['query_ms']) ?> ms</dd></div>
            <div><dt>Freier Speicher im Dateisystem</dt><dd><?= $hosting['free_gib'] === null ? '–' : monitorEscape($hosting['free_gib']) . ' GiB' ?></dd></div>
            <div><dt>Systemlast · 1 Minute</dt><dd><?= monitorEscape($hosting['load1'] ?? '–') ?></dd></div>
        </dl>
    </details>
<?php else: ?>
    <section class="dashboard-panel">
        <details class="mb-3">
            <summary>Dienste und Agentenkonfiguration</summary>
            <form data-agent-action="save" class="mt-3">
                <input type="hidden" name="id" value="<?= monitorEscape($server['id']) ?>">
                <label class="form-label">Servername
                    <input class="form-control" name="name" value="<?= monitorEscape($server['name']) ?>" maxlength="80" required>
                </label>
                <fieldset class="dashboard-agent-checks mb-3">
                    <legend class="fs-6">Aktive Checks</legend>
                    <?php foreach ($checkLabels as $key => $label): ?>
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="checks" value="<?= monitorEscape($key) ?>"
                                <?= in_array($key, $server['disabled'], true) ? '' : 'checked' ?>>
                            <span class="form-check-label"><?= monitorEscape($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <button type="submit" class="btn dashboard-primary-button btn-sm">Speichern</button>
            </form>
            <div class="d-flex gap-2 mt-2">
                <form data-agent-action="rotate">
                    <input type="hidden" name="id" value="<?= monitorEscape($server['id']) ?>">
                    <button class="btn btn-outline-secondary btn-sm">Schlüssel erneuern</button>
                </form>
                <form data-agent-action="remove">
                    <input type="hidden" name="id" value="<?= monitorEscape($server['id']) ?>">
                    <button class="btn btn-outline-danger btn-sm">Agent abmelden</button>
                </form>
            </div>
        </details>
        <details class="mb-3" id="monitor-agent-upgrade" data-monitor-upgrade="<?= monitorEscape($server['id']) ?>">
            <summary>Agent auf dem Linux-Server aktualisieren</summary>
            <p class="mt-2 mb-1" data-monitor-release-status role="status">Versionsstand wird geladen …</p>
            <button type="button" class="btn dashboard-primary-button btn-sm" data-monitor-release-apply hidden>Update anstoßen</button>
            <ul class="mt-2 mb-2 small" data-monitor-release-jobs hidden></ul>
            <details class="mt-2">
                <summary>Einmalige Einrichtung oder manuelles Update</summary>
                <label class="form-label mt-2 w-100">Befehl mit vorhandener Agentenkonfiguration
                    <textarea class="form-control font-monospace" rows="3" readonly data-monitor-upgrade-command spellcheck="false"></textarea>
                </label>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-monitor-upgrade-copy>Befehl kopieren</button>
                <span class="ms-2 small" role="status" data-monitor-upgrade-status></span>
            </details>
        </details>
        <?php $installationControls(); ?>
        <div data-monitor-report="<?= monitorEscape($server['id']) ?>">
            <?php monitorReportMarkup($server); ?>
        </div>
    </section>
<?php endif; ?>

<script src="assets/dashboard-monitor.js?v=<?= hash_file('sha256', __DIR__ . '/../assets/dashboard-monitor.js') ?>" defer></script>
