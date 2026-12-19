<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DocsPortal, Favorites, Icons, UiState, View, WebUiVersion};
use function Smf\WebUi\Core\t;
$analyticsOnly = $auth->role() === 'analytics';
$navOrder = $uiPreferences['nav_order'] ?? [];
$providerIds = array_keys($providers);
$orderedProviders = UiState::orderedProviders($providerIds, $navOrder);
$favorites = $auth->allows('view') || $analyticsOnly ? Favorites::list($database, $auth->username()) : [];
$adminOpen = !empty($uiPreferences['admin_nav_open']);
$infraOpen = ($uiPreferences['infrastructure_nav_open'] ?? true) === true;
$opsOpen = ($uiPreferences['operations_nav_open'] ?? true) === true;
$nav = static function (string $url, string $label, string $icon, bool $selected = false, string $extra = '', string $providerId = '') use ($escape): void {
    $pending = $escape(t('shell_status_pending'));
    $status = $providerId !== ''
        ? '<span class="nav-status status-dot" data-provider-status="' . $escape($providerId) . '" data-health="pending" title="' . $pending . '" aria-label="' . $pending . '"></span>'
        : '';
    ?>
<a href="<?= $escape($url) ?>" title="<?= $escape($label) ?>" aria-label="<?= $escape($label) ?>" class="<?= trim(($selected ? 'active' : '') . ' ' . $extra) ?>" <?= $selected ? 'aria-current="page"' : '' ?> <?= $providerId !== '' ? 'data-nav-provider="' . $escape($providerId) . '"' : '' ?>><span class="nav-icon"><?= Icons::svg($icon) ?></span><span class="nav-label"><?= $escape($label) ?><?= $status ?></span></a>
<?php };
$brandHref = $analyticsOnly ? '?route=opensearch' : '?';
$extensionNav = [];
if ($auth->role() !== null) {
    $extensionNav = \Smf\WebUi\Core\ExtensionRegistry::enabledNavItems(dirname(__DIR__) . '/src/Modules', $database, $auth);
}
$opsExtensions = [];
foreach ($extensionNav as $extNav) {
    if ($extNav['id'] === 'playbooks') {
        continue;
    }
    $opsExtensions[] = $extNav;
}
$adminActive = in_array($routeId, ['connections', 'setup', 'config', 'providersetup', 'users', 'audit', 'state-backup', 'status-config'], true);
$infraActive = isset($providers[$routeId]);
$opsRouteIds = ['fleet', 'tickets', 'playbooks'];
foreach ($opsExtensions as $extNav) {
    if (is_string($extNav['id'] ?? null) && $extNav['id'] !== '') {
        $opsRouteIds[] = $extNav['id'];
    }
}
$opsActive = in_array($routeId, $opsRouteIds, true);
$modulesDir = dirname(__DIR__) . '/src/Modules';
$moduleEnabled = static function (string $id) use ($database, $modulesDir): bool {
    return \Smf\WebUi\Core\ExtensionRegistry::isIdEnabled($database, $modulesDir, $id);
};
?>
<aside class="sidebar" id="main-sidebar" aria-label="<?= $tr('navigation') ?>" data-sidebar-groups="1"><div class="sidebar-brand"><a class="brand" href="<?= $escape($brandHref) ?>"><span class="brand-mark">S</span><span class="nav-label"><?= $tr('brand_short') ?><small><?= $escape(WebUiVersion::VERSION) ?> <span class="status-dot"></span></small></span></a><button type="button" class="icon-button sidebar-collapse" data-sidebar-collapse aria-controls="main-sidebar" aria-expanded="<?= $uiPreferences['sidebar_collapsed'] ? 'false' : 'true' ?>" title="<?= $tr('collapse_sidebar') ?>" aria-label="<?= $tr('collapse_sidebar') ?>"><?= Icons::svg('sidebar') ?></button><button type="button" class="icon-button mobile-sidebar-close" data-sidebar-dismiss aria-label="<?= $tr('shell_close_navigation') ?>"><?= Icons::svg('close') ?></button></div>
<button type="button" class="sidebar-search" data-command-open aria-haspopup="dialog" aria-controls="command-palette" aria-expanded="false" aria-label="<?= $tr('quick_search') ?>"><?= Icons::svg('search') ?><span class="nav-label"><?= $tr('quick_search') ?></span><kbd class="nav-label"><?= $tr('command_shortcut') ?></kbd></button>
<div class="sidebar-scroll"><p class="nav-caption"><?= $tr($analyticsOnly ? 'shell_analytics' : 'workspace') ?></p>
<?php if ($favorites !== []): ?>
<nav class="nav-favorites" aria-label="<?= $tr('favorites') ?>"><p class="nav-section nav-label"><?= $tr('favorites') ?></p>
<?php foreach ($favorites as $favorite): ?>
<a href="<?= $escape($favorite['url']) ?>" class="nav-favorite" title="<?= $escape($favorite['label']) ?>" aria-label="<?= $escape($favorite['label']) ?>"><span class="nav-icon"><?= Icons::svg('grid') ?></span><span class="nav-label"><?= $escape($favorite['label']) ?></span>
<button type="button" class="icon-button nav-favorite-unpin" data-favorite-unpin="<?= $escape($favorite['id']) ?>" title="<?= $tr('favorites_unpin') ?>" aria-label="<?= $tr('favorites_unpin') ?>"><?= Icons::svg('close') ?></button></a>
<?php endforeach ?></nav>
<?php endif ?>

