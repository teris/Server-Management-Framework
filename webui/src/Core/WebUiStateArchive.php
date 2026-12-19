<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use FilesystemIterator;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Shared WebUI state backup/restore (CLI bin/backup-state.php + restore-state.php and the admin UI wizard).
 * Archive layout: MANIFEST.json, config/providers.json, config/webui-users.json, config/providers.redacted.json, state/**.
 * Restore only accepts this layout (no traversal, no links) and never reads the redacted sidecar.
 */
final class WebUiStateArchive
{
    public const MAX_ARCHIVE_BYTES = 268435456;   // 256 MiB uncompressed payload cap
    public const MAX_ENTRIES = 20000;
    public const CONFIRM_WORD = 'RESTORE';
    private const FIXED = ['MANIFEST.json', 'config/providers.json', 'config/webui-users.json', 'config/providers.redacted.json'];

    /** @return array{state:string,config_dir:string,providers:string,users:string} */
    public static function paths(string $project): array
    {
        $state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
        $configDir = getenv('SMF_WEBUI_CONFIG_DIR') ?: (getenv('SMF_PROVIDERS_CONFIG')
            ? dirname((string) getenv('SMF_PROVIDERS_CONFIG'))
            : $project . '/config');
        return [
            'state' => $state,
            'config_dir' => $configDir,
            'providers' => getenv('SMF_PROVIDERS_CONFIG') ?: $configDir . '/providers.json',
            'users' => getenv('SMF_WEBUI_USERS_FILE') ?: $configDir . '/webui-users.json',
        ];
    }

    /** Relative state paths of the live SQLite database (must not be overwritten while the WebUI holds it open). */
    public static function liveDatabasePaths(string $state, string $driver): array
    {
        if ($driver !== 'sqlite') {
            return [];
        }
        $name = 'webui.sqlite3';
        $dsn = (string) getenv('SMF_WEBUI_DB_DSN');
        if (str_starts_with($dsn, 'sqlite:')) {
            $file = str_replace('\\', '/', substr($dsn, 7));
            $root = rtrim(str_replace('\\', '/', $state), '/') . '/';
            $name = str_starts_with($file, $root) ? substr($file, strlen($root)) : basename($file);
        }
        return [$name, $name . '-wal', $name . '-shm'];
    }

    /** Flush the SQLite WAL into the main file so a file-level copy of the live database is consistent (best effort). */
    public static function checkpoint(DatabaseManager $database): void
    {
        if ($database->getDriverType() !== 'sqlite') {
            return;
        }
        try {
            $database->getConnection()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable) {
            // Backup still proceeds; WAL/SHM sidecars are excluded from the archive.
        }
    }

    /** @return array{archive:string,files:int,bytes:int,file_list:list<string>} */
    public static function create(string $project, ?string $output = null, ?array $paths = null): array
    {
        $paths ??= self::paths($project);
        $state = $paths['state'];
        $output ??= rtrim($state, '/\\') . '/backups/smf-webui-state-' . gmdate('Ymd\THis\Z') . '.tar';
        $outDir = dirname($output);
        if (!is_dir($outDir) && !mkdir($outDir, 0700, true) && !is_dir($outDir)) {
            throw new RuntimeException('state_backup_dir');
        }
        $staging = sys_get_temp_dir() . '/smf-backup-' . bin2hex(random_bytes(8));
        if (!mkdir($staging, 0700) && !is_dir($staging)) {
            throw new RuntimeException('state_backup_staging');
        }
        try {
            $manifest = [
                'created_at' => gmdate('c'),
                'webui_version' => WebUiVersion::VERSION,
                'files' => [],
                'notes' => 'Full restore archive. providers.redacted.json is for inspection only.',
            ];
            $copy = static function (string $src, string $name) use ($staging, &$manifest): void {
                if (!is_file($src)) {
                    return;
                }
                $dest = $staging . '/' . $name;
                if (!is_dir(dirname($dest))) {
                    mkdir(dirname($dest), 0700, true);
                }
                if (!copy($src, $dest)) {
                    throw new RuntimeException('copy_failed:' . $name);
                }
                $manifest['files'][] = $name;
            };
            $copy($paths['providers'], 'config/providers.json');
            $copy($paths['users'], 'config/webui-users.json');
            if (is_dir($state)) {
                $root = rtrim($state, '/\\');
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($state, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (!$file->isFile()) {
                        continue;
                    }
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    if (str_starts_with($relative, 'read-cache/') || str_starts_with($relative, 'backups/')
                        || str_ends_with($relative, '.lock') || str_ends_with($relative, '.log')
                        || str_ends_with($relative, '-wal') || str_ends_with($relative, '-shm')) {
                        continue;
                    }
                    $copy($file->getPathname(), 'state/' . $relative);
                }
            }
            if (is_file($paths['providers'])) {
                $example = $project . '/config/providers.example.json';
                $manager = new ConfigManager($paths['providers'], is_file($example) ? $example : $paths['providers']);
                file_put_contents($staging . '/config/providers.redacted.json', $manager->redacted());
                $manifest['files'][] = 'config/providers.redacted.json';
            }
            file_put_contents($staging . '/MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if (is_file($output)) {
                unlink($output);
            }
            $phar = new PharData($output);
            $phar->buildFromDirectory($staging);
            chmod($output, 0600);
            return ['archive' => $output, 'files' => count($manifest['files']), 'bytes' => (int) filesize($output), 'file_list' => $manifest['files']];
        } finally {
            self::cleanup($staging);
        }
    }

