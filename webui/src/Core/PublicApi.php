<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\SdkVersion;
use Throwable;

/**
 * Versioned JSON Public API (`?route=api/v1/...` or `?route=api&path=v1/...`).
 * Auth: session cookie OR Authorization: Bearer smf_… . CSRF not required for Bearer.
 */
final class PublicApi
{
    public static function isApiRoute(string $routeId): bool
    {
        return $routeId === 'api' || str_starts_with($routeId, 'api/');
    }

    public static function path(string $routeId): string
    {
        if (str_starts_with($routeId, 'api/')) {
            return trim(substr($routeId, 4), '/');
        }
        $path = $_GET['path'] ?? '';
        return is_string($path) ? trim($path, '/') : '';
    }

    /**
     * @param array<string,mixed>|null $apiToken null when session auth
     */
    public static function dispatch(
        string $path,
        string $method,
        Auth $auth,
        ?array $apiToken,
        DatabaseManager $database,
        ConfigManager $config,
        string $project,
        string $state,
        bool $sessionCsrfOk
    ): never {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        if ($path === '' || $path === 'v1') {
            JsonApi::ok([
                'api' => 'smf-webui',
                'version' => 'v1',
                'webui_version' => WebUiVersion::VERSION,
                'sdk_version' => SdkVersion::VERSION,
                'auth' => $auth->role() !== null ? ($apiToken !== null ? 'bearer' : 'session') : null,
            ]);
        }

        if (!str_starts_with($path, 'v1/')) {
            JsonApi::fail('api_not_found', 404, 'Unknown API path.');
        }
        $rest = substr($path, 3);
        $parts = $rest === '' ? [] : explode('/', $rest);
        $resource = $parts[0] ?? '';
        $id = $parts[1] ?? null;

        try {
            match ($resource) {
                'health' => self::health($method, $auth, $database, $project),
                'capabilities' => self::capabilities($method),
                'providers' => self::providers($method, $auth, $apiToken, $config),
                'connections' => self::connections($method, $auth, $apiToken, $config, $database, $id, $sessionCsrfOk),
                'actions' => self::actions($method, $auth, $apiToken, $config, $database, $state, $parts, $sessionCsrfOk),
                'problems' => self::problems($method, $auth, $apiToken, $config, $database, $state),
                'devices' => self::devices($method, $auth, $apiToken, $database, $id, $sessionCsrfOk),
                'stream' => self::stream($method, $auth, $apiToken, $database),
                'inventory' => self::inventory($method, $auth, $apiToken, $config, $state),
                'alerts' => self::alerts($method, $auth, $apiToken, $config, $database, $state),
                'activity' => self::activity($method, $auth, $apiToken, $database),
                'events' => self::events($method, $auth, $apiToken, $database),
                'jobs' => self::jobs($method, $auth, $apiToken, $database),
                'notifications' => self::notifications($method, $auth, $apiToken, $database, $sessionCsrfOk),
                'tokens' => self::tokens($method, $auth, $apiToken, $database, $id, $sessionCsrfOk),
                default => JsonApi::fail('api_not_found', 404, 'Unknown API resource.'),
            };
        } catch (Throwable $error) {
            JsonApi::fromThrowable($error);
        }
    }

