<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;

/** Read existing normalized cache entries only; never warms or refreshes inventory. */
final class InventorySearch
{
    private static function text(mixed $value, int $max = 255): string
    {
        return is_string($value) && $value !== '' && strlen($value) <= $max && !preg_match('/[\x00-\x1f\x7f]/', $value) ? $value : '';
    }

    private static function id(mixed $value): string
    {
        return self::text(is_int($value) ? (string) $value : $value, 128);
    }

    /** @param array<string, mixed> $providers runtime key → provider */
    private static function hasType(array $providers, string $type): bool
    {
        foreach ($providers as $key => $_) {
            if ($key === $type || ConfigLoader::providerType((string) $key) === $type) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $providers */
    private static function peekSnapshot(array $providers, string $type): array
    {
        foreach ($providers as $key => $_) {
            if ($key !== $type && ConfigLoader::providerType((string) $key) !== $type) {
                continue;
            }
            $hit = ReadCache::peek('snapshot:' . $key);
            if (is_array($hit) && $hit !== []) {
                return $hit;
            }
        }
        $legacy = ReadCache::peek('snapshot:' . $type);
        return is_array($legacy) ? $legacy : [];
    }

    /** @param array<string, mixed> $providers @return array<string, mixed> */
    private static function peekHosting(array $providers, string $type): array
    {
        $candidates = ['hosting:' . $type . ':0:'];
        foreach ($providers as $key => $_) {
            if ($key !== $type && ConfigLoader::providerType((string) $key) !== $type) {
                continue;
            }
            $instance = ConfigLoader::instanceId((string) $key);
            $candidates[] = 'hosting:' . $type . ':' . $instance . ':0:';
        }
        foreach (array_unique($candidates) as $key) {
            $hit = ReadCache::peek($key);
            if (is_array($hit) && $hit !== []) {
                return $hit;
            }
        }
        return [];
    }

    /**
     * Container/stack lists are keyed with runtime keys (containers:portainer:default:1)
     * while legacy single-instance used containers:1 / containers:docker.
     * @param array<string, mixed> $providers
     * @return list<mixed>|array<string, mixed>
     */
    private static function peekScopedList(array $providers, string $type, string $prefix, string $id): array
    {
        $candidates = [$prefix . $id];
        foreach ($providers as $key => $_) {
            if ($key !== $type && ConfigLoader::providerType((string) $key) !== $type) {
                continue;
            }
            $candidates[] = $prefix . $key . ':' . $id;
            $candidates[] = $prefix . $type . ':' . ConfigLoader::instanceId((string) $key) . ':' . $id;
            if ($type === 'docker') {
                $candidates[] = $prefix . $key;
                $candidates[] = $prefix . $type;
            }
        }
        foreach (array_unique($candidates) as $key) {
            $hit = ReadCache::peek($key);
            if (is_array($hit) && $hit !== []) {
                return $hit;
            }
        }
        return [];
    }

    /**
     * D4 palette actions for cached Proxmox guests / Docker containers: links to the existing
     * confirm page (view=action), never a mutation. Requires `operate` and write mode; query-gated
     * (≥2 chars) so the palette is not flooded. Reads existing caches only.
     * @param array<string, mixed> $providers runtime key → provider
     * @return list<array<string,mixed>>
     */
    public static function actions(array $providers, Auth $auth, string $query, bool $writable, int $limit = 8): array
    {
        $query = trim($query);
        if (!$writable || !$auth->allows('operate') || mb_strlen($query) < 2) {
            return [];
        }
        $items = [];
        $add = static function (string $type, string $runtimeKey, string $action, string $name, array $args) use (&$items): void {
            $instance = ConfigLoader::instanceId($runtimeKey);
            if ($instance !== '' && $instance !== 'default') {
                $args['instance'] = $instance;
            }
            $args = ['view' => 'action', 'action' => $action] + $args;
            $url = View::url($type, $args);
            $items[$url] = [
                'title' => t('palette_action_' . $action, ['name' => $name]),
                'group' => t('palette_actions'),
                'url' => $url,
                'provider' => $type,
                'kind' => 'action',
                'action' => $action,
                'confirm' => true,
            ];
        };
        foreach ($providers as $key => $_) {
            $runtimeKey = (string) $key;
            $type = ConfigLoader::providerType($runtimeKey);
            if ($type === 'proxmox') {
                $snapshot = ReadCache::peek('snapshot:' . $runtimeKey);
                foreach (is_array($snapshot) ? ($snapshot['guests'] ?? []) : [] as $row) {
                    if (!is_array($row) || !empty($row['template'])) {
                        continue;
                    }
                    $id = self::text($row['id'] ?? null, 128);
                    $node = self::text($row['node'] ?? null, 128);
                    $kind = $row['type'] ?? '';
                    $name = self::text($row['name'] ?? null);
                    if ($name === '' || mb_stripos($name, $query) === false || !ctype_digit($id)
                        || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $node) || !in_array($kind, ['qemu', 'lxc'], true)) {
                        continue;
                    }
                    $action = ($row['status'] ?? '') === 'running' ? 'shutdown' : 'start';
                    $add('proxmox', $runtimeKey, $action, $name, ['kind' => $kind, 'node' => $node, 'id' => $id]);
                }
            } elseif ($type === 'docker') {
                $rows = ReadCache::peek('containers:' . $runtimeKey);
                foreach (is_array($rows) ? $rows : [] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $id = self::text($row['id'] ?? null, 128);
                    $name = self::text($row['name'] ?? null);
                    if ($name === '' || mb_stripos($name, $query) === false
                        || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $id)) {
                        continue;
                    }
                    $status = (string) ($row['status'] ?? '');
                    $action = in_array($status, ['running', 'paused'], true) ? 'shutdown' : 'start';
                    $add('docker', $runtimeKey, $action, $name, ['id' => $id]);
                }
            }
        }
        return array_slice(array_values($items), 0, max(1, min(20, $limit)));
    }