<nav aria-label="<?= $tr('nav_group_overview') ?>" data-nav-group="overview">
<p class="nav-section nav-label"><?= $tr('nav_group_overview') ?></p>
<?php if ($auth->allows('view')) {
    $nav('?', t('overview'), 'grid', $routeId === '');
} ?>
</nav>

<details class="nav-fold-group" data-nav-group="infrastructure" data-nav-group-fold="infrastructure_nav_open" data-nav-providers <?= ($infraOpen || $infraActive) ? 'open' : '' ?>>
<summary class="nav-section nav-label"><?= $tr('nav_group_infrastructure') ?> <span class="nav-more"><?= $tr('nav_more') ?></span></summary>
<nav aria-label="<?= $tr('nav_group_infrastructure') ?>">
<?php
$navInstancesByType = [];
foreach (($providersForDashboard ?? []) as $card) {
    $type = is_string($card['provider_type'] ?? null) ? $card['provider_type'] : '';
    if ($type === '') {
        continue;
    }
    $navInstancesByType[$type][] = $card;
}
$activeInstance = is_string($_GET['instance'] ?? null) ? $_GET['instance'] : null;
$navCollapsed = [];
foreach (($uiPreferences['nav_collapsed'] ?? []) as $collapsedId) {
    if (is_string($collapsedId) && $collapsedId !== '') {
        $navCollapsed[$collapsedId] = true;
    }
}
foreach ($orderedProviders as $id):
    if (!isset($providers[$id])) {
        continue;
    }
    $module = $providers[$id];
    $label = t('module_title', module: $module['language_module'] ?? $id);
    $selected = $routeId === $id && ($activeInstance === null || $activeInstance === '' || $activeInstance === 'default');
    $typeInstances = $navInstancesByType[$id] ?? [];
    $foldable = count($typeInstances) > 0;
    $expanded = $foldable ? empty($navCollapsed[$id]) : true;
    ?>
