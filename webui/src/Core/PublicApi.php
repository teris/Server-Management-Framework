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
                'providers' => self::providers($method, $auth, $apiToken, $config),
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
                'operate' => $auth->allows('operate'),
                'admin' => $auth->allows('users') || $auth->allows('configure'),
                default => false,
            };
            if (!$ok) {
                JsonApi::fail('action_forbidden', 403);
            }
            return;
        }
        $scopes = $apiToken['scopes'] ?? [];
        if (!in_array($scope, $scopes, true) && !in_array('admin', $scopes, true)) {
            JsonApi::fail('action_forbidden', 403);
        }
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
