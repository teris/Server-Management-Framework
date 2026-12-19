<?php
declare(strict_types=1);

/**
 * Backup WebUI config + state for restore on the same host profile.
 * Creates a redacted providers.json sidecar (secrets masked) for safe inspection.
 * Usage: php webui/bin/backup-state.php [--output /path/to/backup.tar]
 */

use Smf\WebUi\Core\WebUiStateArchive;

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);

$project = dirname(__DIR__, 2);
$output = null;
foreach ($argv as $i => $arg) {
    if ($arg === '--output' && isset($argv[$i + 1])) {
        $output = $argv[$i + 1];
    }
}

try {
    $result = WebUiStateArchive::create($project, $output);
    fwrite(STDOUT, json_encode([
        'ok' => true,
        'archive' => $result['archive'],
        'files' => $result['files'],
        'bytes' => $result['bytes'],
    ], JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Backup failed: ' . $error->getMessage() . "\n");
    exit(1);
}
