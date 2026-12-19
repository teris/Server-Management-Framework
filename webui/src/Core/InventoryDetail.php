<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/**
 * Rich per-provider inventory for Public API clients (Android / companions).
 * Read-only projection via public SDK methods; no secrets.
 */
final class InventoryDetail
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly Inventory $inventory,
    ) {}

    /**
     * @return array<string,mixed>
     */
    public function build(string $runtimeKey, bool $refresh = false): array
    {
        if ($this->registry->get($runtimeKey) === null) {
            throw new RuntimeException('provider_not_found');
        }
        $overview = new DashboardOverview($this->registry, $this->inventory);
        $snap = $overview->snapshot($runtimeKey, $refresh);
        $type = (string) ($snap['provider_type'] ?? ConfigLoader::providerType($runtimeKey));
        $resources = $this->resources($runtimeKey, $type, $refresh);
        $utilization = self::utilizationFromCapacities(is_array($snap['capacities'] ?? null) ? $snap['capacities'] : []);

        return [
            'runtime_key' => $runtimeKey,
            'health' => $snap['health'] ?? 'pending',
            'ok' => (bool) ($snap['ok'] ?? false),
            'provider_type' => $type,
            'instance_id' => $snap['instance_id'] ?? ConfigLoader::instanceId($runtimeKey),
            'permission_limited' => (bool) ($snap['permission_limited'] ?? false),
            'totals' => is_array($snap['totals'] ?? null) ? $snap['totals'] : [],
            'metrics' => is_array($snap['metrics'] ?? null) ? $snap['metrics'] : [],
            'capacities' => is_array($snap['capacities'] ?? null) ? $snap['capacities'] : [],
            'issues' => is_array($snap['issues'] ?? null) ? $snap['issues'] : [],
            'utilization' => $utilization,
            'resources' => $resources,
            'checked_at' => $snap['checked_at'] ?? gmdate('Y-m-d H:i:s'),
        ];
    }

    /**
     * Aggregate measured % from capacity rows for companion charts (no invented values).
     *
     * @param list<array<string,mixed>> $capacities
     * @return array{cpu_pct:?float,ram_pct:?float,disk_pct:?float}
     */
    public static function utilizationFromCapacities(array $capacities): array
    {
        $cpu = [];
        $ram = [];
        $disk = [];
        foreach ($capacities as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['cpu']) && is_numeric($row['cpu'])) {
                $cpu[] = (float) $row['cpu'];
            }
            $memUsed = isset($row['memory_used']) && is_numeric($row['memory_used']) ? (float) $row['memory_used'] : null;
            $memTotal = isset($row['memory_total']) && is_numeric($row['memory_total']) ? (float) $row['memory_total'] : null;
            if ($memUsed !== null && $memTotal !== null && $memTotal > 0) {
                $ram[] = ($memUsed / $memTotal) * 100.0;
            }
            $diskUsed = isset($row['disk_used']) && is_numeric($row['disk_used']) ? (float) $row['disk_used'] : null;
            $diskTotal = isset($row['disk_total']) && is_numeric($row['disk_total']) ? (float) $row['disk_total'] : null;
            if ($diskUsed !== null && $diskTotal !== null && $diskTotal > 0) {
                $disk[] = ($diskUsed / $diskTotal) * 100.0;
            }
        }
        $avg = static fn (array $vals): ?float => $vals === [] ? null : round(array_sum($vals) / count($vals), 1);

        return [
            'cpu_pct' => $avg($cpu),
            'ram_pct' => $avg($ram),
            'disk_pct' => $avg($disk),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function resources(string $runtimeKey, string $type, bool $refresh): array
    {
        try {
            return match ($type) {
                'proxmox' => $this->proxmox($runtimeKey, $refresh),
                'portainer' => $this->portainer($runtimeKey, $refresh),
                'docker' => $this->docker($runtimeKey, $refresh),
                'opensearch' => $this->opensearch($runtimeKey),
                'letsencrypt' => $this->letsencrypt($runtimeKey, $refresh),
                'ovh' => $this->ovh($runtimeKey),
                'ispconfig' => $this->ispconfig($runtimeKey),
                'nextcloud' => $this->nextcloud($runtimeKey),
                default => [],
            };
        } catch (\Throwable) {
            return ['error' => 'unavailable'];
        }
    }

    /** @return array<string,mixed> */
    private function proxmox(string $runtimeKey, bool $refresh): array
    {
        $snap = $this->inventory->snapshot($runtimeKey, $refresh);
        if (!($snap['ok'] ?? false)) {
            return ['error' => 'provider_error'];
        }
        $nodes = [];
        foreach ($snap['nodes'] ?? [] as $node) {
            if (!is_array($node)) {
                continue;
            }
            $cpu = isset($node['cpu']) && is_numeric($node['cpu']) ? round((float) $node['cpu'] * 100, 1) : null;
            $mem = isset($node['mem'], $node['maxmem']) && is_numeric($node['mem']) && is_numeric($node['maxmem']) && (float) $node['maxmem'] > 0
                ? round(((float) $node['mem'] / (float) $node['maxmem']) * 100, 1) : null;
            $nodes[] = [
                'name' => (string) ($node['node'] ?? ''),
                'status' => (string) ($node['status'] ?? 'unknown'),
                'cpu_pct' => $cpu,
                'ram_pct' => $mem,
                'cores' => isset($node['maxcpu']) && is_numeric($node['maxcpu']) ? (float) $node['maxcpu'] : null,
            ];
        }
        $guests = [];
        foreach ($snap['guests'] ?? [] as $guest) {
            if (!is_array($guest) || !empty($guest['template'])) {
                continue;
            }
            $ramPct = null;
            if (isset($guest['memory'], $guest['memory_total']) && is_numeric($guest['memory']) && is_numeric($guest['memory_total']) && (float) $guest['memory_total'] > 0) {
                $ramPct = round(((float) $guest['memory'] / (float) $guest['memory_total']) * 100, 1);
            }
            $guests[] = [
                'id' => (string) ($guest['id'] ?? ''),
                'name' => (string) ($guest['name'] ?? ''),
                'kind' => ($guest['type'] ?? '') === 'lxc' ? 'lxc' : 'vm',
                'node' => (string) ($guest['node'] ?? ''),
                'status' => (string) ($guest['status'] ?? 'unknown'),
                'cpu_pct' => isset($guest['cpu']) && is_numeric($guest['cpu']) ? round((float) $guest['cpu'] * 100, 1) : null,
                'ram_pct' => $ramPct,
            ];
        }

        return ['nodes' => $nodes, 'guests' => $guests];
    }

    /** @return array<string,mixed> */
    private function portainer(string $runtimeKey, bool $refresh): array
    {
        $snap = $this->inventory->snapshot($runtimeKey, $refresh);
        if (!($snap['ok'] ?? false)) {
            return ['error' => 'provider_error'];
        }
        $environments = [];
        $containers = [];
        foreach ($snap['environments'] ?? [] as $env) {
            if (!is_array($env)) {
                continue;
            }
            $envId = (string) ($env['id'] ?? '');
            $envName = (string) ($env['name'] ?? $envId);
            $environments[] = [
                'id' => $envId,
                'name' => $envName,
                'status' => (string) ($env['status'] ?? 'unknown'),
                'running' => $env['running'] ?? null,
                'stopped' => $env['stopped'] ?? null,
            ];
            if (($env['status'] ?? '') !== 'online' || empty($env['docker']) || $envId === '') {
                continue;
            }
            try {
                foreach ($this->inventory->containers($envId, $runtimeKey) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $containers[] = [
                        'id' => substr((string) ($row['id'] ?? ''), 0, 12),
                        'name' => (string) ($row['name'] ?? ''),
                        'image' => (string) ($row['image'] ?? ''),
                        'status' => (string) ($row['status'] ?? 'unknown'),
                        'node' => $envName,
                    ];
                }
            } catch (\Throwable) {
                // Environment-level status remains authoritative if container list fails.
            }
        }

        return ['environments' => $environments, 'containers' => $containers];
    }

    /** @return array<string,mixed> */
    private function docker(string $runtimeKey, bool $refresh): array
    {
        $snap = $this->inventory->snapshot($runtimeKey, $refresh);
        if (!($snap['ok'] ?? false)) {
            return ['error' => 'provider_error'];
        }
        $containers = [];
        foreach ($snap['containers'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $containers[] = [
                'id' => substr((string) ($row['id'] ?? ''), 0, 12),
                'name' => (string) ($row['name'] ?? ''),
                'image' => (string) ($row['image'] ?? ''),
                'status' => (string) ($row['status'] ?? 'unknown'),
                'node' => 'local',
            ];
        }

        return ['containers' => $containers];
    }

    /** @return array<string,mixed> */
    private function opensearch(string $runtimeKey): array
    {
        $provider = $this->registry->get($runtimeKey) ?? throw new RuntimeException('provider_not_found');
        $health = self::data($provider->clusterHealth());
        $status = strtolower((string) ($health['status'] ?? 'unknown'));
        $active = isset($health['active_shards']) && is_numeric($health['active_shards']) ? (int) $health['active_shards'] : null;
        $total = isset($health['active_shards'], $health['unassigned_shards'], $health['initializing_shards'], $health['relocating_shards'])
            ? (int) $health['active_shards'] + (int) ($health['unassigned_shards'] ?? 0) + (int) ($health['initializing_shards'] ?? 0) + (int) ($health['relocating_shards'] ?? 0)
            : null;
        $cluster = [
            'status' => $status,
            'nodes' => isset($health['number_of_nodes']) ? (int) $health['number_of_nodes'] : null,
            'data_nodes' => isset($health['number_of_data_nodes']) ? (int) $health['number_of_data_nodes'] : null,
            'primary_shards' => isset($health['active_primary_shards']) ? (int) $health['active_primary_shards'] : null,
            'active_shards' => $active,
            'relocating' => isset($health['relocating_shards']) ? (int) $health['relocating_shards'] : null,
            'initializing' => isset($health['initializing_shards']) ? (int) $health['initializing_shards'] : null,
            'unassigned' => isset($health['unassigned_shards']) ? (int) $health['unassigned_shards'] : null,
            'active_percent' => $active !== null && $total !== null && $total > 0 ? round(($active / $total) * 100, 1) : null,
        ];

        $nodes = [];
        try {
            $cat = self::data($provider->request('GET', '/_cat/nodes', null, [
                'format' => 'json',
                'h' => 'name,ip,heap.percent,ram.percent,cpu,node.role,master',
            ]));
            if (array_is_list($cat)) {
                foreach ($cat as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $master = (string) ($row['master'] ?? '');
                    $nodes[] = [
                        'name' => (string) ($row['name'] ?? ''),
                        'ip' => (string) ($row['ip'] ?? ''),
                        'status' => 'online',
                        'cluster_manager' => $master === '*' ? 'active' : null,
                        'cpu_pct' => isset($row['cpu']) && is_numeric($row['cpu']) ? (float) $row['cpu'] : null,
                        'heap_pct' => isset($row['heap.percent']) && is_numeric($row['heap.percent']) ? (float) $row['heap.percent'] : null,
                        'ram_pct' => isset($row['ram.percent']) && is_numeric($row['ram.percent']) ? (float) $row['ram.percent'] : null,
                        'roles' => (string) ($row['node.role'] ?? ''),
                    ];
                }
            }
        } catch (\Throwable) {
            $nodes = [];
        }

        $indices = [];
        try {
            $list = self::data($provider->listIndices(['bytes' => 'b']));
            if (array_is_list($list)) {
                foreach (array_slice($list, 0, 40) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $indices[] = [
                        'index' => (string) ($row['index'] ?? ''),
                        'health' => (string) ($row['health'] ?? ''),
                        'status' => (string) ($row['status'] ?? ''),
                        'docs' => isset($row['docs.count']) && is_numeric($row['docs.count']) ? (int) $row['docs.count'] : null,
                        'store' => (string) ($row['store.size'] ?? ''),
                        'pri' => isset($row['pri']) ? (string) $row['pri'] : null,
                        'rep' => isset($row['rep']) ? (string) $row['rep'] : null,
                    ];
                }
            }
        } catch (\Throwable) {
            $indices = [];
        }

        $recoveries = [];
        try {
            $rec = self::data($provider->request('GET', '/_cat/recovery', null, [
                'format' => 'json',
                'active_only' => 'true',
            ]));
            if (array_is_list($rec)) {
                foreach (array_slice($rec, 0, 20) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $recoveries[] = [
                        'index' => (string) ($row['index'] ?? ''),
                        'shard' => (string) ($row['shard'] ?? ''),
                        'type' => (string) ($row['type'] ?? ''),
                        'stage' => (string) ($row['stage'] ?? ''),
                        'target' => (string) ($row['target_node'] ?? ''),
                    ];
                }
            }
        } catch (\Throwable) {
            $recoveries = [];
        }

        return [
            'cluster' => $cluster,
            'nodes' => $nodes,
            'indices' => $indices,
            'recoveries' => $recoveries,
        ];
    }

    /** @return array<string,mixed> */
    private function letsencrypt(string $runtimeKey, bool $refresh): array
    {
        $home = ProviderHome::snapshot($runtimeKey, $this->registry, $refresh);
        $certs = is_array($home['certificates'] ?? null) ? $home['certificates'] : [];
        $valid = 0;
        $expiring = 0;
        foreach ($certs as $cert) {
            if (!is_array($cert)) {
                continue;
            }
            $level = (string) ($cert['level'] ?? 'unknown');
            if ($level === 'ok') {
                $valid++;
            } elseif (in_array($level, ['soon', 'warning', 'critical'], true)) {
                $expiring++;
            }
        }

        return [
            'certificates' => $certs,
            'summary' => [
                'total' => count($certs),
                'valid' => $valid,
                'expiring' => $expiring,
                'unknown' => max(0, count($certs) - $valid - $expiring),
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function ovh(string $runtimeKey): array
    {
        $provider = $this->registry->get($runtimeKey) ?? throw new RuntimeException('provider_not_found');
        $ids = self::data($provider->listVps());
        if (!array_is_list($ids) || $ids === []) {
            return ['vps' => []];
        }
        $vps = [];
        foreach (array_slice($ids, 0, 50) as $id) {
            if (!is_string($id) && !is_int($id)) {
                continue;
            }
            $service = (string) $id;
            $entry = [
                'id' => $service,
                'name' => $service,
                'state' => 'unknown',
                'cpu_pct' => null,
                'ram_pct' => null,
            ];
            try {
                $detail = self::data($provider->getVps($service));
                $entry['name'] = (string) ($detail['displayName'] ?? $detail['name'] ?? $service);
                $entry['state'] = strtolower((string) ($detail['state'] ?? 'unknown'));
                if (isset($detail['vcore']) && is_numeric($detail['vcore'])) {
                    $entry['cores'] = (int) $detail['vcore'];
                }
                if (isset($detail['memoryLimit']) && is_numeric($detail['memoryLimit'])) {
                    $entry['memory_mb'] = (int) $detail['memoryLimit'];
                }
            } catch (\Throwable) {
                // Keep id-only row.
            }
            try {
                $mon = self::data($provider->request('GET', '/vps/' . rawurlencode($service) . '/monitoring', null, [
                    'period' => 'today',
                    'type' => 'cpu:used',
                ]));
                $values = is_array($mon['values'] ?? null) ? $mon['values'] : (is_array($mon) ? $mon : []);
                $lastCpu = self::lastMonitoringValue($values);
                if ($lastCpu !== null) {
                    $entry['cpu_pct'] = round($lastCpu, 1);
                }
            } catch (\Throwable) {
                // Optional monitoring.
            }
            try {
                $monMem = self::data($provider->request('GET', '/vps/' . rawurlencode($service) . '/monitoring', null, [
                    'period' => 'today',
                    'type' => 'mem:used',
                ]));
                $values = is_array($monMem['values'] ?? null) ? $monMem['values'] : (is_array($monMem) ? $monMem : []);
                $lastMem = self::lastMonitoringValue($values);
                if ($lastMem !== null) {
                    $entry['ram_pct'] = round($lastMem, 1);
                }
            } catch (\Throwable) {
                // Optional monitoring.
            }
            $vps[] = $entry;
        }

        return ['vps' => $vps];
    }

    /** @return array<string,mixed> */
    private function ispconfig(string $runtimeKey): array
    {
        $provider = $this->registry->get($runtimeKey) ?? throw new RuntimeException('provider_not_found');
        $services = [];
        try {
            foreach (self::data($provider->rpc('server_get_all')) as $row) {
                if (!is_array($row) || !isset($row['server_id'])) {
                    continue;
                }
                $flag = static fn (string $key): ?bool => array_key_exists($key, $row)
                    ? (bool) $row[$key]
                    : null;
                $services[] = [
                    'server_id' => (string) $row['server_id'],
                    'name' => (string) ($row['server_name'] ?? $row['server_id']),
                    'web' => $flag('web_server'),
                    'mail' => $flag('mail_server'),
                    'dns' => $flag('dns_server'),
                    'db' => $flag('db_server'),
                    'firewall' => $flag('firewall_server'),
                    'xmpp' => $flag('xmpp_server'),
                    'active' => !isset($row['active']) || (string) $row['active'] === '1' || (string) $row['active'] === 'y',
                ];
            }
        } catch (\Throwable) {
            $services = [];
        }
        $websites = [];
        try {
            $snap = HostingCloudWorkspace::snapshot('ispconfig', $provider, 0, '', ConfigLoader::instanceId($runtimeKey));
            foreach ($snap['websites'] ?? [] as $site) {
                if (!is_array($site)) {
                    continue;
                }
                $websites[] = [
                    'id' => (string) ($site['id'] ?? ''),
                    'domain' => (string) ($site['domain'] ?? ''),
                    'active' => (bool) ($site['active'] ?? false),
                ];
            }
        } catch (\Throwable) {
            $websites = [];
        }

        return ['services' => $services, 'websites' => $websites];
    }

    /** @return array<string,mixed> */
    private function nextcloud(string $runtimeKey): array
    {
        $provider = $this->registry->get($runtimeKey) ?? throw new RuntimeException('provider_not_found');
        try {
            $status = self::data($provider->status());
            $online = true;
            $version = (string) ($status['versionstring'] ?? $status['version'] ?? '');
            $maintenance = !empty($status['maintenance']);

            return [
                'status' => $maintenance ? 'maintenance' : 'online',
                'online' => $online && !$maintenance,
                'version' => $version !== '' ? $version : null,
            ];
        } catch (\Throwable) {
            return ['status' => 'offline', 'online' => false, 'version' => null];
        }
    }

    /** @param mixed $values */
    private static function lastMonitoringValue(mixed $values): ?float
    {
        if (!is_array($values) || $values === []) {
            return null;
        }
        $last = null;
        foreach ($values as $point) {
            if (is_array($point)) {
                $v = $point['value'] ?? $point['y'] ?? $point[1] ?? null;
                if (is_numeric($v)) {
                    $last = (float) $v;
                }
            } elseif (is_numeric($point)) {
                $last = (float) $point;
            }
        }

        return $last;
    }

    private static function data(ResponseInterface $response): array
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) {
            throw new RuntimeException('provider_error');
        }
        if (!is_array($result['data'])) {
            throw new RuntimeException('provider_error');
        }

        return $result['data'];
    }
}
