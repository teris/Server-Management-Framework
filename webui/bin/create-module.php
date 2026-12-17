<?php
declare(strict_types=1);

/**
 * Scaffold a WebUI module from Modules/_template.
 *
 * Usage:
 *   php webui/bin/create-module.php MODULE_ID [provider_id] ["Label"]
 *   php webui/bin/create-module.php --help
 *
 * Optional: SMF_MODULES_DIR=/path/to/Modules (defaults to webui/src/Modules)
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$help = static function (): void {
    fwrite(STDOUT, <<<'HELP'
SMF WebUI module scaffold

Usage:
  php webui/bin/create-module.php MODULE_ID [provider_id] ["Label"]
  php webui/bin/create-module.php --help

Arguments:
  MODULE_ID     lowercase [a-z][a-z0-9_]{0,31} (folder name under Modules/)
  provider_id   optional SDK provider key (adds "provider" to module.json)
  Label         optional display name (defaults to title-cased id)

Environment:
  SMF_MODULES_DIR   override Modules directory (tests / custom layouts)

After create:
  1. Edit lang/de.xml + lang/en.xml (module_title, module_description, UI keys)
  2. Implement controller.php / view.php — writes need CSRF + confirm + ActionPolicy
  3. If provider-bound: enable the provider in config/providers.json
  4. Optional N12 extension: activation_key "module:<id>", capabilities, hooks
  5. Docs: keep DE/EN in sync; see docs/de|en/module-architecture.html and getting-started.html

Template: webui/src/Modules/_template/ (ignored by ModuleLoader via leading _)

HELP);
};

if (in_array($argv[1] ?? '', ['-h', '--help', 'help'], true)) {
    $help();
    exit(0);
}

$id = $argv[1] ?? '';
$provider = $argv[2] ?? '';
$label = $argv[3] ?? '';
if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $id) || str_starts_with($id, '_')) {
    fwrite(STDERR, "Expected module id: lowercase [a-z][a-z0-9_]{0,31}\n");
    fwrite(STDERR, "Try: php webui/bin/create-module.php --help\n");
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
    foreach ([$target . '/module.json', $target . '/lang/de.xml', $target . '/lang/en.xml', $target . '/README.md'] as $file) {
        if (is_file($file)) {
            $replace($file);
        }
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
fwrite(STDOUT, "Next steps:\n");
fwrite(STDOUT, "  1) lang/de.xml + lang/en.xml – titles and UI strings\n");
fwrite(STDOUT, "  2) controller.php / view.php – POST needs Csrf::field(), confirm checkbox, ActionPolicy::write()\n");
if ($provider !== '') {
    fwrite(STDOUT, "  3) Enable provider \"{$provider}\" in config/providers.json\n");
} else {
    fwrite(STDOUT, "  3) Wire routes; optional provider key in module.json\n");
}
fwrite(STDOUT, "  4) Docs DE/EN if you add public behaviour – see getting-started.html\n");
