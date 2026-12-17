<?php
declare(strict_types=1);

/**
 * Restore a backup created by backup-state.php.
 * Usage: php webui/bin/restore-state.php --archive /path/to/backup.tar --confirm
 * Restores providers.json, webui-users.json and state files. Does not read redacted sidecar.
 */

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);

$archive = null;
$confirm = false;
foreach ($argv as $i => $arg) {
    if ($arg === '--archive' && isset($argv[$i + 1])) {
        $archive = $argv[$i + 1];
    }
    if ($arg === '--confirm') {
        $confirm = true;
    }
}
if ($archive === null || !is_file($archive)) {
    fwrite(STDERR, "Usage: php webui/bin/restore-state.php --archive /path/to/backup.tar --confirm\n");
    exit(1);
}
if (!$confirm) {
    fwrite(STDERR, "Refusing to restore without --confirm\n");
    exit(1);
}

$project = dirname(__DIR__, 2);
$state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
$configDir = getenv('SMF_WEBUI_CONFIG_DIR') ?: (getenv('SMF_PROVIDERS_CONFIG')
    ? dirname((string) getenv('SMF_PROVIDERS_CONFIG'))
    : $project . '/config');
$providers = getenv('SMF_PROVIDERS_CONFIG') ?: $configDir . '/providers.json';
$users = getenv('SMF_WEBUI_USERS_FILE') ?: $configDir . '/webui-users.json';

$extract = sys_get_temp_dir() . '/smf-restore-' . bin2hex(random_bytes(8));
if (!mkdir($extract, 0700) && !is_dir($extract)) {
    fwrite(STDERR, "Cannot create extract directory\n");
    exit(1);
}

try {
    $phar = new PharData($archive);
    $phar->extractTo($extract, null, true);
    if (!is_file($extract . '/MANIFEST.json')) {
        throw new RuntimeException('manifest_missing');
    }
    $manifest = json_decode((string) file_get_contents($extract . '/MANIFEST.json'), true, flags: JSON_THROW_ON_ERROR);

    if (!is_dir($configDir) && !mkdir($configDir, 0700, true) && !is_dir($configDir)) {
        throw new RuntimeException('config_dir');
    }
    if (!is_dir($state) && !mkdir($state, 0700, true) && !is_dir($state)) {
        throw new RuntimeException('state_dir');
    }

    $restored = [];
    $srcProviders = $extract . '/config/providers.json';
    if (is_file($srcProviders)) {
        if (!copy($srcProviders, $providers)) {
            throw new RuntimeException('providers_copy');
        }
        chmod($providers, 0600);
        $restored[] = 'providers.json';
    }
    $srcUsers = $extract . '/config/webui-users.json';
    if (is_file($srcUsers)) {
        if (!copy($srcUsers, $users)) {
            throw new RuntimeException('users_copy');
        }
        chmod($users, 0600);
        $restored[] = 'webui-users.json';
    }

    $stateRoot = $extract . '/state';
    if (is_dir($stateRoot)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($stateRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($stateRoot) + 1));
            if (str_starts_with($relative, 'read-cache/') || str_starts_with($relative, 'backups/')) {
                continue;
            }
            $dest = rtrim($state, '/\\') . '/' . $relative;
            if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0700, true) && !is_dir(dirname($dest))) {
                throw new RuntimeException('state_mkdir:' . $relative);
            }
            if (!copy($file->getPathname(), $dest)) {
                throw new RuntimeException('state_copy:' . $relative);
            }
            chmod($dest, 0600);
            $restored[] = 'state/' . $relative;
        }
    }

    fwrite(STDOUT, json_encode([
        'ok' => true,
        'restored' => $restored,
        'manifest_created_at' => $manifest['created_at'] ?? null,
        'manifest_webui_version' => $manifest['webui_version'] ?? null,
    ], JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Restore failed: ' . $error->getMessage() . "\n");
    exit(1);
} finally {
    $cleanup = static function (string $dir) use (&$cleanup): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            is_dir($path) ? $cleanup($path) : @unlink($path);
        }
        @rmdir($dir);
    };
    $cleanup($extract);
}
