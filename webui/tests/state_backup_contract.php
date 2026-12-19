<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, DatabaseManager, StateBackupController, WebUiStateArchive};

require dirname(__DIR__) . '/bootstrap.php';

function sbCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "State backup contract failed: {$message}\n");
        exit(1);
    }
}

function sbThrows(callable $operation, string $expected, string $message): void
{
    try {
        $operation();
    } catch (RuntimeException $error) {
        sbCheck($error->getMessage() === $expected, $message . ' (got ' . $error->getMessage() . ')');
        return;
    }
    sbCheck(false, $message . ' (no exception)');
}

/** Minimal ustar writer so hostile entry names can be tested without Phar sanitising them. */
function sbTar(array $entries): string
{
    $out = '';
    foreach ($entries as $name => $content) {
        $header = str_pad($name, 100, "\0") . sprintf('%07o', 0644) . "\0" . sprintf('%07o', 0) . "\0" . sprintf('%07o', 0) . "\0"
            . sprintf('%011o', strlen($content)) . "\0" . sprintf('%011o', 1700000000) . "\0" . '        ' . '0'
            . str_repeat("\0", 100) . "ustar\0" . '00' . str_repeat("\0", 64) . str_repeat("\0", 16) . str_repeat("\0", 155);
        $header = str_pad($header, 512, "\0");
        $sum = array_sum(array_map('ord', str_split($header)));
        $header = substr($header, 0, 148) . sprintf('%06o', $sum) . "\0 " . substr($header, 156);
        $out .= $header . str_pad($content, (int) (ceil(strlen($content) / 512) * 512), "\0");
    }
    return $out . str_repeat("\0", 1024);
}

$project = dirname(__DIR__, 2);
$envNames = ['SMF_WEBUI_STATE_DIR', 'SMF_WEBUI_CONFIG_DIR', 'SMF_PROVIDERS_CONFIG', 'SMF_WEBUI_USERS_FILE', 'SMF_WEBUI_DB_DSN', 'SMF_WEBUI_READ_ONLY'];
$envBackup = [];
foreach ($envNames as $name) {
    $envBackup[$name] = getenv($name);
}
$sessionBackup = $_SESSION ?? null;
$postBackup = $_POST;
$filesBackup = $_FILES;

$temp = sys_get_temp_dir() . '/smf-state-backup-' . bin2hex(random_bytes(4));
$state = $temp . '/state';
$configDir = $temp . '/config';
mkdir($state, 0700, true);
mkdir($configDir, 0700, true);
putenv('SMF_WEBUI_STATE_DIR=' . $state);
putenv('SMF_WEBUI_CONFIG_DIR=' . $configDir);
putenv('SMF_PROVIDERS_CONFIG=' . $configDir . '/providers.json');
putenv('SMF_WEBUI_USERS_FILE=' . $configDir . '/webui-users.json');
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $state . '/webui.sqlite3');

$providersJson = json_encode(['providers' => ['proxmox' => ['instances' => ['default' => [
    'enabled' => false, 'display_name' => 'PVE', 'endpoint' => 'https://example.test',
    'auth' => ['token_id' => 'user@pve!tok', 'token_secret' => 'sb-secret-value'],
]]]]], JSON_THROW_ON_ERROR);
file_put_contents($configDir . '/providers.json', $providersJson);
file_put_contents($configDir . '/webui-users.json', '{"admin":{"role":"admin"}}');
file_put_contents($state . '/note.txt', 'keep');
file_put_contents($state . '/live.db', 'live-db-placeholder');
mkdir($state . '/backups', 0700);
file_put_contents($state . '/backups/old.tar', 'must not be archived');

$database = DatabaseManager::fromEnvironment($state);
$database->migrate($project);

// --- Shared archive class: create, validate, restore ---------------------------------------------
$paths = WebUiStateArchive::paths($project);
sbCheck($paths['state'] === $state && $paths['providers'] === $configDir . '/providers.json', 'paths follow environment');
$archive = $temp . '/backup.tar';
$created = WebUiStateArchive::create($project, $archive);
sbCheck(is_file($archive) && $created['files'] >= 4 && $created['bytes'] > 0, 'create archive');
sbCheck(!in_array('state/backups/old.tar', $created['file_list'], true), 'backups folder excluded');
WebUiStateArchive::validateEntries($archive);
$phar = new PharData($archive);
sbCheck(isset($phar['config/providers.redacted.json']), 'redacted sidecar present');
sbCheck(!str_contains((string) file_get_contents($phar['config/providers.redacted.json']->getPathname()), 'sb-secret-value'), 'sidecar hides secret');

