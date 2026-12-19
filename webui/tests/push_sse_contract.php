<?php
declare(strict_types=1);

/**
 * B2 push devices + B4 SSE contract (schema, stores, routes, docs).
 */

use Smf\WebUi\Core\{
    DatabaseManager,
    DeviceStore,
    LiveStream,
    NotificationCenter,
    PushOutbox,
    WebUiVersion,
};

require dirname(__DIR__) . '/bootstrap.php';

function pushCheck(bool $ok, string $msg): void
{
    if (!$ok) {
        throw new RuntimeException('push_sse_contract: ' . $msg);
    }
}

$project = dirname(__DIR__, 2);
pushCheck(version_compare(WebUiVersion::VERSION, '5.2.5', '>='), 'webui >= 5.2.5');

$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
pushCheck((int) ($schema['version'] ?? 0) === 16, 'schema 16');
pushCheck(isset($schema['tables']['webui_devices'], $schema['tables']['webui_push_outbox']), 'push tables in schema');

foreach (['framework-sqlite.sql', 'framework-mysql.sql', 'framework-postgresql.sql'] as $sqlFile) {
    $sql = (string) file_get_contents($project . '/database/' . $sqlFile);
    pushCheck(str_contains($sql, 'webui_devices') && str_contains($sql, 'webui_push_outbox'), $sqlFile . ' tables');
}

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);

$store = new DeviceStore($database);
$row = $store->register('pushuser', 'android', 'fcm-token-example-abcdefghijklmnopqrstuvwxyz', 'Pixel', true);
pushCheck($row['platform'] === 'android' && $row['push_enabled'] === true, 'register device');
pushCheck(str_contains($row['token_hint'], '…'), 'token hint only');
pushCheck(!str_contains(json_encode($row), 'fcm-token-example-abcdefghijklmnopqrstuvwxyz'), 'no full token in public row');
$list = $store->listForUser('pushuser');
pushCheck(count($list) === 1, 'list own devices');
pushCheck($store->setEnabled('pushuser', $row['id'], false), 'opt-out');
pushCheck($store->getOwned('pushuser', $row['id'])['push_enabled'] === false, 'opt-out persisted');
pushCheck($store->setEnabled('pushuser', $row['id'], true), 'opt-in again');

$nid = NotificationCenter::create(
    $database,
    'pushuser',
    'provider.health',
    'danger',
    'notification_provider_health',
    ['provider' => 'proxmox:default'],
    '?route=connections',
    'proxmox'
);
$pending = $database->getConnection()->query(
    "SELECT COUNT(*) FROM webui_push_outbox WHERE username = 'pushuser' AND notification_id = " . $database->getConnection()->quote($nid)
)->fetchColumn();
pushCheck((int) $pending >= 1, 'notification enqueued push outbox');

$tick = PushOutbox::tick($database, 10);
pushCheck(isset($tick['processed']), 'push tick shape');

$api = (string) file_get_contents(dirname(__DIR__) . '/src/Core/PublicApi.php');
pushCheck(str_contains($api, "'devices'") && str_contains($api, "'stream'"), 'PublicApi routes');
pushCheck(LiveStream::parseChannels('notifications') === ['notifications'], 'sse channel parse');
pushCheck(LiveStream::enabled() === false || LiveStream::enabled() === true, 'sse flag readable');

$openapi = (string) file_get_contents($project . '/docs/openapi-webui-v1.yaml');
pushCheck(str_contains($openapi, 'api/v1/devices') && str_contains($openapi, 'api/v1/stream'), 'openapi paths');

foreach (['de', 'en'] as $lang) {
    pushCheck(is_file($project . '/docs/' . $lang . '/push-sse.html'), 'docs ' . $lang . ' push-sse');
    $pub = (string) file_get_contents($project . '/docs/' . $lang . '/public-api.html');
    pushCheck(str_contains($pub, 'v1/devices') && str_contains($pub, 'v1/stream'), 'public-api ' . $lang);
}

$env = (string) file_get_contents($project . '/config/webui.env.example');
pushCheck(str_contains($env, 'SMF_WEBUI_FCM_') && str_contains($env, 'SMF_WEBUI_SSE'), 'env example flags');

$run = (string) file_get_contents(__DIR__ . '/run.php');
pushCheck(str_contains($run, 'push_sse_contract.php'), 'run.php includes push_sse');

pushCheck($store->delete('pushuser', $row['id']), 'delete device');

echo "push_sse_contract: ok\n";
