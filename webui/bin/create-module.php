<?php
declare(strict_types=1);

/**
 * Scaffold a WebUI module from Modules/_template.
 * Usage: php webui/bin/create-module.php MODULE_ID [provider_id] ["Label"]
 * Optional: SMF_MODULES_DIR=/path/to/Modules (defaults to webui/src/Modules)
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$id = $argv[1] ?? '';
$provider = $argv[2] ?? '';
$label = $argv[3] ?? '';
if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $id) || str_starts_with($id, '_')) {
    fwrite(STDERR, "Expected module id: lowercase [a-z][a-z0-9_]{0,31}\n");
    exit(1);
}
if ($provider !== '' && !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider)) {
    fwrite(STDERR, "Invalid provider id\n");
    exit(1);
}

$webui = dirname(__DIR__);
$modules = getenv('SMF_MODULES_DIR') ?: ($webui . '/src/Modules');
$modules = rtrim(str_replace('\\', '/', $modules), '/');
$template = is_dir($modules . '/_template') ? ($modules . '/_template') : ($webui . '/src/Modules/_template');
$target = $modules . '/' . $id;
if (!is_dir($template)) {
    fwrite(STDERR, "Missing template at {$template}\n");
    exit(1);
}
if (is_dir($target)) {
    fwrite(STDERR, "Module already exists: {$id}\n");
    exit(1);
}
if (!is_dir($modules) && !mkdir($modules, 0755, true) && !is_dir($modules)) {
    fwrite(STDERR, "Cannot create modules directory: {$modules}\n");
    exit(1);
}

$label = $label !== '' ? $label : ucfirst(str_replace('_', ' ', $id));

$copy = static function (string $from, string $to) use (&$copy): void {
    if (is_dir($from)) {
        if (!is_dir($to) && !mkdir($to, 0755, true) && !is_dir($to)) {
            throw new RuntimeException("Cannot mkdir {$to}");
        }
        foreach (scandir($from) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $copy($from . '/' . $name, $to . '/' . $name);
        }
        return;
    }
    $directory = dirname($to);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException("Cannot mkdir {$directory}");
    }
    if (!copy($from, $to)) {
        throw new RuntimeException("Cannot copy {$from} -> {$to}");
    }
};

try {
    $copy($template, $target);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

$replace = static function (string $path) use ($id, $label): void {
    $text = file_get_contents($path);
    if ($text === false) {
        throw new RuntimeException("Cannot read {$path}");
    }
    if (file_put_contents($path, str_replace(['__MODULE_ID__', '__MODULE_LABEL__'], [$id, $label], $text)) === false) {
        throw new RuntimeException("Cannot write {$path}");
    }
};
try {
    foreach ([$target . '/module.json', $target . '/lang/de.xml', $target . '/lang/en.xml'] as $file) {
        $replace($file);
    }
    if ($provider !== '') {
        $manifest = json_decode((string) file_get_contents($target . '/module.json'), true, flags: JSON_THROW_ON_ERROR);
        $manifest['provider'] = $provider;
        file_put_contents(
            $target . '/module.json',
            json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "Created {$target}\n");
fwrite(STDOUT, "Next: edit lang/de.xml + lang/en.xml, controller/view, then enable the provider if needed.\n");
