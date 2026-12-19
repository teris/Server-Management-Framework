<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Copy WebUI table data between DatabaseManager instances (SQLite ↔ MySQL ↔ PostgreSQL).
 * Schema is always applied on the target first via migrate().
 */
final class DatabaseMigrator
{
    public const MODE_FRESH = 'fresh';
    public const MODE_MIGRATE = 'migrate';

    /**
     * @return list<string>
     */
    public static function tableNames(string $project): array
    {
        $path = $project . '/database/schema.json';
        $raw = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($raw) || !isset($raw['tables']) || !is_array($raw['tables'])) {
            throw new RuntimeException('database_schema_missing');
        }
        return array_values(array_filter(array_keys($raw['tables']), static fn ($name) => is_string($name) && $name !== ''));
    }

    /**
     * Ensure the server-side database exists (MySQL/PostgreSQL). SQLite creates the file on connect.
     *
     * @param array{driver:string,dsn:string,user:?string,password:?string} $config
     */
    public static function ensureDatabase(array $config): void
    {
        $driver = $config['driver'];
        if ($driver === 'sqlite') {
            $path = substr($config['dsn'], strlen('sqlite:'));
            $dir = dirname($path);
            if ($dir !== '' && $dir !== '.' && !is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new RuntimeException('database_unavailable');
            }
            return;
        }
        $parsed = self::parseServerDsn($config['dsn']);
        if ($parsed['dbname'] === '') {
            throw new RuntimeException('database_name_invalid');
        }
        try {
            // Already reachable with the target database name.
            $probe = new DatabaseManager($config['dsn'], $config['user'], $config['password']);
            $probe->getConnection()->query('SELECT 1');
            return;
        } catch (RuntimeException) {
            // Create missing database, then continue.
        }
        if ($driver === 'mysql') {
            $adminDsn = sprintf(
                'mysql:host=%s;port=%d;charset=%s;connect_timeout=15',
                $parsed['host'],
                $parsed['port'],
                $parsed['charset'] !== '' ? $parsed['charset'] : 'utf8mb4'
            );
            try {
                $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 15];
                if (defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) {
                    $opts[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = 15;
                }
                $pdo = new PDO($adminDsn, $config['user'], $config['password'], $opts);
            } catch (PDOException) {
                throw new RuntimeException('database_unavailable');
            }
            $name = str_replace('`', '``', $parsed['dbname']);
            $charset = preg_match('/^[A-Za-z0-9_]{1,32}$/', $parsed['charset']) === 1 ? $parsed['charset'] : 'utf8mb4';
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET {$charset} COLLATE {$charset}_unicode_ci");
            return;
        }
        // PostgreSQL: connect to maintenance DB "postgres".
        $adminDsn = sprintf('pgsql:host=%s;port=%d;dbname=postgres;connect_timeout=15', $parsed['host'], $parsed['port']);
        try {
            $pdo = new PDO($adminDsn, $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 15,
            ]);
        } catch (PDOException) {
            throw new RuntimeException('database_unavailable');
        }
        $check = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
        $check->execute([$parsed['dbname']]);
        if ($check->fetchColumn() === false) {
            $name = str_replace('"', '""', $parsed['dbname']);
            $pdo->exec('CREATE DATABASE "' . $name . '"');
        }
    }

    /**
     * Apply schema on target; optionally copy all rows from source.
     *
     * @return array{mode:string,tables:int,rows:int}
     */
    public static function apply(DatabaseManager $source, DatabaseManager $target, string $project, string $mode): array
    {
        $mode = $mode === self::MODE_MIGRATE ? self::MODE_MIGRATE : self::MODE_FRESH;
        $target->migrate($project);
        if ($mode === self::MODE_FRESH) {
            return ['mode' => self::MODE_FRESH, 'tables' => 0, 'rows' => 0];
        }
        $tables = self::tableNames($project);
        self::disableForeignKeys($target);
        $copiedTables = 0;
        $copiedRows = 0;
        try {
            // Clear targets in reverse order so FK-safe DELETEs work without superuser.
            foreach (array_reverse($tables) as $table) {
                if (self::tableExists($target, $table)) {
                    self::truncate($target, $table);
                }
            }
            foreach ($tables as $table) {
                if (!self::tableExists($source, $table) || !self::tableExists($target, $table)) {
                    continue;
                }
                $columns = self::sharedColumns($source, $target, $table);
                if ($columns === []) {
                    continue;
                }
                $rows = self::copyTable($source, $target, $table, $columns);
                if ($rows > 0) {
                    $copiedTables++;
                    $copiedRows += $rows;
                }
            }
        } finally {
            self::enableForeignKeys($target);
        }
        // Keep schema signature from target migrate(); refresh so UI sees a consistent install.
        try {
            $dialect = ['sqlite' => 'sqlite', 'mysql' => 'mysql', 'pgsql' => 'postgresql'][$target->getDriverType()];
            $sql = (string) file_get_contents($project . '/database/framework-' . $dialect . '.sql');
            $target->saveSetting('schema_signature', hash('sha256', $sql));
        } catch (\Throwable) {
            // Non-fatal.
        }
        return ['mode' => self::MODE_MIGRATE, 'tables' => $copiedTables, 'rows' => $copiedRows];
    }

    /**
     * @return array{host:string,port:int,dbname:string,charset:string}
     */
    private static function parseServerDsn(string $dsn): array
    {
        $out = ['host' => '127.0.0.1', 'port' => 3306, 'dbname' => '', 'charset' => 'utf8mb4'];
        $parts = explode(':', $dsn, 2);
        $driver = $parts[0] ?? '';
        $out['port'] = $driver === 'pgsql' ? 5432 : 3306;
        $query = $parts[1] ?? '';
        foreach (explode(';', $query) as $pair) {
            if (!str_contains($pair, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $pair, 2);
            $k = strtolower(trim($k));
            $v = trim($v);
            if ($k === 'host') {
                $out['host'] = $v;
            } elseif ($k === 'port') {
                $out['port'] = (int) $v;
            } elseif ($k === 'dbname') {
                $out['dbname'] = $v;
            } elseif ($k === 'charset') {
                $out['charset'] = $v;
            }
        }
        return $out;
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
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    private static function columns(DatabaseManager $db, string $table): array
    {
        $pdo = $db->getConnection();
        if ($db->getDriverType() === 'sqlite') {
            $rows = $pdo->query('PRAGMA table_info(' . self::quoteIdent($db, $table) . ')')->fetchAll();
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

    /**
     * @return list<string>
     */
    private static function sharedColumns(DatabaseManager $source, DatabaseManager $target, string $table): array
    {
        $left = self::columns($source, $table);
        $right = array_flip(self::columns($target, $table));
        $shared = [];
        foreach ($left as $col) {
            if (isset($right[$col])) {
                $shared[] = $col;
            }
        }
        return $shared;
    }

    /**
     * @param list<string> $columns
     */
    private static function copyTable(DatabaseManager $source, DatabaseManager $target, string $table, array $columns): int
    {
        $colList = implode(', ', array_map(static fn ($c) => self::quoteIdent($source, $c), $columns));
        $select = $source->getConnection()->query('SELECT ' . $colList . ' FROM ' . self::quoteIdent($source, $table));
        $colSql = implode(', ', array_map(static fn ($c) => self::quoteIdent($target, $c), $columns));
        $rowPlaceholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $prefix = 'INSERT INTO ' . self::quoteIdent($target, $table) . ' (' . $colSql . ') VALUES ';
        $pdo = $target->getConnection();
        $count = 0;
        $batch = [];
        $batchSize = 250;
        $flush = static function () use (&$batch, &$count, $pdo, $prefix, $rowPlaceholders, $columns): void {
            if ($batch === []) {
                return;
            }
            $sql = $prefix . implode(', ', array_fill(0, count($batch), $rowPlaceholders));
            $values = [];
            foreach ($batch as $row) {
                foreach ($columns as $col) {
                    $values[] = $row[$col] ?? null;
                }
            }
            $pdo->prepare($sql)->execute($values);
            $count += count($batch);
            $batch = [];
        };
        $pdo->beginTransaction();
        try {
            while ($row = $select->fetch(PDO::FETCH_ASSOC)) {
                $batch[] = $row;
                if (count($batch) >= $batchSize) {
                    $flush();
                }
            }
            $flush();
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return $count;
    }

    private static function truncate(DatabaseManager $db, string $table): void
    {
        $ident = self::quoteIdent($db, $table);
        // DELETE is portable and works without TRUNCATE privileges / FK superuser tricks.
        $db->getConnection()->exec('DELETE FROM ' . $ident);
    }

    public static function disableForeignKeysPublic(DatabaseManager $db): void
    {
        self::disableForeignKeys($db);
    }

    public static function enableForeignKeysPublic(DatabaseManager $db): void
    {
        self::enableForeignKeys($db);
    }

    private static function disableForeignKeys(DatabaseManager $db): void
    {
        $pdo = $db->getConnection();
        if ($db->getDriverType() === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = OFF');
        } elseif ($db->getDriverType() === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        } else {
            try {
                $pdo->exec('SET session_replication_role = replica');
            } catch (PDOException) {
                // Non-superuser: reverse-order DELETE + forward INSERT.
            }
        }
    }

    private static function enableForeignKeys(DatabaseManager $db): void
    {
        $pdo = $db->getConnection();
        if ($db->getDriverType() === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        } elseif ($db->getDriverType() === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            try {
                $pdo->exec('SET session_replication_role = DEFAULT');
            } catch (PDOException) {
                // Role may be unavailable; constraints re-enable on next session.
            }
        }
    }

    private static function quoteIdent(DatabaseManager $db, string $ident): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $ident)) {
            throw new RuntimeException('database_schema_missing');
        }
        if ($db->getDriverType() === 'mysql') {
            return '`' . $ident . '`';
        }
        return '"' . $ident . '"';
    }
}