<div class="nav-provider-group<?= $expanded ? '' : ' is-collapsed' ?>" data-nav-row="<?= $escape($id) ?>" data-nav-provider-group="<?= $escape($id) ?>"<?= $foldable ? ' data-nav-foldable="1"' : '' ?>>
<div class="nav-provider-row">
<?php if ($foldable): ?>
<button type="button" class="icon-button nav-fold nav-label" data-nav-fold="<?= $escape($id) ?>" aria-expanded="<?= $expanded ? 'true' : 'false' ?>" aria-controls="nav-instances-<?= $escape($id) ?>" title="<?= $tr($expanded ? 'shell_nav_collapse' : 'shell_nav_expand') ?>" aria-label="<?= $tr($expanded ? 'shell_nav_collapse' : 'shell_nav_expand') ?>"><?= $expanded ? '▾' : '▸' ?></button>
<?php endif ?>
<?php $nav(View::url($id), $label, 'server', $selected && count($typeInstances) <= 1, '', count($typeInstances) === 1 ? (($typeInstances[0]['runtime_key'] ?? $id)) : $id); ?>
<?php if ($auth->allows('view') && count($orderedProviders) > 1): ?>
<span class="nav-reorder nav-label" role="group" aria-label="<?= $tr('shell_nav_reorder') ?>">
<button type="button" class="icon-button" data-nav-move="up" data-provider="<?= $escape($id) ?>" title="<?= $tr('shell_nav_move_up') ?>" aria-label="<?= $tr('shell_nav_move_up') ?>">↑</button>
<button type="button" class="icon-button" data-nav-move="down" data-provider="<?= $escape($id) ?>" title="<?= $tr('shell_nav_move_down') ?>" aria-label="<?= $tr('shell_nav_move_down') ?>">↓</button>
</span>
<?php endif ?>
</div>
<?php if (count($typeInstances) > 0): ?>
<ul id="nav-instances-<?= $escape($id) ?>" class="nav-provider-instances nav-label" aria-label="<?= $escape($label) ?>"<?= $expanded ? '' : ' hidden' ?>>
<?php foreach ($typeInstances as $card):
    $instId = (string) ($card['instance_id'] ?? 'default');
    $runtimeKey = (string) ($card['runtime_key'] ?? $id);
    $cardKey = count($typeInstances) === 1 ? $id : $runtimeKey;
    $instLabel = (string) ($card['display_name'] ?? $instId);
    $instUrl = View::url($id, $instId === 'default' ? [] : ['instance' => $instId]);
    $instSelected = $routeId === $id && (
        $activeInstance === $instId
        || (($activeInstance === null || $activeInstance === '') && $instId === 'default')
    );
    ?>
<li>
<a href="<?= $escape($instUrl) ?>" class="nav-instance<?= $instSelected ? ' active' : '' ?>" title="<?= $escape($instLabel) ?>" aria-label="<?= $escape($instLabel) ?>" <?= $instSelected ? 'aria-current="page"' : '' ?> data-nav-provider="<?= $escape($cardKey) ?>">
<span class="nav-label"><?= $escape($instLabel) ?></span>
<span class="nav-status status-dot" data-provider-status="<?= $escape($cardKey) ?>" data-health="pending" title="<?= $escape(t('shell_status_pending')) ?>" aria-label="<?= $escape(t('shell_status_pending')) ?>"></span>
</a>
</li>
<?php endforeach ?>
</ul>
<?php endif ?>
</div>
<?php endforeach ?>
<?php if ($orderedProviders === [] && $auth->allows('configure')): ?>
<p class="nav-empty muted nav-label"><?= $tr('nav_no_providers_hint') ?></p>
<?php $nav('?route=connections', t('connections'), 'link', false); ?>
<?php endif ?>
</nav>
</details>

<?php
$showOps = ($auth->allows('view') && ($moduleEnabled('fleet') || (isset($modules['tickets']) && $moduleEnabled('tickets'))))
    || isset($modules['playbooks']) || $opsExtensions !== [];
?>
<?php if ($showOps): ?>
<details class="nav-fold-group" data-nav-group="operations" data-nav-group-fold="operations_nav_open" <?= ($opsOpen || $opsActive) ? 'open' : '' ?>>
<summary class="nav-section nav-label"><?= $tr('nav_group_operations') ?> <span class="nav-more"><?= $tr('nav_more') ?></span></summary>
<nav aria-label="<?= $tr('nav_group_operations') ?>">
<?php if ($auth->allows('view') && $moduleEnabled('fleet')) {
    $nav('?route=fleet', t('fleet_title'), 'server', $routeId === 'fleet');
} ?>
<?php if (isset($modules['tickets']) && $moduleEnabled('tickets')) {
    $ticketBadge = '';
    try {
        require_once dirname(__DIR__) . '/src/Modules/tickets/TicketsStore.php';
        $openTickets = \Smf\WebUi\Modules\Tickets\TicketsStore::openCount($database);
        if ($openTickets > 0) {
            $ticketBadge = ' <span class="nav-badge">' . $escape(t('ticket_open_badge', ['count' => (string) $openTickets], 'tickets')) . '</span>';
        }
    } catch (\Throwable) {
        $ticketBadge = '';
    }
    $ticketLabel = t('module_title', module: 'tickets');
    if ($ticketLabel === 'module_title') {
        $ticketLabel = 'Tickets';
    }
    ?>
<a href="?route=tickets" title="<?= $escape($ticketLabel) ?>" aria-label="<?= $escape($ticketLabel) ?>" class="<?= $routeId === 'tickets' ? 'active' : '' ?>" <?= $routeId === 'tickets' ? 'aria-current="page"' : '' ?>><span class="nav-icon"><?= Icons::svg('help') ?></span><span class="nav-label"><?= $escape($ticketLabel) ?><?= $ticketBadge ?></span></a>
<?php }
?>
<?php if (isset($modules['playbooks'])) {
    $nav('?route=playbooks', t('module_title', module: 'playbooks'), 'grid', $routeId === 'playbooks');
} ?>
<?php foreach ($opsExtensions as $extNav):
    $extLabel = t('module_title', module: $extNav['id']);
    if ($extLabel === 'module_title') {
        $extLabel = $extNav['label'];
    }
    $nav($extNav['url'], $extLabel, $extNav['icon'], $routeId === $extNav['id']);
