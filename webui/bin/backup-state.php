<?php
declare(strict_types=1);

/**
 * Backup WebUI config + state for restore on the same host profile.
 * Creates a redacted providers.json sidecar (secrets masked) for safe inspection.
 * Usage: php webui/bin/backup-state.php [--output /path/to/backup.tar]
 */

use Smf\WebUi\Core\ConfigManager;

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);
$project = dirname(__DIR__, 2);
$state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
$configDir = getenv('SMF_WEBUI_CONFIG_DIR') ?: (getenv('SMF_PROVIDERS_CONFIG')
    ? dirname((string) getenv('SMF_PROVIDERS_CONFIG'))
    : $project . '/config');
$providers = getenv('SMF_PROVIDERS_CONFIG') ?: $configDir . '/providers.json';
$users = getenv('SMF_WEBUI_USERS_FILE') ?: $configDir . '/webui-users.json';

$output = null;
foreach ($argv as $i => $arg) {
    if ($arg === '--output' && isset($argv[$i + 1])) {
        $output = $argv[$i + 1];
    }
}
if ($output === null) {
    $stamp = gmdate('Ymd\THis\Z');
    $output = rtrim($state, '/\\') . '/backups/smf-webui-state-' . $stamp . '.tar';
}

$outDir = dirname($output);
if (!is_dir($outDir) && !mkdir($outDir, 0700, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Cannot create backup directory: {$outDir}\n");
    exit(1);
}

$staging = sys_get_temp_dir() . '/smf-backup-' . bin2hex(random_bytes(8));
if (!mkdir($staging, 0700) && !is_dir($staging)) {
    fwrite(STDERR, "Cannot create staging directory\n");
    exit(1);
}

try {
    $manifest = [
        'created_at' => gmdate('c'),
        'webui_version' => \Smf\WebUi\Core\WebUiVersion::VERSION,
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

    $copy($providers, 'config/providers.json');
    $copy($users, 'config/webui-users.json');

    // State: SQLite + sessions; skip read-cache and locks.
    if (is_dir($state)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($state, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(rtrim($state, '/\\')) + 1));
            if (str_starts_with($relative, 'read-cache/')
                || str_starts_with($relative, 'backups/')
                || str_ends_with($relative, '.lock')
                || str_ends_with($relative, '.log')) {
                continue;
            }
            $copy($file->getPathname(), 'state/' . $relative);
        }
    }

    // Redacted providers for safe review (never contains plaintext secrets).
    if (is_file($providers)) {
        $example = $project . '/config/providers.example.json';
        $manager = new ConfigManager($providers, is_file($example) ? $example : $providers);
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

    fwrite(STDOUT, json_encode([
        'ok' => true,
        'archive' => $output,
        'files' => count($manifest['files']),
        'bytes' => filesize($output),
    ], JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Backup failed: ' . $error->getMessage() . "\n");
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
    $cleanup($staging);
}
