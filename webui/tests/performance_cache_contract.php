<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{DatabaseManager, MetricStore, ReadCache, WebUiHealth, WebUiVersion};

function assertPerf(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-perf-' . bin2hex(random_bytes(4));
mkdir($temp, 0700, true);
ReadCache::configure($temp, 'perf-revision');

$proxmox = ReadCache::remember('snapshot:proxmox', static fn (): array => ['ok' => true, 'nodes' => [1]]);
$portainer = ReadCache::remember('snapshot:portainer', static fn (): array => ['ok' => true, 'environments' => []]);
ReadCache::remember('containers:1', static fn (): array => [['Id' => 'c1']]);
ReadCache::remember('pve:management:v1:/nodes', static fn (): array => ['ok' => true]);
assertPerf(($proxmox['ok'] ?? false) && ($portainer['ok'] ?? false), 'seed cache entries');

$status = ReadCache::status();
assertPerf($status['entries'] >= 4, 'status reports entry count without payloads');
assertPerf(!isset($status['directory']), 'status omits filesystem paths');
assertPerf(($status['misses'] ?? 0) >= 4, 'status tracks misses for cold reads');
assertPerf(($status['hits'] ?? 0) === 0, 'cold seed has no hits yet');
assertPerf(isset($status['providers']['proxmox'], $status['providers']['portainer']), 'status groups entry counts by provider');
assertPerf(!isset($status['providers']['proxmox']['payload']), 'provider breakdown has counts only');

$hit = ReadCache::remember('snapshot:proxmox', static fn (): array => ['ok' => false]);
assertPerf(($hit['ok'] ?? false) === true, 'second remember uses cache');
$status = ReadCache::status();
assertPerf(($status['hits'] ?? 0) >= 1, 'status tracks hits without payloads');
assertPerf($status['hit_ratio'] !== null && $status['hit_ratio'] > 0, 'hit_ratio is computed');

$cleared = ReadCache::clearProvider('proxmox');
assertPerf($cleared['provider'] === 'proxmox' && $cleared['removed'] >= 2, 'clearProvider removes proxmox keys');
assertPerf(ReadCache::peek('snapshot:proxmox') === null, 'proxmox snapshot gone');
assertPerf(ReadCache::peek('snapshot:portainer') !== null, 'portainer snapshot retained');
assertPerf(ReadCache::peek('containers:1') !== null, 'portainer container cache retained');

ReadCache::clearProvider('portainer');
assertPerf(ReadCache::peek('snapshot:portainer') === null && ReadCache::peek('containers:1') === null, 'portainer namespace cleared');
assertPerf(ReadCache::belongsToProvider('analytics:meta:v1:t:s:1:d:', 'opensearch'), 'opensearch analytics keys match');
assertPerf(!ReadCache::belongsToProvider('snapshot:proxmox', 'portainer'), 'cross-provider mismatch');

ReadCache::clear();
$status = ReadCache::status();
assertPerf($status['entries'] === 0 && $status['hits'] === 0 && $status['misses'] === 0, 'full clear resets entries and counters');

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);
MetricStore::write($database, 'proxmox', time() - 10, ['latency_ms' => 12.5]);
$retention = MetricStore::retentionStatus($database);
assertPerf(
    $retention['days'] === MetricStore::retentionDays()
    && $retention['seconds'] === MetricStore::RETENTION_SECONDS
    && $retention['rows'] >= 1,
    'retention status mirrors MetricStore constants'
);

$settings = (string) file_get_contents($project . '/webui/views/settings.php');
assertPerf(
    str_contains($settings, 'MetricStore::RETENTION_SECONDS')
    && str_contains($settings, 'cache_settings_stats')
    && str_contains($settings, "['seconds']"),
    'settings bind retention and cache stats to MetricStore/ReadCache metadata'
);

$dashboardJs = (string) file_get_contents($project . '/webui/public/ui/dashboard.js');
assertPerf(
    str_contains($dashboardJs, 'AbortController')
    && str_contains($dashboardJs, 'inventoryTimeoutMs')
    && str_contains($dashboardJs, 'background_timeout')
    && str_contains($dashboardJs, 'background_partial'),
    'dashboard inventory uses timeout/partial UI'
);

$local = WebUiHealth::local($database, $project);
assertPerf($local['success'] && $local['data']['ok'] && $local['data']['access'] === 'local-only', 'local health JSON');
assertPerf($local['data']['webui_version'] === WebUiVersion::VERSION, 'health exposes version only');
assertPerf(!isset($local['data']['providers']), 'health has no provider payloads');
assertPerf(isset($local['data']['cache']['hits'], $local['data']['cache']['misses']), 'health cache metadata includes hit/miss');
assertPerf(isset($local['data']['queues']['async_active'], $local['data']['provider_probes']['total']), 'health queues and probe summary');
assertPerf($local['data']['metrics_retention_days'] === MetricStore::retentionDays(), 'health retention days match MetricStore');
assertPerf(WebUiHealth::isLocalRequest('127.0.0.1') && WebUiHealth::isLocalRequest('::1') && !WebUiHealth::isLocalRequest('10.77.0.200'), 'health local-only policy');

$router = file_get_contents($project . '/webui/src/Core/FrontController.php');
$inventoryPos = strpos($router, "if (\$routeId === 'inventory')");
$closePos = strpos($router, 'session_write_close();', $inventoryPos ?: 0);
$snapshotPos = strpos($router, '$overview->snapshot', $inventoryPos ?: 0);
assertPerf($inventoryPos !== false && $closePos !== false && $snapshotPos !== false && $closePos < $snapshotPos, 'inventory releases session lock before provider snapshot');
assertPerf(str_contains($router, "routeId === 'health'"), 'health route is registered');
assertPerf(str_contains($router, "routeId === 'metrics-prom'"), 'prometheus metrics route is registered');
assertPerf(str_contains((string) file_get_contents($project . '/webui/public/index.php'), 'FrontController::run'), 'thin index delegates to FrontController');

foreach (glob($temp . '/read-cache/*/*') ?: [] as $file) {
    @unlink($file);
}
foreach (glob($temp . '/read-cache/*') ?: [] as $dir) {
    @rmdir($dir);
}
@rmdir($temp . '/read-cache');
@rmdir($temp);

echo "Performance cache, retention and health contracts passed.\n";