file_put_contents($configDir . '/providers.json', '{"providers":{}}');
file_put_contents($state . '/note.txt', 'changed');
file_put_contents($state . '/live.db', 'newer-live-db');
$live = WebUiStateArchive::liveDatabasePaths($state, 'sqlite');
sbCheck($live === ['webui.sqlite3', 'webui.sqlite3-wal', 'webui.sqlite3-shm'], 'live sqlite paths: ' . implode(',', $live));
sbCheck(WebUiStateArchive::liveDatabasePaths($state, 'mysql') === [], 'no live db paths for mysql');
$restored = WebUiStateArchive::restore($project, $archive, null, array_merge(['live.db'], $live));
sbCheck(file_get_contents($configDir . '/providers.json') === $providersJson, 'providers restored');
sbCheck(file_get_contents($state . '/note.txt') === 'keep', 'state file restored');
sbCheck(file_get_contents($state . '/live.db') === 'newer-live-db', 'live database skipped');
sbCheck(in_array('state/live.db', $restored['skipped'], true) && in_array('providers.json', $restored['restored'], true), 'restore report');
sbCheck(is_string($restored['manifest']['webui_version']), 'manifest reported');

// --- Hostile / broken archives are rejected before anything is written ------------------------------
$hostile = [
    'traversal' => ['MANIFEST.json' => '{}', 'state/../../evil.txt' => 'x'],
    'top-level' => ['MANIFEST.json' => '{}', 'evil.txt' => 'x'],
    'dotdot-dir' => ['MANIFEST.json' => '{}', '../outside' => 'x'],
];
foreach ($hostile as $label => $entries) {
    $file = $temp . '/hostile-' . $label . '.tar';
    file_put_contents($file, sbTar($entries));
    $before = file_get_contents($configDir . '/providers.json');
    sbThrows(static fn () => WebUiStateArchive::restore($project, $file), 'state_archive_invalid', 'reject ' . $label);
    sbCheck(file_get_contents($configDir . '/providers.json') === $before && !is_file($temp . '/evil.txt') && !is_file(dirname($state) . '/evil.txt'), 'nothing written for ' . $label);
}
$badJson = $temp . '/bad-json.tar';
file_put_contents($badJson, sbTar(['MANIFEST.json' => '{}', 'config/providers.json' => 'not json']));
sbThrows(static fn () => WebUiStateArchive::restore($project, $badJson), 'state_archive_invalid', 'reject invalid providers.json');
sbCheck(file_get_contents($configDir . '/providers.json') === $providersJson, 'providers untouched after invalid json');
$noManifest = $temp . '/no-manifest.tar';
file_put_contents($noManifest, sbTar(['config/providers.json' => '{}']));
sbThrows(static fn () => WebUiStateArchive::restore($project, $noManifest), 'manifest_missing', 'reject missing manifest');
file_put_contents($temp . '/garbage.tar', 'not a tar at all');
sbThrows(static fn () => WebUiStateArchive::restore($project, $temp . '/garbage.tar'), 'state_archive_invalid', 'reject garbage');

// --- Controller policy: admin only, read-only block, confirmations, audit -----------------------------
$hash = password_hash('fixture-password', PASSWORD_DEFAULT);
$auth = new Auth(['admin' => ['role' => 'admin', 'password_hash' => $hash], 'analyst' => ['role' => 'analytics', 'password_hash' => $hash]], $state);
$_SESSION = ['user' => 'analyst', 'credential' => hash('sha256', $hash)];
$_POST = ['action' => 'state_backup_download', 'confirm' => '1'];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'action_forbidden', 'non-admin rejected');

$_SESSION = ['user' => 'admin', 'credential' => hash('sha256', $hash)];
$_FILES = [];
$restorePost = ['action' => 'state_backup_restore', 'confirm' => '1', 'confirm_overwrite' => '1', 'confirm_text' => WebUiStateArchive::CONFIRM_WORD];
putenv('SMF_WEBUI_READ_ONLY=1');
$_POST = $restorePost;
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'read_only_notice', 'restore blocked in read-only');
$audit = $database->activity(20);
$blocked = array_values(array_filter($audit, static fn (array $row): bool => $row['action'] === 'state_backup_restore' && $row['status'] === 'error'));
sbCheck($blocked !== [] && $blocked[0]['actor'] === 'admin', 'blocked restore audited');

