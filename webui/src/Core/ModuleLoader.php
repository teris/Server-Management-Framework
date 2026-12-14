<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

final class ModuleLoader
{
    public function __construct(private readonly string $directory) {}

    public function routes(ProviderRegistry $registry, Auth $auth, ?DatabaseManager $database = null): array
    {
        $routes = [];
        foreach (glob($this->directory . '/*/module.json') ?: [] as $file) {
            // Skip scaffold / private templates (e.g. Modules/_template).
            if (str_starts_with(basename(dirname($file)), '_')) {
                continue;
            }
            $manifest = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $id = $manifest['id'];
            if(isset($manifest['activation_key']) && ($database===null || $database->setting($manifest['activation_key'],false)!==true)) continue;
            $provider = isset($manifest['provider']) ? $registry->get($manifest['provider']) : null;
            if (!$auth->allows($manifest['permission'])
                || (isset($manifest['provider']) && $provider === null)) {
                continue;
            }
            $directory = dirname($file);
            $route = require $directory . '/routes.php';
            $routes[$id] = array_merge($manifest, $route, [
                'provider_instance' => $provider, 'directory' => $directory, 'language_module' => basename($directory),
            ]);
        }
        return $routes;
    }
}
