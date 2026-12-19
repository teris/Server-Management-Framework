<?php
declare(strict_types=1);

/**
 * N16: schema.json ↔ three SQL dialects; retention; optional SecretAtRest.
 */

use Smf\WebUi\Core\{AsyncJobs, DatabaseManager, DataRetention, SecretAtRest, WebhookStore, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function sgCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "schema_governance_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$schemaPath = $project . '/database/schema.json';
$schema = json_decode((string) file_get_contents($schemaPath), true, flags: JSON_THROW_ON_ERROR);
$versions = json_decode((string) file_get_contents($project . '/VERSIONS.json'), true, flags: JSON_THROW_ON_ERROR);

sgCheck(version_compare(WebUiVersion::VERSION, '5.1.0', '>='), 'webui >= 5.1.0');
sgCheck((int) $schema['version'] === 18, 'schema.json version 18');
sgCheck((int) ($versions['schema'] ?? 0) === 18, 'VERSIONS.json schema 18');
sgCheck(isset($schema['tables']['webui_tickets'], $schema['tables']['webui_ticket_messages'], $schema['tables']['webui_ticket_customers']), 'ticket tables');
sgCheck(isset($schema['tables']['webui_approvals']), 'webui_approvals in schema');
sgCheck(isset($schema['tables']['webui_sync_devices']), 'webui_sync_devices in schema');
sgCheck(isset($schema['tables']['webui_devices'], $schema['tables']['webui_push_outbox']), 'push tables in schema');
sgCheck(version_compare((string) ($versions['webui'] ?? '0'), '5.1.0', '>='), 'VERSIONS.json webui >= 5.1.0');

$tables = array_keys($schema['tables'] ?? []);
sgCheck(count($tables) >= 20, 'schema has tables');

foreach (['sqlite', 'mysql', 'postgresql'] as $dialect) {
    $sqlPath = $project . '/database/framework-' . $dialect . '.sql';
    sgCheck(is_file($sqlPath), $dialect . ' sql exists');
    $sql = (string) file_get_contents($sqlPath);
    sgCheck(!preg_match('/\bmongo(db)?\b/i', $sql), $dialect . ' no mongodb');
    preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?([a-z0-9_]+)[`"]?/i', $sql, $matches);
    $sqlTables = array_values(array_unique($matches[1] ?? []));
    sort($sqlTables);
    $expected = $tables;
    sort($expected);
    sgCheck($sqlTables === $expected, $dialect . ' table set matches schema.json');

    foreach ($tables as $table) {
        if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?' . preg_quote($table, '/') . '[`"]?\s*\((.*?)\)\s*(?:ENGINE|;)/is', $sql, $block)) {
            sgCheck(false, $dialect . ' missing create body for ' . $table);
        }
        $body = $block[1];
        foreach (array_keys($schema['tables'][$table]['columns'] ?? []) as $column) {
            sgCheck(
                (bool) preg_match('/\b' . preg_quote($column, '/') . '\b/i', $body),
                $dialect . ':' . $table . ' missing column ' . $column
            );
        }
    }
}

foreach (glob($project . '/database/*mongo*') ?: [] as $mongoFile) {
    sgCheck(false, 'mongodb artifact forbidden: ' . basename((string) $mongoFile));
}

$temp = sys_get_temp_dir() . '/smf-sg-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');
putenv('SMF_WEBUI_DATA_KEY');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);

