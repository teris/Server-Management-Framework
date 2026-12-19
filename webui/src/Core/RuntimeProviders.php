<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Authenticated provider runtime (registry, modules, inventory) loaded once per request. */
final class RuntimeProviders
{
    /**
     * @return array{registry: \Smf\Sdk\Registry\ProviderRegistry, modules: array, providers: array, configErrors: array, inventory: Inventory, overview: DashboardOverview, revision: string}
     */
    public static function load(ConfigManager $config, string $modulesPath, Auth $auth, DatabaseManager $database, string $stateDir): array
    {
        [$registry, $configErrors] = $config->registry();
        $modules = (new ModuleLoader($modulesPath))->routes($registry, $auth, $database);
        $providers = array_filter($modules, static fn (array $module): bool => isset($module['provider']));
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($stateDir, $revision);
        $inventory = new Inventory($registry, $revision);
        return [
            'registry' => $registry,
            'modules' => $modules,
            'providers' => $providers,
            'configErrors' => $configErrors,
            'inventory' => $inventory,
            'overview' => new DashboardOverview($registry, $inventory),
            'revision' => $revision,
        ];
    }
}
