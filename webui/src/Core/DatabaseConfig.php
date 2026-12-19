<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * Portable WebUI database target (SQLite / MySQL / PostgreSQL).
 * File: SMF_WEBUI_CONFIG_DIR/database.json (preferred over process env for UI changes).
 * Passwords may be sealed with SecretAtRest when SMF_WEBUI_DATA_KEY is set.
 */
final class DatabaseConfig
{
    public const FILE_NAME = 'database.json';
    /** @var list<string> */
    public const DRIVERS = ['sqlite', 'mysql', 'pgsql'];

    public static function configDirectory(): string
    {
        $configured = getenv('SMF_WEBUI_CONFIG_DIR');
        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/\\');
        }
        $providers = getenv('SMF_PROVIDERS_CONFIG');
        if (is_string($providers) && $providers !== '') {
            return dirname($providers);
        }
        $users = getenv('SMF_WEBUI_USERS_FILE');
        if (is_string($users) && $users !== '') {
            return dirname($users);
        }
        return '';
    }

    public static function path(): string
    {
        $dir = self::configDirectory();
        return $dir === '' ? '' : $dir . DIRECTORY_SEPARATOR . self::FILE_NAME;
    }

    /**
     * @return array{driver:string,dsn:string,user:?string,password:?string,host:string,port:int,dbname:string,charset:string,path:string,source:string,has_password:bool}
     */
    public static function current(string $stateDirectory): array
    {
        $resolved = self::resolve($stateDirectory);
        $parsed = self::parseDsn($resolved['dsn']);
        return [
            'driver' => $resolved['driver'],
            'dsn' => $resolved['dsn'],
            'user' => $resolved['user'],
            'password' => null,
            'host' => $parsed['host'],
            'port' => $parsed['port'],
            'dbname' => $parsed['dbname'],
            'charset' => $parsed['charset'],
            'path' => $parsed['path'],
            'source' => $resolved['source'],
            'has_password' => $resolved['password'] !== null && $resolved['password'] !== '',
        ];
    }

    /**
     * @return array{driver:string,dsn:string,user:?string,password:?string,source:string}
     */
    public static function resolve(string $stateDirectory): array
    {
        $file = self::loadFile();
        if ($file !== null) {
            $password = self::openPassword((string) ($file['password'] ?? ''));
            return [
                'driver' => (string) $file['driver'],
                'dsn' => (string) $file['dsn'],
                'user' => self::nullableString($file['user'] ?? null),
                'password' => $password === '' ? null : $password,
                'source' => 'file',
            ];
        }
        $dsn = getenv('SMF_WEBUI_DB_DSN') ?: ('sqlite:' . rtrim($stateDirectory, '/\\') . '/webui.sqlite3');
        $driver = explode(':', $dsn, 2)[0];
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new RuntimeException('database_driver_invalid');
        }
        $user = getenv('SMF_WEBUI_DB_USER');
        $password = getenv('SMF_WEBUI_DB_PASSWORD');
        return [
            'driver' => $driver,
            'dsn' => $dsn,
            'user' => is_string($user) && $user !== '' ? $user : null,
            'password' => is_string($password) && $password !== '' ? $password : null,
            'source' => 'environment',
        ];
    }

    /**
     * @param array{driver?:string,host?:string,port?:int|string,dbname?:string,charset?:string,path?:string,user?:string,password?:string,keep_password?:bool} $input
     * @return array{driver:string,dsn:string,user:?string,password:?string}
     */
    public static function build(array $input, string $stateDirectory, ?array $existing = null): array
    {
        $driver = strtolower(trim((string) ($input['driver'] ?? 'sqlite')));
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new RuntimeException('database_driver_invalid');
        }
        $user = trim((string) ($input['user'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $keep = ($input['keep_password'] ?? false) === true || ($input['keep_password'] ?? '') === '1';
        if ($password === '' && $keep && $existing !== null) {
            $password = self::openPassword((string) ($existing['password'] ?? ''));
        }
        if ($driver === 'sqlite') {
            $path = trim((string) ($input['path'] ?? ''));
            if ($path === '') {
                $path = rtrim($stateDirectory, '/\\') . '/webui.sqlite3';
            }
            if (!str_starts_with($path, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
                throw new RuntimeException('database_sqlite_path_invalid');
            }
            return [
                'driver' => 'sqlite',
                'dsn' => 'sqlite:' . $path,
                'user' => null,
                'password' => null,
            ];
        }
        $host = trim((string) ($input['host'] ?? '127.0.0.1'));
        if ($host === '' || !preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
            throw new RuntimeException('database_host_invalid');
        }
        $port = (int) ($input['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('database_port_invalid');
        }
        $dbname = trim((string) ($input['dbname'] ?? 'smf'));
        if ($dbname === '' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $dbname)) {
            throw new RuntimeException('database_name_invalid');
        }
        if ($driver === 'mysql') {
            $charset = trim((string) ($input['charset'] ?? 'utf8mb4'));
            if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $charset)) {
                $charset = 'utf8mb4';
            }
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);
        } else {
            $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $dbname);
        }
        return [
            'driver' => $driver,
            'dsn' => $dsn,
            'user' => $user === '' ? null : $user,
            'password' => $password === '' ? null : $password,
        ];
    }

    /**
     * @param array{driver:string,dsn:string,user:?string,password:?string} $config
     */
    public static function save(array $config): void
    {
        $path = self::path();
        if ($path === '') {
            throw new RuntimeException('database_config_path_unavailable');
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('database_config_path_unavailable');
        }
        $password = (string) ($config['password'] ?? '');
        $payload = [
            'driver' => $config['driver'],
            'dsn' => $config['dsn'],
            'user' => $config['user'],
            'password' => $password === '' ? '' : SecretAtRest::seal($password),
            'updated_at' => gmdate('c'),
        ];
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new RuntimeException('database_config_write_failed');
        }
        chmod($tmp, 0600);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('database_config_write_failed');
        }
    }

    /**
     * @param array{driver:string,dsn:string,user:?string,password:?string} $config
     */
    public static function probe(array $config): DatabaseManager
    {
        return new DatabaseManager($config['dsn'], $config['user'], $config['password']);
    }

    /**
     * Best-effort sync of classic env file when writable (Debian/setup installs).
     * @param array{driver:string,dsn:string,user:?string,password:?string} $config
     */
    public static function syncEnvFile(array $config): bool
    {
        $candidates = [];
        $envPath = getenv('SMF_WEBUI_ENV_FILE');
        if (is_string($envPath) && $envPath !== '') {
            $candidates[] = $envPath;
        }
        $candidates[] = '/etc/smf/webui.env';
        $dir = self::configDirectory();
        if ($dir !== '') {
            $candidates[] = $dir . '/webui.env';
        }
        foreach ($candidates as $file) {
            if (!is_file($file) || !is_writable($file)) {
                continue;
            }
            $raw = (string) file_get_contents($file);
            $raw = self::upsertEnvLine($raw, 'SMF_WEBUI_DB_DSN', $config['dsn']);
            $raw = self::upsertEnvLine($raw, 'SMF_WEBUI_DB_USER', (string) ($config['user'] ?? ''));
            $raw = self::upsertEnvLine($raw, 'SMF_WEBUI_DB_PASSWORD', (string) ($config['password'] ?? ''));
            return file_put_contents($file, $raw, LOCK_EX) !== false;
        }
        return false;
    }

    /** @return array{driver:string,dsn:string,user:?string,password:string}|null */
    private static function loadFile(): ?array
    {
        $path = self::path();
        if ($path === '' || !is_file($path)) {
            return null;
        }
        try {
            $raw = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException('database_config_invalid');
        }
        if (!is_array($raw) || !isset($raw['driver'], $raw['dsn']) || !is_string($raw['driver']) || !is_string($raw['dsn'])) {
            throw new RuntimeException('database_config_invalid');
        }
        if (!in_array($raw['driver'], self::DRIVERS, true)) {
            throw new RuntimeException('database_driver_invalid');
        }
        return [
            'driver' => $raw['driver'],
            'dsn' => $raw['dsn'],
            'user' => self::nullableString($raw['user'] ?? null),
            'password' => (string) ($raw['password'] ?? ''),
        ];
    }

    private static function openPassword(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        try {
            return SecretAtRest::open($stored);
        } catch (\Throwable) {
            return $stored;
        }
    }

    private static function nullableString(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        return $value;
    }

    /**
     * @return array{host:string,port:int,dbname:string,charset:string,path:string}
     */
    private static function parseDsn(string $dsn): array
    {
        $out = ['host' => '', 'port' => 0, 'dbname' => '', 'charset' => 'utf8mb4', 'path' => ''];
        if (str_starts_with($dsn, 'sqlite:')) {
            $out['path'] = substr($dsn, strlen('sqlite:'));
            return $out;
        }
        $parts = explode(':', $dsn, 2);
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
        if ($out['port'] === 0) {
            $out['port'] = str_starts_with($dsn, 'pgsql:') ? 5432 : 3306;
        }
        return $out;
    }

    private static function upsertEnvLine(string $raw, string $key, string $value): string
    {
        $line = $key . '=' . $value;
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';
        if (preg_match($pattern, $raw) === 1) {
            return (string) preg_replace($pattern, $line, $raw, 1);
        }
        return rtrim($raw) . "\n" . $line . "\n";
    }
}
