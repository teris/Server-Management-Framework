<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/** Read-only dashboard projection. No totals are inferred from inaccessible data. */
final class DashboardOverview
{
    public static function workspaceUrl(string $id, string $view = '', ?string $instance = null): string
    {
        $type = ConfigLoader::providerType($id);
        $instance = $instance ?? (ConfigLoader::splitRuntimeKey($id)['instance'] ?? null);
        $params = match ($type) {
            'nextcloud' => ['view' => $view !== '' ? $view : 'users'],
            'ovh' => ['view' => in_array($view, ['overview', 'vps', 'dedicated', 'domains', 'ips'], true) ? $view : 'overview'],
            default => $view !== '' ? ['view' => $view] : [],
        };
        // Omit default so single-instance links stay ?route=type&view=… without noise.
        if (is_string($instance) && $instance !== '' && $instance !== 'default') {
            $params['instance'] = $instance;
        }
        return View::url($type, $params);
    }
    public function __construct(private readonly ProviderRegistry $registry, private readonly Inventory $inventory) {}

    public function cached(string $id): array
    {
        return ReadCache::peek('overview-v1:' . $id) ?? ['ok' => false, 'pending' => true];
    }

    public function snapshot(string $id, bool $refresh = false): array
    {
        return ReadCache::remember('overview-v1:' . $id, function () use ($id): array {
            $type = ConfigLoader::providerType($id);
            $result = ['ok' => true, 'health' => 'healthy', 'permission_limited' => false, 'metrics' => [], 'issues' => [], 'capacities' => [], 'totals' => [],
                'provider_type' => $type, 'instance_id' => ConfigLoader::instanceId($id)];
            try {
                $provider = $this->registry->get($id) ?? throw new RuntimeException('provider_not_found');
                $probe = ProviderHealth::check($id, $this->registry);
                $result['duration_ms'] = $probe['duration_ms'];
                $result['http_status'] = $probe['status'];
                if (!$probe['ok']) throw new RuntimeException($probe['error']);
                switch ($type) {
                    case 'proxmox':
                        $snapshot = $this->inventory->snapshot($id);
                        if (!$snapshot['ok']) throw new RuntimeException('provider_error');
                        $limited = in_array('proxmox_vm_visibility', $snapshot['warnings'] ?? [], true);
                        $result['permission_limited'] = $limited;
                        $nodeAudit = !in_array('proxmox_node_visibility', $snapshot['warnings'] ?? [], true);
                        foreach ($snapshot['warnings'] ?? [] as $warning) self::issue($result, $warning);
                        $guests = array_filter($snapshot['guests'], static fn ($row) => !$row['template']);
                        $vm = count(array_filter($guests, static fn ($row) => $row['type'] === 'qemu'));
                        $lxc = count($guests) - $vm;
                        self::metric($result, 'nodes', count($snapshot['nodes']));
                        self::metric($result, 'virtual_machines', $limited ? null : $vm);
                        self::metric($result, 'lxc_containers', $limited ? null : $lxc);
                        self::metric($result, 'running', $limited ? null : count(array_filter($guests, static fn ($row) => $row['status'] === 'running')));
                        self::metric($result, 'stopped', $limited ? null : count(array_filter($guests, static fn ($row) => $row['status'] !== 'running')));
                        self::metric($result, 'overview_templates', $limited ? null : count($snapshot['guests']) - count($guests));
                        $result['totals'] = ['nodes' => count($snapshot['nodes']), 'guests' => $limited ? null : count($guests), 'guests_running' => $limited ? null : $snapshot['running']];
                        foreach ($snapshot['nodes'] as $node) {
                            $result['capacities'][] = ['name' => (string) $node['node'], 'state' => $node['status'] ?? 'unknown',
                                'cpu' => $nodeAudit && self::number($node['cpu'] ?? null) !== null ? (float) $node['cpu'] * 100 : null,
                                'cores' => $nodeAudit ? self::number($node['maxcpu'] ?? null) : null, 'memory_used' => $nodeAudit ? self::number($node['mem'] ?? null) : null,
                                'memory_total' => $nodeAudit ? self::number($node['maxmem'] ?? null) : null, 'disk_used' => $nodeAudit ? self::number($node['disk'] ?? null) : null, 'disk_total' => $nodeAudit ? self::number($node['maxdisk'] ?? null) : null];
                            if (($node['status'] ?? '') === 'offline') self::issue($result, 'overview_node_offline');
                        }
                        break;
                    case 'portainer':
                        $snapshot = $this->inventory->snapshot($id);
                        if (!$snapshot['ok']) throw new RuntimeException('provider_error');
                        $environments = $snapshot['environments'];
                        $docker = array_filter($environments, static fn ($row) => $row['docker']);
                        $complete = $docker !== [] && count(array_filter($docker, static fn ($row) => $row['running'] !== null && $row['stopped'] !== null)) === count($docker);
                        $running = $complete ? array_sum(array_column($docker, 'running')) : null;
                        $stopped = $complete ? array_sum(array_column($docker, 'stopped')) : null;
                        self::metric($result, 'environments', count($environments));
                        self::metric($result, 'containers', $complete ? $running + $stopped : null);
                        self::metric($result, 'running', $running);
                        self::metric($result, 'stopped', $stopped);
                        self::optional($result, function () use (&$result): void { self::metric($result, 'stacks', count($this->inventory->stacks())); });
                        if (!$complete && $docker) self::issue($result, 'overview_incomplete_counts');
                        $result['totals'] = ['containers' => $complete ? $running + $stopped : null, 'environments' => count($environments)];
                        foreach ($environments as $environment) {
                            if ($environment['status'] === 'offline') self::issue($result, 'overview_environment_offline');
                            $result['capacities'][] = ['name' => $environment['name'], 'state' => $environment['status'], 'cpu' => null,
                                'cores' => $environment['cpu'], 'memory_total' => $environment['memory'], 'memory_used' => null, 'disk_total' => null, 'disk_used' => null];
                        }
                        break;
                    case 'ispconfig':
                        $snapshot = HostingCloudWorkspace::snapshot($type, $provider, 0, '', ConfigLoader::instanceId($id));
                        self::metric($result, 'overview_websites', count($snapshot['websites']));
                        self::metric($result, 'overview_active_sites', count(array_filter($snapshot['websites'], static fn ($row) => $row['active'])));
                        self::metric($result, 'overview_inactive_sites', count(array_filter($snapshot['websites'], static fn ($row) => !$row['active'])));
                        self::metric($result, 'overview_dns_zones', $snapshot['warnings'] ? null : count($snapshot['zones']));
                        foreach ($snapshot['warnings'] as $warning) self::issue($result, 'overview_partial');
                        $result['totals']['websites'] = count($snapshot['websites']);
                        break;
                    case 'nextcloud':
                        $result['url']=self::workspaceUrl($id, '', ConfigLoader::instanceId($id));
                        $status = self::data($provider->status());
                        self::metric($result, 'overview_version', $status['versionstring'] ?? $status['version'] ?? null, 'text');
                        if (!empty($status['maintenance'])) self::issue($result, 'overview_maintenance');
                        if (!empty($status['needsDbUpgrade'])) self::issue($result, 'overview_upgrade_needed');
                        self::optional($result, function () use ($provider, &$result): void {
                            $info = self::data($provider->serverInfo());
                            $storage = $info['nextcloud']['storage'] ?? [];
                            $system = $info['nextcloud']['system'] ?? [];
                            // serverinfo num_users counts seen users, not all provisioned accounts.
                            foreach (['num_users' => 'overview_seen_users', 'num_disabled_users' => 'overview_disabled_users', 'num_files' => 'overview_files'] as $key => $label) self::metric($result, $label, self::number($storage[$key] ?? null));
                            self::metric($result, 'overview_active_24h', self::number($info['activeUsers']['last24hours'] ?? null));
                            self::metric($result, 'overview_shares', self::number($info['nextcloud']['shares']['num_shares'] ?? null));
                            self::metric($result, 'overview_free_storage', self::number($system['freespace'] ?? null), 'bytes');
                            // Nextcloud serverinfo reports memory in KiB; negative sentinels are unknown.
                            $total = self::number($system['mem_total'] ?? null);
                            $free = self::number($system['mem_free'] ?? null);
                            $result['capacities'][] = ['name' => 'Nextcloud', 'state' => 'online', 'cpu' => null, 'cores' => self::number($system['cpunum'] ?? null),
                                'memory_total' => $total === null ? null : $total * 1024,
                                'memory_used' => $total !== null && $free !== null && $free <= $total ? ($total - $free) * 1024 : null,
                                'disk_used' => null, 'disk_total' => null];
                        });
                        self::optional($result, function () use ($provider, &$result): void {
                            $users = self::data($provider->listUsers(['limit' => 200, 'offset' => 0]))['users'] ?? null;
                            $count = is_array($users) && count($users) < 200 ? count($users) : null;
                            self::metric($result, 'overview_cloud_users', $count);
                            $result['totals']['cloud_users'] = $count;
                            if ($count === null) self::issue($result, 'overview_incomplete_counts');
                        });
                        self::optional($result, function () use ($provider, &$result): void {
                            $groups = self::data($provider->listGroups(['limit' => 200, 'offset' => 0]))['groups'] ?? null;
                            self::metric($result, 'overview_groups', is_array($groups) && count($groups) < 200 ? count($groups) : null);
                            if (!is_array($groups) || count($groups) >= 200) self::issue($result, 'overview_incomplete_counts');
                        });
                        break;
                    case 'opensearch':
                        $health = self::data($provider->clusterHealth());
                        $state = strtolower((string) ($health['status'] ?? 'unknown'));
                        self::metric($result, 'overview_cluster_health', in_array($state, ['green','yellow','red'], true) ? 'overview_health_' . $state : null, 'translation');
                        self::metric($result, 'nodes', self::number($health['number_of_nodes'] ?? null));
                        self::metric($result, 'overview_active_shards', self::number($health['active_shards'] ?? null));
                        self::metric($result, 'overview_unassigned_shards', self::number($health['unassigned_shards'] ?? null));
                        if ($state === 'yellow') self::issue($result, 'overview_cluster_yellow');
                        elseif ($state === 'red') self::issue($result, 'overview_cluster_red', 'danger');
                        elseif ($state !== 'green') self::issue($result, 'overview_partial');
                        self::optional($result, function () use ($provider, &$result): void {
                            $indices = self::data($provider->listIndices(['bytes' => 'b']));
                            if (!array_is_list($indices)) throw new RuntimeException('overview_partial');
                            self::metric($result, 'overview_indices', count($indices));
                            $result['totals']['indices'] = count($indices);
                        });
                        break;
                    case 'docker':
                        $containers = self::data($provider->listContainers());
                        if (!array_is_list($containers)) throw new RuntimeException('overview_partial');
                        self::metric($result, 'containers', count($containers));
                        self::metric($result, 'running', count(array_filter($containers, static fn ($row) => ($row['State'] ?? '') === 'running')));
                        self::optional($result, function () use ($provider, &$result): void { self::metric($result, 'overview_images', count(self::data($provider->listImages()))); });
                        break;
                    case 'ovh':
                        foreach (['listVps' => ['overview_vps', 'vps'], 'listDedicated' => ['overview_dedicated', 'dedicated'], 'listDomains' => ['overview_domains', 'domains'], 'listIps' => ['overview_ips', 'ips']] as $method => $meta) {
                            self::optional($result, function () use ($provider, $method, $meta, &$result): void {
                                self::metric($result, $meta[0], count(self::data($provider->{$method}())));
                                $result['metrics'][array_key_last($result['metrics'])]['url'] = self::workspaceUrl($id, $meta[1]);
                            });
                        }
                        $result['url'] = self::workspaceUrl($id);
                        break;
                    case 'opengamepanel':
                        $agents = self::data($provider->listAgents());
                        $agents = $agents['servers'] ?? $agents;
                        self::metric($result, 'overview_game_agents', is_array($agents) ? count($agents) : null);
                        break;
                    case 'letsencrypt':
                        $response = $provider->listCertificates();
                        $wire = $response->jsonSerialize();
                        if ($wire['success'] && !is_array($wire['data'])) {
                            self::metric($result, 'overview_certificates', null);
                            self::issue($result, 'overview_structured_missing');
                            break;
                        }
                        $certificates = self::data($response);
                        $certificates = $certificates['certificates'] ?? $certificates;
                        self::metric($result, 'overview_certificates', array_is_list($certificates) ? count($certificates) : null);
                        if (!array_is_list($certificates)) self::issue($result, 'overview_partial');
                        break;
                    default: throw new RuntimeException('provider_not_found');
                }
                if (!$result['metrics']) throw new RuntimeException('provider_error');
            } catch (\Throwable $error) {
                $result['ok'] = false;
                self::issue($result, in_array($error->getMessage(), ['overview_auth_failed', 'overview_forbidden'], true) ? $error->getMessage() : 'provider_error', 'danger');
            }
            if ($result['issues']) {
                $danger = count(array_filter($result['issues'], static fn ($issue) => $issue['severity'] === 'danger')) > 0;
                $result['health'] = $danger ? 'danger' : 'warning';
                $result['limited_access'] = true;
            }
            $result['checked_at'] = gmdate('Y-m-d H:i:s');
            return $result;
        }, $refresh);
    }