    /**
     * Restore an archive created by createBackup().
     * @param list<string> $skip relative state paths that must not be overwritten (e.g. the live SQLite file)
     * @return array{restored:list<string>,skipped:list<string>,manifest:array{created_at:?string,webui_version:?string}}
     */
    public static function restore(string $project, string $archive, ?array $paths = null, array $skip = []): array
    {
        if (!is_file($archive)) {
            throw new RuntimeException('state_archive_invalid');
        }
        $paths ??= self::paths($project);
        $state = rtrim($paths['state'], '/\\');
        $extract = sys_get_temp_dir() . '/smf-restore-' . bin2hex(random_bytes(8));
        if (!mkdir($extract, 0700) && !is_dir($extract)) {
            throw new RuntimeException('state_restore_staging');
        }
        try {
            self::validateEntries($archive);
            try {
                (new PharData($archive))->extractTo($extract, null, true);
            } catch (\Throwable) {
                throw new RuntimeException('state_archive_invalid');
            }
            self::assertNoLinks($extract);
            if (!is_file($extract . '/MANIFEST.json')) {
                throw new RuntimeException('manifest_missing');
            }
            try {
                $manifest = json_decode((string) file_get_contents($extract . '/MANIFEST.json'), true, 8, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                throw new RuntimeException('state_archive_invalid');
            }
            if (!is_array($manifest)) {
                throw new RuntimeException('state_archive_invalid');
            }
            foreach (['config/providers.json', 'config/webui-users.json'] as $json) {
                if (is_file($extract . '/' . $json) && !is_array(json_decode((string) file_get_contents($extract . '/' . $json), true))) {
                    throw new RuntimeException('state_archive_invalid');
                }
            }
            foreach ([$paths['config_dir'], $state] as $dir) {
                if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
                    throw new RuntimeException('state_restore_dir');
                }
            }
            $restored = $skipped = [];
            foreach ([['config/providers.json', $paths['providers'], 'providers.json'], ['config/webui-users.json', $paths['users'], 'webui-users.json']] as [$name, $dest, $label]) {
                if (!is_file($extract . '/' . $name)) {
                    continue;
                }
                if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0700, true) && !is_dir(dirname($dest))) {
                    throw new RuntimeException('state_restore_dir');
                }
                if (!copy($extract . '/' . $name, $dest)) {
                    throw new RuntimeException('state_restore_copy');
                }
                chmod($dest, 0600);
                $restored[] = $label;
            }
            $stateRoot = $extract . '/state';
            if (is_dir($stateRoot)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stateRoot, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (!$file->isFile()) {
                        continue;
                    }
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($stateRoot) + 1));
                    if (str_starts_with($relative, 'read-cache/') || str_starts_with($relative, 'backups/')) {
                        continue;
                    }
                    if (in_array($relative, $skip, true)) {
                        $skipped[] = 'state/' . $relative;
                        continue;
                    }
                    $dest = $state . '/' . $relative;
                    if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0700, true) && !is_dir(dirname($dest))) {
                        throw new RuntimeException('state_restore_dir');
                    }
                    if (!copy($file->getPathname(), $dest)) {
                        throw new RuntimeException('state_restore_copy');
                    }
                    chmod($dest, 0600);
                    $restored[] = 'state/' . $relative;
                }
            }
            return [
                'restored' => $restored,
                'skipped' => $skipped,
                'manifest' => [
                    'created_at' => is_string($manifest['created_at'] ?? null) ? $manifest['created_at'] : null,
                    'webui_version' => is_string($manifest['webui_version'] ?? null) ? $manifest['webui_version'] : null,
                ],
            ];
        } finally {
            self::cleanup($extract);
        }
    }

    /** Reject traversal, unexpected top-level entries, odd file names and oversized payloads before extraction. */
    public static function validateEntries(string $archive): void
    {
        self::scanTarHeaders($archive);
        try {
            $phar = new PharData($archive);
            $prefix = 'phar://' . str_replace('\\', '/', $archive) . '/';
            $count = 0;
            $bytes = 0;
            foreach (new RecursiveIteratorIterator($phar) as $info) {
                $path = str_replace('\\', '/', $info->getPathname());
                if (!str_starts_with($path, $prefix)) {
                    throw new RuntimeException('state_archive_invalid');
                }
                $name = substr($path, strlen($prefix));
                if (!self::allowedEntry($name)) {
                    throw new RuntimeException('state_archive_invalid');
                }
                $bytes += (int) $info->getSize();
                if (++$count > self::MAX_ENTRIES || $bytes > self::MAX_ARCHIVE_BYTES) {
                    throw new RuntimeException('state_archive_too_large');
                }
            }
            if ($count === 0) {
                throw new RuntimeException('state_archive_invalid');
            }
        } catch (\Throwable $error) {
            throw $error instanceof RuntimeException && str_starts_with($error->getMessage(), 'state_archive_')
                ? $error : new RuntimeException('state_archive_invalid');
        }
    }

    /** Raw ustar scan (Phar silently drops traversal names): reject '..', absolute names, links and device entries. */
    private static function scanTarHeaders(string $archive): void
    {
        $handle = @fopen($archive, 'rb');
        if ($handle === false) {
            throw new RuntimeException('state_archive_invalid');
        }
        try {
            $magic = (string) fread($handle, 2);
            rewind($handle);
            if ($magic === "\x1f\x8b" || $magic === 'BZ') {
                return;
            }
            for ($i = 0; $i < self::MAX_ENTRIES * 2; $i++) {
                $header = (string) fread($handle, 512);
                if (strlen($header) < 512 || trim($header, "\0") === '') {
                    return;
                }
                $name = rtrim(substr($header, 345, 155), "\0") . '/' . rtrim(substr($header, 0, 100), "\0");
                $name = ltrim(str_replace('\\', '/', $name), '/');
                $type = $header[156];
                if (str_starts_with(rtrim(substr($header, 0, 100), "\0"), '/') || in_array('..', explode('/', $name), true)
                    || !in_array($type, ['0', "\0", '5', 'x', 'g'], true)) {
                    throw new RuntimeException('state_archive_invalid');
                }
                $size = octdec(trim(substr($header, 124, 12), "\0 "));
                if ($size > self::MAX_ARCHIVE_BYTES) {
                    throw new RuntimeException('state_archive_too_large');
                }
                fseek($handle, (int) (ceil($size / 512) * 512), SEEK_CUR);
            }
            throw new RuntimeException('state_archive_too_large');
        } finally {
            fclose($handle);
        }
    }

    private static function allowedEntry(string $name): bool
    {
        if (in_array($name, self::FIXED, true)) {
            return true;
        }
        if (!str_starts_with($name, 'state/') || strlen($name) > 400) {
            return false;
        }
        foreach (explode('/', substr($name, 6)) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || !preg_match('/^[^\x00-\x1f\\\\\/:*?"<>|]{1,160}$/D', $segment)) {
                return false;
            }
        }
        return true;
    }

    private static function assertNoLinks(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_link($path)) {
                throw new RuntimeException('state_archive_invalid');
            }
            if (is_dir($path)) {
                self::assertNoLinks($path);
            }
        }
    }

    public static function cleanup(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            is_dir($path) && !is_link($path) ? self::cleanup($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
