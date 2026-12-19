<?php
declare(strict_types=1);

/**
 * Scaffold a WebUI module from Modules/_template.
 *
 * Usage:
 *   php webui/bin/create-module.php MODULE_ID [provider_id] ["Label"]
 *   php webui/bin/create-module.php --check-parity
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
  php webui/bin/create-module.php --check-parity [--providers path/to/providers.json]
  php webui/bin/create-module.php --help

Arguments:
  MODULE_ID     lowercase [a-z][a-z0-9_]{1,31} (folder name under Modules/)
  provider_id   optional SDK provider key (adds "provider" to module.json)
  Label         optional display name (defaults to title-cased id)

Flags:
  --check-parity   Compare enabled providers (providers.example.json or --providers)
                   against Modules/*/module.json with a "provider" field. Exit 1 on gaps.

Environment:
  SMF_MODULES_DIR   override Modules directory (tests / custom layouts)

After create:
  1. Edit lang/de.xml + lang/en.xml (module_title, module_description, UI keys)
  2. Implement controller.php / view.php — writes need CSRF + confirm + ActionPolicy
     (template already includes Csrf::field() / ActionPolicy::write() boilerplate)
  3. If provider-bound: enable the provider in config/providers.json
  4. Optional N12 extension: activation_key "module:<id>", capabilities, hooks
     (settings_panel, api_route under api/v1/ext/<id>/… — no remote download)
  5. Docs snippet: copy a short DE/EN note into docs/de|en/module-architecture.html
     (or provider docs) in the same change

Template: webui/src/Modules/_template/ (ignored by ModuleLoader via leading _)

HELP);
};

$webui = dirname(__DIR__);
$project = dirname($webui);
$modules = getenv('SMF_MODULES_DIR') ?: ($webui . '/src/Modules');
$modules = rtrim(str_replace('\\', '/', $modules), '/');

if (in_array($argv[1] ?? '', ['-h', '--help', 'help'], true)) {
    $help();
    exit(0);
}

if (($argv[1] ?? '') === '--check-parity') {
    $providersPath = $project . '/config/providers.example.json';
    foreach ($argv as $i => $arg) {
        if ($arg === '--providers' && isset($argv[$i + 1])) {
            $providersPath = $argv[$i + 1];
        }
    }
    if (!is_file($providersPath)) {
        fwrite(STDERR, "providers file missing: {$providersPath}\n");
        exit(1);
    }
    $config = json_decode((string) file_get_contents($providersPath), true);
    if (!is_array($config)) {
        fwrite(STDERR, "invalid providers JSON\n");
        exit(1);
    }
    $enabled = [];
    $providers = $config['providers'] ?? $config;
    if (!is_array($providers)) {
        fwrite(STDERR, "providers root missing\n");
        exit(1);
    }
    foreach ($providers as $id => $row) {
        if (!is_string($id) || !is_array($row)) {
            continue;
        }
        $instances = $row['instances'] ?? null;
        if (is_array($instances)) {
            foreach ($instances as $instance) {
                if (is_array($instance) && ($instance['enabled'] ?? false) === true) {
                    $enabled[$id] = true;
                    break;
                }
            }
        } elseif (($row['enabled'] ?? false) === true) {
            $enabled[$id] = true;
        }
    }
    $moduleProviders = [];
    foreach (glob($modules . '/*/module.json') ?: [] as $file) {
        if (str_starts_with(basename(dirname($file)), '_')) {
            continue;
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        if (!is_array($manifest)) {
            continue;
        }
        $provider = $manifest['provider'] ?? null;
        if (is_string($provider) && $provider !== '') {
            $moduleProviders[$provider] = basename(dirname($file));
        }
    }
    $missing = [];
    foreach (array_keys($enabled) as $providerId) {
        if (!isset($moduleProviders[$providerId])) {
            $missing[] = $providerId;
        }
    }
    $orphan = [];
    foreach ($moduleProviders as $providerId => $folder) {
        if (!isset($enabled[$providerId]) && !isset($providers[$providerId])) {
            $orphan[] = "{$folder}→{$providerId}";
        }
    }
    fwrite(STDOUT, 'enabled_providers=' . count($enabled) . ' module_bindings=' . count($moduleProviders) . "\n");
    if ($missing !== []) {
        fwrite(STDERR, 'missing_modules_for_enabled: ' . implode(',', $missing) . "\n");
    }
    if ($orphan !== []) {
        fwrite(STDOUT, 'unmatched_module_providers: ' . implode(',', $orphan) . "\n");
    }
    if ($missing !== []) {
        exit(1);
    }
    fwrite(STDOUT, "check-parity: ok\n");
    exit(0);
}

$id = $argv[1] ?? '';
$provider = $argv[2] ?? '';
$label = $argv[3] ?? '';
if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/D', $id) || str_starts_with($id, '_')) {
    fwrite(STDERR, "Expected module id: lowercase [a-z][a-z0-9_]{1,31}\n");
    fwrite(STDERR, "Try: php webui/bin/create-module.php --help\n");
    exit(1);
}
if ($provider !== '' && !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider)) {
    fwrite(STDERR, "Invalid provider id\n");
    exit(1);
}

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
fwrite(STDOUT, "  1) lang/de.xml + lang/en.xml – titles and UI strings (stubs already present)\n");
fwrite(STDOUT, "  2) controller.php / view.php – POST: Csrf::field(), confirm checkbox, ActionPolicy::write()\n");
if ($provider !== '') {
    fwrite(STDOUT, "  3) Enable provider \"{$provider}\" in config/providers.json\n");
} else {
    fwrite(STDOUT, "  3) Wire routes; optional provider key in module.json\n");
}
fwrite(STDOUT, "  4) Docs DE/EN snippet in docs/de|en/module-architecture.html (same change)\n");
fwrite(STDOUT, "  5) Optional: php webui/bin/create-module.php --check-parity\n");
