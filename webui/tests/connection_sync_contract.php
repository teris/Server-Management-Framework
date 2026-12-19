<?php
declare(strict_types=1);

/**
 * CS1 Connection Sync contract: scope gate, encrypted roundtrip, read never sees auth plaintext.
 */

use Smf\WebUi\Core\{
    ApiTokenStore,
    Auth,
    ConfigManager,
    ConnectionSyncService,
    DatabaseManager,
    SyncDeviceStore,
    WebUiVersion,
};

require dirname(__DIR__) . '/bootstrap.php';

function csCheck(bool $ok, string $msg): void
{
    if (!$ok) {
        throw new RuntimeException('connection_sync_contract: ' . $msg);
    }
}

$project = dirname(__DIR__, 2);
csCheck(version_compare(WebUiVersion::VERSION, '5.2.3', '>='), 'webui >= 5.2.3');
csCheck(function_exists('sodium_crypto_box_seal'), 'sodium sealed-box available');

$contract = json_decode((string) file_get_contents($project . '/docs/contracts/connections-sync-v1.json'), true);
csCheck(is_array($contract) && ($contract['envelope'] ?? '') === ConnectionSyncService::ENVELOPE, 'contract envelope');
$spec = json_decode((string) file_get_contents($project . '/sdk/spec/connections_sync_v1.json'), true);
csCheck(is_array($spec) && ($spec['version'] ?? '') === 'v1', 'sdk spec v1');

$caps = ConnectionSyncService::capabilities();
csCheck(($caps['connections.sync'] ?? '') === 'v1', 'capabilities connections.sync v1');

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);

