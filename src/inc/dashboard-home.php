<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../core/MonitorInventory.php';
$activeAgentCount = $pluginManager->getModule('monitor') ? count(array_filter(FrameworkServices::monitoring()->servers(), static fn(array $server) =>
    $server['seen'] && $server['status'] !== 'offline')) : null;
$resourceIcons = ['vms'=>'pc-display', 'websites'=>'globe2', 'databases'=>'database', 'emails'=>'envelope', 'domains'=>'link-45deg', 'storage'=>'device-ssd'];
?>
<section class="dashboard-intro">
    <div>
        <h1>Infrastruktur</h1>
        <p>Server, Webhosting und Dienste im Überblick</p>
    </div>
    <button class="btn dashboard-primary-button" type="button" onclick="refreshAllStats()">
        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Daten aktualisieren
    </button>
</section>
<section class="dashboard-metrics" aria-label="Ressourcenstatus">
    <?php foreach ($dashboardStats as $key => $stat): ?>
        <article class="dashboard-metric" data-stat="<?= dashboardEscape($key) ?>">
            <div class="dashboard-metric-top">
                <span><?= dashboardEscape($stat['label']) ?></span>
                <span class="dashboard-metric-icon"><i class="bi bi-<?= dashboardEscape($resourceIcons[$key] ?? 'server') ?>" aria-hidden="true"></i></span>
            </div>
            <strong id="<?= dashboardEscape($key) ?>-count"><?= dashboardEscape($stat['count']) ?></strong>
            <small class="stat-status <?= dashboardEscape($stat['status']) ?>"><?= dashboardEscape($stat['status_text']) ?></small>
        </article>
    <?php endforeach; ?>
</section>
<section class="dashboard-panels">
    <article class="dashboard-panel">
        <h2>Ressourcen verwalten</h2>
        <div class="dashboard-quick-links">
            <a href="?option=resources"><i class="bi bi-hdd-stack" aria-hidden="true"></i><span>Server und Hosting</span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <a href="?option=certificates"><i class="bi bi-shield-check" aria-hidden="true"></i><span>Zertifikate</span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <?php if ($pluginManager->getModule('portainer')): ?>
                <a href="?option=portainer"><i class="bi bi-boxes" aria-hidden="true"></i><span>Docker-Umgebungen</span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            <?php endif; ?>
            <a href="?option=domain-registrations"><i class="bi bi-globe2" aria-hidden="true"></i><span>Domains</span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        </div>
    </article>
    <article class="dashboard-panel">
        <h2>System</h2>
        <dl class="dashboard-details">
            <?php if ($activeAgentCount !== null): ?><div><dt>Aktive Monitoring-Agenten</dt><dd><?= $activeAgentCount ?></dd></div><?php endif; ?>
            <div><dt>PHP</dt><dd><?= dashboardEscape(PHP_VERSION) ?></dd></div>
            <div><dt>Datenquelle</dt><dd><?= $databaseMode ? 'Datenbanksynchronisation' : 'Provider-APIs' ?></dd></div>
            <div><dt>Aktive Module</dt><dd><?= count($pluginManager->getEnabledPlugins()) ?></dd></div>
        </dl>
        <a class="dashboard-subtle-link" href="?option=logs">Systemprotokolle <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </article>
</section>
