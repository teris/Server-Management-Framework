<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

final class ModuleLoader
{
    public function __construct(private readonly string $directory) {}

    public function directory(): string
    {
        return $this->directory;
    }

    public function routes(ProviderRegistry $registry, Auth $auth, ?DatabaseManager $database = null): array
    {
        $routes = [];
        $rootReal = realpath($this->directory);
        if ($rootReal === false) {
            return [];
        }
        foreach (glob($this->directory . '/*/module.json') ?: [] as $file) {
            // Skip scaffold / private templates (e.g. Modules/_template).
            if (str_starts_with(basename(dirname($file)), '_')) {
                continue;
            }
            $directory = dirname($file);
            if (!ExtensionManifest::contained($rootReal, $directory)) {
                continue;
            }
            try {
                $manifest = ExtensionManifest::load($directory);
            } catch (\Throwable) {
                continue;
            }
            $id = $manifest['id'];
            if (isset($manifest['activation_key'])) {
                if ($database === null) {
                    continue;
                }
                if (!ExtensionRegistry::isEnabled($database, $manifest)) {
                    continue;
                }
            }
            $provider = isset($manifest['provider']) ? $registry->get($manifest['provider']) : null;
            if (!$auth->allows($manifest['permission'])
                || (isset($manifest['provider']) && $provider === null)) {
                continue;
            }
            $routesFile = $directory . '/routes.php';
            if (!is_file($routesFile) || !ExtensionManifest::contained($directory, $routesFile)) {
                continue;
            }
            $route = require $routesFile;
            if (!is_array($route)) {
                continue;
            }
            $routes[$id] = array_merge($manifest, $route, [
                'provider_instance' => $provider,
                'directory' => $directory,
                'language_module' => basename($directory),
            ]);
        }
        return $routes;
    }
}