    private static function data(ResponseInterface $response): array
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) throw new RuntimeException(match ($result['status_code']) { 401 => 'overview_auth_failed', 403 => 'overview_forbidden', default => 'provider_error' });
        if (!is_array($result['data'])) throw new RuntimeException('overview_partial');
        return $result['data'];
    }

    private static function number(mixed $value): int|float|null
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value >= 0 ? $value + 0 : null;
    }

    private static function metric(array &$result, string $label, mixed $value, string $format = 'number'): void
    {
        $result['metrics'][] = ['label' => $label, 'value' => $value, 'format' => $format];
    }

    private static function issue(array &$result, string $key, string $severity = 'warning'): void
    {
        foreach ($result['issues'] as $issue) if ($issue['key'] === $key) return;
        $result['issues'][] = ['key' => $key, 'severity' => $severity];
    }

    private static function optional(array &$result, callable $load): void
    {
        try { $load(); } catch (\Throwable $error) {
            self::issue($result, in_array($error->getMessage(), ['overview_auth_failed', 'overview_forbidden'], true) ? $error->getMessage() : 'overview_partial');
        }
    }

    public static function format(mixed $value, string $format = 'number'): string
    {
        if ($value === null) return '—';
        if ($format === 'bytes') return View::bytes($value);
        if ($format === 'translation') return t($value);
        if ($format === 'text') return (string) $value;
        return number_format((float) $value, is_float($value) && floor($value) !== $value ? 1 : 0, LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? ',' : '.', LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? '.' : ',');
    }

    public static function fragment(string $part, string $id, array $module, array $snapshot): string
    {
        if (!in_array($part, ['issues', 'capacity','health'], true)) throw new RuntimeException('request_failed');
        $escape = View::escape(...); $t = View::t(...);
        ob_start();
        require dirname(__DIR__, 2) . '/views/dashboard-' . $part . '.php';
        return ob_get_clean();
    }
}