endforeach ?>
</nav>
</details>
<?php endif ?>

<?php
$showAdmin = $auth->allows('configure') || $auth->allows('users') || $auth->role() === 'admin';
?>
<?php if ($showAdmin): ?>
<details class="nav-fold-group nav-admin" data-nav-group="administration" data-nav-group-fold="admin_nav_open" data-admin-nav <?= ($adminOpen || $adminActive) ? 'open' : '' ?>>
<summary class="nav-section nav-label"><?= $tr('nav_group_administration') ?> <span class="nav-more"><?= $tr('nav_more') ?></span></summary>
<nav aria-label="<?= $tr('nav_group_administration') ?>">
<?php if ($auth->allows('configure')) {
    $nav('?route=connections', t('connections'), 'link', in_array($routeId, ['connections', 'setup', 'config', 'providersetup'], true));
} ?>
<?php if ($auth->allows('users')) {
    $nav('?route=users', t('user_management'), 'users', $routeId === 'users');
} ?>
<?php if ($auth->role() === 'admin') {
    if ($moduleEnabled('status_monitor')) {
        $nav('?route=status-config', t('status_config_title'), 'grid', $routeId === 'status-config');
    }
    if ($moduleEnabled('audit')) {
        $nav('?route=audit', t('audit_title'), 'grid', $routeId === 'audit');
    }
    if ($moduleEnabled('state_backup')) {
        $nav('?route=state-backup', t('state_backup_title'), 'grid', $routeId === 'state-backup');
    }
} ?>
</nav>
</details>
<?php endif ?>
</div>
<div class="sidebar-bottom">
<nav aria-label="<?= $tr('nav_group_account') ?>" data-nav-group="account">
<p class="nav-section nav-label"><?= $tr('nav_group_account') ?></p>
<?php
$nav('?route=profile', t('my_profile'), 'user', $routeId === 'profile');
$nav('?route=settings', t('settings'), 'settings', $routeId === 'settings');
?>
</nav>
<?php if ($auth->allows('raw')): ?>
<nav aria-label="<?= $tr('nav_group_developer') ?>" data-nav-group="developer">
<p class="nav-section nav-label"><?= $tr('nav_group_developer') ?></p>
<?php
$nav('?route=raw', t('developer_tools'), 'code', $routeId === 'raw');
$docsUrl = DocsPortal::entryUrl();
if ($docsUrl !== null) {
    $nav($docsUrl, t('documentation'), 'help', false);
}
?>
</nav>
<?php endif ?>
<div class="sidebar-footer"><span class="avatar"><?= $escape(strtoupper(substr($auth->username(), 0, 1))) ?></span><div class="nav-label"><strong><a href="?route=profile"><?= $escape(($account['display_name'] ?? '') ?: $auth->username()) ?></a></strong><small><?= $tr($auth->role()) ?></small></div></div>
</div></aside>
<button class="sidebar-backdrop" type="button" data-sidebar-close tabindex="-1" aria-hidden="true" aria-label="<?= $tr('close') ?>" hidden></button>
