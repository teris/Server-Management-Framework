<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** Confirmed Docker image/volume/network mutations (N11). */
final class DockerAssetActions
{
    private const ACTIONS = [
        'pull_image', 'delete_image',
        'create_volume', 'delete_volume',
        'create_network', 'delete_network',
    ];

    public static function show(
        ProviderRegistry $registry,
        Auth $auth,
        DatabaseManager $database,
        string $instanceId
    ): void {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        if (!is_string($action) || !in_array($action, self::ACTIONS, true)) {
            throw new RuntimeException('action_forbidden');
        }
        $provider = DockerResources::provider($registry, $instanceId);
        $fields = [
            'image' => '',
            'tag' => '',
            'name' => '',
            'driver' => 'bridge',
        ];
        $targetId = is_string($_GET['id'] ?? null) ? (string) $_GET['id'] : '';
        $error = null;
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

        if ($isPost) {
            $fields['image'] = View::text('image');
            $fields['tag'] = View::text('tag');
            $fields['name'] = View::text('name');
            $driver = View::text('driver');
            $fields['driver'] = $driver !== '' ? $driver : 'bridge';
            if (View::text('id') !== '') {
                $targetId = View::text('id');
            }
        } else {
            $fields['image'] = is_string($_GET['image'] ?? null) ? trim((string) $_GET['image']) : '';
            $fields['tag'] = is_string($_GET['tag'] ?? null) ? trim((string) $_GET['tag']) : '';
            $fields['name'] = is_string($_GET['name'] ?? null) ? trim((string) $_GET['name']) : '';
            $fields['driver'] = is_string($_GET['driver'] ?? null) && trim((string) $_GET['driver']) !== ''
                ? trim((string) $_GET['driver']) : 'bridge';
        }

        $needsForm = in_array($action, ['pull_image', 'create_volume', 'create_network'], true)
            && (($action === 'pull_image' && $fields['image'] === '')
                || (in_array($action, ['create_volume', 'create_network'], true) && $fields['name'] === ''));

        if ($needsForm && !($isPost && View::text('prepare') === '1')) {
            require dirname(__DIR__, 2) . '/views/docker-asset-form.php';
            return;
        }

        if ($isPost && View::text('prepare') === '1') {
            // Validate then fall through to confirm screen.
            try {
                self::assertFields($action, $fields, $targetId);
            } catch (\Throwable $exception) {
                $error = View::error($exception);
                require dirname(__DIR__, 2) . '/views/docker-asset-form.php';
                return;
            }
        }

        $targetName = match ($action) {
            'pull_image' => $fields['image'] . ($fields['tag'] !== '' ? ':' . $fields['tag'] : ''),
            'create_volume', 'create_network' => $fields['name'],
            default => $targetId,
        };
        if ($targetName === '') {
            throw new RuntimeException('resource_target_invalid');
        }
        self::assertFields($action, $fields, $targetId);

        if ($isPost && View::text('prepare') !== '1' && View::text('intent_token') !== '') {
            try {
                ActionPolicy::write($auth);
                $intent = $_SESSION['docker_asset_action'] ?? null;
                if (!$intent || !hash_equals($intent['token'], View::text('intent_token'))
                    || $intent['action'] !== $action || $intent['actor'] !== $auth->username()
                    || $intent['instance'] !== $instanceId || time() - $intent['created'] > 600) {
                    throw new RuntimeException('draft_expired');
                }
                if (str_starts_with($action, 'delete_') && !hash_equals((string) $intent['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                $fields = is_array($intent['fields'] ?? null) ? $intent['fields'] + $fields : $fields;
                $targetId = is_string($intent['id'] ?? null) && $intent['id'] !== '' ? (string) $intent['id'] : $targetId;
                $targetName = (string) $intent['name'];
                unset($_SESSION['docker_asset_action']);
                $response = match ($action) {
                    'pull_image' => self::pull($provider, $fields),
                    'delete_image' => $provider->deleteImages($targetId),
                    'create_volume' => $provider->createVolumes(['Name' => $fields['name']]),
                    'delete_volume' => $provider->deleteVolumes($targetId),
                    'create_network' => $provider->createNetworks([
                        'Name' => $fields['name'],
                        'Driver' => preg_match('/^[a-z0-9][a-z0-9_.-]{0,31}$/Di', $fields['driver']) ? $fields['driver'] : 'bridge',
                    ]),
                    'delete_network' => $provider->deleteNetworks($targetId),
                };
                $success = $response->jsonSerialize()['success'];
                $database->record(
                    $auth->username(),
                    ConfigLoader::runtimeKey('docker', $instanceId),
                    $action,
                    $targetName,
                    $success
                );
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                ReadCache::clear();
                $tab = match ($action) {
                    'pull_image', 'delete_image' => 'images',
                    'create_volume', 'delete_volume' => 'volumes',
                    default => 'networks',
                };
                header('Location: ' . View::url('docker', ['instance' => $instanceId, 'view' => $tab]), true, 303);
                return;
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }

        $intent = [
            'token' => bin2hex(random_bytes(24)),
            'created' => time(),
            'actor' => $auth->username(),
            'action' => $action,
            'instance' => $instanceId,
            'name' => $targetName,
            'fields' => $fields,
            'id' => $targetId,
        ];
        $_SESSION['docker_asset_action'] = $intent;
        $providerId = 'docker';
        $target = ['name' => $targetName, 'id' => $targetId !== '' ? $targetId : $targetName];
        require dirname(__DIR__, 2) . '/views/confirm-action.php';
    }

    /** @param array{image:string,tag:string,name:string,driver:string} $fields */
    private static function assertFields(string $action, array $fields, string $targetId): void
    {
        if ($action === 'pull_image') {
            if (!preg_match('/^[a-z0-9][a-z0-9._\\/-]{0,200}$/Di', $fields['image'])) {
                throw new RuntimeException('validation_failed');
            }
            if ($fields['tag'] !== '' && !preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]{0,63}$/D', $fields['tag'])) {
                throw new RuntimeException('validation_failed');
            }
            return;
        }
        if (in_array($action, ['create_volume', 'create_network'], true)) {
            if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,127}$/D', $fields['name'])) {
                throw new RuntimeException('validation_failed');
            }
            return;
        }
        if ($targetId === '' || strlen($targetId) > 256) {
            throw new RuntimeException('resource_target_invalid');
        }
    }

    /** @param array{image:string,tag:string,name:string,driver:string} $fields */
    private static function pull(\Smf\Sdk\Providers\Provider $provider, array $fields): \Smf\Sdk\Contracts\ResponseInterface
    {
        $query = ['fromImage' => $fields['image']];
        if ($fields['tag'] !== '') {
            $query['tag'] = $fields['tag'];
        }
        return $provider->pullImage($query);
    }
}
