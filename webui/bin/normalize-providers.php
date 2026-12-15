<?php
declare(strict_types=1);

/**
 * One-shot migration: rewrite providers.json to the instances form.
 * Usage: php normalize-providers.php /path/to/providers.json
 */
$autoload = dirname(__DIR__, 2) . '/sdk/php/autoload.php';
require $autoload;

use Smf\Sdk\Config\ConfigLoader;

$path = $argv[1] ?? '';
if ($path === '' || !is_file($path)) {
    fwrite(STDERR, "Usage: php normalize-providers.php /path/to/providers.json\n");
    exit(1);
}
$raw = file_get_contents($path);
if ($raw === false) {
    fwrite(STDERR, "Cannot read $path\n");
    exit(1);
}
$backup = $path . '.bak-' . gmdate('Ymd\THis');
if (!copy($path, $backup)) {
    fwrite(STDERR, "Cannot write backup $backup\n");
    exit(1);
}
$document = ConfigLoader::normalize(ConfigLoader::parse($raw));
// Keep empty auth maps as objects in JSON.
foreach ($document['providers'] as &$wrapper) {
    if (!is_array($wrapper['instances'] ?? null)) {
        continue;
    }
    foreach ($wrapper['instances'] as &$entry) {
        $entry['auth'] = (object) ($entry['auth'] ?? []);
        if (isset($entry['tls']) && is_array($entry['tls'])) {
            $entry['tls'] = (object) $entry['tls'];
        }
    }
    unset($entry);
    $wrapper['instances'] = (object) $wrapper['instances'];
    $wrapper = (object) $wrapper;
}
unset($wrapper);
$document['providers'] = (object) $document['providers'];
$formatted = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
ConfigLoader::enabled(ConfigLoader::parse($formatted));
if (file_put_contents($path, $formatted) !== strlen($formatted)) {
    fwrite(STDERR, "Cannot write $path\n");
    exit(1);
}
fwrite(STDOUT, "Normalized $path (backup $backup)\n");
