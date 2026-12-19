<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use PDO;
use PDOException;
use RuntimeException;

/** WebUI-only adaptation of the existing portable PDO abstraction. */
final class DatabaseManager
{
    private PortablePDO $connection;
    private string $driver;
    private string $dsn;
    private ?string $username;
    private ?string $password;
    /** @var array<int|string, mixed> */
    private array $options;

    public function __construct(string $dsn, ?string $username = null, ?string $password = null)
    {
        $this->driver = explode(':', $dsn, 2)[0];
        if (!in_array($this->driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new RuntimeException('database_driver_invalid');
        }
        $dsn = self::withConnectTimeout($dsn, $this->driver);
        $this->dsn = $dsn;
        $this->username = $username;
        $this->password = $password;
        // Remote MySQL/PostgreSQL often needs >5s (TLS/DNS/WAN); sqlite stays snappy.
        $timeout = $this->driver === 'sqlite' ? 5 : 15;
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => $timeout,
        ];
        // Constant is absent on some PHP builds even when pdo_mysql is listed; never touch it blindly.
        if ($this->driver === 'mysql' && defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) {
            $options[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = $timeout;
        }
        $this->options = $options;
        try {
            $this->connection = new PortablePDO($dsn, $username, $password, $options);
        } catch (PDOException) {
            // One short retry for transient WAN/firewall blips to remote DB hosts.
            if ($this->driver !== 'sqlite') {
                usleep(250000);
                try {
                    $this->connection = new PortablePDO($dsn, $username, $password, $options);
                } catch (PDOException) {
                    throw new RuntimeException('database_unavailable');
                }
            } else {
                throw new RuntimeException('database_unavailable');
            }
        }
        $this->applySessionDefaults();
    }

    /** SQLite pragmas + MySQL SELECT time cap so remote scans cannot pin FPM workers. */
    private function applySessionDefaults(): void
    {
        if ($this->driver === 'sqlite') {
            $this->connection->exec('PRAGMA foreign_keys = ON');
            $this->connection->exec('PRAGMA journal_mode = WAL');
            $this->connection->exec('PRAGMA busy_timeout = 10000');
            return;
        }
        if ($this->driver === 'mysql') {
            try {
                // Milliseconds; ignored on older MariaDB/MySQL builds.
                $this->connection->exec('SET SESSION max_execution_time = 15000');
            } catch (PDOException) {
                // Optional session feature.
            }
        }
    }

    /** Re-open after "MySQL server has gone away" / idle disconnects on remote hosts. */
    public function reconnect(): void
    {
        $this->connection = new PortablePDO($this->dsn, $this->username, $this->password, $this->options);
        $this->applySessionDefaults();
    }

    public function ping(): void
    {
        try {
            $this->connection->query('SELECT 1');
        } catch (PDOException $error) {
            if (!self::isGoneAway($error)) {
                throw new RuntimeException('database_unavailable');
            }
            $this->reconnect();
            try {
                $this->connection->query('SELECT 1');
            } catch (PDOException) {
                throw new RuntimeException('database_unavailable');
            }
        }
    }

    public static function isGoneAway(PDOException $error): bool
    {
        $msg = $error->getMessage();
        return str_contains($msg, 'server has gone away')
            || str_contains($msg, 'Lost connection')
            || str_contains($msg, '2006')
            || str_contains($msg, '2013');
    }

    /** Bound connect wait for server DBs (15s fits remote hosts without hanging nginx forever). */
    private static function withConnectTimeout(string $dsn, string $driver): string
    {
        if ($driver === 'mysql' || $driver === 'pgsql') {
            if (str_contains($dsn, 'connect_timeout=')) {
                return preg_replace('/connect_timeout=\d+/', 'connect_timeout=15', $dsn) ?? $dsn;
            }
            return rtrim($dsn, ';') . ';connect_timeout=15';
        }
        return $dsn;
    }

    public static function fromEnvironment(string $stateDirectory): self
    {
        if (!is_dir($stateDirectory) && !mkdir($stateDirectory, 0700, true) && !is_dir($stateDirectory)) {
            throw new RuntimeException('database_unavailable');
        }
        $resolved = DatabaseConfig::resolve($stateDirectory);
        return new self($resolved['dsn'], $resolved['user'], $resolved['password']);
    }

    public function getConnection(): PortablePDO
    {
        return $this->connection;
    }

    public function getDriverType(): string
    {
        return $this->driver;
    }

    /** Bump when ensureSchemaPatches() gains a new idempotent change. */
    private const SCHEMA_PATCHES_VERSION = 3;

    public function migrate(string $project): void
    {
        $dialect = ['sqlite' => 'sqlite', 'mysql' => 'mysql', 'pgsql' => 'postgresql'][$this->driver];
        $sql = file_get_contents($project . '/database/framework-' . $dialect . '.sql');
        if ($sql === false) {
            throw new RuntimeException('database_schema_missing');
        }
        $signature = hash('sha256', $sql);
        try {
            if ($this->setting('schema_signature') === $signature
                && (int) ($this->setting('schema_patches_version', 0) ?? 0) === self::SCHEMA_PATCHES_VERSION) {
                // Hot path: no remote round-trips for already-applied ALTER/INDEX patches.
                return;
            }
        } catch (PDOException) {
            // First installation has no settings table yet.
        }
        // Existing installs need new columns before SQL that creates indexes on them.
        $this->ensureSchemaPatches();
        foreach (explode(';', $sql) as $statement) {
            if (trim($statement) !== '') {
                $this->connection->exec($statement);
            }
        }
        $this->ensureSchemaPatches();
        $this->saveSetting('schema_signature', $signature);
        $this->saveSetting('schema_patches_version', self::SCHEMA_PATCHES_VERSION);
    }

    /** Idempotent column patches for existing installs (CREATE IF NOT EXISTS cannot add columns). */
    private function ensureSchemaPatches(): void
    {
        try {
            $this->connection->exec("ALTER TABLE webui_raw_collections ADD COLUMN visibility VARCHAR(16) NOT NULL DEFAULT 'private'");
        } catch (\PDOException) {
            // Column already present, or table not created yet on first install.
        }
        try {
            $this->connection->exec('CREATE INDEX IF NOT EXISTS webui_raw_collections_visibility ON webui_raw_collections (visibility, created_at)');
        } catch (\PDOException) {
            // MySQL without IF NOT EXISTS or index already present.
        }
        try {
            $boundType = $this->driver === 'sqlite' ? 'TEXT' : 'VARCHAR(45)';
            $this->connection->exec("ALTER TABLE webui_api_tokens ADD COLUMN bound_ip {$boundType} NULL");
        } catch (\PDOException) {
            // Column already present, or table not created yet on first install.
        }
        // SLA / probe_ok aggregates filter provider+metric+time; without this index remote MySQL scans pin FPM.
        try {
            if ($this->driver === 'mysql') {
                $this->connection->exec('ALTER TABLE webui_metrics ADD INDEX webui_metrics_provider_metric_time (provider, metric, sampled_at)');
            } else {
                $this->connection->exec('CREATE INDEX IF NOT EXISTS webui_metrics_provider_metric_time ON webui_metrics (provider, metric, sampled_at)');
            }
        } catch (\PDOException) {
            // Index already present, or table not created yet on first install.
        }
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $statement = $this->connection->prepare('SELECT setting_value FROM webui_settings WHERE setting_key = ?');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();
        return $value === false ? $default : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    public function saveSetting(string $key, mixed $value): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $sql = 'INSERT INTO webui_settings (setting_key, setting_value) VALUES (?, ?)';
        if ($this->driver === 'mysql') {
            $statement = $this->connection->prepare($sql . ' ON DUPLICATE KEY UPDATE setting_value = ?');
            $statement->execute([$key, $json, $json]);
        } else {
            $statement = $this->connection->prepare($sql . ' ON CONFLICT (setting_key) DO UPDATE SET setting_value = excluded.setting_value');
            $statement->execute([$key, $json]);
        }
    }

    public function record(string $actor, string $provider, string $action, string $target, bool $success, mixed $detail = null): void
    {
        $statement = $this->connection->prepare(
            'INSERT INTO webui_activity (id, actor, provider, action, target, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            bin2hex(random_bytes(16)), substr($actor, 0, 128), substr($provider, 0, 32),
            substr($action, 0, 64), substr($target, 0, 255), $success ? 'success' : 'error', gmdate('Y-m-d H:i:s'),
        ]);
        // Mirror into redacted audit trail (schema 8); never persist secrets.
        try {
            $payload = $detail === null ? [] : RequestHistory::redact($detail);
            $json = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $this->connection->prepare(
                'INSERT INTO webui_audit (id, actor, provider, action, target, status, detail_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                bin2hex(random_bytes(16)), substr($actor, 0, 128), substr($provider, 0, 32),
                substr($action, 0, 64), substr($target, 0, 255), $success ? 'success' : 'error',
                substr($json, 0, 65000), time(),
            ]);
        } catch (\Throwable) {
            // Activity row remains authoritative if audit table is unavailable mid-migration.
        }
        // Framework Next N3: internal event + optional webhook outbox (redacted only).
        try {
            EventBus::emit(
                $this,
                ($success ? 'activity.success' : 'activity.error'),
                $actor,
                $provider,
                $target,
                [
                    'action' => $action,
                    'status' => $success ? 'success' : 'error',
                    'detail' => $detail === null ? [] : RequestHistory::redact($detail),
                ]
            );
        } catch (\Throwable) {
            // Event tables may be missing mid-migration; activity remains authoritative.
        }
    }

    public function activity(int $limit = 8): array
    {
        $statement = $this->connection->prepare(
            'SELECT actor, provider, action, target, status, created_at FROM webui_activity ORDER BY created_at DESC, id DESC LIMIT ?'
        );
        $statement->execute([max(1, min(100, $limit))]);
        return $statement->fetchAll();
    }

    public function settingsWithPrefix(string $prefix): array
    {
        $pattern = strtr($prefix, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
        // SQLite LIKE is ASCII case-insensitive; equality keeps account names distinct.
        $statement = $this->connection->prepare("SELECT setting_key, setting_value FROM webui_settings WHERE setting_key LIKE ? ESCAPE '!' AND SUBSTR(setting_key, 1, ?) = ?");
        $statement->execute([$pattern,strlen($prefix),$prefix]);
        $result = [];
        foreach ($statement->fetchAll() as $row) $result[$row['setting_key']] = json_decode($row['setting_value'], true, flags: JSON_THROW_ON_ERROR);
        return $result;
    }

    public function deleteSetting(string $key): void
    {
        $this->connection->prepare('DELETE FROM webui_settings WHERE setting_key = ?')->execute([$key]);
    }

    public function ownActivity(string $actor, int $limit = 12): array
    {
        $statement = $this->connection->prepare('SELECT actor, provider, action, target, status, created_at FROM webui_activity WHERE actor = ? ORDER BY created_at DESC, id DESC LIMIT ?');
        $statement->execute([$actor,max(1,min(100,$limit))]);
        return $statement->fetchAll();
    }
}
