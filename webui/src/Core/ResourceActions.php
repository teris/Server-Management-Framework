<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class ResourceActions
{
    public static function find(string $provider, array $parameters, Inventory $inventory, bool $refresh = false): array
    {
        if ($refresh) {
            ReadCache::clear();
        }
        if ($provider === 'proxmox') {
            $runtime = is_string($parameters['runtime_key'] ?? null) && $parameters['runtime_key'] !== ''
                ? $parameters['runtime_key'] : 'proxmox';
            foreach ($inventory->snapshot($runtime, $refresh)['guests'] ?? [] as $row) {
                if ($row['id'] === ($parameters['id'] ?? '') && $row['node'] === ($parameters['node'] ?? '')
                    && $row['type'] === ($parameters['kind'] ?? '')) {
                    return $row;
                }
            }
        } elseif ($provider === 'portainer') {
            $environment = (string) ($parameters['environment'] ?? '');
            $runtime = is_string($parameters['runtime_key'] ?? null) && $parameters['runtime_key'] !== ''
                ? $parameters['runtime_key'] : 'portainer';
            $inventory->metadata($runtime, $environment);
            foreach ($inventory->containers($environment, $runtime) as $row) {
                if ($row['id'] === ($parameters['id'] ?? '')) {
                    return $row;
                }
            }
        } elseif ($provider === 'docker') {
            $runtime = is_string($parameters['runtime_key'] ?? null) && $parameters['runtime_key'] !== ''
                ? $parameters['runtime_key'] : 'docker';
            foreach ($inventory->containers('', $runtime) as $row) {
                if ($row['id'] === ($parameters['id'] ?? '')) {
                    return $row;
                }
            }
        }
        throw new RuntimeException('resource_target_invalid');
    }

    public static function show(string $providerId, ProviderRegistry $registry, Inventory $inventory, Auth $auth, DatabaseManager $database): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        $allowed = ['start', 'shutdown', 'reboot', 'delete', 'pause', 'unpause'];
        if (!is_string($action) || !in_array($action, $allowed, true)) {
            throw new RuntimeException('action_forbidden');
        }
        if (in_array($action, ['pause', 'unpause'], true) && $providerId !== 'docker') {
            throw new RuntimeException('action_forbidden');
        }
        $parameters = [];
        foreach (['id', 'node', 'kind', 'environment', 'instance'] as $name) {
            $value = $_GET[$name] ?? '';
            if (!is_string($value)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $parameters[$name] = $value;
        }
        $instanceId = $parameters['instance'] !== '' ? $parameters['instance'] : 'default';
        $parameters['runtime_key'] = ConfigLoader::runtimeKey($providerId, $instanceId);
        if ($providerId === 'docker' && $parameters['environment'] !== '') {
            throw new RuntimeException('resource_target_invalid');
        }
        if ($providerId === 'portainer' && $parameters['environment'] === '') {
            throw new RuntimeException('resource_target_invalid');
        }
        $target = self::find($providerId, $parameters, $inventory, true);
        $running = $target['status'] === 'running';
        $paused = $target['status'] === 'paused';
        if (($action === 'start' && ($running || $paused))
            || (in_array($action, ['shutdown', 'reboot'], true) && !$running && !$paused)
            || ($action === 'delete' && ($running || $paused))
            || ($action === 'pause' && !$running)
            || ($action === 'unpause' && !$paused)) {
            throw new RuntimeException('action_state_unavailable');
        }
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                ActionPolicy::write($auth);
                $intent = $_SESSION['resource_action'] ?? null;
                if (!$intent || !hash_equals($intent['token'], View::text('intent_token'))
                    || $intent['provider'] !== $providerId || $intent['parameters'] !== $parameters
                    || $intent['action'] !== $action || $intent['actor'] !== $auth->username()
                    || $intent['name'] !== $target['name'] || time() - $intent['created'] > 600) {
                    throw new RuntimeException('draft_expired');
                }
                if ($action === 'delete' && !hash_equals($target['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                unset($_SESSION['resource_action']);
                $provider = $registry->get($providerId, $instanceId) ?? throw new RuntimeException('provider_not_found');
                if ($providerId === 'proxmox') {
                    if ($target['template']) {
                        throw new RuntimeException('action_forbidden');
                    }
                    $method = $action . ($target['type'] === 'qemu' ? 'Qemu' : 'Lxc');
                    $response = $provider->{$method}($target['node'], $target['id']);
                } else {
                    $method = match ($action) {
                        'start' => 'startContainer',
                        'shutdown' => 'stopContainer',
                        'reboot' => 'restartContainer',
                        'delete' => 'deleteContainers',
                        'pause' => 'pauseContainer',
                        'unpause' => 'unpauseContainer',
                    };
                    $response = $providerId === 'docker'
                        ? $provider->{$method}($target['id'])
                        : $provider->{$method}($parameters['environment'], $target['id']);
                }
                $success = $response->jsonSerialize()['success'];
                $database->record($auth->username(), $parameters['runtime_key'], $action, $target['name'], $success);
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                unset($_SESSION['inventory']);
                ReadCache::clear();
                WizardExperience::complete($providerId, 'action', $parameters, $auth, $inventory);
                $redirect = ['instance' => $instanceId];
                if ($providerId === 'portainer') {
                    $redirect['environment'] = $parameters['environment'];
                }
                header('Location: ' . View::url($providerId, $redirect), true, 303);
                return;
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }
        $intent = [
            'token' => bin2hex(random_bytes(24)), 'created' => time(), 'actor' => $auth->username(),
            'provider' => $providerId, 'parameters' => $parameters, 'action' => $action, 'name' => $target['name'],
        ];
        $_SESSION['resource_action'] = $intent;
        require dirname(__DIR__, 2) . '/views/confirm-action.php';
    }
}
