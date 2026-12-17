<?php
declare(strict_types=1);

use Smf\WebUi\Core\DatabaseManager;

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
    $schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
    fwrite(STDOUT, json_encode([
        'ok' => true,
        'database' => $database->getDriverType(),
        'schema_version' => (int) ($schema['version'] ?? 0),
    ], JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Migration failed: " . $error->getMessage() . "\n");
    exit(1);
}
