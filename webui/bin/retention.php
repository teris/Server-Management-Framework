<?php
declare(strict_types=1);

/**
 * Run data retention once (force). Usage: php webui/bin/retention.php
 */

use Smf\WebUi\Core\{DatabaseManager, DataRetention};

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);
$project = dirname(__DIR__, 2);
$state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
try {
    $database = DatabaseManager::fromEnvironment($state);
    $database->migrate($project);
    $result = DataRetention::tick($database, true);
    fwrite(STDOUT, json_encode([
        'ok' => true,
        'retention' => $result,
        'windows' => DataRetention::status($database),
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
} catch (Throwable) {
    fwrite(STDERR, "Retention failed; check configuration and database.\n");
    exit(1);
}
