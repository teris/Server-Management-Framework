<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

/** Slim home views for OpenGamePanel and LetsEncrypt: tiles + confirmed SDK actions + Raw API. */
final class ProviderHome
{
    private const PROVIDERS = ['opengamepanel', 'letsencrypt'];

    private const ACTIONS = [
        'opengamepanel' => ['start_game_server', 'stop_game_server', 'restart_game_server', 'game_server_status'],
        'letsencrypt' => ['renew_certificate', 'archive_certificate', 'delete_certificate'],
    ];

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = (string) ($route['provider'] ?? '');
        if (!in_array($providerId, self::PROVIDERS, true) || !isset($providers[$providerId]) || !$registry->get($providerId)) {
            throw new RuntimeException('provider_not_found');
        }
        $view = $_GET['view'] ?? 'overview';
        if (!is_string($view)) {
            throw new RuntimeException('not_found');
        }
        if ($view === 'api') {
            ProviderController::show($route, $auth, $catalog, $submitted);
            return;
        }
        if ($view === 'action') {
            self::action($providerId, $registry, $auth, $database);
            return;
        }
        if ($view !== '' && $view !== 'overview') {
            http_response_code(404);
            throw new RuntimeException('not_found');
        }
        $refresh = ($_GET['refresh'] ?? '') === '1';
        $snapshot = self::snapshot($providerId, $registry, $refresh);
        $error = $snapshot['ok'] ? null : 'provider_error';
        $module = $providerId;
        require dirname(__DIR__, 2) . '/views/provider-home.php';
    }

    public static function snapshot(string $providerId, ProviderRegistry $registry, bool $refresh = false): array
    {
        return ReadCache::remember($providerId . ':home', static function () use ($providerId, $registry): array {
            $provider = $registry->get($providerId) ?? throw new RuntimeException('provider_not_found');
            try {
                if ($providerId === 'opengamepanel') {
                    $agents = Inventory::data($provider->listAgents());
                    $rows = is_array($agents['servers'] ?? null) ? $agents['servers'] : (array_is_list($agents) ? $agents : []);
                    $names = [];
                    foreach ($rows as $row) {
                        if (is_string($row) && $row !== '') {
                            $names[] = $row;
                        } elseif (is_array($row)) {
                            $name = (string) ($row['name'] ?? $row['agent_name'] ?? $row['ip'] ?? $row['id'] ?? '');
                            if ($name !== '') {
                                $names[] = $name;
                            }
                        }
                    }
                    return [
                        'ok' => true,
                        'metrics' => [
                            ['label' => 'overview_game_agents', 'value' => count($names)],
                        ],
                        'agents' => array_values(array_unique($names)),
                    ];
                }
                $certificates = Inventory::data($provider->listCertificates());
                $list = $certificates['certificates'] ?? $certificates;
                if (!array_is_list($list)) {
                    throw new RuntimeException('provider_error');
                }
                $jobs = [];
                try {
                    $renewal = Inventory::data($provider->renewalJobs());
                    $jobs = array_is_list($renewal) ? $renewal : (array_is_list($renewal['jobs'] ?? null) ? $renewal['jobs'] : []);
                } catch (\Throwable) {
                    $jobs = [];
                }
                $names = [];
                foreach ($list as $row) {
                    if (is_string($row) && $row !== '') {
                        $names[] = $row;
                    } elseif (is_array($row)) {
                        $name = (string) ($row['name'] ?? $row['certificateId'] ?? $row['id'] ?? '');
                        if ($name !== '') {
                            $names[] = $name;
                        }
                    }
                }
                return [
                    'ok' => true,
                    'metrics' => [
                        ['label' => 'overview_certificates', 'value' => count($list)],
                        ['label' => 'home_renewal_jobs', 'value' => count($jobs)],
                    ],
                    'certificates' => array_values(array_unique($names)),
                ];
            } catch (\Throwable) {
                return ['ok' => false, 'metrics' => [], 'agents' => [], 'certificates' => []];
            }
        }, $refresh);
    }

    private static function action(string $providerId, ProviderRegistry $registry, Auth $auth, DatabaseManager $database): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        if (!is_string($action) || !in_array($action, self::ACTIONS[$providerId], true)) {
            throw new RuntimeException('action_forbidden');
        }
        $fields = [];
        foreach (['home_id', 'ip_id', 'server_id', 'name', 'certificateId', 'dryRun'] as $name) {
            $value = $_GET[$name] ?? ($_POST[$name] ?? '');
            if (!is_string($value)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fields[$name] = $value;
        }
        $target = self::actionTarget($providerId, $action, $fields);
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                if ($action === 'game_server_status') {
                    ActionPolicy::confirmation();
                } else {
                    ActionPolicy::write($auth);
                }
                $intent = $_SESSION['provider_home_action'] ?? null;
                if (!$intent || !hash_equals($intent['token'], View::text('intent_token'))
                    || $intent['provider'] !== $providerId || $intent['action'] !== $action
                    || $intent['fields'] !== $fields || $intent['actor'] !== $auth->username()
                    || time() - $intent['created'] > 600) {
                    throw new RuntimeException('draft_expired');
                }
                if ($action === 'delete_certificate' && !hash_equals($target['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                unset($_SESSION['provider_home_action']);
                $provider = $registry->get($providerId) ?? throw new RuntimeException('provider_not_found');
                $response = match ($action) {
                    'start_game_server' => $provider->startGameServer(self::ogpPayload($fields)),
                    'stop_game_server' => $provider->stopGameServer(self::ogpPayload($fields)),
                    'restart_game_server' => $provider->restartGameServer(self::ogpPayload($fields)),
                    'game_server_status' => $provider->gameServerStatus(self::ogpPayload($fields)),
                    'renew_certificate' => $provider->renewCertificate([
                        'certificateId' => $fields['certificateId'] !== '' ? $fields['certificateId'] : $fields['name'],
                        'dryRun' => $fields['dryRun'] === '1',
                    ]),
                    'archive_certificate' => $provider->archiveCertificate($fields['name']),
                    'delete_certificate' => $provider->deleteCertificate($fields['name']),
                };
                $success = $response->jsonSerialize()['success'];
                $database->record($auth->username(), $providerId, $action, $target['name'], $success);
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                ReadCache::clear();
                header('Location: ' . View::url($providerId), true, 303);
                return;
            } catch (\Throwable $exception) {
                if (in_array($exception->getMessage(), ['csrf_failed', 'action_forbidden'], true)) {
                    throw $exception;
                }
                $error = View::error($exception);
            }
        }
        $intent = [
            'token' => bin2hex(random_bytes(24)),
            'created' => time(),
            'actor' => $auth->username(),
            'provider' => $providerId,
            'action' => $action,
            'fields' => $fields,
            'name' => $target['name'],
        ];
        $_SESSION['provider_home_action'] = $intent;
        $deleteLike = $action === 'delete_certificate';
        $readOnlyAction = $action === 'game_server_status';
        require dirname(__DIR__, 2) . '/views/provider-home-confirm.php';
    }

    private static function ogpPayload(array $fields): array
    {
        $payload = [];
        foreach (['home_id', 'ip_id', 'server_id'] as $key) {
            if ($fields[$key] !== '') {
                $payload[$key] = $fields[$key];
            }
        }
        if ($payload === []) {
            throw new RuntimeException('resource_target_invalid');
        }
        return $payload;
    }

    private static function actionTarget(string $providerId, string $action, array $fields): array
    {
        if ($providerId === 'opengamepanel') {
            $id = $fields['home_id'] !== '' ? $fields['home_id'] : ($fields['server_id'] !== '' ? $fields['server_id'] : $fields['ip_id']);
            if ($id === '') {
                throw new RuntimeException('resource_target_invalid');
            }
            return ['id' => $id, 'name' => $id];
        }
        $name = $fields['name'] !== '' ? $fields['name'] : $fields['certificateId'];
        if ($name === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,253}$/D', $name)) {
            throw new RuntimeException('resource_target_invalid');
        }
        return ['id' => $name, 'name' => $name];
    }
}