    private static function requireAuth(Auth $auth): void
    {
        if ($auth->role() === null) {
            JsonApi::fail('login_required', 401);
        }
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function requireScope(Auth $auth, ?array $apiToken, string $scope): void
    {
        self::requireAuth($auth);
        if ($apiToken === null) {
            // Session: map scopes to existing permissions.
            $ok = match ($scope) {
                'read' => $auth->allows('view') || $auth->allows('analytics'),
                'sync' => $auth->allows('configure'),
                'operate' => $auth->allows('operate'),
                'admin' => $auth->allows('users') || $auth->allows('configure'),
                default => false,
            };
            if (!$ok) {
                JsonApi::fail($scope === 'sync' ? 'sync_scope_required' : 'action_forbidden', 403);
            }
            return;
        }
        $scopes = $apiToken['scopes'] ?? [];
        if (!in_array($scope, $scopes, true) && !in_array('admin', $scopes, true)) {
            JsonApi::fail($scope === 'sync' ? 'sync_scope_required' : 'action_forbidden', 403);
        }
    }

    private static function capabilities(string $method): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        JsonApi::ok([
            'api' => 'smf-webui',
            'version' => 'v1',
            'webui_version' => WebUiVersion::VERSION,
            'sdk_version' => SdkVersion::VERSION,
            'connections.sync' => ConnectionSyncService::VERSION,
            'operate' => 'v1.1',
            'push' => PushOutbox::enabled() ? 'fcm_v1' : 'outbox_only',
            'stream' => LiveStream::enabled() ? 'sse' : false,
            'features' => ConnectionSyncService::capabilities() + [
                'operate' => PublicApiOperate::capabilities(),
                'push' => [
                    'devices' => true,
                    'fcm_enabled' => PushOutbox::enabled(),
                    'quiet_hours' => true,
                ],
                'notifications' => [
                    'channels' => ['inbox', 'push', 'email', 'webhook'],
                    'digest' => true,
                    'mail_enabled' => MailDelivery::enabled(),
                    'mail_flag' => 'SMF_WEBUI_MAIL_ENABLED',
                ],
                'stream' => [
                    'sse' => LiveStream::enabled(),
                    'channels' => ['notifications', 'provider.health'],
                    'flag' => 'SMF_WEBUI_SSE',
                ],
            ],
        ]);
    }

    /**
     * POST v1/actions/{proxmox|docker}/{target}/{action}
     * @param array<string,mixed>|null $apiToken
     * @param list<string> $parts
     */
    private static function actions(
        string $method,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        string $state,
        array $parts,
        bool $sessionCsrfOk
    ): never {
        if ($method !== 'POST') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'operate');
        $provider = $parts[1] ?? '';
        $target = $parts[2] ?? '';
        $action = $parts[3] ?? '';
        if ($provider === 'proxmox' && $target !== '' && $action !== '') {
            JsonApi::ok(PublicApiOperate::runProxmox(
                $target,
                $action,
                $auth,
                $apiToken,
                $config,
                $database,
                $state,
                $sessionCsrfOk
            ));
        }
        if ($provider === 'docker' && $target !== '' && $action !== '') {
            JsonApi::ok(PublicApiOperate::runDocker(
                $target,
                $action,
                $auth,
                $apiToken,
                $config,
                $database,
                $state,
                $sessionCsrfOk
            ));
        }
        JsonApi::fail('api_not_found', 404, 'Unknown operate action path.');
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function problems(
        string $method,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        string $state
    ): never {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        [$registry] = $config->registry();
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($state, $revision);
        $inventory = new Inventory($registry, $revision);
        $refresh = isset($_GET['refresh']) && $_GET['refresh'] !== '0' && $_GET['refresh'] !== '';
        JsonApi::ok([
            'revision' => $revision,
            'problems' => PublicApiOperate::problems($registry, $inventory, $database, $auth, $refresh),
        ]);
    }