$oldActivity = gmdate('Y-m-d H:i:s', time() - DataRetention::ACTIVITY_SECONDS - 86400);
$database->getConnection()->prepare(
    'INSERT INTO webui_activity (id, actor, provider, action, target, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute(['a' . bin2hex(random_bytes(8)), 'tester', 'webui', 'old', 'x', 'success', $oldActivity]);
$freshActivity = gmdate('Y-m-d H:i:s');
$database->getConnection()->prepare(
    'INSERT INTO webui_activity (id, actor, provider, action, target, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
)->execute(['b' . bin2hex(random_bytes(8)), 'tester', 'webui', 'new', 'x', 'success', $freshActivity]);

$oldJob = AsyncJobs::enqueue($database, 'tester', 'system', 'demo.echo', 'old', []);
AsyncJobs::finish($database, $oldJob, 'success', []);
$database->getConnection()->prepare('UPDATE webui_async_jobs SET finished_at = ? WHERE id = ?')
    ->execute([time() - DataRetention::ASYNC_JOBS_SECONDS - 10, $oldJob]);

$nid = bin2hex(random_bytes(16));
$database->getConnection()->prepare(
    'INSERT INTO webui_notifications (id, audience, type, severity, title_key, body_json, link, provider, source_event_id, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute([$nid, '', 'test', 'info', 'x', '{}', '', '', null, time() - DataRetention::NOTIFICATIONS_SECONDS - 10]);
$database->getConnection()->prepare(
    'INSERT INTO webui_notification_reads (notification_id, username, read_at) VALUES (?, ?, ?)'
)->execute([$nid, 'tester', time()]);

$pruned = DataRetention::tick($database, true);
sgCheck(($pruned['pruned']['webui_activity'] ?? 0) >= 1, 'activity pruned');
sgCheck(($pruned['pruned']['webui_async_jobs'] ?? 0) >= 1, 'jobs pruned');
sgCheck(($pruned['pruned']['webui_notifications'] ?? 0) >= 1, 'notifications pruned');
$countFresh = (int) $database->getConnection()->query("SELECT COUNT(*) FROM webui_activity WHERE action = 'new'")->fetchColumn();
sgCheck($countFresh === 1, 'fresh activity kept');
$skipped = DataRetention::tick($database, false);
sgCheck(($skipped['skipped'] ?? false) === true, 'retention throttled');

$status = DataRetention::status($database);
sgCheck(($status['windows_days']['activity'] ?? 0) === 90, 'status windows');
sgCheck(($status['default_days']['activity'] ?? 0) === 90 && str_contains((string) ($status['cli'] ?? ''), 'retention.php'), 'status defaults + cli');
$saved = DataRetention::saveDays($database, ['activity' => 120, 'outbox' => 7, 'async_jobs' => 1]);
sgCheck(($saved['activity'] ?? 0) === 120 && ($saved['outbox'] ?? 0) === 7 && ($saved['async_jobs'] ?? 0) === 30, 'saveDays clamps invalid async_jobs');
sgCheck(DataRetention::seconds($database, 'activity') === 120 * 86400, 'seconds from settings');
DataRetention::saveDays($database, ['activity' => 90, 'outbox' => 14]);

$key = bin2hex(random_bytes(32));
putenv('SMF_WEBUI_DATA_KEY=' . $key);
sgCheck(SecretAtRest::isEnabled(), 'secret at rest enabled');
$sealed = SecretAtRest::seal('smfwh_testsecret');
sgCheck(str_starts_with($sealed, 'enc:v1'), 'sealed prefix');
sgCheck(SecretAtRest::open($sealed) === 'smfwh_testsecret', 'roundtrip');
sgCheck(SecretAtRest::open('smfwh_plaintext') === 'smfwh_plaintext', 'legacy plaintext open');

$hook = WebhookStore::create($database, 'Secure Hook', 'https://example.test/hooks/n16');
$row = $database->getConnection()->prepare('SELECT secret_value FROM webui_webhook_endpoints WHERE id = ?');
$row->execute([$hook['id']]);
$stored = (string) $row->fetchColumn();
sgCheck(str_starts_with($stored, 'enc:v1'), 'webhook secret encrypted at rest');
sgCheck($hook['secret'] === SecretAtRest::open($stored), 'create returns plaintext once');
$matching = WebhookStore::enabledMatching($database, 'webhook.test');
sgCheck(count($matching) === 1 && $matching[0]['secret'] === $hook['secret'], 'enabledMatching decrypts');

putenv('SMF_WEBUI_DATA_KEY');
sgCheck(is_file($project . '/docs/de/schema-governance.html') && is_file($project . '/docs/en/schema-governance.html'), 'docs de/en');

echo "schema_governance_contract: ok\n";