$fixtureDir = sys_get_temp_dir() . '/smf-cs1-' . bin2hex(random_bytes(4));
mkdir($fixtureDir, 0700, true);
$providersPath = $fixtureDir . '/providers.json';
$providers = [
    'providers' => [
        'proxmox' => [
            'instances' => [
                'default' => [
                    'enabled' => true,
                    'endpoint' => 'https://pve.example.invalid:8006/api2/json',
                    'auth' => [
                        'token_id' => 'root@pam!ci',
                        'token_secret' => 'super-secret-fixture',
                    ],
                    'tls' => ['verify_ssl' => true],
                    'timeout' => 30,
                    'display_name' => 'Proxmox CI',
                ],
            ],
        ],
        'docker' => [
            'instances' => [
                'lab' => [
                    'enabled' => false,
                    'endpoint' => 'unix:///var/run/docker.sock',
                    'auth' => [],
                    'tls' => ['verify_ssl' => true],
                    'timeout' => 15,
                    'display_name' => 'Docker Lab',
                ],
            ],
        ],
    ],
];
file_put_contents($providersPath, json_encode($providers, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
$config = new ConfigManager($providersPath, $project . '/config/providers.example.json');
$service = new ConnectionSyncService($config, $database);

$usersFile = $fixtureDir . '/users.json';
file_put_contents($usersFile, json_encode([
    'syncer' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
    'viewer' => [
        'role' => 'viewer',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));

$store = new ApiTokenStore($database);
csCheck(in_array('sync', ApiTokenStore::SCOPES, true), 'scope sync registered');

$readTok = $store->create('viewer', 'read-only', ['read']);
$syncTok = $store->create('syncer', 'sync-client', ['read', 'sync']);
csCheck(str_starts_with($readTok['token'], 'smf_'), 'read token');
csCheck(in_array('sync', $syncTok['scopes'], true), 'sync token scopes');

// read-only must not get sync; providers metadata must not contain secrets.
$readAuth = Auth::fromFile($usersFile, $fixtureDir);
csCheck($readAuth->bindApiUser('viewer'), 'bind viewer');
$viewerScopes = \Smf\WebUi\Core\AccountController::allowedTokenScopes($readAuth);
csCheck(!in_array('sync', $viewerScopes, true), 'viewer cannot grant sync');

$parsedProviders = json_decode($config->contents(), true, flags: JSON_THROW_ON_ERROR);
$publicJson = json_encode(\Smf\WebUi\Core\ConfigManager::publicEntry(
    $parsedProviders['providers']['proxmox']['instances']['default']
), JSON_THROW_ON_ERROR);
csCheck(!str_contains($publicJson, 'super-secret-fixture'), 'publicEntry redacts secret');
csCheck(!str_contains($publicJson, 'token_secret":"super'), 'no plaintext token_secret in publicEntry');

// Without sync scope → service still builds, but API gate uses sync_scope_required (tested via scopes).
$authedRead = $store->authenticate($readTok['token']);
csCheck(is_array($authedRead) && !in_array('sync', $authedRead['scopes'], true), 'read token lacks sync');

// Encrypted roundtrip
$kp = sodium_crypto_box_keypair();
$pk = sodium_crypto_box_publickey($kp);
$sk = sodium_crypto_box_secretkey($kp);
$deviceId = 'ci-device-' . bin2hex(random_bytes(4));
$devices = new SyncDeviceStore($database);
$reg = $devices->register('syncer', $deviceId, 'windows', base64_encode($pk));
csCheck($reg['algorithm'] === SyncDeviceStore::ALG, 'device alg');

$bundle = $service->buildBundle('syncer', $deviceId, null, true, false, false);
csCheck(($bundle['envelope'] ?? '') === ConnectionSyncService::ENVELOPE, 'envelope');
csCheck(($bundle['secret_mode'] ?? '') === 'encrypted', 'secret_mode encrypted');
csCheck(isset($bundle['providers']['proxmox']['instances']['default']), 'proxmox present');
csCheck(!isset($bundle['providers']['docker']), 'disabled filtered by enabled_only');
$sealed = $bundle['providers']['proxmox']['instances']['default']['auth']['sealed']['ciphertext'] ?? null;
csCheck(is_string($sealed) && $sealed !== '', 'ciphertext present');
csCheck(!str_contains(json_encode($bundle, JSON_THROW_ON_ERROR), 'super-secret-fixture'), 'bundle has no plaintext secret');

$cipherRaw = base64_decode($sealed, true);
csCheck(is_string($cipherRaw), 'ciphertext b64');
$opened = sodium_crypto_box_seal_open($cipherRaw, $kp);
csCheck(is_string($opened), 'unseal ok');
$auth = json_decode($opened, true, flags: JSON_THROW_ON_ERROR);
csCheck(($auth['token_secret'] ?? '') === 'super-secret-fixture', 'roundtrip secret');
csCheck(($auth['token_id'] ?? '') === 'root@pam!ci', 'roundtrip token_id');

// since_revision unchanged
$same = $service->buildBundle('syncer', $deviceId, $bundle['revision'], false, false, false);
csCheck(($same['unchanged'] ?? false) === true, 'revision unchanged');
csCheck(($same['code'] ?? '') === 'sync_revision_unchanged', 'unchanged code');

// device required without registration
try {
    $service->buildBundle('syncer', 'missing-device', null, false, false, false);
    csCheck(false, 'expected sync_device_required');
} catch (RuntimeException $e) {
    csCheck($e->getMessage() === 'sync_device_required', 'sync_device_required');
}

// plaintext forbidden by default
putenv('SMF_WEBUI_SYNC_ALLOW_PLAINTEXT');
try {
    $service->buildBundle('syncer', null, null, false, false, true);
    csCheck(false, 'expected sync_plaintext_forbidden');
} catch (RuntimeException $e) {
    csCheck($e->getMessage() === 'sync_plaintext_forbidden', 'sync_plaintext_forbidden');
}

// plaintext once when allowed
putenv('SMF_WEBUI_SYNC_ALLOW_PLAINTEXT=1');
$plain = $service->buildBundle('syncer', null, null, true, false, true);
csCheck(($plain['secret_mode'] ?? '') === 'plaintext_once', 'plaintext_once');
csCheck(($plain['providers']['proxmox']['instances']['default']['auth']['token_secret'] ?? '') === 'super-secret-fixture', 'plaintext auth');
putenv('SMF_WEBUI_SYNC_ALLOW_PLAINTEXT');

// omitted mode
$omit = $service->buildBundle('syncer', null, null, true, true, false);
csCheck(($omit['secret_mode'] ?? '') === 'omitted', 'omitted');
$omitAuth = $omit['providers']['proxmox']['instances']['default']['auth'] ?? null;
csCheck($omitAuth === [] || $omitAuth instanceof stdClass || (is_array($omitAuth) && $omitAuth === []), 'auth omitted empty');

// PublicApi source wiring
$publicApi = (string) file_get_contents($project . '/webui/src/Core/PublicApi.php');
csCheck(str_contains($publicApi, "'capabilities'"), 'PublicApi capabilities');
csCheck(str_contains($publicApi, "'connections'"), 'PublicApi connections');
csCheck(str_contains($publicApi, 'sync_scope_required'), 'sync_scope_required gate');

$openapi = (string) file_get_contents($project . '/docs/openapi-webui-v1.yaml');
csCheck(str_contains($openapi, 'connections/bundle'), 'openapi bundle');
csCheck(str_contains($openapi, 'connections.sync'), 'openapi capability field');

foreach (['de', 'en'] as $lang) {
    $doc = (string) file_get_contents($project . '/docs/' . $lang . '/connection-sync.html');
    csCheck(str_contains($doc, 'smf.connections.sync.v1'), $lang . ' connection-sync docs');
    csCheck(str_contains($doc, 'smf_…') || str_contains($doc, 'smf_'), $lang . ' token placeholder');
    csCheck(!str_contains($doc, 'super-secret'), $lang . ' no fixture secrets in docs');
}

$profile = (string) file_get_contents($project . '/webui/views/profile.php');
csCheck(str_contains($profile, 'sync_device_delete'), 'profile can remove sync devices');
csCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/SyncDeviceStore.php'), 'listForUser'), 'SyncDeviceStore listForUser');
csCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/JsonApi.php'), 'sync_device_not_found'), 'JsonApi knows sync_device_not_found');

@unlink($providersPath);
@unlink($usersFile);
@rmdir($fixtureDir);

echo "connection_sync_contract: ok\n";
