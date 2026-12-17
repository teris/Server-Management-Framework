<?php
declare(strict_types=1);

use Smf\WebUi\Core\{AsyncJobs, DatabaseManager, EventBus, OutboxWorker, RequestHistory, WebhookStore, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function ejCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Events/jobs contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-ej-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
ejCheck((int) $schema['version'] >= 11, 'schema version >= 11');
ejCheck(version_compare(WebUiVersion::VERSION, '5.0.4', '>='), 'webui >= 5.0.4');

try {
    WebhookStore::create($database, 'bad', 'http://example.test/hook');
    ejCheck(false, 'http webhook rejected');
} catch (Throwable $error) {
    ejCheck($error->getMessage() === 'webhook_url_https_required', 'https required');
}

$created = WebhookStore::create($database, 'CI Hook', 'https://example.test/hooks/smf', ['webhook.test', 'activity.*']);
ejCheck(isset($created['secret']) && str_starts_with($created['secret'], 'smfwh_'), 'secret once');
$list = WebhookStore::list($database);
ejCheck(count($list) === 1 && !isset($list[0]['secret']) && !isset($list[0]['secret_value']), 'list hides secret');

$eventId = EventBus::emit($database, 'webhook.test', 'tester', '', $created['id'], [
    'password' => 'should-not-persist',
    'token' => 'secret-token',
    'ok' => true,
]);
$events = EventBus::list($database, 10, 'webhook.test');
ejCheck(count($events) === 1 && $events[0]['id'] === $eventId, 'event stored');
$payloadJson = json_encode($events[0]['payload']);
ejCheck(!str_contains($payloadJson, 'should-not-persist') && !str_contains($payloadJson, 'secret-token'), 'event redacted');

$outbox = EventBus::outboxSummary($database);
ejCheck(($outbox['pending'] ?? 0) >= 1, 'outbox pending');

$jobs = AsyncJobs::list($database, null, 20);
$queued = array_values(array_filter($jobs, static fn ($j) => $j['action'] === 'outbox.deliver'));
ejCheck($queued !== [], 'delivery job enqueued');

$claimed = AsyncJobs::claimNext($database);
ejCheck($claimed !== null && $claimed['state'] === 'running', 'job claimed');
AsyncJobs::finish($database, $claimed['id'], 'success', ['processed' => 1]);

// Delivery will fail to example.test – expect failed/backoff or dead path without secrets in error.
$result = OutboxWorker::tick($database, 5);
ejCheck(($result['processed'] ?? 0) >= 1, 'outbox tick processed');

$database->record('tester', 'webui', 'unit_probe', 'events', true, ['api_key' => 'leak-me']);
$activityEvents = EventBus::list($database, 20, 'activity.success');
ejCheck($activityEvents !== [], 'record emits activity.success');
foreach ($activityEvents as $row) {
    ejCheck(!str_contains(json_encode($row['payload']), 'leak-me'), 'activity event redacted');
}

$demo = AsyncJobs::enqueue($database, 'tester', 'system', 'demo.echo', 'manual', ['ping' => true, 'password' => 'x']);
$claimedDemo = null;
for ($i = 0; $i < 10; $i++) {
    $job = AsyncJobs::claimNext($database);
    if ($job === null) {
        break;
    }
    if ($job['id'] === $demo) {
        $claimedDemo = $job;
        break;
    }
    AsyncJobs::finish($database, $job['id'], 'success', ['skipped' => true]);
}
ejCheck($claimedDemo !== null && $claimedDemo['id'] === $demo, 'demo job claimed');
ejCheck(($claimedDemo['detail']['password'] ?? null) === '[redacted]', 'job detail password redacted');
AsyncJobs::finish($database, $demo, 'success', ['echo' => true]);

ejCheck(is_file($project . '/webui/bin/event-worker.php'), 'event worker binary');
ejCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/FrontController.php'), "routeId === 'audit'"), 'audit route');
ejCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), "'events'"), 'api events');
ejCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), "'jobs'"), 'api jobs');

echo "Events/jobs contracts passed.\n";
