<?php
declare(strict_types=1);

use Smf\WebUi\Core\{
    Auth,
    DatabaseManager,
    EventBus,
    ExtensionManifest,
    ExtensionRegistry,
    ModuleLoader,
    UiState,
    WebUiVersion,
};
use Smf\Sdk\Registry\ProviderRegistry;

require dirname(__DIR__) . '/bootstrap.php';

function extCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "extensions_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$modulesDir = $project . '/webui/src/Modules';

extCheck(version_compare(WebUiVersion::VERSION, '5.1.3', '>='), 'webui >= 5.1.3');
$versions = json_decode((string) file_get_contents($project . '/VERSIONS.json'), true, flags: JSON_THROW_ON_ERROR);
extCheck(version_compare((string) ($versions['webui'] ?? '0'), '5.1.3', '>='), 'VERSIONS.json webui >= 5.1.3');
extCheck(is_file($project . '/docs/de/extensions.html') && is_file($project . '/docs/en/extensions.html'), 'docs');

$mwDir = $modulesDir . '/maintenance_window';
$manifest = ExtensionManifest::load($mwDir);
extCheck($manifest['id'] === 'maintenance_window', 'mw id');
extCheck($manifest['activation_key'] === 'module:maintenance_window', 'mw activation_key');
extCheck(in_array('nav', $manifest['capabilities'], true), 'mw nav cap');
extCheck(in_array('dashboard_widget', $manifest['capabilities'], true), 'mw widget cap');
extCheck(in_array('webhook_consumer', $manifest['capabilities'], true), 'mw consumer cap');
extCheck(in_array('settings_panel', $manifest['capabilities'], true), 'mw settings_panel cap');
extCheck(in_array('api_route', $manifest['capabilities'], true), 'mw api_route cap');
extCheck(($manifest['hooks']['dashboard_widget']['widget_id'] ?? '') === 'ext_maintenance_window', 'widget id');
extCheck(($manifest['hooks']['settings_panel']['view'] ?? '') === 'settings-panel.php', 'settings panel view');
extCheck(in_array('status', $manifest['hooks']['api_route']['paths'] ?? [], true), 'api_route status path');
extCheck(in_array('settings_panel', ExtensionManifest::CAPABILITIES, true)
    && in_array('api_route', ExtensionManifest::CAPABILITIES, true), 'new capabilities registered');

$raw = ExtensionManifest::load($modulesDir . '/RawApiExplorer');
extCheck($raw['id'] === 'raw', 'raw id');

$discovered = ExtensionRegistry::discover($modulesDir);
$ids = array_column($discovered, 'id');
extCheck(in_array('playbooks', $ids, true), 'discover playbooks');
extCheck(in_array('maintenance_window', $ids, true), 'discover mw');
foreach (['tickets', 'fleet', 'audit', 'status_monitor', 'state_backup'] as $coreId) {
    extCheck(in_array($coreId, $ids, true), 'discover ' . $coreId);
}
$toggleable = ExtensionRegistry::toggleableIds($modulesDir);
extCheck(in_array('playbooks', $toggleable, true) && in_array('maintenance_window', $toggleable, true), 'toggleable');
extCheck(in_array('tickets', $toggleable, true) && in_array('fleet', $toggleable, true), 'toggleable core ops');
extCheck(in_array('status_monitor', $toggleable, true) && in_array('audit', $toggleable, true) && in_array('state_backup', $toggleable, true), 'toggleable admin modules');
$settingsView = (string) file_get_contents($project . '/webui/views/settings.php');
extCheck(str_contains($settingsView, 'status_monitor_activation_help') && str_contains($settingsView, 'tickets_activation_help'), 'settings lists core module help');
extCheck(str_contains($settingsView, 'optional-modules-table') && str_contains($settingsView, 'optional-module-row-form'), 'compact modules table');
extCheck(str_contains($settingsView, 'cache-metrics') && str_contains($settingsView, "value=\"cache_clear\""), 'cache clear UI');
$cacheClearBlock = '';
if (preg_match('/id="cache-settings".*?<\/section>/s', $settingsView, $m) === 1) {
    $cacheClearBlock = $m[0];
}
extCheck($cacheClearBlock !== '' && !str_contains($cacheClearBlock, 'name="confirm"'), 'cache clear without confirm checkbox');
$fcSettings = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
extCheck(str_contains($fcSettings, "action')==='cache_clear'") && !preg_match("/cache_clear'.*?ActionPolicy::confirmation/s", $fcSettings), 'cache_clear skips ActionPolicy confirmation');

