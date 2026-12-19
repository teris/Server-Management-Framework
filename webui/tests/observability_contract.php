<?php
declare(strict_types=1);

use Smf\WebUi\Core\{DatabaseManager, PrometheusMetrics, ReadCache, RequestContext, WebUiHealth, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function obsCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Observability contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
RequestContext::reset();
$_SERVER['HTTP_X_REQUEST_ID'] = 'test-req-12345678';
obsCheck(RequestContext::id() === 'test-req-12345678', 'request id from header');

$temp = sys_get_temp_dir() . '/smf-obs-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
ReadCache::configure($temp, 'obs-revision');

$health = WebUiHealth::local($database, $project);
obsCheck($health['success'] === true, 'health success');
obsCheck(($health['data']['webui_version'] ?? '') === WebUiVersion::VERSION, 'health version');
obsCheck(version_compare(WebUiVersion::VERSION, '5.0.0', '>='), 'webui version constant');
obsCheck(isset($health['data']['queues']['async_active'], $health['data']['queues']['host_active']), 'health queues');
obsCheck(isset($health['data']['provider_probes']['ok'], $health['data']['provider_probes']['total']), 'health provider_probes');
obsCheck(($health['data']['access'] ?? '') === 'local-only', 'health access policy');
obsCheck(($health['data']['node_role'] ?? '') === 'active', 'health default node_role active');
obsCheck(isset($health['data']['ha']['checklist']) && is_array($health['data']['ha']['checklist']), 'health ha checklist');
obsCheck(!isset($health['data']['providers']), 'health has no provider payloads');
obsCheck(is_file($project . '/webui/src/Core/WebUiStateArchive.php'), 'WebUiStateArchive class');
obsCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/FrontController.php'), "routeId === 'state-backup'"), 'state-backup route');
obsCheck(str_contains((string) file_get_contents($project . '/docs/de/operations.html'), 'state-backup'), 'operations DE backup UI');
obsCheck(str_contains((string) file_get_contents($project . '/docs/en/ha.html'), 'SMF_WEBUI_HA_ROLE'), 'ha EN role env');

$database->saveSetting('connection-check:proxmox:default', [
    'checked_at' => time(),
    'ok' => true,
    'status' => 200,
    'duration_ms' => 1.5,
]);
$database->saveSetting('connection-check:ovh:default', [
    'checked_at' => time() - WebUiHealth::PROBE_STALE_SECONDS - 10,
    'ok' => true,
    'status' => 200,
    'duration_ms' => 2.0,
]);
$health2 = WebUiHealth::local($database, $project);
obsCheck(($health2['data']['provider_probes']['ok'] ?? 0) === 1, 'probe ok count');
obsCheck(($health2['data']['provider_probes']['stale'] ?? 0) === 1, 'probe stale count');

$prom = PrometheusMetrics::render($database, $project);
obsCheck(str_contains($prom, 'smf_webui_up 1'), 'prom up');
obsCheck(str_contains($prom, 'smf_webui_schema_version'), 'prom schema');
obsCheck(str_contains($prom, 'smf_webui_provider_probes{result="ok"} 1'), 'prom probe ok');
obsCheck(!str_contains(strtolower($prom), 'password'), 'prom no password');
obsCheck(!str_contains(strtolower($prom), 'token'), 'prom no token');

$router = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
obsCheck(str_contains($router, "routeId === 'metrics-prom'"), 'metrics-prom route');
obsCheck(str_contains($router, 'RequestContext::bindHeader'), 'request id header');

$backupBin = $project . '/webui/bin/backup-state.php';
$restoreBin = $project . '/webui/bin/restore-state.php';
$migrateBin = $project . '/webui/bin/migrate.php';
obsCheck(is_file($backupBin) && is_file($restoreBin) && is_file($migrateBin), 'cli tools present');

$configDir = $temp . '/config';
mkdir($configDir, 0700);
file_put_contents($configDir . '/providers.json', json_encode([
    'providers' => [
        'proxmox' => [
            'instances' => [
                'default' => [
                    'enabled' => false,
                    'display_name' => 'PVE',
                    'endpoint' => 'https://example.test',
                    'auth' => ['token_id' => 'user@pve!tok', 'token_secret' => 'secret-value'],
                ],
            ],
        ],
    ],
], JSON_THROW_ON_ERROR));
file_put_contents($configDir . '/webui-users.json', '{}');
putenv('SMF_WEBUI_CONFIG_DIR=' . $configDir);
putenv('SMF_PROVIDERS_CONFIG=' . $configDir . '/providers.json');
putenv('SMF_WEBUI_USERS_FILE=' . $configDir . '/webui-users.json');

$archive = $temp . '/backup.tar';
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($backupBin) . ' --output ' . escapeshellarg($archive);
exec($cmd, $out, $code);
obsCheck($code === 0 && is_file($archive), 'backup creates archive: ' . implode("\n", $out));

$redactedCheck = new PharData($archive);
$tmpExtract = $temp . '/extract';
mkdir($tmpExtract, 0700);
$redactedCheck->extractTo($tmpExtract, null, true);
obsCheck(is_file($tmpExtract . '/config/providers.redacted.json'), 'redacted sidecar');
$redacted = (string) file_get_contents($tmpExtract . '/config/providers.redacted.json');
obsCheck(!str_contains($redacted, 'secret-value'), 'redacted hides secret');

echo "Observability contracts passed.\n";
