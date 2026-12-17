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

    public function __construct(string $dsn, ?string $username = null, ?string $password = null)
    {
        $this->driver = explode(':', $dsn, 2)[0];
        if (!in_array($this->driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new RuntimeException('database_driver_invalid');
        }
        try {
            $this->connection = new PortablePDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException) {
            throw new RuntimeException('database_unavailable');
        }
        if ($this->driver === 'sqlite') {
            $this->connection->exec('PRAGMA foreign_keys = ON');
            $this->connection->exec('PRAGMA journal_mode = WAL');
            $this->connection->exec('PRAGMA busy_timeout = 10000');
        }
    }

    public static function fromEnvironment(string $stateDirectory): self
    {
        if (!is_dir($stateDirectory) && !mkdir($stateDirectory, 0700, true) && !is_dir($stateDirectory)) {
            throw new RuntimeException('database_unavailable');
        }
        return new self(
            getenv('SMF_WEBUI_DB_DSN') ?: 'sqlite:' . $stateDirectory . '/webui.sqlite3',
            getenv('SMF_WEBUI_DB_USER') ?: null,
            getenv('SMF_WEBUI_DB_PASSWORD') ?: null,
        );
    }

    public function getConnection(): PortablePDO
    {
        return $this->connection;
    }

    public function getDriverType(): string
    {
        return $this->driver;
    }

    public function migrate(string $project): void
    {
        $dialect = ['sqlite' => 'sqlite', 'mysql' => 'mysql', 'pgsql' => 'postgresql'][$this->driver];
        $sql = file_get_contents($project . '/database/framework-' . $dialect . '.sql');
        if ($sql === false) {
            throw new RuntimeException('database_schema_missing');
        }
        $signature = hash('sha256', $sql);
        try {
            if ($this->setting('schema_signature') === $signature) {
                $this->ensureSchemaPatches();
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