putenv('SMF_WEBUI_READ_ONLY=0');
$_POST = ['action' => 'state_backup_restore', 'confirm_overwrite' => '1', 'confirm_text' => 'RESTORE'];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'confirmation_required', 'confirm checkbox required');
$_POST = ['action' => 'state_backup_restore', 'confirm' => '1', 'confirm_text' => 'RESTORE'];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'confirmation_required', 'overwrite checkbox required');
$_POST = $restorePost;
$_POST['confirm_text'] = 'restore';
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'state_backup_confirm_text_invalid', 'typed word required');
$_POST = $restorePost;
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'state_backup_upload_failed', 'upload required (not a real HTTP upload)');
$_FILES = ['archive' => ['name' => 'x.tar', 'tmp_name' => $archive, 'error' => UPLOAD_ERR_OK, 'size' => 10]];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'state_backup_upload_failed', 'non-uploaded file rejected');
$_POST = ['action' => 'unknown'];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'action_forbidden', 'unknown action rejected');
$_POST = ['action' => 'state_backup_download'];
sbThrows(static fn () => StateBackupController::show($auth, $database, $project, true), 'confirmation_required', 'download needs confirmation');

// --- Wiring: route, CSRF form, audit calls, redaction, language keys, docs ----------------------------
$read = static fn (string $path): string => (string) file_get_contents($project . '/' . $path);
$front = $read('webui/src/Core/FrontController.php');
sbCheck(str_contains($front, "routeId === 'state-backup'") && str_contains($front, 'StateBackupController::show'), 'front controller route');
sbCheck(str_contains($front, '$submitted && !Csrf::valid'), 'global CSRF gate for POST');
$controller = $read('webui/src/Core/StateBackupController.php');
foreach (["'state_backup_download'", "'state_backup_restore'", '->record(', 'ActionPolicy::readOnly()', 'HaRole::isStandby()', 'ActionPolicy::confirmation()', 'confirm_text', 'is_uploaded_file'] as $needle) {
    sbCheck(str_contains($controller, $needle), 'controller contains ' . $needle);
}
sbCheck(!str_contains($controller, 'token_secret') && !str_contains($controller, 'password'), 'controller never touches secrets');
$view = $read('webui/views/state-backup.php');
sbCheck(substr_count($view, 'Csrf::field()') >= 2 && str_contains($view, 'multipart/form-data') && str_contains($view, 'confirm_overwrite') && str_contains($view, 'confirm_text'), 'view forms with CSRF + double confirm');
sbCheck(str_contains($view, '$blocked') && str_contains($view, 'state_backup_readonly_notice'), 'view read-only notice');
$nav = $read('webui/src/Core/ShellNavigation.php') . $read('webui/views/shell-sidebar.php');
sbCheck(str_contains($nav, 'state-backup') && str_contains($nav, "role()==='admin'"), 'admin-only navigation');
foreach (['bin/backup-state.php', 'bin/restore-state.php'] as $cli) {
    sbCheck(str_contains($read('webui/' . $cli), 'WebUiStateArchive::'), $cli . ' uses shared class');
}
preg_match_all("/\\\$t\\('([a-z0-9_]+)'/", $view, $keys);
$required = array_unique(array_merge($keys[1], ['state_backup_title', 'state_backup_confirm_text_invalid', 'state_backup_failed', 'state_restore_failed', 'state_archive_invalid', 'state_archive_too_large', 'manifest_missing', 'state_backup_restored', 'state_backup_upload_failed', 'state_backup_invalid_archive']));
foreach (['de', 'en'] as $lang) {
    $xml = simplexml_load_file($project . '/webui/lang/' . $lang . '.xml', 'SimpleXMLElement', LIBXML_NONET);
    foreach ($required as $key) {
        sbCheck(isset($xml->{$key}) && trim((string) $xml->{$key}) !== '', "lang {$lang} key {$key}");
    }
    $doc = $read('docs/' . $lang . '/operations.html');
    sbCheck(str_contains($doc, 'state-backup') && str_contains($doc, 'WebUiStateArchive') && str_contains($doc, 'RESTORE'), "operations docs {$lang}");
}

// --- cleanup / restore process state -----------------------------------------------------------------
foreach ($envBackup as $name => $value) {
    putenv($value === false ? $name : $name . '=' . $value);
}
$_POST = $postBackup;
$_FILES = $filesBackup;
if ($sessionBackup === null) {
    unset($_SESSION);
} else {
    $_SESSION = $sessionBackup;
}
WebUiStateArchive::cleanup($temp);

echo "State backup contracts passed.\n";
