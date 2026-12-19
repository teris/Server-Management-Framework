<?php
declare(strict_types=1);

/**
 * Restore a backup created by backup-state.php / WebUiStateArchive.
 * Usage: php webui/bin/restore-state.php --archive /path/to/backup.tar --confirm
 */

use Smf\WebUi\Core\WebUiStateArchive;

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
try {
    $result = WebUiStateArchive::restore($project, $archive);
    fwrite(STDOUT, json_encode([
        'ok' => true,
        'restored' => $result['restored'],
        'manifest_created_at' => $result['manifest']['created_at'] ?? null,
        'manifest_webui_version' => $result['manifest']['webui_version'] ?? null,
    ], JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Restore failed: ' . $error->getMessage() . "\n");
    exit(1);
}
