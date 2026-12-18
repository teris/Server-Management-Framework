<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/**
 * Public API v1.1 operate actions + aggregated problems list.
 * Confirm-Äquivalent for Bearer: Idempotency-Key header (required).
 */
final class PublicApiOperate
{
    public const RATE_LIMIT_PER_MINUTE = 30;
    public const IDEMPOTENCY_TTL_SEC = 86400;

    /** @return array<string,mixed> */
    public static function capabilities(): array
    {
        return [
            'actions.proxmox' => ['start', 'stop', 'reboot'],
            'actions.docker' => ['start', 'stop', 'restart', 'pause', 'unpause'],
            'problems' => true,
            'idempotency' => 'Idempotency-Key',
            'rate_limit_per_minute' => self::RATE_LIMIT_PER_MINUTE,
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function problems(
        ProviderRegistry $registry,
        Inventory $inventory,
        DatabaseManager $database,
        Auth $auth,
        bool $refresh
    ): array {
        $overview = new DashboardOverview($registry, $inventory);
        $preferences = UiState::preferences($database, $auth->username());
        $providerIds = array_keys($registry->all());
        $metricAlerts = MetricStore::alerts($database, $providerIds, $preferences);
        $problems = [];

        foreach ($providerIds as $id) {
            $runtimeKey = (string) $id;
            $type = ConfigLoader::providerType($runtimeKey);
            $health = 'pending';
            $issues = [];
            $ok = false;
            try {
                $snap = $overview->snapshot($runtimeKey, $refresh);
                $ok = (bool) ($snap['ok'] ?? false);
                $health = (string) ($snap['health'] ?? 'pending');
                foreach ($snap['issues'] ?? [] as $issue) {
                    if (!is_array($issue)) {
                        continue;
                    }
                    $issues[] = [
                        'key' => (string) ($issue['key'] ?? 'issue'),
                        'severity' => (string) ($issue['severity'] ?? 'warning'),
                    ];
                }
            } catch (\Throwable) {
                $health = 'offline';
                $ok = false;
                $issues[] = ['key' => 'provider_unavailable', 'severity' => 'danger'];
            }

            $relatedAlerts = array_values(array_filter(
                $metricAlerts,
                static fn ($row) => is_array($row) && (($row['provider'] ?? '') === $runtimeKey)
            ));
            if ($health === 'healthy' && $relatedAlerts !== []) {
                $health = 'warning';
            }

            $isProblem = $health !== 'healthy' || $issues !== [] || $relatedAlerts !== [];
            if (!$isProblem) {
                continue;
            }

            $problems[] = [
                'runtime_key' => $runtimeKey,
                'provider_type' => $type,
                'instance_id' => ConfigLoader::instanceId($runtimeKey),
                'health' => $health,
                'ok' => $ok,
                'issues' => $issues,
                'alerts' => array_map(static function (array $alert): array {
                    return [
                        'metric' => $alert['metric'] ?? null,
                        'value' => $alert['value'] ?? null,
                        'threshold' => $alert['threshold'] ?? null,
                        'severity' => 'warning',
                    ];
                }, $relatedAlerts),
            ];
        }

        usort($problems, static function (array $a, array $b): int {
            $rank = static fn (string $h): int => match ($h) {
                'danger', 'offline' => 0,
                'warning' => 1,
                'pending' => 2,
                default => 3,
            };
            return $rank((string) $a['health']) <=> $rank((string) $b['health'])
                ?: strcmp((string) $a['runtime_key'], (string) $b['runtime_key']);
        });

        return $problems;
    }

    /**
     * @param array<string,mixed>|null $apiToken
     * @return array<string,mixed>
     */
    public static function runProxmox(
        string $guest,
        string $action,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        string $state,
        bool $sessionCsrfOk
    ): array {
        self::guardMutation($auth, $apiToken, $sessionCsrfOk, $database);
        $action = strtolower($action);
        if (!in_array($action, ['start', 'stop', 'reboot'], true)) {
            throw new RuntimeException('action_forbidden');
        }

        $instance = self::queryString('instance', 'default');
        $kind = self::queryString('kind', '');
        $node = self::queryString('node', '');
        [$node, $vmid, $kind] = self::parseProxmoxGuest($guest, $node, $kind);
        if ($node === '' || $vmid === '' || !in_array($kind, ['qemu', 'lxc'], true)) {
            throw new RuntimeException('resource_target_invalid');
        }

        $idempotencyKey = self::requireIdempotencyKey();
        $fingerprint = 'proxmox|' . $instance . '|' . $node . '|' . $kind . '|' . $vmid . '|' . $action;
        if ($cached = self::idempotencyGet($database, $auth->username(), $idempotencyKey, $fingerprint)) {
            return $cached;
        }

        [$registry] = $config->registry();
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($state, $revision);
        $inventory = new Inventory($registry, $revision);
        $runtimeKey = ConfigLoader::runtimeKey('proxmox', $instance);
        $parameters = [
            'id' => $vmid,
            'node' => $node,
            'kind' => $kind,
            'environment' => '',
            'instance' => $instance,
            'runtime_key' => $runtimeKey,
        ];
        $target = ResourceActions::find('proxmox', $parameters, $inventory, true);
        if (!empty($target['template'])) {
            throw new RuntimeException('action_forbidden');
        }
        self::assertProxmoxState($action, (string) ($target['status'] ?? ''));

        $provider = $registry->get('proxmox', $instance) ?? throw new RuntimeException('provider_not_found');
        // Public API "stop" = hard stop; UI soft path remains shutdown*.
        $method = $action . ($kind === 'qemu' ? 'Qemu' : 'Lxc');
        $response = $provider->{$method}($node, $vmid);
        $payload = $response->jsonSerialize();
        $success = (bool) ($payload['success'] ?? false);

        $result = [
            'provider' => 'proxmox',
            'action' => $action,
            'runtime_key' => $runtimeKey,
            'guest' => [
                'id' => $vmid,
                'node' => $node,
                'kind' => $kind,
                'name' => (string) ($target['name'] ?? $vmid),
            ],
            'success' => $success,
            'status_code' => $payload['status_code'] ?? null,
        ];
        self::auditOperate($database, $auth, $runtimeKey, $action, (string) ($target['name'] ?? $vmid), $success, [
            'node' => $node,
            'kind' => $kind,
            'idempotency_key' => substr(hash('sha256', $idempotencyKey), 0, 16),
        ]);
        if (!$success) {
            throw new RuntimeException('provider_error');
        }
        ReadCache::clear();
        self::idempotencyPut($database, $auth->username(), $idempotencyKey, $fingerprint, $result);
        return $result;
    }

    /**
     * @param array<string,mixed>|null $apiToken
     * @return array<string,mixed>
     */
    public static function runDocker(
        string $containerId,
        string $action,
        Auth $auth,
        ?array $apiToken,
        ConfigManager $config,
        DatabaseManager $database,
        string $state,
        bool $sessionCsrfOk
    ): array {
        self::guardMutation($auth, $apiToken, $sessionCsrfOk, $database);
        $action = strtolower($action);
        if (!in_array($action, ['start', 'stop', 'restart', 'pause', 'unpause'], true)) {
            throw new RuntimeException('action_forbidden');
        }
        $containerId = trim(rawurldecode($containerId));
        if ($containerId === '' || str_contains($containerId, '/')) {
            throw new RuntimeException('resource_target_invalid');
        }

        $instance = self::queryString('instance', 'default');
        $idempotencyKey = self::requireIdempotencyKey();
        $fingerprint = 'docker|' . $instance . '|' . $containerId . '|' . $action;
        if ($cached = self::idempotencyGet($database, $auth->username(), $idempotencyKey, $fingerprint)) {
            return $cached;
        }

        [$registry] = $config->registry();
        $revision = hash('sha256', $config->contents());
        ReadCache::configure($state, $revision);
        $inventory = new Inventory($registry, $revision);
        $runtimeKey = ConfigLoader::runtimeKey('docker', $instance);
        $parameters = [
            'id' => $containerId,
            'node' => '',
            'kind' => '',
            'environment' => '',
            'instance' => $instance,
            'runtime_key' => $runtimeKey,
        ];
        $target = ResourceActions::find('docker', $parameters, $inventory, true);
        self::assertDockerState($action, (string) ($target['status'] ?? ''));

        $provider = $registry->get('docker', $instance) ?? throw new RuntimeException('provider_not_found');
        $method = match ($action) {
            'start' => 'startContainer',
            'stop' => 'stopContainer',
            'restart' => 'restartContainer',
            'pause' => 'pauseContainer',
            'unpause' => 'unpauseContainer',
        };
        $response = $provider->{$method}($containerId);
        $payload = $response->jsonSerialize();
        $success = (bool) ($payload['success'] ?? false);

        $result = [
            'provider' => 'docker',
            'action' => $action,
            'runtime_key' => $runtimeKey,
            'container' => [
                'id' => $containerId,
                'name' => (string) ($target['name'] ?? $containerId),
                'status' => (string) ($target['status'] ?? ''),
            ],
            'success' => $success,
            'status_code' => $payload['status_code'] ?? null,
        ];
        self::auditOperate($database, $auth, $runtimeKey, $action, (string) ($target['name'] ?? $containerId), $success, [
            'idempotency_key' => substr(hash('sha256', $idempotencyKey), 0, 16),
        ]);
        if (!$success) {
            throw new RuntimeException('provider_error');
        }
        ReadCache::clear();
        self::idempotencyPut($database, $auth->username(), $idempotencyKey, $fingerprint, $result);
        return $result;
    }

    /** @param array<string,mixed>|null $apiToken */
    private static function guardMutation(
        Auth $auth,
        ?array $apiToken,
        bool $sessionCsrfOk,
        DatabaseManager $database
    ): void {
        if ($apiToken === null && !$sessionCsrfOk) {
            throw new RuntimeException('csrf_failed');
        }
        if (ActionPolicy::readOnly()) {
            throw new RuntimeException('read_only_notice');
        }
        self::rateLimit($database, $auth->username());
    }

    private static function requireIdempotencyKey(): string
    {
        $key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
        if (!is_string($key)) {
            $key = '';
        }
        $key = trim($key);
        if ($key === '' || strlen($key) > 128) {
            throw new RuntimeException('idempotency_required');
        }
        return $key;
    }

    private static function rateLimit(DatabaseManager $database, string $actor): void
    {
        $bucket = 'api_operate_rl:' . $actor . ':' . gmdate('YmdHi');
        $count = (int) ($database->setting($bucket, 0) ?? 0);
        if ($count >= self::RATE_LIMIT_PER_MINUTE) {
            throw new RuntimeException('rate_limited');
        }
        $database->saveSetting($bucket, $count + 1);
    }

    /** @return array<string,mixed>|null */
    private static function idempotencyGet(
        DatabaseManager $database,
        string $actor,
        string $key,
        string $fingerprint
    ): ?array {
        $storeKey = 'api_idempotency:' . hash('sha256', $actor . '|' . $key);
        $row = $database->setting($storeKey);
        if (!is_array($row)) {
            return null;
        }
        if (($row['expires_at'] ?? 0) < time()) {
            $database->deleteSetting($storeKey);
            return null;
        }
        if (($row['fingerprint'] ?? '') !== $fingerprint) {
            throw new RuntimeException('idempotency_conflict');
        }
        $result = $row['result'] ?? null;
        return is_array($result) ? $result + ['idempotent_replay' => true] : null;
    }

    /** @param array<string,mixed> $result */
    private static function idempotencyPut(
        DatabaseManager $database,
        string $actor,
        string $key,
        string $fingerprint,
        array $result
    ): void {
        $storeKey = 'api_idempotency:' . hash('sha256', $actor . '|' . $key);
        $database->saveSetting($storeKey, [
            'fingerprint' => $fingerprint,
            'expires_at' => time() + self::IDEMPOTENCY_TTL_SEC,
            'result' => $result,
        ]);
    }

    /** @param array<string,mixed> $meta */
    private static function auditOperate(
        DatabaseManager $database,
        Auth $auth,
        string $runtimeKey,
        string $action,
        string $target,
        bool $success,
        array $meta
    ): void {
        EventBus::emit($database, 'api.operate.' . $action, $auth->username(), $runtimeKey, $target, $meta);
        $database->record($auth->username(), $runtimeKey, 'api_operate_' . $action, $target, $success, $meta);
    }

    /** @return array{0:string,1:string,2:string} */
    private static function parseProxmoxGuest(string $guest, string $node, string $kind): array
    {
        $guest = trim(rawurldecode($guest));
        if (str_contains($guest, ':')) {
            [$maybeNode, $maybeId] = explode(':', $guest, 2);
            if ($node === '') {
                $node = $maybeNode;
            }
            $guest = $maybeId;
        }
        if ($kind === '' && str_contains($guest, '@')) {
            [$guest, $kind] = explode('@', $guest, 2);
        }
        return [$node, $guest, strtolower($kind)];
    }

    private static function assertProxmoxState(string $action, string $status): void
    {
        $running = $status === 'running';
        if ($action === 'start' && $running) {
            throw new RuntimeException('action_state_unavailable');
        }
        if (in_array($action, ['stop', 'reboot'], true) && !$running) {
            throw new RuntimeException('action_state_unavailable');
        }
    }

    private static function assertDockerState(string $action, string $status): void
    {
        $running = $status === 'running';
        $paused = $status === 'paused';
        if ($action === 'start' && ($running || $paused)) {
            throw new RuntimeException('action_state_unavailable');
        }
        if (in_array($action, ['stop', 'restart'], true) && !$running && !$paused) {
            throw new RuntimeException('action_state_unavailable');
        }
        if ($action === 'pause' && !$running) {
            throw new RuntimeException('action_state_unavailable');
        }
        if ($action === 'unpause' && !$paused) {
            throw new RuntimeException('action_state_unavailable');
        }
    }

    private static function queryString(string $name, string $default = ''): string
    {
        $value = $_GET[$name] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }
}