    public static function items(array $providers, Auth $auth): array
    {
        if (!$auth->allows('view')) {
            return [];
        }
        $items = [];
        $add = static function (string $provider, string $label, array $args) use (&$items): void {
            if ($label === '') {
                return;
            }
            $url = View::url($provider, $args);
            $items[$url] = [
                'title' => $label,
                'group' => t('wizard_inventory_cached', ['provider' => t('provider_' . $provider)]),
                'url' => $url,
                'provider' => $provider,
                'inventory' => true,
            ];
        };

        if (self::hasType($providers, 'proxmox')) {
            $snapshot = self::peekSnapshot($providers, 'proxmox');
            foreach ($snapshot['nodes'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $node = self::text($row['node'] ?? null, 128);
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $node)) {
                    $add('proxmox', $node, ['view' => 'node', 'node' => $node]);
                }
            }
            foreach ($snapshot['guests'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = self::text($row['id'] ?? null, 128);
                $node = self::text($row['node'] ?? null, 128);
                $kind = $row['type'] ?? '';
                if (!ctype_digit($id) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $node) || !in_array($kind, ['qemu', 'lxc'], true)) {
                    continue;
                }
                $add('proxmox', self::text($row['name'] ?? null), ['view' => 'detail', 'kind' => $kind, 'node' => $node, 'id' => $id]);
            }
        }

