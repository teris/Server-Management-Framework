<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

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

        if (isset($providers['proxmox'])) {
            $snapshot = ReadCache::peek('snapshot:proxmox');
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

        if (isset($providers['ispconfig'])) {
            $current = ReadCache::peek('ispconfig:details-v1:websites:' . hash('sha256', '[]'));
            $hosting = ReadCache::peek('hosting:ispconfig:0:');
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

        if (isset($providers['portainer'])) {
            foreach (ReadCache::peek('snapshot:portainer')['environments'] ?? [] as $environment) {
                if (!is_array($environment) || !ctype_digit($id = self::text($environment['id'] ?? null, 128))) {
                    continue;
                }
                $envName = self::text($environment['name'] ?? null) ?: $id;
                $add('portainer', $envName, ['environment' => $id]);
                foreach (ReadCache::peek('containers:' . $id) ?? [] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $container = self::text($row['id'] ?? null, 128);
                    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $container)) {
                        $add('portainer', self::text($row['name'] ?? null), ['view' => 'detail', 'environment' => $id, 'id' => $container]);
                    }
                }
                foreach (ReadCache::peek('stacks:' . $id) ?? [] as $row) {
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

        if (isset($providers['docker'])) {
            foreach (ReadCache::peek('containers:docker') ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $container = self::text($row['id'] ?? null, 128);
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $container)) {
                    $add('docker', self::text($row['name'] ?? null), ['view' => 'detail', 'id' => $container]);
                }
            }
        }

        if (isset($providers['nextcloud'])) {
            $cloud = ReadCache::peek('hosting:nextcloud:0:');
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

        if (isset($providers['ovh'])) {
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
