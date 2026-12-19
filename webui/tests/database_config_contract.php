<?php
declare(strict_types=1);

use Smf\WebUi\Core\{DatabaseConfig, DatabaseManager, DatabaseMigrator, DatabaseMigrationJob};

require dirname(__DIR__) . '/bootstrap.php';

function dbCfgCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "database_config_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-dbcfg-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_CONFIG_DIR=' . $temp);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN');
putenv('SMF_WEBUI_DB_USER');
putenv('SMF_WEBUI_DB_PASSWORD');

dbCfgCheck(is_file($project . '/webui/src/Core/DatabaseConfig.php'), 'DatabaseConfig class file');
$dbCfg = (string) file_get_contents($project . '/webui/src/Core/DatabaseConfig.php');
dbCfgCheck(str_contains($dbCfg, 'database.json') && str_contains($dbCfg, 'DRIVERS'), 'file + drivers');
$dbMgr = (string) file_get_contents($project . '/webui/src/Core/DatabaseManager.php');
dbCfgCheck(str_contains($dbMgr, "defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')"), 'mysql connect timeout guarded');
dbCfgCheck(str_contains($dbMgr, 'connect_timeout=15'), 'remote db connect timeout 15s');
dbCfgCheck(str_contains($dbMgr, 'schema_patches_version') && str_contains($dbMgr, 'SCHEMA_PATCHES_VERSION'), 'migrate skips patches when stamped');
$metricSrc = (string) file_get_contents($project . '/webui/src/Core/MetricStore.php');
dbCfgCheck(str_contains($metricSrc, 'AS row_count') && !str_contains($metricSrc, 'AS rows,'), 'metrics retention alias mysql-safe');
$migratorSrc = (string) file_get_contents($project . '/webui/src/Core/DatabaseMigrator.php');
dbCfgCheck(str_contains($migratorSrc, "defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')"), 'migrator mysql timeout guarded');

$settings = (string) file_get_contents($project . '/webui/views/settings.php');
dbCfgCheck(str_contains($settings, 'settings_tab_database') && str_contains($settings, 'database_save'), 'settings database tab');
dbCfgCheck(str_contains($settings, 'data-db-panel') && str_contains($settings, 'db_mode'), 'adaptive form + migrate/fresh modes');
dbCfgCheck(!str_contains($settings, '<script'), 'no inline script in settings (CSP script-src self)');
$dbJs = (string) file_get_contents($project . '/webui/public/ui/settings-database.js');
dbCfgCheck(str_contains($dbJs, 'data-database-form') && str_contains($dbJs, 'data-db-panel'), 'external settings-database.js');
dbCfgCheck(str_contains($dbJs, 'migrate_step') && str_contains($dbJs, 'data-migration-bar'), 'chunked migration progress UI');
dbCfgCheck(str_contains($dbJs, 'stepWithRetry') && str_contains($dbJs, 'database_migration_retry'), 'migration step auto-retry');
$portSrc = (string) file_get_contents($project . '/webui/src/Core/PortableStatement.php');
dbCfgCheck(str_contains($portSrc, 'database is locked') && str_contains($portSrc, 'usleep'), 'sqlite busy retry');
$fc = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
dbCfgCheck(str_contains($fc, "action') === 'database_save'") || str_contains($fc, 'database_save'), 'FrontController handler');
dbCfgCheck(str_contains($fc, 'DatabaseMigrator') && str_contains($fc, 'DatabaseMigrationJob'), 'FrontController uses migrator + job');
dbCfgCheck(str_contains($fc, 'migrate_step') && str_contains($fc, 'settings-database.js'), 'FrontController chunked intents + JS');
dbCfgCheck(is_file($project . '/webui/src/Core/DatabaseMigrationJob.php'), 'DatabaseMigrationJob class file');
dbCfgCheck(str_contains($settings, 'data-database-migration') && str_contains($settings, 'data-migration-bar'), 'settings migration progress markup');

$setup = (string) file_get_contents($project . '/deploy/php-webui/setup.sh');
dbCfgCheck(str_contains($setup, '--db') && str_contains($setup, 'write_database_json'), 'setup.sh --db');
$compose = (string) file_get_contents($project . '/deploy/php-webui/docker/docker-compose.yml');
dbCfgCheck(str_contains($compose, 'profiles: ["mysql"]') && str_contains($compose, 'profiles: ["postgres"]'), 'compose mysql+postgres profiles');

