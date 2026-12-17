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
extCheck(($manifest['hooks']['dashboard_widget']['widget_id'] ?? '') === 'ext_maintenance_window', 'widget id');

$raw = ExtensionManifest::load($modulesDir . '/RawApiExplorer');
extCheck($raw['id'] === 'raw', 'raw id');

$discovered = ExtensionRegistry::discover($modulesDir);
$ids = array_column($discovered, 'id');
extCheck(in_array('playbooks', $ids, true), 'discover playbooks');
extCheck(in_array('maintenance_window', $ids, true), 'discover mw');
$toggleable = ExtensionRegistry::toggleableIds($modulesDir);
extCheck(in_array('playbooks', $toggleable, true) && in_array('maintenance_window', $toggleable, true), 'toggleable');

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
