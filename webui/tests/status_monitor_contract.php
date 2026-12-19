<?php
declare(strict_types=1);

/**
 * M1–M4 status monitor + D3 ui-state wiring checks.
 */

use Smf\WebUi\Core\{DatabaseManager, EventBus, StatusMonitor, WebUiVersion, WebhookStore};

require dirname(__DIR__) . '/bootstrap.php';

function statusCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "status_monitor_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$webui = dirname(__DIR__);

statusCheck(version_compare(WebUiVersion::VERSION, '5.6.0', '>='), 'webui >= 5.6.0');
$statusConfig = (string) file_get_contents($webui . '/views/status-config.php');
statusCheck(str_contains($statusConfig, 'status_components_empty_title') && str_contains($statusConfig, 'status_components_help'), 'status-config UX help');
statusCheck(str_contains($statusConfig, 'status_source_ref_empty'), 'status-config empty provider hint');
statusCheck(str_contains($statusConfig, 'status_public_urls_title') && str_contains($statusConfig, 'status-public-urls'), 'status public URL panel');
statusCheck(str_contains($scc = (string) file_get_contents($webui . '/src/Core/StatusConfigController.php'), 'SMF_WEBUI_PUBLIC_URL') && str_contains($scc, 'publicUrls'), 'public URL builder');
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
statusCheck((int) ($schema['version'] ?? 0) >= 16, 'schema >= 16');
statusCheck(str_contains($scc, 'enabledRuntimeKeys') && str_contains($scc, 'ConfigLoader::runtimeKey'), 'provider options use runtime keys');
statusCheck(isset($schema['tables']['webui_status_components'], $schema['tables']['webui_status_incidents'], $schema['tables']['webui_status_settings']), 'status tables in schema');

foreach (['framework-sqlite.sql', 'framework-mysql.sql', 'framework-postgresql.sql'] as $sqlFile) {
    $sql = (string) file_get_contents($project . '/database/' . $sqlFile);
    statusCheck(str_contains($sql, 'webui_status_components'), $sqlFile . ' components');
    statusCheck(str_contains($sql, 'webui_status_incidents'), $sqlFile . ' incidents');
    statusCheck(str_contains($sql, 'webui_status_settings'), $sqlFile . ' settings');
}

foreach (['StatusMonitor.php', 'StatusPublicController.php', 'StatusConfigController.php'] as $file) {
    statusCheck(is_file($webui . '/src/Core/' . $file), $file);
}
statusCheck(is_file($webui . '/views/status-config.php'), 'status-config view');
statusCheck(is_file($webui . '/views/ui-state.php'), 'ui-state view');

$css = (string) file_get_contents($webui . '/public/ui/design.css');
foreach (['.ui-state-loading', '.ui-state-stale', '.ui-state-offline', '.ui-state-permission', '.ui-state-timeout'] as $cls) {
    statusCheck(str_contains($css, $cls), 'css ' . $cls);
}
$uiJs = (string) file_get_contents($webui . '/public/ui/ui.js');
statusCheck(str_contains($uiJs, 'function uiState') && str_contains($uiJs, 'clearUiState'), 'ui.js uiState API');
$fc = (string) file_get_contents($webui . '/src/Core/FrontController.php');
statusCheck(str_contains($fc, 'StatusPublicController') && str_contains($fc, 'status-config'), 'FrontController routes');
statusCheck(str_contains($fc, 'ui_state_loading'), 'tMultiple ui_state keys');
$api = (string) file_get_contents($webui . '/src/Core/PublicApi.php');
statusCheck(str_contains($api, "'status' => self::status") && str_contains($api, 'heartbeat'), 'PublicApi status');

$mw = (string) file_get_contents($webui . '/src/Modules/maintenance_window/MaintenanceWindowController.php');
statusCheck(str_contains($mw, 'StatusMonitor::applyMaintenanceWindow'), 'MW bridges status');
statusCheck(str_contains($mw, 'confirmation_required'), 'MW confirm');

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);

