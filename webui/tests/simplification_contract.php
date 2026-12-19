<?php
declare(strict_types=1);

/**
 * S1–S4: sidebar groups, status dashboard, guided empty states, shared list/detail CSS.
 */

use Smf\WebUi\Core\{DatabaseManager, LanguageManager, UiState, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function simpCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "simplification_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$webui = dirname(__DIR__);

simpCheck(version_compare(WebUiVersion::VERSION, '5.5.0', '>='), 'webui >= 5.5.0');
simpCheck(is_file($webui . '/views/status-dashboard.php'), 'status-dashboard view');
simpCheck(is_file($webui . '/views/shell-sidebar.php'), 'shell-sidebar view');

$sidebar = (string) file_get_contents($webui . '/views/shell-sidebar.php');
foreach (['data-sidebar-groups', 'nav_group_overview', 'nav_group_infrastructure', 'nav_group_operations', 'nav_group_administration', 'nav_group_account', 'nav_group_developer', 'data-admin-nav', 'nav_more', 'route=connections'] as $needle) {
    simpCheck(str_contains($sidebar, $needle), 'sidebar has ' . $needle);
}
simpCheck(!str_contains($sidebar, "\$nav('?route=providersetup'"), 'providersetup not primary nav link');

$status = (string) file_get_contents($webui . '/views/status-dashboard.php');
foreach (['guided-setup', 'status-calm', 'status_today_title', 'classic_dashboard_open', 'status-tile-grid', 'detail-header', 'status-badge'] as $needle) {
    simpCheck(str_contains($status, $needle), 'status-dashboard has ' . $needle);
}

$fc = (string) file_get_contents($webui . '/src/Core/FrontController.php');
simpCheck(str_contains($fc, 'status-dashboard.php'), 'FrontController loads status-dashboard');
simpCheck(str_contains($fc, 'classic_dashboard'), 'FrontController classic_dashboard gate');

$css = (string) file_get_contents($webui . '/public/ui/design.css');
foreach (['.list-toolbar', '.status-badge', '.detail-header', '.nav-admin', '.guided-setup-steps'] as $needle) {
    simpCheck(str_contains($css, $needle), 'design.css has ' . $needle);
}

$workspace = (string) file_get_contents($webui . '/src/Modules/workspace-view.php');
simpCheck(str_contains($workspace, 'detail-header') && str_contains($workspace, 'list-toolbar') && str_contains($workspace, 'status-badge'), 'workspace-view shared classes');

$home = (string) file_get_contents($webui . '/views/provider-home.php');
simpCheck(str_contains($home, 'detail-header') && str_contains($home, 'list-toolbar'), 'provider-home shared classes');

$shellJs = (string) file_get_contents($webui . '/public/ui/shell.js');
simpCheck(str_contains($shellJs, 'data-nav-group-fold'), 'shell.js persists foldable nav groups');
simpCheck(str_contains($sidebar, 'data-nav-group-fold="infrastructure_nav_open"') && str_contains($sidebar, 'data-nav-group-fold="operations_nav_open"'), 'infra and ops are foldable');
simpCheck(preg_match('/data-nav-group="overview"[^>]*>\s*<p class="nav-section/', $sidebar) === 1, 'overview is not a details fold');
simpCheck(preg_match('/data-nav-group="account"[^>]*>\s*<p class="nav-section/', $sidebar) === 1, 'account is not a details fold');
simpCheck(preg_match('/data-nav-group="developer"[^>]*>\s*<p class="nav-section/', $sidebar) === 1, 'developer is not a details fold');

$de = (string) file_get_contents($webui . '/lang/de.xml');
$en = (string) file_get_contents($webui . '/lang/en.xml');
foreach (['nav_group_overview', 'guided_setup_title', 'classic_dashboard', 'status_calm_ok', 'connections_wizard_hint'] as $key) {
    simpCheck(str_contains($de, '<' . $key . '>') && str_contains($en, '<' . $key . '>'), 'i18n key ' . $key);
}

LanguageManager::getInstance()->setLanguage('de');
simpCheck(\Smf\WebUi\Core\t('guided_setup_step1') !== 'guided_setup_step1', 'DE guided_setup_step1 resolved');
LanguageManager::getInstance()->setLanguage('en');
simpCheck(\Smf\WebUi\Core\t('guided_setup_step1') !== 'guided_setup_step1', 'EN guided_setup_step1 resolved');

$db = new DatabaseManager('sqlite::memory:');
$db->migrate($project);
$owner = 'simp-' . bin2hex(random_bytes(4));
UiState::savePreferences($db, $owner, ['classic_dashboard' => true, 'admin_nav_open' => true, 'infrastructure_nav_open' => false, 'operations_nav_open' => false]);
$prefs = UiState::preferences($db, $owner);
simpCheck(($prefs['classic_dashboard'] ?? false) === true, 'classic_dashboard preference');
simpCheck(($prefs['admin_nav_open'] ?? false) === true, 'admin_nav_open preference');
simpCheck(($prefs['infrastructure_nav_open'] ?? true) === false && ($prefs['operations_nav_open'] ?? true) === false, 'infra/ops nav fold preferences');

foreach (['de', 'en'] as $lang) {
    $shellDoc = (string) file_get_contents($project . '/docs/' . $lang . '/shell-dashboard.html');
    simpCheck(str_contains($shellDoc, 'simplification-s1-s2'), 'shell-dashboard ' . $lang . ' S1/S2');
    simpCheck(str_contains($shellDoc, 'simplification-s3'), 'shell-dashboard ' . $lang . ' S3');
    $modDoc = (string) file_get_contents($project . '/docs/' . $lang . '/module-architecture.html');
    simpCheck(str_contains($modDoc, 's4-list-detail'), 'module-architecture ' . $lang . ' S4');
    $gs = (string) file_get_contents($project . '/docs/' . $lang . '/getting-started.html');
    simpCheck(str_contains($gs, 'route=connections') || str_contains($gs, 'Connections'), 'getting-started ' . $lang . ' connections');
}

$run = (string) file_get_contents(__DIR__ . '/run.php');
simpCheck(str_contains($run, 'simplification_contract.php'), 'run.php includes simplification_contract');

echo "simplification_contract: ok\n";