    /**
     * B2: GET/POST/DELETE v1/devices — own push devices (no full token in responses).
     * @param array<string,mixed>|null $apiToken
     */
    private static function devices(
        string $method,
        Auth $auth,
        ?array $apiToken,
        DatabaseManager $database,
        ?string $id,
        bool $sessionCsrfOk
    ): never {
        self::requireScope($auth, $apiToken, 'read');
        $store = new DeviceStore($database);
        if ($method === 'GET' && ($id === null || $id === '')) {
            JsonApi::ok([
                'devices' => $store->listForUser($auth->username()),
                'fcm_enabled' => PushOutbox::enabled(),
            ]);
        }
        if ($method === 'POST' && ($id === null || $id === '')) {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            $platform = is_string($input['platform'] ?? null) ? $input['platform'] : 'unknown';
            $token = is_string($input['token'] ?? null) ? $input['token'] : (is_string($input['push_token'] ?? null) ? $input['push_token'] : '');
            $label = is_string($input['label'] ?? null) ? $input['label'] : '';
            $enabled = array_key_exists('push_enabled', $input) ? (bool) $input['push_enabled'] : true;
            $row = $store->register($auth->username(), $platform, $token, $label, $enabled);
            EventBus::emit($database, 'devices.register', $auth->username(), 'webui', $row['id'], [
                'platform' => $row['platform'],
                'push_enabled' => $row['push_enabled'],
                'token_hint' => $row['token_hint'],
            ]);
            $database->record($auth->username(), 'webui', 'device_register', $row['id'], true, [
                'platform' => $row['platform'],
                'token_hint' => $row['token_hint'],
            ]);
            JsonApi::ok($row);
        }
        if ($method === 'DELETE' && is_string($id) && $id !== '') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            if (!$store->delete($auth->username(), $id)) {
                JsonApi::fail('device_not_found', 404, 'Device not found.');
            }
            EventBus::emit($database, 'devices.delete', $auth->username(), 'webui', $id, []);
            $database->record($auth->username(), 'webui', 'device_delete', $id, true, null);
            JsonApi::ok(['deleted' => true, 'id' => $id]);
        }
        if ($method === 'PATCH' && is_string($id) && $id !== '') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            if (!array_key_exists('push_enabled', $input)) {
                JsonApi::fail('request_failed', 400, 'push_enabled required.');
            }
            if (!$store->setEnabled($auth->username(), $id, (bool) $input['push_enabled'])) {
                JsonApi::fail('device_not_found', 404, 'Device not found.');
            }
            JsonApi::ok($store->getOwned($auth->username(), $id));
        }
        JsonApi::fail('method_unavailable', 405);
    }

    /** B4: optional SSE stream. @param array<string,mixed>|null $apiToken */
    private static function stream(
        string $method,
        Auth $auth,
        ?array $apiToken,
        DatabaseManager $database
    ): never {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        $channels = LiveStream::parseChannels(is_string($_GET['channels'] ?? null) ? $_GET['channels'] : null);
        LiveStream::stream($database, $auth, $channels);
    }

    /**
     * CS1: connections/bundle | connections/devices | connections/unwrap
     * @param array<string,mixed>|null $apiToken
     */
    private static function connections(
        string $method,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        ?string $action,
        bool $sessionCsrfOk
    ): never {
        self::requireScope($auth, $apiToken, 'sync');
        $service = new ConnectionSyncService($config, $database);
        $action = $action ?? '';

        if ($action === 'bundle' && $method === 'GET') {
            $deviceId = is_string($_GET['device_id'] ?? null) ? trim($_GET['device_id']) : '';
            $headerDevice = $_SERVER['HTTP_X_SMF_DEVICE_ID'] ?? '';
            if ($deviceId === '' && is_string($headerDevice)) {
                $deviceId = trim($headerDevice);
            }
            $since = is_string($_GET['since_revision'] ?? null) ? trim($_GET['since_revision']) : '';
            $enabledOnly = isset($_GET['enabled_only']) && $_GET['enabled_only'] !== '0' && $_GET['enabled_only'] !== '';
            $omitAuth = isset($_GET['auth_omitted']) && $_GET['auth_omitted'] !== '0' && $_GET['auth_omitted'] !== '';
            $wantPlaintext = isset($_GET['plaintext']) && ($_GET['plaintext'] === '1' || $_GET['plaintext'] === 'true');
            JsonApi::ok($service->buildBundle(
                $auth->username(),
                $deviceId !== '' ? $deviceId : null,
                $since !== '' ? $since : null,
                $enabledOnly,
                $omitAuth,
                $wantPlaintext
            ));
        }

        if ($action === 'devices' && $method === 'POST') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            $deviceId = is_string($input['device_id'] ?? null) ? $input['device_id'] : '';
            $platform = is_string($input['platform'] ?? null) ? $input['platform'] : 'unknown';
            $publicKey = is_string($input['public_key'] ?? null) ? $input['public_key'] : '';
            $store = new SyncDeviceStore($database);
            $row = $store->register($auth->username(), $deviceId, $platform, $publicKey);
            EventBus::emit($database, 'connections.sync.device.register', $auth->username(), 'webui', $row['device_id'], [
                'platform' => $row['platform'],
                'algorithm' => $row['algorithm'],
            ]);
            $database->record($auth->username(), 'webui', 'connections.sync.device.register', $row['device_id'], true, [
                'platform' => $row['platform'],
            ]);
            JsonApi::ok([
                'device_id' => $row['device_id'],
                'platform' => $row['platform'],
                'algorithm' => $row['algorithm'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);
        }

        if ($action === 'unwrap' && $method === 'POST') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            $keys = is_array($input['runtime_keys'] ?? null) ? $input['runtime_keys'] : [];
            $keys = array_values(array_filter($keys, static fn ($k) => is_string($k) && $k !== ''));
            $wantPlaintext = ($input['plaintext'] ?? false) === true || ($input['plaintext'] ?? '') === '1';
            $deviceId = is_string($input['device_id'] ?? null) ? $input['device_id'] : null;
            JsonApi::ok($service->unwrap($auth->username(), $keys, $wantPlaintext, $deviceId));
        }

        JsonApi::fail('api_not_found', 404, 'Unknown connections action.');
    }

    private static function health(string $method, Auth $auth, DatabaseManager $database, string $project): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        if ($auth->role() === null) {
            JsonApi::ok([
                'ok' => true,
                'webui_version' => WebUiVersion::VERSION,
                'access' => 'public-minimal',
            ]);
        }
        $health = WebUiHealth::local($database, $project);
        if (!$health['success']) {
            http_response_code(503);
            JsonApi::fail('database_unavailable', 503);
        }
        $data = $health['data'];
        $data['sdk_version'] = SdkVersion::VERSION;
        $data['access'] = 'authenticated';
        JsonApi::ok($data);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function providers(string $method, Auth $auth, ?array $apiToken, ConfigManager $config): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        $parsed = json_decode($config->contents(), true);
        $providers = is_array($parsed['providers'] ?? null) ? $parsed['providers'] : [];
        $out = [];
        foreach ($providers as $type => $entry) {
            if (!is_string($type) || !is_array($entry)) {
                continue;
            }
            $instances = [];
            $rawInstances = is_array($entry['instances'] ?? null) ? $entry['instances'] : [];
            foreach ($rawInstances as $slug => $inst) {
                if (!is_string($slug) || !is_array($inst)) {
                    continue;
                }
                $instances[] = [
                    'slug' => $slug,
                    'enabled' => ($inst['enabled'] ?? false) === true,
                    'endpoint' => is_string($inst['endpoint'] ?? null) ? $inst['endpoint'] : null,
                    'display_name' => is_string($inst['display_name'] ?? null) ? $inst['display_name'] : $slug,
                    'runtime_key' => $type . ':' . $slug,
                ];
            }
            $out[] = [
                'type' => $type,
                'instances' => $instances,
            ];
        }
        JsonApi::ok(['providers' => $out]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function inventory(
        string $method,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        string $state
    ): never {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        [$registry] = $config->registry();
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($state, $revision);
        $inventory = new Inventory($registry, $revision);
        $overview = new DashboardOverview($registry, $inventory);
        $modules = [];
        foreach ($registry->all() as $id => $_) {
            $modules[$id] = ['provider' => explode(':', (string) $id, 2)[0]];
        }
        $refresh = isset($_GET['refresh']) && $_GET['refresh'] !== '0' && $_GET['refresh'] !== '';
        $cards = [];
        foreach (array_keys($modules) as $id) {
            try {
                $snap = $overview->snapshot((string) $id, $refresh);
                $cards[$id] = [
                    'health' => $snap['health'] ?? 'pending',
                    'ok' => (bool) ($snap['ok'] ?? false),
                    'provider_type' => $snap['provider_type'] ?? ConfigLoader::providerType($id),
                    'instance_id' => $snap['instance_id'] ?? null,
                    'permission_limited' => (bool) ($snap['permission_limited'] ?? false),
                    'totals' => $snap['totals'] ?? [],
                    'issues_count' => count($snap['issues'] ?? []),
                ];
            } catch (Throwable) {
                $cards[$id] = ['health' => 'offline', 'ok' => false, 'error' => 'unavailable'];
            }
        }
        JsonApi::ok(['revision' => $revision, 'providers' => $cards]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function alerts(
        string $method,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        string $state
    ): never {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        [$registry] = $config->registry();
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($state, $revision);
        $preferences = UiState::preferences($database, $auth->username());
        $providerIds = array_keys($registry->all());
        $alerts = MetricStore::alerts($database, $providerIds, $preferences);
        JsonApi::ok(['alerts' => $alerts]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function activity(string $method, Auth $auth, ?array $apiToken, DatabaseManager $database): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'read');
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;
        if ($auth->allows('configure') || ($apiToken !== null && in_array('admin', $apiToken['scopes'] ?? [], true))) {
            JsonApi::ok(['activity' => $database->activity($limit)]);
        }
        JsonApi::ok(['activity' => $database->ownActivity($auth->username(), $limit)]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function events(string $method, Auth $auth, ?array $apiToken, DatabaseManager $database): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'admin');
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
        $type = is_string($_GET['type'] ?? null) ? $_GET['type'] : null;
        JsonApi::ok([
            'events' => EventBus::list($database, $limit, $type),
            'outbox' => EventBus::outboxSummary($database),
        ]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function jobs(string $method, Auth $auth, ?array $apiToken, DatabaseManager $database): never
    {
        if ($method !== 'GET') {
            JsonApi::fail('method_unavailable', 405);
        }
        self::requireScope($auth, $apiToken, 'admin');
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
        JsonApi::ok(['jobs' => AsyncJobs::list($database, null, $limit)]);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function notifications(
        string $method,
        Auth $auth,
        ?array $apiToken,
        DatabaseManager $database,
        bool $sessionCsrfOk
    ): never {
        self::requireScope($auth, $apiToken, 'read');
        $preferences = UiState::preferences($database, $auth->username());
        if ($method === 'GET') {
            $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 30;
            JsonApi::ok(NotificationCenter::feed($database, $auth, $preferences, $limit));
        }
        if ($method === 'POST') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            $action = is_string($input['action'] ?? null) ? $input['action'] : '';
            if ($action === 'mark_read') {
                $id = is_string($input['id'] ?? null) ? $input['id'] : '';
                if (!NotificationCenter::markRead($database, $auth->username(), $id)) {
                    JsonApi::fail('notification_not_found', 404, 'Notification not found.');
                }
            } elseif ($action === 'mark_all_read') {
                NotificationCenter::markAllRead($database, $auth->username());
            } else {
                JsonApi::fail('request_failed', 400, 'Unknown notifications action.');
            }
            JsonApi::ok(NotificationCenter::feed($database, $auth, $preferences, 30));
        }
        JsonApi::fail('method_unavailable', 405);
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function tokens(
        string $method,
        Auth $auth,
        ?array $apiToken,
        DatabaseManager $database,
        ?string $id,
        bool $sessionCsrfOk
    ): never {
        // Session: any logged-in user may manage *own* tokens with scopes they hold.
        // Bearer: still requires admin scope (machine tokens must not mint peers).
        if ($apiToken !== null) {
            self::requireScope($auth, $apiToken, 'admin');
        } else {
            self::requireAuth($auth);
        }
        $store = new ApiTokenStore($database);
        if ($method === 'GET' && $id === null) {
            JsonApi::ok(['tokens' => $store->listForUser($auth->username())]);
        }
        if ($method === 'POST' && $id === null) {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            $input = self::jsonBody();
            $name = is_string($input['name'] ?? null) ? $input['name'] : '';
            $scopes = is_array($input['scopes'] ?? null) ? $input['scopes'] : ['read'];
            $allowed = AccountController::allowedTokenScopes($auth);
            $scopes = array_values(array_filter(
                $scopes,
                static fn ($s) => is_string($s) && in_array($s, $allowed, true)
            ));
            if ($scopes === []) {
                JsonApi::fail('api_token_scopes_required', 400, 'No permitted scopes selected.');
            }
            $expires = isset($input['expires_at']) && is_numeric($input['expires_at']) ? (int) $input['expires_at'] : null;
            $created = $store->create($auth->username(), $name, $scopes, $expires);
            $database->record($auth->username(), 'webui', 'api_token_create', $created['id'], true, ['name' => $name]);
            JsonApi::ok($created);
        }
        if ($method === 'DELETE' && is_string($id) && $id !== '') {
            if ($apiToken === null && !$sessionCsrfOk) {
                JsonApi::fail('csrf_failed', 403);
            }
            if (!$store->revoke($auth->username(), $id)) {
                JsonApi::fail('api_token_not_found', 404, 'Token not found or already revoked.');
            }
            $database->record($auth->username(), 'webui', 'api_token_revoke', $id, true, null);
            JsonApi::ok(['revoked' => true, 'id' => $id]);
        }
        JsonApi::fail('method_unavailable', 405);
    }

    /** @return array<string,mixed> */
    private static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return is_array($_POST) ? $_POST : [];
        }
        try {
            $decoded = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            throw new \RuntimeException('request_failed');
        }
    }
}