StatusMonitor::saveSettings($database, [
    'public_enabled' => true,
    'maintenance_mode' => false,
    'maintenance_banner' => '',
    'poll_interval_hint' => 60,
    'show_incidents' => true,
    'incident_limit' => 5,
    'cache_ttl' => 20,
]);
$comp = StatusMonitor::upsertComponent($database, 'api', 'Public API', 'manual', '', true, 10, 'ok');
statusCheck($comp['component_key'] === 'api', 'component upsert');
$hb = StatusMonitor::upsertComponent($database, 'shop', 'Shop', 'heartbeat', '', true, 20, 'unknown');
$token = StatusMonitor::issueHeartbeatToken($database, $hb['id']);
statusCheck(str_starts_with($token['token'], 'smfstat_'), 'heartbeat token prefix');
$beat = StatusMonitor::heartbeat($database, $token['token'], 'ok');
statusCheck($beat['status'] === 'ok', 'heartbeat ok');

$incident = StatusMonitor::openIncident($database, 'Degraded API', 'Public notice only', 'warn', $comp['id']);
statusCheck($incident['state'] === 'open', 'incident open');
$payload = StatusMonitor::publicSnapshot($database, true);
StatusMonitor::assertPublicSafe($payload);
statusCheck(($payload['overall'] ?? '') !== '', 'public overall');
statusCheck(count($payload['components']) >= 2, 'public components');
$json = json_encode($payload, JSON_THROW_ON_ERROR);
statusCheck(!preg_match('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $json), 'no ipv4 leak');
statusCheck(!str_contains($json, $token['token']), 'token not in public payload');
statusCheck(!str_contains($json, 'heartbeat_token'), 'no token field');

StatusMonitor::resolveIncident($database, $incident['id']);
StatusMonitor::applyMaintenanceWindow($database, true, 'Planned work');
$maint = StatusMonitor::publicSnapshot($database, true);
statusCheck(in_array($maint['overall'], ['maintenance', 'crit'], true), 'maintenance overall');

$hook = WebhookStore::create($database, 'Status Hook', 'https://example.test/hooks/status', ['status.*']);
EventBus::emit($database, 'status.changed', 'test', 'status', 'api', ['from' => 'ok', 'to' => 'warn', 'password' => 'leak']);
$events = EventBus::list($database, 5, 'status.changed');
statusCheck($events !== [], 'status.changed event');
statusCheck(!str_contains(json_encode($events, JSON_THROW_ON_ERROR), 'leak'), 'event redacted');
statusCheck($hook['secret_prefix'] !== '', 'webhook secret once');

foreach (['de', 'en'] as $lang) {
    statusCheck(is_file($project . '/docs/' . $lang . '/status-monitor.html'), 'docs ' . $lang);
    $doc = (string) file_get_contents($project . '/docs/' . $lang . '/status-monitor.html');
    statusCheck(str_contains($doc, 'api/v1/status/public'), 'docs public api');
}
statusCheck(is_file($project . '/docs/examples/status-embed.html'), 'embed example');
$openapi = (string) file_get_contents($project . '/docs/openapi-webui-v1.yaml');
statusCheck(str_contains($openapi, 'status/public') && str_contains($openapi, 'status/heartbeat'), 'openapi status paths');

$de = (string) file_get_contents($webui . '/lang/de.xml');
$en = (string) file_get_contents($webui . '/lang/en.xml');
foreach (['ui_state_loading', 'status_config_title', 'status_embed_snippet', 'status_source_ref_empty'] as $key) {
    statusCheck(str_contains($de, '<' . $key . '>') && str_contains($en, '<' . $key . '>'), 'i18n ' . $key);
}

$run = (string) file_get_contents(__DIR__ . '/run.php');
statusCheck(str_contains($run, 'status_monitor_contract.php'), 'run.php includes status_monitor');

echo "status_monitor_contract: ok\n";
