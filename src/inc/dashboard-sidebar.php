<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}
$dashboardTitle = $system_config['site_title'] ?? Config::FRONTPANEL_SITE_NAME;
?>
<aside class="offcanvas-md offcanvas-start dashboard-sidebar" tabindex="-1" id="sidebarMenu" aria-labelledby="dashboard-brand">
    <div class="dashboard-brand">
        <span class="dashboard-brand-mark"><i class="bi bi-activity" aria-hidden="true"></i></span>
        <span id="dashboard-brand"><strong><?= dashboardEscape($dashboardTitle) ?></strong><small>Serververwaltung</small></span>
        <button type="button" class="btn-close dashboard-menu" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu" aria-label="Menü schließen"></button>
    </div>
    <nav aria-label="Verwaltung" class="dashboard-navigation">
        <?php foreach (['Betrieb', 'Aktive Module', 'Verwaltung', 'Konfiguration', 'Konto'] as $group): ?>
            <?php if ($group === 'Aktive Module' && !in_array($group, array_column($navigation, 'group'), true)) continue; ?>
            <div class="dashboard-nav-group">
                <div class="dashboard-nav-label"><?= dashboardEscape($group) ?></div>
                <?php foreach ($navigation as $key => $page): ?>
                    <?php if ($page['group'] !== $group) continue; ?>
                    <?php $selected = $activePage === $page; ?>
                    <a class="dashboard-nav-link<?= $selected ? ' active' : '' ?>" href="<?= dashboardEscape($page['href'] ?? ($key === '' ? 'index.php' : '?option=' . rawurlencode($key))) ?>"
                        <?= $selected ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-<?= dashboardEscape($page['icon']) ?>" aria-hidden="true"></i>
                        <span><?= dashboardEscape($page['label']) ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if ($group === 'Konto'): ?>
                    <a class="dashboard-nav-link" href="password_change.php"><i class="bi bi-key" aria-hidden="true"></i><?= dashboardEscape(t('password')) ?></a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    <form class="dashboard-logout" method="post" action="index.php">
        <?= HttpSecurity::csrfField() ?>
        <input type="hidden" name="action" value="logout">
        <button class="dashboard-nav-link" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><?= dashboardEscape(t('logout')) ?></button>
    </form>
</aside>
