<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class WorkspaceController
{
    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = $route['provider'];
        if (!isset($providers[$providerId]) || !$registry->get($providerId)) throw new RuntimeException('provider_not_found');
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
        $snapshot = $inventory->snapshot($providerId, ($_GET['refresh'] ?? '') === '1');
        if($providerId==='proxmox'&&$view==='templates'){$snapshot['guests']=array_values(array_filter($snapshot['guests']??[],static fn($row)=>!empty($row['template'])));$snapshot['running']=0;}
        $containers = $stacks = [];
        $environment = '';
        $error = null;
        $detail = null;
        if ($providerId === 'portainer' && $snapshot['ok']) {
            $environment = $_GET['environment'] ?? '';
            if (!is_string($environment)) {
                throw new RuntimeException('resource_target_invalid');
            }
            if ($environment === '') {
                foreach ($snapshot['environments'] as $row) {
                    if ($row['docker'] && $row['status'] !== 'offline') {
                        $environment = $row['id'];
                        break;
                    }
                }
            }
            if ($environment !== '') {
                try {
                    $inventory->metadata('portainer', $environment);
                    $containers = $inventory->containers($environment);
                    $stacks = $inventory->stacks($environment);
                } catch (\Throwable $exception) {
                    $error = View::error($exception);
                }
            }
        }
        if ($view === 'detail') {
            $parameters = [];
            foreach (['id', 'node', 'kind'] as $name) {
                $parameters[$name] = is_string($_GET[$name] ?? '') ? ($_GET[$name] ?? '') : '';
            }
            $parameters['environment'] = $environment;
            $detail = ResourceActions::find($providerId, $parameters, $inventory);
        }
        require $route['directory'] . '/view.php';
    }
}