        if (self::hasType($providers, 'ispconfig')) {
            $current = ReadCache::peek('ispconfig:details-v1:websites:' . hash('sha256', '[]'));
            $hosting = self::peekHosting($providers, 'ispconfig');
            $websites = ($current['ok'] ?? false) ? ($current['rows'] ?? []) : ($hosting['websites'] ?? []);
            foreach ($websites as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = self::id($row['domain_id'] ?? $row['id'] ?? null);
                if (ctype_digit($id)) {
                    $add('ispconfig', self::text($row['domain'] ?? null), ['view' => 'detail', 'entity' => 'websites', 'id' => $id]);
                }
            }
            $zones = ReadCache::peek('ispconfig:details-v1:zones:' . hash('sha256', '[]'));
            $zoneRows = ($zones['ok'] ?? false) ? ($zones['rows'] ?? []) : ($hosting['zones'] ?? []);
            foreach ($zoneRows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = self::id($row['id'] ?? null);
                $label = self::text($row['origin'] ?? $row['domain'] ?? null);
                if (ctype_digit($id) && $label !== '') {
                    $add('ispconfig', $label, ['view' => 'detail', 'entity' => 'zones', 'id' => $id]);
                }
            }
        }

        if (self::hasType($providers, 'portainer')) {
            foreach (self::peekSnapshot($providers, 'portainer')['environments'] ?? [] as $environment) {
                if (!is_array($environment) || !ctype_digit($id = self::text($environment['id'] ?? null, 128))) {
                    continue;
                }
                $envName = self::text($environment['name'] ?? null) ?: $id;
                $add('portainer', $envName, ['environment' => $id]);
                foreach (self::peekScopedList($providers, 'portainer', 'containers:', $id) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $container = self::text($row['id'] ?? null, 128);
                    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $container)) {
                        $add('portainer', self::text($row['name'] ?? null), ['view' => 'detail', 'environment' => $id, 'id' => $container]);
                    }
                }
                foreach (self::peekScopedList($providers, 'portainer', 'stacks:', $id) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $stackId = self::id($row['Id'] ?? $row['id'] ?? null);
                    $label = self::text($row['Name'] ?? $row['name'] ?? null);
                    if ($label !== '' && ($stackId === '' || ctype_digit($stackId))) {
                        $add('portainer', $label, ['environment' => $id]);
                    }
                }
            }
        }

        if (self::hasType($providers, 'docker')) {
            foreach (self::peekScopedList($providers, 'docker', 'containers:', 'docker') as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $container = self::text($row['id'] ?? null, 128);
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $container)) {
                    $add('docker', self::text($row['name'] ?? null), ['view' => 'detail', 'id' => $container]);
                }
            }
        }

        if (self::hasType($providers, 'nextcloud')) {
            $cloud = self::peekHosting($providers, 'nextcloud');
            if (is_array($cloud) && ($cloud['ok'] ?? false) === true) {
                foreach ($cloud['users'] ?? [] as $user) {
                    $label = self::text(is_array($user) ? ($user['id'] ?? $user['name'] ?? null) : $user);
                    if ($label !== '') {
                        $add('nextcloud', $label, ['view' => 'user', 'id' => $label]);
                    }
                }
                foreach ($cloud['groups'] ?? [] as $group) {
                    $label = self::text(is_array($group) ? ($group['id'] ?? $group['name'] ?? null) : $group);
                    if ($label !== '') {
                        $add('nextcloud', $label, ['view' => 'groups']);
                    }
                }
            }
        }

        if (self::hasType($providers, 'ovh')) {
            $ovh = ReadCache::peek('ovh:workspace');
            if (is_array($ovh) && ($ovh['ok'] ?? false) === true) {
                foreach (['vps' => 'vps', 'dedicated' => 'dedicated', 'domains' => 'domains', 'ips' => 'ips'] as $key => $view) {
                    foreach ($ovh[$key] ?? [] as $name) {
                        $label = self::text($name);
                        if ($label === '') {
                            continue;
                        }
                        $args = $view === 'domains'
                            ? ['view' => 'domains', 'zone' => $label]
                            : ($view === 'ips' ? ['view' => 'ips', 'ip' => $label] : ['view' => $view, 'service' => $label]);
                        $add('ovh', $label, $args);
                    }
                }
            }
        }

        return array_values($items);
    }
}
