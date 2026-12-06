<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}
$modules = ModuleLoader::getInstance()->getAllModules();
$key = $activePage['module'] ?? $_GET['mod'] ?? '';
if ($key !== '') {
    if (!is_string($key) || !isset($modules[$key])) {
        echo '<div class="alert alert-warning">Das Modul ist nicht verfügbar. <a href="?option=modules">Zur Modulliste</a></div>';
        return;
    }
    ResourceAccess::requireLegacyModule($key);
    echo $modules[$key]->getContent();
    return;
}
?>
<section class="dashboard-intro"><div><h1>Module</h1><p>Aktive Verwaltungsfunktionen</p></div></section>
<section class="dashboard-panel mt-3">
    <h2>Module ein- und ausschalten</h2>
    <ul class="list-group list-group-flush">
        <?php foreach (ResourceAccess::MODULES as $id): ?>
            <?php $config = getPluginConfig($id); ?>
            <?php if (!$config || $id === 'file-editor' || !is_file(dirname(__DIR__) . "/module/$id/Module.php")) continue; ?>
            <li class="list-group-item d-flex justify-content-between align-items-center gap-3">
                <label for="module-switch-<?= dashboardEscape($id) ?>"><?= dashboardEscape($config['name'] ?? $id) ?></label>
                <span class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="module-switch-<?= dashboardEscape($id) ?>"
                           data-module-toggle="<?= dashboardEscape($id) ?>" <?= $config['enabled'] ? 'checked' : '' ?>>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<section class="dashboard-panel">
    <?php if (!$modules): ?><p class="mb-0">Es sind keine Module freigegeben.</p><?php endif; ?>
    <div class="dashboard-quick-links">
        <?php foreach ($modules as $id => $module): ?>
            <?php $configuration = getPluginConfig($id); ?>
            <a href="?option=modules&amp;mod=<?= rawurlencode($id) ?>">
                <i class="bi bi-puzzle" aria-hidden="true"></i>
                <span><?= dashboardEscape($configuration['name'] ?? $id) ?></span>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
        <?php endforeach; ?>
    </div>
</section>