$built = DatabaseConfig::build([
    'driver' => 'sqlite',
    'path' => $temp . '/webui.sqlite3',
], $temp);
dbCfgCheck($built['driver'] === 'sqlite' && str_starts_with($built['dsn'], 'sqlite:'), 'build sqlite');
DatabaseConfig::save($built);
dbCfgCheck(is_file($temp . '/database.json'), 'save database.json');
$resolved = DatabaseConfig::resolve($temp);
dbCfgCheck($resolved['source'] === 'file' && $resolved['driver'] === 'sqlite', 'resolve prefers file');
$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
dbCfgCheck($database->getDriverType() === 'sqlite', 'fromEnvironment via file');
$database->saveSetting('migrator_probe', ['ok' => true]);

$mysql = DatabaseConfig::build([
    'driver' => 'mysql',
    'host' => 'db.example',
    'port' => 3306,
    'dbname' => 'smf',
    'user' => 'smf',
    'password' => 'secret',
], $temp);
dbCfgCheck(str_contains($mysql['dsn'], 'mysql:host=db.example'), 'build mysql dsn');

$tables = DatabaseMigrator::tableNames($project);
dbCfgCheck(in_array('webui_settings', $tables, true) && count($tables) > 10, 'schema table list');

$targetPath = $temp . '/webui-target.sqlite3';
$targetCfg = DatabaseConfig::build(['driver' => 'sqlite', 'path' => $targetPath], $temp);
DatabaseMigrator::ensureDatabase($targetCfg);
$target = DatabaseConfig::probe($targetCfg);
$fresh = DatabaseMigrator::apply($database, $target, $project, DatabaseMigrator::MODE_FRESH);
dbCfgCheck($fresh['mode'] === 'fresh' && $target->setting('schema_signature') !== null, 'fresh schema on target');
$migrated = DatabaseMigrator::apply($database, $target, $project, DatabaseMigrator::MODE_MIGRATE);
dbCfgCheck($migrated['mode'] === 'migrate' && $migrated['rows'] >= 1, 'migrate copies rows');
dbCfgCheck($target->setting('migrator_probe') === ['ok' => true], 'migrated setting value');

$chunkPath = $temp . '/webui-chunk.sqlite3';
$chunkCfg = DatabaseConfig::build(['driver' => 'sqlite', 'path' => $chunkPath], $temp);
$beforeCfg = DatabaseConfig::resolve($temp);
$jobSnap = DatabaseMigrationJob::start($temp, $project, $chunkCfg, DatabaseMigrator::MODE_MIGRATE, $database, 'tester');
dbCfgCheck(($jobSnap['status'] ?? '') === DatabaseMigrationJob::STATUS_RUNNING || ($jobSnap['status'] ?? '') === DatabaseMigrationJob::STATUS_DONE, 'chunked job start');
dbCfgCheck(DatabaseConfig::resolve($temp)['dsn'] === $beforeCfg['dsn'], 'database.json unchanged until finish');
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
dbCfgCheck(
    ($jobSnap['status'] ?? '') !== DatabaseMigrationJob::STATUS_RUNNING || DatabaseMigrationJob::isWriteFrozen($temp),
    'writes frozen while migrate running'
);
$rawJob = DatabaseMigrationJob::load($temp);
if (is_array($rawJob) && ($rawJob['status'] ?? '') === DatabaseMigrationJob::STATUS_RUNNING) {
    $first = $rawJob['tables'][0] ?? null;
    dbCfgCheck(is_array($first) && array_key_exists('pk_max', $first), 'snapshot pk_max on tables');
}
$guard = 0;
while (($jobSnap['status'] ?? '') === DatabaseMigrationJob::STATUS_RUNNING && $guard < 500) {
    $jobSnap = DatabaseMigrationJob::step($temp, $project, $database);
    $guard++;
}
dbCfgCheck(($jobSnap['status'] ?? '') === DatabaseMigrationJob::STATUS_DONE, 'chunked job finishes');
dbCfgCheck(DatabaseConfig::resolve($temp)['dsn'] === $chunkCfg['dsn'], 'database.json switches after finish');
$chunkDb = DatabaseConfig::probe($chunkCfg);
dbCfgCheck($chunkDb->setting('migrator_probe') === ['ok' => true], 'chunked migrate copied setting');

foreach (['de', 'en'] as $lang) {
    $xml = (string) file_get_contents($project . '/webui/lang/' . $lang . '.xml');
    dbCfgCheck(str_contains($xml, '<settings_tab_database>') && str_contains($xml, '<database_settings_mode_migrate>'), $lang . ' lang keys');
    dbCfgCheck(str_contains($xml, '<database_migration_chunked_help>') && str_contains($xml, '<database_migration_failed>'), $lang . ' chunked migration keys');
}

@unlink($temp . '/database.json');
@unlink($temp . '/webui.sqlite3');
@unlink($targetPath);
@unlink($chunkPath);
@unlink($temp . '/' . DatabaseMigrationJob::FILE);
@rmdir($temp);
echo "database_config_contract: ok\n";
