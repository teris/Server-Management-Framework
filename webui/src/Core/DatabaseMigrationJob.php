<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use PDO;
use RuntimeException;

/**
 * Chunked DB switch: copy table-by-table into the target while the live WebUI keeps the old DB.
 * database.json is written only when status becomes "done".
 */
final class DatabaseMigrationJob
{
    public const FILE = 'database-migration.json';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_ERROR = 'error';
    public const STATUS_CANCELLED = 'cancelled';
    /** Keep batches modest: remote MySQL + SQLite source under concurrent WebUI load. */
    private const BATCH_ROWS = 400;
    private const INSERT_CHUNK = 100;

    public static function path(string $stateDirectory): string
    {
        return rtrim($stateDirectory, '/\\') . DIRECTORY_SEPARATOR . self::FILE;
    }

    /** @return array<string,mixed>|null */
    public static function load(string $stateDirectory): ?array
    {
        $path = self::path($stateDirectory);
        if (!is_file($path)) {
            return null;
        }
        try {
            $raw = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        return is_array($raw) ? $raw : null;
    }

    /** Public progress view (no secrets). */
    public static function publicStatus(string $stateDirectory): ?array
    {
        $job = self::load($stateDirectory);
        if ($job === null) {
            return null;
        }
        return self::snapshot($job);
    }

    /** True while a migrate job is running — source writers (metrics etc.) must stay frozen. */
    public static function isWriteFrozen(string $stateDirectory): bool
    {
        $job = self::load($stateDirectory);
        return is_array($job)
            && ($job['status'] ?? '') === self::STATUS_RUNNING
            && ($job['mode'] ?? '') === DatabaseMigrator::MODE_MIGRATE;
    }

    public static function stateDirectoryFromEnv(string $fallback = ''): string
    {
        $state = getenv('SMF_WEBUI_STATE_DIR');
        if (is_string($state) && $state !== '') {
            return rtrim($state, '/\\');
        }
        return rtrim($fallback, '/\\');
    }

    /**
     * @param array{driver:string,dsn:string,user:?string,password:?string} $target
     * @return array<string,mixed>
     */
    public static function start(
        string $stateDirectory,
        string $project,
        array $target,
        string $mode,
        DatabaseManager $source,
        string $actor,
    ): array {
        $mode = $mode === DatabaseMigrator::MODE_MIGRATE ? DatabaseMigrator::MODE_MIGRATE : DatabaseMigrator::MODE_FRESH;
        DatabaseMigrator::ensureDatabase($target);
        $probe = DatabaseConfig::probe($target);
        $probe->getConnection()->query('SELECT 1');
        $probe->migrate($project);

        if ($mode === DatabaseMigrator::MODE_FRESH) {
            DatabaseConfig::save($target);
            DatabaseConfig::syncEnvFile($target);
            $job = [
                'id' => bin2hex(random_bytes(8)),
                'status' => self::STATUS_DONE,
                'mode' => $mode,
                'actor' => $actor,
                'driver' => $target['driver'],
                'tables_total' => 0,
                'tables_done' => 0,
                'rows_total' => 0,
                'rows_done' => 0,
                'current_table' => '',
                'message' => 'fresh',
                'error' => null,
                'started_at' => gmdate('c'),
                'updated_at' => gmdate('c'),
            ];
            self::write($stateDirectory, $job);
            return self::snapshot($job);
        }

        $current = [
            'driver' => $source->getDriverType(),
            // compared only; full DSN comes from resolve at finish time
        ];
        $tables = [];
        $rowsTotal = 0;
        foreach (DatabaseMigrator::tableNames($project) as $table) {
            if (!self::tableExists($source, $table)) {
                continue;
            }
            $pk = self::primaryKey($project, $table);
            $count = self::countRows($source, $table);
            $pkMax = self::maxPrimaryKey($source, $table, $pk);
            $tables[] = [
                'name' => $table,
                'rows' => $count,
                'pk' => $pk,
                // Snapshot boundary: ignore rows inserted after start (e.g. live metrics).
                'pk_max' => $pkMax,
            ];
            $rowsTotal += $count;
        }

        // Clear target tables now; live WebUI still uses $source (writes frozen via isWriteFrozen).
        DatabaseMigrator::disableForeignKeysPublic($probe);
        try {
            foreach (array_reverse($tables) as $meta) {
                if (self::tableExists($probe, $meta['name'])) {
                    $probe->getConnection()->exec('DELETE FROM ' . self::quote($probe, $meta['name']));
                }
            }
        } finally {
            DatabaseMigrator::enableForeignKeysPublic($probe);
        }

        $job = [
            'id' => bin2hex(random_bytes(8)),
            'status' => self::STATUS_RUNNING,
            'mode' => $mode,
            'actor' => $actor,
            'freeze_writes' => true,
            'target' => [
                'driver' => $target['driver'],
                'dsn' => $target['dsn'],
                'user' => $target['user'],
                'password' => ($target['password'] ?? '') === '' || $target['password'] === null
                    ? ''
                    : SecretAtRest::seal((string) $target['password']),
            ],
            'source_driver' => $current['driver'],
            'tables' => $tables,
            'table_index' => 0,
            'cursor' => '',
            'table_rows_done' => 0,
            'tables_total' => count($tables),
            'tables_done' => 0,
            'rows_total' => $rowsTotal,
            'rows_done' => 0,
            'current_table' => $tables[0]['name'] ?? '',
            'message' => 'running',
            'error' => null,
            'started_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ];
        self::write($stateDirectory, $job);
        if ($tables === []) {
            return self::finish($stateDirectory, $project, $source);
        }
        return self::snapshot($job);
    }

    /**
     * Copy up to BATCH_ROWS from the current table. Call repeatedly until status != running.
     * @return array<string,mixed>
     */
    public static function step(string $stateDirectory, string $project, DatabaseManager $source): array
    {
        try {
            $job = self::load($stateDirectory);
            if ($job === null) {
                throw new RuntimeException('database_migration_missing');
            }
            if (($job['status'] ?? '') !== self::STATUS_RUNNING) {
                return self::snapshot($job);
            }
            @set_time_limit(60);
            $targetCfg = self::openTarget($job);
            $target = DatabaseConfig::probe($targetCfg);
            $tables = is_array($job['tables'] ?? null) ? $job['tables'] : [];
            $index = (int) ($job['table_index'] ?? 0);
            if ($index >= count($tables)) {
                return self::finish($stateDirectory, $project, $source);
            }
            $meta = $tables[$index];
            $table = (string) ($meta['name'] ?? '');
            $pk = (string) ($meta['pk'] ?? 'id');
            $pkMax = (string) ($meta['pk_max'] ?? '');
            $budget = max(0, (int) ($meta['rows'] ?? 0));
            $cursor = (string) ($job['cursor'] ?? '');
            $tableRowsDone = max(0, (int) ($job['table_rows_done'] ?? 0));
            // Repair older/stuck jobs: never copy more than the start snapshot budget.
            if ($budget > 0 && $tableRowsDone >= $budget) {
                return self::advanceTable($stateDirectory, $project, $source, $job, $tables, $index);
            }
            $columns = self::sharedColumns($source, $target, $table);
            if ($table === '' || $columns === []) {
                return self::advanceTable($stateDirectory, $project, $source, $job, $tables, $index);
            }

            $limit = self::BATCH_ROWS;
            if ($budget > 0) {
                $limit = max(1, min($limit, $budget - $tableRowsDone));
            }
            $rows = self::fetchBatch($source, $table, $columns, $pk, $cursor, $pkMax, $limit);
            if ($rows === []) {
                return self::advanceTable($stateDirectory, $project, $source, $job, $tables, $index);
            }

            DatabaseMigrator::disableForeignKeysPublic($target);
            try {
                self::insertBatch($target, $table, $columns, $rows);
            } finally {
                DatabaseMigrator::enableForeignKeysPublic($target);
            }
            $last = $rows[array_key_last($rows)];
            $job['cursor'] = (string) ($last[$pk] ?? '');
            $tableRowsDone = min($budget > 0 ? $budget : PHP_INT_MAX, $tableRowsDone + count($rows));
            $job['table_rows_done'] = $tableRowsDone;
            $job['rows_done'] = self::rowsDoneAbsolute($tables, $index, $tableRowsDone);
            $job['current_table'] = $table;
            $job['freeze_writes'] = true;
            $job['updated_at'] = gmdate('c');
            self::write($stateDirectory, $job);
            if ($budget > 0 && $tableRowsDone >= $budget) {
                return self::advanceTable($stateDirectory, $project, $source, $job, $tables, $index);
            }
            return self::snapshot($job);
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'database_migration_missing') {
                throw $error;
            }
            return self::fail($stateDirectory, $error->getMessage(), $error->getMessage());
        } catch (\Throwable $error) {
            return self::fail($stateDirectory, 'database_migration_failed', $error->getMessage());
        }
    }

    /** @return array<string,mixed> */
    public static function cancel(string $stateDirectory): array
    {
        $job = self::load($stateDirectory);
        if ($job === null) {
            throw new RuntimeException('database_migration_missing');
        }
        if (($job['status'] ?? '') === self::STATUS_RUNNING) {
            $job['status'] = self::STATUS_CANCELLED;
            $job['message'] = 'cancelled';
            $job['error'] = 'database_migration_cancelled';
            $job['updated_at'] = gmdate('c');
            self::write($stateDirectory, $job);
        }
        return self::snapshot($job);
    }

    public static function fail(string $stateDirectory, string $errorKey, string $detail = ''): array
    {
        $job = self::load($stateDirectory) ?? [
            'id' => bin2hex(random_bytes(4)),
            'mode' => DatabaseMigrator::MODE_MIGRATE,
            'tables_total' => 0,
            'tables_done' => 0,
            'rows_total' => 0,
            'rows_done' => 0,
            'current_table' => '',
            'started_at' => gmdate('c'),
        ];
        $job['status'] = self::STATUS_ERROR;
        $job['error'] = $errorKey;
        $job['message'] = $detail !== '' ? $detail : $errorKey;
        $job['updated_at'] = gmdate('c');
        self::write($stateDirectory, $job);
        return self::snapshot($job);
    }

    /** @return array<string,mixed> */
    private static function finish(string $stateDirectory, string $project, DatabaseManager $source): array
    {
        $job = self::load($stateDirectory);
        if ($job === null) {
            throw new RuntimeException('database_migration_missing');
        }
        $targetCfg = self::openTarget($job);
        $target = DatabaseConfig::probe($targetCfg);
        // Refresh schema signature on target.
        $target->migrate($project);
        DatabaseConfig::save($targetCfg);
        DatabaseConfig::syncEnvFile($targetCfg);
        try {
            $target->record((string) ($job['actor'] ?? 'admin'), '', 'database_config_saved', $targetCfg['driver'], true, [
                'mode' => $job['mode'] ?? 'migrate',
                'tables' => (int) ($job['tables_done'] ?? 0),
                'rows' => (int) ($job['rows_done'] ?? 0),
            ]);
        } catch (\Throwable) {
            // Non-fatal.
        }
        unset($job['target']);
        $job['status'] = self::STATUS_DONE;
        $job['message'] = 'done';
        $job['error'] = null;
        $job['current_table'] = '';
        $job['tables_done'] = (int) ($job['tables_total'] ?? 0);
        $job['updated_at'] = gmdate('c');
        self::write($stateDirectory, $job);
        return self::snapshot($job);
    }

    /**
     * @param array<string,mixed> $job
     * @return array{driver:string,dsn:string,user:?string,password:?string}
     */
    private static function openTarget(array $job): array
    {
        $target = $job['target'] ?? null;
        if (!is_array($target) || !isset($target['dsn'], $target['driver'])) {
            throw new RuntimeException('database_migration_missing');
        }
        $password = (string) ($target['password'] ?? '');
        if ($password !== '') {
            try {
                $password = SecretAtRest::open($password);
            } catch (\Throwable) {
                // plaintext fallback for interrupted older jobs
            }
        }
        return [
            'driver' => (string) $target['driver'],
            'dsn' => (string) $target['dsn'],
            'user' => isset($target['user']) && is_string($target['user']) && $target['user'] !== '' ? $target['user'] : null,
            'password' => $password === '' ? null : $password,
        ];
    }

    /**
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function snapshot(array $job): array
    {
        $rowsTotal = max(0, (int) ($job['rows_total'] ?? 0));
        $rowsDone = max(0, (int) ($job['rows_done'] ?? 0));
        $tablesTotal = max(0, (int) ($job['tables_total'] ?? 0));
        $tablesDone = max(0, (int) ($job['tables_done'] ?? 0));
        $rowsDone = min($rowsTotal > 0 ? $rowsTotal : $rowsDone, $rowsDone);
        if ($rowsTotal > 0) {
            $percent = (int) min(100, round(($rowsDone / $rowsTotal) * 100));
        } elseif ($tablesTotal > 0) {
            $percent = (int) min(100, round(($tablesDone / $tablesTotal) * 100));
        } else {
            $percent = ($job['status'] ?? '') === self::STATUS_DONE ? 100 : 0;
        }
        return [
            'id' => (string) ($job['id'] ?? ''),
            'status' => (string) ($job['status'] ?? self::STATUS_ERROR),
            'mode' => (string) ($job['mode'] ?? ''),
            'driver' => (string) (($job['target']['driver'] ?? null) ?: ($job['driver'] ?? '')),
            'tables_total' => (int) ($job['tables_total'] ?? 0),
            'tables_done' => (int) ($job['tables_done'] ?? 0),
            'rows_total' => $rowsTotal,
            'rows_done' => min($rowsTotal > 0 ? $rowsTotal : $rowsDone, $rowsDone),
            'percent' => $percent,
            'freeze_writes' => !empty($job['freeze_writes']) || (($job['status'] ?? '') === self::STATUS_RUNNING),
            'current_table' => (string) ($job['current_table'] ?? ''),
            'message' => (string) ($job['message'] ?? ''),
            'error' => $job['error'] ?? null,
            'updated_at' => (string) ($job['updated_at'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $job */
    private static function write(string $stateDirectory, array $job): void
    {
        if (!is_dir($stateDirectory) && !mkdir($stateDirectory, 0700, true) && !is_dir($stateDirectory)) {
            throw new RuntimeException('database_unavailable');
        }
        $path = self::path($stateDirectory);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $json = json_encode($job, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new RuntimeException('database_config_write_failed');
        }
        chmod($tmp, 0600);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('database_config_write_failed');
        }
    }

