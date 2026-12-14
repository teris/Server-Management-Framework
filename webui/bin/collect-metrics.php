<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ConfigManager, DashboardOverview, DatabaseManager, Inventory, MetricCollector, MetricStore, ReadCache};

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$project = dirname(__DIR__, 2);
$state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
try {
    $database = DatabaseManager::fromEnvironment($state);
    $database->migrate($project);
    $lock = fopen($state . '/metrics-collector.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(0);
    $config = new ConfigManager(getenv('SMF_PROVIDERS_CONFIG') ?: $project . '/config/providers.json', $project . '/config/providers.example.json');
    [$registry, $errors] = $config->registry();
    $revision = hash('sha256', $config->contents());
    ReadCache::configure($state, $revision);
    $inventory = new Inventory($registry, $revision);
    $overview = new DashboardOverview($registry, $inventory);
    foreach (array_keys($registry->all()) as $id) MetricStore::snapshot($database, $id, $overview->snapshot($id));
    MetricCollector::collect($registry, $inventory, $database, '1h');
    $retention = MetricStore::retentionStatus($database);
    // No API payloads, endpoints or secrets in unattended service output.
    fwrite(STDOUT, json_encode([
        'providers' => count($registry->all()),
        'configuration_errors' => count($errors),
        'metrics_rows' => $retention['rows'],
        'metrics_retention_days' => $retention['days'],
        'finished_at' => gmdate('c'),
    ], JSON_THROW_ON_ERROR) . "\n");
    flock($lock, LOCK_UN);
    fclose($lock);
} catch (Throwable) {
    fwrite(STDERR, "Metric collection failed; check the private configuration and database.\n");
    exit(1);
}