$temp = sys_get_temp_dir() . '/smf-ext-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);

extCheck(ExtensionRegistry::isEnabled($database, $manifest) === false, 'mw default off');
$database->saveSetting('module:maintenance_window', true);
extCheck(ExtensionRegistry::isEnabled($database, $manifest) === true, 'mw enabled');

$widgets = ExtensionRegistry::enabledWidgetIds($modulesDir, $database);
extCheck(in_array('ext_maintenance_window', $widgets, true), 'widget when enabled');
$allowed = UiState::allowedWidgets($database);
extCheck(in_array('ext_maintenance_window', $allowed, true), 'UiState allows ext widget');

$usersFile = $temp . '/users.json';
file_put_contents($usersFile, json_encode([
    'extuser' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));
$auth = Auth::fromFile($usersFile, $temp);
extCheck($auth->bindApiUser('extuser'), 'bind user');

$nav = ExtensionRegistry::enabledNavItems($modulesDir, $database, $auth);
extCheck(in_array('maintenance_window', array_column($nav, 'id'), true), 'nav when enabled');

$panels = ExtensionRegistry::enabledSettingsPanels($modulesDir, $database, $auth);
extCheck(count($panels) === 1 && $panels[0]['id'] === 'maintenance_window', 'settings panel when enabled');
$api = ExtensionRegistry::resolveApiRoute($modulesDir, $database, $auth, 'maintenance_window', 'status', 'GET');
extCheck(is_array($api) && str_ends_with($api['handler'], 'api.php'), 'api_route resolves');
$handler = require $api['handler'];
extCheck(is_callable($handler), 'api handler callable');
$status = $handler('GET', 'status', $auth, $database, $api['manifest']);
extCheck(is_array($status) && isset($status['status']), 'api status payload');
extCheck(ExtensionRegistry::resolveApiRoute($modulesDir, $database, $auth, 'maintenance_window', 'evil', 'GET') === null, 'unknown segment blocked');
extCheck(ExtensionRegistry::resolveApiRoute($modulesDir, $database, $auth, 'maintenance_window', 'status', 'POST') === null, 'method not registered');

$registry = new ProviderRegistry(['providers' => []]);
$loader = new ModuleLoader($modulesDir);
$routes = $loader->routes($registry, $auth, $database);
extCheck(isset($routes['maintenance_window']), 'loader routes mw');
extCheck(!isset($routes['playbooks']), 'playbooks still gated off');

EventBus::emit($database, 'provider.health', 'system', 'proxmox', 'proxmox', ['ok' => false, 'error' => 'probe']);
$last = $database->setting('ext:maintenance_window:last_event', null);
extCheck(is_array($last) && ($last['type'] ?? '') === 'provider.health', 'consumer recorded event');

try {
    ExtensionManifest::validate([
        'id' => 'bad_ext',
        'label' => 'Bad',
        'permission' => 'view',
        'activation_key' => 'module:bad_ext',
        'entrypoint' => '../evil.php',
    ], $temp . '/bad_ext');
    extCheck(false, 'traversal entrypoint must fail');
} catch (Throwable) {
    // expected
}

$database->saveSetting('module:maintenance_window', false);
extCheck(!in_array('ext_maintenance_window', ExtensionRegistry::enabledWidgetIds($modulesDir, $database), true), 'widget off when disabled');
extCheck(!isset((new ModuleLoader($modulesDir))->routes($registry, $auth, $database)['maintenance_window']), 'loader hides disabled');

echo "extensions_contract: ok\n";
