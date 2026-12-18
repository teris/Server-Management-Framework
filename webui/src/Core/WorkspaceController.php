<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class WorkspaceController
{
    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = $route['provider'];
        if (!isset($providers[$providerId]) || !$registry->get($providerId)) throw new RuntimeException('provider_not_found');
        $instanceContext = $route['instance_context'] ?? InstanceContext::resolve($providerId, $registry);
        $instanceId = (string) ($instanceContext['instance'] ?? '');
        if ($instanceId === '' || $registry->get($providerId, $instanceId) === null) {
            throw new RuntimeException('provider_not_found');
        }
        $runtimeKey = ConfigLoader::runtimeKey($providerId, $instanceId);
        $view = $_GET['view'] ?? '';
        if ($view === 'api') {
            ProviderController::show($route, $auth, $catalog, $submitted);
            return;
        }
        if ($view === 'create') {
            ResourceWizard::show($providerId, $registry, $inventory, $auth, $database);
            return;
        }
        if ($view === 'action') {
            ResourceActions::show($providerId, $registry, $inventory, $auth, $database);
            return;
        }
        if ($providerId === 'docker' && $view === 'asset') {
            DockerAssetActions::show($registry, $auth, $database, $instanceId);
            return;
        }
        $snapshot = $inventory->snapshot($runtimeKey, ($_GET['refresh'] ?? '') === '1');
        if ($providerId === 'proxmox' && $view === 'templates') {
            $snapshot['guests'] = array_values(array_filter($snapshot['guests'] ?? [], static fn ($row) => !empty($row['template'])));
            $snapshot['running'] = 0;
        }
        $containers = $stacks = [];
        $dockerImages = $dockerVolumes = $dockerNetworks = [];
        $environment = '';
        $error = null;
        $detail = null;
        $logs = null;
        if ($providerId === 'docker' && $snapshot['ok']) {
            $containers = $snapshot['containers'] ?? [];
            if (in_array($view, ['images', 'volumes', 'networks'], true) || $view === '' || $view === 'overview') {
                try {
                    $assets = DockerResources::inventory($registry, $instanceId, ($_GET['refresh'] ?? '') === '1');
                    $dockerImages = $assets['images'] ?? [];
                    $dockerVolumes = $assets['volumes'] ?? [];
                    $dockerNetworks = $assets['networks'] ?? [];
                    $snapshot['image_count'] = (int) ($assets['image_count'] ?? $snapshot['image_count'] ?? 0);
                    $snapshot['volume_count'] = (int) ($assets['volume_count'] ?? $snapshot['volume_count'] ?? 0);
                    $snapshot['network_count'] = (int) ($assets['network_count'] ?? $snapshot['network_count'] ?? 0);
                } catch (\Throwable $exception) {
                    $error = View::error($exception);
                }
            }
        }
        if ($providerId === 'portainer' && $snapshot['ok']) {
            $environment = $_GET['environment'] ?? '';
            if (!is_string($environment)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $preferences = UiState::preferences($database, $auth->username());
            $known = array_column(array_filter(
                $snapshot['environments'] ?? [],
                static fn (array $row): bool => $row['docker'] && $row['status'] !== 'offline'
            ), 'id');
            if ($environment !== '') {
                if (!in_array($environment, $known, true) && !in_array($environment, array_column($snapshot['environments'] ?? [], 'id'), true)) {
                    throw new RuntimeException('resource_target_invalid');
                }
                if (($preferences['portainer_environment'] ?? '') !== $environment) {
                    UiState::savePreferences($database, $auth->username(), ['portainer_environment' => $environment]);
                }
            } else {
                $saved = (string) ($preferences['portainer_environment'] ?? '');
                if ($saved !== '' && in_array($saved, $known, true)) {
                    $environment = $saved;
                } else {
                    foreach ($snapshot['environments'] as $row) {
                        if ($row['docker'] && $row['status'] !== 'offline') {
                            $environment = $row['id'];
                            break;
                        }
                    }
                }
            }
            if ($environment !== '') {
                try {
                    $inventory->metadata('portainer', $environment);
                    $containers = $inventory->containers($environment, $runtimeKey);
                    $stacks = $inventory->stacks($environment);
                    if (in_array($view, ['images', 'volumes', 'networks'], true) || $view === '' || $view === 'overview') {
                        $assets = DockerResources::portainerInventory($registry, $instanceId, $environment, ($_GET['refresh'] ?? '') === '1');
                        $dockerImages = $assets['images'] ?? [];
                        $dockerVolumes = $assets['volumes'] ?? [];
                        $dockerNetworks = $assets['networks'] ?? [];
                        $snapshot['image_count'] = (int) ($assets['image_count'] ?? 0);
                        $snapshot['volume_count'] = (int) ($assets['volume_count'] ?? 0);
                        $snapshot['network_count'] = (int) ($assets['network_count'] ?? 0);
                    }
                } catch (\Throwable $exception) {
                    $error = View::error($exception);
                }
            }
        }
        $crossLinkPeer = null;
        if (in_array($providerId, ['docker', 'portainer'], true)) {
            $peer = $providerId === 'docker' ? 'portainer' : 'docker';
            if ($registry->get($peer) !== null) {
                $crossLinkPeer = $peer;
            }
        }
        if ($view === 'detail') {
            $parameters = [];
            foreach (['id', 'node', 'kind'] as $name) {
                $parameters[$name] = is_string($_GET[$name] ?? '') ? ($_GET[$name] ?? '') : '';
            }
            $parameters['environment'] = $environment;
            $parameters['runtime_key'] = $runtimeKey;
            $parameters['instance'] = $instanceId;
            $detail = ResourceActions::find($providerId, $parameters, $inventory);
            if (in_array($providerId, ['docker', 'portainer'], true)) {
                try {
                    $provider = $registry->get($providerId, $instanceId) ?? throw new RuntimeException('provider_not_found');
                    $logs = ContainerWorkspace::logs($provider, $detail['id'], $providerId === 'docker' ? '' : $environment);
                } catch (\Throwable $exception) {
                    $logs = '';
                    $error = $error ?? View::error($exception);
                }
            }
        }
        require $route['directory'] . '/view.php';
    }
}
