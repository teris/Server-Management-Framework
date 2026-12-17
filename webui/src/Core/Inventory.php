<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/** Normalized UI inventory; all remote access goes through the public SDK. */
final class Inventory
{
    public function __construct(private readonly ProviderRegistry $registry, private readonly string $revision) {}
    public function configurationRevision(): string { return $this->revision; }

    public static function data(ResponseInterface $response, bool $proxmox = false): array
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) {
            throw new RuntimeException('provider_error');
        }
        $data = $proxmox ? ($result['data']['data'] ?? null) : $result['data'];
        if (!is_array($data)) {
            throw new RuntimeException('provider_error');
        }
        return $data;
    }

    public function snapshot(string $id, bool $refresh = false): array
    {
        return ReadCache::remember('snapshot:' . $id, function () use ($id): array {
            $type = ConfigLoader::providerType($id);
            try {
                return match ($type) {
                'proxmox' => $this->proxmox($id),
                'portainer' => $this->portainer($id),
                'docker' => $this->docker($id),
                'ispconfig', 'nextcloud' => class_exists(HostingCloudWorkspace::class)
                    ? HostingCloudWorkspace::summary($type, $this->registry, ConfigLoader::instanceId($id)) : ['ok' => true, 'configured_only' => true],
                default => ['ok' => true, 'configured_only' => true],
                };
            } catch (\Throwable) {
                return ['ok' => false, 'error' => 'provider_error'];
            }
        }, $refresh);
    }

    public function cachedSnapshot(string $id): array
    {
        return ReadCache::peek('snapshot:' . $id) ?? ['ok' => false, 'pending' => true];
    }

    private function proxmox(string $runtimeKey = 'proxmox'): array
    {
        $provider = $this->registry->get($runtimeKey);
        if (!$provider) {
            throw new RuntimeException('provider_not_found');
        }
        $nodes = self::data($provider->listNodes(), true);
        $resources = self::data($provider->request('GET', '/cluster/resources', query: ['type' => 'vm']), true);
        $warnings = [];
        if ($resources === []) {
            try {
                $permissions = self::data($provider->request('GET', '/access/permissions'), true);
                foreach (['VM.Audit' => 'proxmox_vm_visibility', 'Sys.Audit' => 'proxmox_node_visibility', 'Datastore.Audit' => 'proxmox_storage_visibility'] as $privilege => $message) {
                    $visible = false;
                    foreach ($permissions as $grants) {
                        if (is_array($grants) && !empty($grants[$privilege])) $visible = true;
                    }
                    if (!$visible) $warnings[] = $message;
                }
            } catch (\Throwable) {
                // A failed optional privilege probe does not hide readable resources.
            }
        }
        $guests = [];
        foreach ($resources as $row) {
            if (!is_array($row) || !in_array($row['type'] ?? '', ['qemu', 'lxc'], true)) {
                continue;
            }
            $guests[] = [
                'id' => (string) ($row['vmid'] ?? ''), 'name' => (string) ($row['name'] ?? $row['vmid'] ?? ''),
                'node' => (string) ($row['node'] ?? ''), 'type' => $row['type'],
                'status' => ($row['status'] ?? '') === 'running' ? 'running' : 'stopped',
                'cpu' => isset($row['cpu']) ? (float) $row['cpu'] : null,
                'memory' => isset($row['mem']) ? (int) $row['mem'] : null,
                'memory_total' => isset($row['maxmem']) ? (int) $row['maxmem'] : null,
                'disk' => isset($row['maxdisk']) ? (int) $row['maxdisk'] : null,
                'template' => (bool) ($row['template'] ?? false),
            ];
        }
        usort($guests, static fn (array $a, array $b) => (int) $a['id'] <=> (int) $b['id']);
        return ['ok' => true, 'warnings' => $warnings, 'limited_access' => $warnings !== [], 'nodes' => $nodes, 'guests' => $guests, 'running' => count(array_filter(
            $guests, static fn (array $row) => $row['status'] === 'running'
        ))];
    }

    private function portainer(string $runtimeKey = 'portainer'): array
    {
        $provider = $this->registry->get($runtimeKey);
        if (!$provider) {
            throw new RuntimeException('provider_not_found');
        }
        $rows = self::data($provider->listEnvironments());
        $environments = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $snapshot = $row['Snapshots'][0] ?? [];
            $environments[] = [
                'id' => (string) ($row['Id'] ?? ''), 'name' => (string) ($row['Name'] ?? $row['Id'] ?? ''),
                'status' => match ((int) ($row['Status'] ?? 0)) { 1 => 'online', 2 => 'offline', default => 'unknown' },
                'docker' => in_array((int) ($row['Type'] ?? 1), [1, 2, 4], true),
                'running' => isset($snapshot['RunningContainerCount']) ? (int) $snapshot['RunningContainerCount'] : null,
                'stopped' => isset($snapshot['StoppedContainerCount']) ? (int) $snapshot['StoppedContainerCount'] : null,
                'cpu' => isset($snapshot['TotalCPU']) ? (int) $snapshot['TotalCPU'] : null,
                'memory' => isset($snapshot['TotalMemory']) ? (int) $snapshot['TotalMemory'] : null,
            ];
        }
        $knownCounts = count(array_filter($environments, static fn ($row) => $row['running'] !== null)) > 0;
        return ['ok' => true, 'environments' => $environments,
            'running' => $knownCounts ? array_sum(array_column($environments, 'running')) : null,
            'stopped' => $knownCounts ? array_sum(array_column($environments, 'stopped')) : null];
    }

    private function docker(string $runtimeKey = 'docker'): array
    {
        $containers = $this->containers('', $runtimeKey);
        $running = count(array_filter($containers, static fn (array $row) => $row['status'] === 'running'));
        $paused = count(array_filter($containers, static fn (array $row) => $row['status'] === 'paused'));
        $instanceId = ConfigLoader::instanceId($runtimeKey);
        $assets = ['image_count' => 0, 'volume_count' => 0, 'network_count' => 0];
        try {
            $assets = DockerResources::inventory($this->registry, $instanceId);
        } catch (\Throwable) {
            // Asset counts are optional; container list remains authoritative.
        }
        return [
            'ok' => true,
            'containers' => $containers,
            'running' => $running,
            'paused' => $paused,
            'stopped' => count($containers) - $running - $paused,
            'image_count' => (int) ($assets['image_count'] ?? 0),
            'volume_count' => (int) ($assets['volume_count'] ?? 0),
            'network_count' => (int) ($assets['network_count'] ?? 0),
        ];
    }

    public function containers(string $environment = '', string $provider = 'portainer'): array
    {
        $type = ConfigLoader::providerType($provider);
        $key = $type === 'docker'
            ? 'containers:' . $provider
            : 'containers:' . $provider . ':' . $environment;
        return ReadCache::remember($key, fn () => $this->loadContainers($environment, $provider));
    }

    private function loadContainers(string $environment, string $provider = 'portainer'): array
    {
        $type = ConfigLoader::providerType($provider);
        $instanceId = ConfigLoader::instanceId($provider);
        $instance = $this->registry->get($type, $instanceId) ?? throw new RuntimeException('provider_not_found');
        $rows = $type === 'docker'
            ? self::data($instance->listContainers())
            : self::data($instance->listContainers($environment));
        return ContainerWorkspace::project($rows);
    }

    public function stacks(string $environment = ''): array
    {
        return ReadCache::remember('stacks:' . $environment, fn () => $this->loadStacks($environment));
    }

    private function loadStacks(string $environment): array
    {
        $provider = $this->registry->get('portainer') ?? throw new RuntimeException('provider_not_found');
        $rows = self::data($provider->listStacks());
        return array_values(array_filter($rows, static fn (array $row): bool =>
            $environment === '' || (string) ($row['EndpointId'] ?? '') === $environment));
    }

    public function metadata(string $provider, string $target, string $kind = ''): array
    {
        return ReadCache::remember('metadata:' . $provider . ':' . $target . ':' . $kind, fn () => $this->loadMetadata($provider, $target, $kind));
    }

    private function loadMetadata(string $provider, string $target, string $kind): array
    {
        $instance = $this->registry->get($provider) ?? throw new RuntimeException('provider_not_found');
        if ($provider === 'proxmox') {
            $nodes = self::data($instance->listNodes(), true);
            if (!in_array($target, array_column($nodes, 'node'), true)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $encoded = rawurlencode($target);
            $metadata = [
                'storage' => self::data($instance->request('GET', '/nodes/' . $encoded . '/storage'), true),
                'network' => self::data($instance->listNetwork($target), true),
            ];
            foreach(['cpu_types'=>'/nodes/'.$encoded.'/capabilities/qemu/cpu','vnets'=>'/cluster/sdn/vnets'] as $name=>$path){
                try{$metadata[$name]=self::data($instance->request('GET',$path),true);}catch(\Throwable){$metadata[$name]=[];}
            }
            $ids = array_map('intval', array_column($this->snapshot('proxmox')['guests'] ?? [], 'id'));
            $metadata['next_id'] = min(999999999, max(100, ($ids ? max($ids) : 99) + 1));
            if (in_array($kind, ['vm', 'lxc'], true)) {
                $content = $kind === 'vm' ? 'iso' : 'vztmpl';
                $metadata['images'] = [];
                foreach ($metadata['storage'] as $storage) {
                    if (!in_array($content, explode(',', $storage['content'] ?? ''), true) || !($storage['active'] ?? 1)) continue;
                    try {
                        $files = self::data($instance->request('GET', '/nodes/' . $encoded . '/storage/' . rawurlencode($storage['storage']) . '/content', query: ['content' => $content]), true);
                        foreach ($files as $file) {
                            if (isset($file['volid'])) $metadata['images'][(string) $file['volid']] = (string) $file['volid'];
                        }
                    } catch (\Throwable) {
                        // Other readable storages remain available if a source is restricted.
                    }
                }
            }
            return $metadata;
        }
        $found = array_filter($this->snapshot('portainer')['environments'] ?? [], static fn ($row) => $row['id'] === $target && $row['docker']);
        if (!$found) {
            throw new RuntimeException('resource_target_invalid');
        }
        return ['environment' => array_values($found)[0]];
    }
}