    private static function primaryKey(string $project, string $table): string
    {
        $schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true);
        $cols = $schema['tables'][$table]['columns'] ?? [];
        if (is_array($cols)) {
            foreach ($cols as $name => $meta) {
                if (is_array($meta) && !empty($meta['primary'])) {
                    return (string) $name;
                }
            }
        }
        return 'id';
    }

    private static function countRows(DatabaseManager $db, string $table): int
    {
        try {
            return (int) $db->getConnection()->query('SELECT COUNT(*) FROM ' . self::quote($db, $table))->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    private static function tableExists(DatabaseManager $db, string $table): bool
    {
        $pdo = $db->getConnection();
        try {
            if ($db->getDriverType() === 'sqlite') {
                $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name = ?");
                $st->execute([$table]);
                return $st->fetchColumn() !== false;
            }
            if ($db->getDriverType() === 'mysql') {
                $st = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
                $st->execute([$table]);
                return $st->fetchColumn() !== false;
            }
            $st = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?");
            $st->execute([$table]);
            return $st->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<string> */
    private static function columns(DatabaseManager $db, string $table): array
    {
        $pdo = $db->getConnection();
        if ($db->getDriverType() === 'sqlite') {
            $rows = $pdo->query('PRAGMA table_info(' . self::quote($db, $table) . ')')->fetchAll();
            return array_values(array_map(static fn ($row) => (string) $row['name'], $rows));
        }
        if ($db->getDriverType() === 'mysql') {
            $st = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ORDINAL_POSITION');
            $st->execute([$table]);
            return array_values(array_map(static fn ($row) => (string) $row['COLUMN_NAME'], $st->fetchAll()));
        }
        $st = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? ORDER BY ordinal_position");
        $st->execute([$table]);
        return array_values(array_map(static fn ($row) => (string) $row['column_name'], $st->fetchAll()));
    }

    /** @return list<string> */
    private static function sharedColumns(DatabaseManager $source, DatabaseManager $target, string $table): array
    {
        $right = array_flip(self::columns($target, $table));
        $shared = [];
        foreach (self::columns($source, $table) as $col) {
            if (isset($right[$col])) {
                $shared[] = $col;
            }
        }
        return $shared;
    }

    /**
     * @param list<array<string,mixed>> $tables
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    private static function advanceTable(
        string $stateDirectory,
        string $project,
        DatabaseManager $source,
        array $job,
        array $tables,
        int $index,
    ): array {
        $next = $index + 1;
        $job['table_index'] = $next;
        $job['tables_done'] = $next;
        $job['cursor'] = '';
        $job['table_rows_done'] = 0;
        $job['rows_done'] = self::rowsDoneAbsolute($tables, $next, 0);
        $job['current_table'] = (string) ($tables[$next]['name'] ?? '');
        $job['updated_at'] = gmdate('c');
        self::write($stateDirectory, $job);
        if ($next >= count($tables)) {
            return self::finish($stateDirectory, $project, $source);
        }
        return self::snapshot($job);
    }

    /** @param list<array<string,mixed>> $tables */
    private static function rowsDoneAbsolute(array $tables, int $index, int $tableRowsDone): int
    {
        $done = 0;
        $n = count($tables);
        for ($i = 0; $i < $n && $i < $index; $i++) {
            $done += max(0, (int) ($tables[$i]['rows'] ?? 0));
        }
        if ($index >= 0 && $index < $n) {
            $budget = max(0, (int) ($tables[$index]['rows'] ?? 0));
            $done += $budget > 0 ? min($budget, max(0, $tableRowsDone)) : max(0, $tableRowsDone);
        }
        $total = 0;
        foreach ($tables as $meta) {
            $total += max(0, (int) ($meta['rows'] ?? 0));
        }
        return $total > 0 ? min($total, $done) : $done;
    }

    private static function maxPrimaryKey(DatabaseManager $db, string $table, string $pk): string
    {
        try {
            $value = $db->getConnection()
                ->query('SELECT MAX(' . self::quote($db, $pk) . ') FROM ' . self::quote($db, $table))
                ->fetchColumn();
            return $value === false || $value === null ? '' : (string) $value;
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @param list<string> $columns
     * @return list<array<string,mixed>>
     */
    private static function fetchBatch(
        DatabaseManager $source,
        string $table,
        array $columns,
        string $pk,
        string $cursor,
        string $pkMax,
        int $limit,
    ): array {
        $colList = implode(', ', array_map(static fn ($c) => self::quote($source, $c), $columns));
        $sql = 'SELECT ' . $colList . ' FROM ' . self::quote($source, $table);
        $where = [];
        $params = [];
        if ($cursor !== '') {
            $where[] = self::quote($source, $pk) . ' > ?';
            $params[] = $cursor;
        }
        if ($pkMax !== '') {
            $where[] = self::quote($source, $pk) . ' <= ?';
            $params[] = $pkMax;
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY ' . self::quote($source, $pk) . ' ASC LIMIT ' . max(1, min(5000, $limit));
        $st = $source->getConnection()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param list<string> $columns
     * @param list<array<string,mixed>> $rows
     */
    private static function insertBatch(DatabaseManager $target, string $table, array $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $colSql = implode(', ', array_map(static fn ($c) => self::quote($target, $c), $columns));
        $rowPh = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $driver = $target->getDriverType();
        // Resume-safe: a step may have inserted before the job cursor was persisted.
        if ($driver === 'mysql') {
            $prefix = 'INSERT IGNORE INTO ';
            $suffix = '';
        } elseif ($driver === 'sqlite') {
            $prefix = 'INSERT OR IGNORE INTO ';
            $suffix = '';
        } else {
            $prefix = 'INSERT INTO ';
            $suffix = ' ON CONFLICT DO NOTHING';
        }
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            $sql = $prefix . self::quote($target, $table) . ' (' . $colSql . ') VALUES '
                . implode(', ', array_fill(0, count($chunk), $rowPh)) . $suffix;
            $values = [];
            foreach ($chunk as $row) {
                foreach ($columns as $col) {
                    $values[] = $row[$col] ?? null;
                }
            }
            $target->getConnection()->prepare($sql)->execute($values);
        }
    }

    private static function quote(DatabaseManager $db, string $ident): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $ident)) {
            throw new RuntimeException('database_schema_missing');
        }
        return $db->getDriverType() === 'mysql' ? '`' . $ident . '`' : '"' . $ident . '"';
    }
}
