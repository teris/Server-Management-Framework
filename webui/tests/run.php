<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Auth, DatabaseManager, LanguageManager, ResourceWizard};
use function Smf\WebUi\Core\{t, tMultiple};

require dirname(__DIR__) . '/bootstrap.php';

function verify(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}
function rejects(callable $operation, string $reason): void
{
    try { $operation(); }
    catch (RuntimeException) { return; }
    throw new RuntimeException($reason);
}

$project = dirname(__DIR__, 2);
$language = LanguageManager::getInstance();
$language->setLanguage('de');
verify(t('new_vm') === 'Virtuelle Maschine erstellen', 'German core translation');
$language->setLanguage('en');
verify(t('new_vm') === 'Create virtual machine', 'English core translation');
verify(t('module_title', module: 'proxmox') === 'Proxmox VE', 'module XML translation');
verify(count(tMultiple(['new_vm', 'new_container'])) === 2, 'multiple translations');
verify(!$language->setLanguage('../de'), 'language traversal rejected');
verify($language->translate('../Core', 'missing_key') === 'missing_key', 'module traversal rejected');
foreach (glob($project . '/webui/src/Modules/*/module.json') as $manifest) {
    $module = basename(dirname($manifest));
    if (str_starts_with($module, '_')) {
        continue;
    }
    verify($language->hasLanguageFile($module, 'de') && $language->hasLanguageFile($module, 'en'), 'module language pair: ' . $module);
}

$databases = [new DatabaseManager('sqlite::memory:')];
if ($dsn = getenv('SMF_TEST_DB_DSN')) {
    $databases[] = new DatabaseManager($dsn, getenv('SMF_TEST_DB_USER') ?: null, getenv('SMF_TEST_DB_PASSWORD') ?: null);
}
foreach ($databases as $database) {
    $database->migrate($project);
    $database->migrate($project);
    $key = 'test-' . bin2hex(random_bytes(6));
    $database->saveSetting($key, ['enabled' => true, 'language' => 'en']);
    verify($database->setting($key) === ['enabled' => true, 'language' => 'en'], 'persistent settings insert');
    $database->saveSetting($key, ['enabled' => false, 'language' => 'de']);
    verify($database->setting($key) === ['enabled' => false, 'language' => 'de'], 'portable settings update');
    verify($database->setting('missing-' . $key, 'fallback') === 'fallback', 'missing setting fallback');
    $database->record('fixture-admin', 'proxmox', 'resource_create', $key, true);
    verify(in_array($key, array_column($database->activity(100), 'target'), true), 'portable activity persistence');
    $statement = $database->getConnection()->prepare('SELECT ? AS flag');
    $statement->execute([true]);
    verify((int) $statement->fetchColumn() === 1, 'portable boolean binding');
    $cleanup = $database->getConnection()->prepare('DELETE FROM webui_settings WHERE setting_key = ?');
    $cleanup->execute([$key]);
    $cleanup = $database->getConnection()->prepare('DELETE FROM webui_activity WHERE target = ?');
    $cleanup->execute([$key]);
    fwrite(STDOUT, "Database contracts passed: " . $database->getDriverType() . "\n");
}
rejects(static fn () => new DatabaseManager('mongodb:fixture'), 'unsupported database must be rejected');

$metadata = ['storage' => [['storage' => 'local-lvm', 'active' => 1, 'content' => 'images,rootdir']], 'network' => [['iface' => 'vmbr0', 'type' => 'bridge']]];
$fields = ResourceWizard::fields('vm', $metadata);
$values = ['name' => 'test-vm', 'vmid' => '9010', 'cores' => '2', 'memory' => '2048', 'disk' => '16', 'storage' => 'local-lvm', 'bridge' => 'vmbr0', 'iso' => ''];
$payload = ResourceWizard::payload('vm', $values, $fields);
verify($payload['vmid'] === 9010 && $payload['scsi0'] === 'local-lvm:16' && $payload['net0'] === 'virtio,bridge=vmbr0', 'VM guided configuration');
rejects(static fn () => ResourceWizard::payload('vm', array_replace($values, ['cores' => '0']), $fields), 'zero CPU count rejected');
rejects(static fn () => ResourceWizard::payload('vm', array_replace($values, ['storage' => 'unknown']), $fields), 'unlisted target storage rejected');
rejects(static fn () => ResourceWizard::payload('vm', array_replace($values, ['name' => '<script>']), $fields), 'invalid resource name rejected');
$fields = ResourceWizard::fields('container', []);
$values = ['name' => 'web', 'image' => 'nginx:stable', 'host_port' => '8080', 'container_port' => '80', 'restart' => 'no', 'pull_image' => ''];
$payload = ResourceWizard::payload('container', $values, $fields);
verify($payload['HostConfig']['PortBindings']['80/tcp'][0]['HostPort'] === '8080', 'container port mapping');
rejects(static fn () => ResourceWizard::payload('container', array_replace($values, ['container_port' => '']), $fields), 'incomplete port pair rejected');

$hash = password_hash('fixture-password', PASSWORD_DEFAULT);
$auth = new Auth(['admin' => ['role' => 'admin', 'password_hash' => $hash]], sys_get_temp_dir());
$_SESSION = ['user' => 'admin', 'credential' => hash('sha256', $hash)];
$_POST = ['confirm' => '1'];
putenv('SMF_WEBUI_READ_ONLY=1');
rejects(static fn () => ActionPolicy::write($auth), 'server read-only policy enforced');
putenv('SMF_WEBUI_READ_ONLY=0');
$_POST = [];
rejects(static fn () => ActionPolicy::write($auth), 'explicit confirmation enforced');
$_POST = ['confirm' => '1'];
ActionPolicy::write($auth);
putenv('SMF_WEBUI_READ_ONLY');
fwrite(STDOUT, "WebUI language, database, wizard and action-policy contracts passed.\n");
require __DIR__ . '/audit_contract.php';
require __DIR__ . '/security_contract.php';
require __DIR__ . '/public_api_contract.php';
require __DIR__ . '/public_api_operate_contract.php';
require __DIR__ . '/push_sse_contract.php';
require __DIR__ . '/connection_sync_contract.php';
require __DIR__ . '/notifications_contract.php';
require __DIR__ . '/mail_delivery_contract.php';
require __DIR__ . '/tickets_contract.php';
require __DIR__ . '/identity_contract.php';
require __DIR__ . '/lang_parity_contract.php';
require __DIR__ . '/performance_cache_contract.php';
require __DIR__ . '/performance_budget_smoke.php';
require __DIR__ . '/observability_contract.php';
require __DIR__ . '/state_backup_contract.php';
require __DIR__ . '/events_jobs_contract.php';
require __DIR__ . '/schema_governance_contract.php';
require __DIR__ . '/ui_assets_contract.php';
require __DIR__ . '/provider_probe_contract.php';
require __DIR__ . '/fleet_contract.php';
require __DIR__ . '/docker_deepening_contract.php';
require __DIR__ . '/proxmox_protection_contract.php';
require __DIR__ . '/modules_manifest_contract.php';
require __DIR__ . '/extensions_contract.php';
require __DIR__ . '/docs_dx_contract.php';
require __DIR__ . '/simplification_contract.php';
require __DIR__ . '/status_monitor_contract.php';
require __DIR__ . '/section_f_contract.php';
require __DIR__ . '/q_acceptance_contract.php';
require __DIR__ . '/docs_portal_contract.php';
require __DIR__ . '/instance_label_contract.php';
require __DIR__ . '/quality_gates_contract.php';
