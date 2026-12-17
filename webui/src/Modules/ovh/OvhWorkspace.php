<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\Ovh;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\ActionPolicy;
use Smf\WebUi\Core\Auth;
use Smf\WebUi\Core\Csrf;
use Smf\WebUi\Core\DatabaseManager;
use Smf\WebUi\Core\Inventory;
use Smf\WebUi\Core\ReadCache;
use Smf\WebUi\Core\View;
use function Smf\WebUi\Core\t;

/** OVH first-class workspace: inventory tabs and confirmed mutations via public SDK APIs. */
final class OvhWorkspace
{
    private const TABS = ['overview', 'vps', 'dedicated', 'domains', 'ips'];
    private const ACTIONS = [
        'reboot_vps', 'reboot_dedicated', 'dns_create', 'dns_bulk', 'dns_update', 'dns_delete', 'dns_refresh',
        'move_failover', 'create_virtual_mac', 'delete_virtual_mac',
    ];
    private const DNS_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV'];
    private const BULK_MAX_ROWS = 20;
    private static string $activeInstance = 'default';

    private static function provider(ProviderRegistry $registry): \Smf\Sdk\Providers\Provider
    {
        return $registry->get('ovh', self::$activeInstance) ?? throw new RuntimeException('provider_not_found');
    }


    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = 'ovh';
        $instanceContext = $route['instance_context'] ?? \Smf\WebUi\Core\InstanceContext::resolve('ovh', $registry);
        self::$activeInstance = (string) ($instanceContext['instance'] ?? 'default');
        if (!isset($providers[$providerId]) || self::$activeInstance === '' || $registry->get('ovh', self::$activeInstance) === null) {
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
            self::action($registry, $inventory, $auth, $database);
            return;
        }
        if (!in_array($view, self::TABS, true)) {
            http_response_code(404);
            throw new RuntimeException('not_found');
        }
        $refresh = ($_GET['refresh'] ?? '') === '1';
        $snapshot = self::snapshot($registry, $refresh);
        $detail = null;
        $records = [];
        $virtualMacs = [];
        $ipInventory = ['ok' => true, 'blocks' => []];
        $catalog = ['vps' => [], 'dedicated' => []];
        $addressHints = [];
        $error = $snapshot['ok'] ? null : 'provider_error';
        $zone = is_string($_GET['zone'] ?? null) ? (string) $_GET['zone'] : '';
        $service = is_string($_GET['service'] ?? null) ? (string) $_GET['service'] : '';
        $ip = is_string($_GET['ip'] ?? null) ? (string) $_GET['ip'] : '';
        try {
            if ($view === 'vps') {
                $catalog['vps'] = self::serviceCatalog($registry, 'vps', $snapshot['vps'] ?? [], $refresh);
                if ($service !== '') {
                    $detail = self::serviceDetail($registry, 'vps', $service);
                }
            } elseif ($view === 'dedicated') {
                $catalog['dedicated'] = self::serviceCatalog($registry, 'dedicated', $snapshot['dedicated'] ?? [], $refresh);
                if ($service !== '') {
                    $detail = self::serviceDetail($registry, 'dedicated', $service);
                    $virtualMacs = self::virtualMacs($registry, $service);
                }
            } elseif ($view === 'domains' && $zone !== '') {
                if (!in_array($zone, $snapshot['zones'], true)) {
                    throw new RuntimeException('resource_target_invalid');
                }
                $records = self::dnsRecords($registry, $zone);
                $addressHints = self::addressHints($registry, $refresh);
            } elseif ($view === 'ips') {
                $ipInventory = self::ipInventory($registry, $refresh);
                if (!$ipInventory['ok'] && $error === null) {
                    $error = 'provider_error';
                }
                if ($ip !== '') {
                    $detail = self::ipBlockDetail($ipInventory, $ip);
                }
            }
        } catch (\Throwable $exception) {
            $error = View::error($exception);
        }
        $module = 'ovh';
        require $route['directory'] . '/workspace-view.php';
    }

    public static function snapshot(ProviderRegistry $registry, bool $refresh = false): array
    {
        return ReadCache::remember('ovh:workspace:' . self::$activeInstance, static function () use ($registry): array {
            $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
            try {
                $vps = self::names(Inventory::data($provider->listVps()));
                $dedicated = self::names(Inventory::data($provider->listDedicated()));
                $domains = self::names(Inventory::data($provider->listDomains()));
                $zones = self::names(Inventory::data($provider->listDnsZones()));
                $ips = self::names(Inventory::data($provider->listIps()));
                return [
                    'ok' => true,
                    'vps' => $vps,
                    'dedicated' => $dedicated,
                    'domains' => $domains,
                    'zones' => $zones,
                    'ips' => $ips,
                    'counts' => [
                        'vps' => count($vps),
                        'dedicated' => count($dedicated),
                        'domains' => count($domains),
                        'zones' => count($zones),
                        'ips' => count($ips),
                    ],
                ];
            } catch (\Throwable) {
                return ['ok' => false, 'vps' => [], 'dedicated' => [], 'domains' => [], 'zones' => [], 'ips' => [], 'counts' => []];
            }
        }, $refresh);
    }

    private static function names(mixed $data): array
    {
        if (!is_array($data)) {
            throw new RuntimeException('provider_error');
        }
        $result = [];
        foreach ($data as $row) {
            if (is_string($row) && $row !== '') {
                $result[] = $row;
            } elseif (is_array($row)) {
                $name = (string) ($row['name'] ?? $row['serviceName'] ?? $row['ip'] ?? $row['id'] ?? '');
                if ($name !== '') {
                    $result[] = $name;
                }
            }
        }
        return array_values(array_unique($result));
    }

    /** Cached display labels/state for list rows; geometry-free, no secrets. */
    public static function serviceCatalog(ProviderRegistry $registry, string $kind, array $ids, bool $refresh = false): array
    {
        if (!in_array($kind, ['vps', 'dedicated'], true)) {
            return [];
        }
        $ids = array_values(array_filter($ids, static fn ($id): bool => is_string($id) && $id !== ''));
        return ReadCache::remember('ovh:catalog:' . $kind, static function () use ($registry, $kind, $ids): array {
            $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
            $rows = [];
            foreach (array_slice($ids, 0, 80) as $id) {
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $id)) {
                    continue;
                }
                try {
                    $data = Inventory::data($kind === 'vps' ? $provider->getVps($id) : $provider->getDedicated($id));
                    $rows[] = self::projectService($kind, $id, is_array($data) ? $data : []);
                } catch (\Throwable) {
                    $rows[] = ['id' => $id, 'name' => $id, 'state' => '', 'ip' => '', 'os' => '', 'model' => '', 'zone' => ''];
                }
            }
            return $rows;
        }, $refresh);
    }

    private static function projectService(string $kind, string $service, array $data): array
    {
        $name = trim((string) ($data['displayName'] ?? $data['name'] ?? $service));
        if ($name === '') {
            $name = $service;
        }
        $model = (string) ($data['model'] ?? $data['commercialRange'] ?? $data['serverId'] ?? '');
        $zone = (string) ($data['zone'] ?? $data['datacenter'] ?? '');
        $os = (string) ($data['os'] ?? $data['netbootMode'] ?? '');
        $ip = (string) ($data['ip'] ?? $data['ips'][0] ?? '');
        if (is_array($data['ips'] ?? null) && $ip === '') {
            foreach ($data['ips'] as $candidate) {
                if (is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $ip = $candidate;
                    break;
                }
            }
        }
        return [
            'id' => $service,
            'name' => $name,
            'state' => (string) ($data['state'] ?? $data['status'] ?? ''),
            'ip' => $ip,
            'os' => $os,
            'model' => is_scalar($model) ? (string) $model : '',
            'zone' => is_scalar($zone) ? (string) $zone : '',
            'memory' => isset($data['memoryLimit']) && is_numeric($data['memoryLimit']) ? (int) $data['memoryLimit'] : null,
            'vcore' => isset($data['vcore']) && is_numeric($data['vcore']) ? (int) $data['vcore'] : null,
            'link_speed' => isset($data['linkSpeed']) && is_numeric($data['linkSpeed']) ? (int) $data['linkSpeed'] : null,
            'monitoring' => array_key_exists('monitoring', $data) ? (bool) $data['monitoring'] : null,
            'reverse' => (string) ($data['reverse'] ?? ''),
            'kind' => $kind,
        ];
    }

    private static function serviceDetail(ProviderRegistry $registry, string $kind, string $service): array
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $service)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
        $response = $kind === 'vps' ? $provider->getVps($service) : $provider->getDedicated($service);
        $data = Inventory::data($response);
        if (!is_array($data)) {
            $data = [];
        }
        $detail = self::projectService($kind, $service, $data);
        $detail['raw'] = $data;
        $detail['ips'] = [];
        $detail['gateway'] = '';
        $detail['hardware'] = [];
        $detail['network'] = [];
        if ($kind === 'vps') {
            try {
                $ips = Inventory::data($provider->listVpsIps($service));
                if (is_array($ips)) {
                    foreach ($ips as $row) {
                        if (is_string($row) && filter_var($row, FILTER_VALIDATE_IP)) {
                            $detail['ips'][] = $row;
                        } elseif (is_array($row)) {
                            $candidate = (string) ($row['ipAddress'] ?? $row['ip'] ?? '');
                            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                                $detail['ips'][] = $candidate;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Optional enrichment; detail still usable.
            }
            if ($detail['ip'] === '' && $detail['ips'] !== []) {
                $detail['ip'] = $detail['ips'][0];
            }
        } else {
            if ($detail['ip'] !== '') {
                $detail['ips'][] = $detail['ip'];
            }
            try {
                $hardware = Inventory::data($provider->getDedicatedHardware($service));
                if (is_array($hardware)) {
                    $detail['hardware'] = [
                        'cpu' => (string) ($hardware['processorName'] ?? $hardware['description'] ?? ''),
                        'cores' => isset($hardware['numberOfCores']) && is_numeric($hardware['numberOfCores']) ? (int) $hardware['numberOfCores'] : null,
                        'threads' => isset($hardware['numberOfThreads']) && is_numeric($hardware['numberOfThreads']) ? (int) $hardware['numberOfThreads'] : null,
                        'memory_mb' => isset($hardware['memorySize']['value']) && is_numeric($hardware['memorySize']['value'])
                            ? (int) $hardware['memorySize']['value']
                            : (isset($hardware['memorySize']) && is_numeric($hardware['memorySize']) ? (int) $hardware['memorySize'] : null),
                        'disk' => (string) ($hardware['diskGroups'][0]['diskType'] ?? $hardware['description'] ?? ''),
                    ];
                }
            } catch (\Throwable) {
            }
            try {
                $network = Inventory::data($provider->getDedicatedNetwork($service));
                if (is_array($network)) {
                    $gateway = (string) ($network['routing']['ipv4']['gateway'] ?? $network['gateway'] ?? '');
                    if ($gateway === '' && is_array($network['routing']['ipv4'] ?? null)) {
                        $gateway = (string) ($network['routing']['ipv4']['network'] ?? '');
                    }
                    $detail['gateway'] = $gateway;
                    $detail['network'] = [
                        'bandwidth' => (string) ($network['bandwidth']['OvhToInternet']['value'] ?? $network['bandwidth'] ?? ''),
                        'traffic' => (string) ($network['traffic']['value'] ?? ''),
                        'gateway' => $gateway,
                        'primary' => (string) ($network['routing']['ipv4']['ip'] ?? $detail['ip']),
                    ];
                    $primary = (string) ($network['routing']['ipv4']['ip'] ?? '');
                    if (filter_var($primary, FILTER_VALIDATE_IP) && !in_array($primary, $detail['ips'], true)) {
                        array_unshift($detail['ips'], $primary);
                        $detail['ip'] = $primary;
                    }
                }
            } catch (\Throwable) {
            }
        }
        $detail['ips'] = array_values(array_unique($detail['ips']));
        return $detail;
    }

    /**
     * DNS target suggestions from OVH inventory, optional ISPConfig websites and Proxmox guest IPs.
     * @return list<array{ip:string,label:string,source:string}>
     */
    public static function addressHints(ProviderRegistry $registry, bool $refresh = false): array
    {
        return ReadCache::remember('ovh:address-hints', static function () use ($registry): array {
            $hints = [];
            $seen = [];
            $add = static function (string $ip, string $label, string $source) use (&$hints, &$seen): void {
                if (!filter_var($ip, FILTER_VALIDATE_IP) || isset($seen[$ip . '|' . $source])) {
                    return;
                }
                $seen[$ip . '|' . $source] = true;
                $hints[] = ['ip' => $ip, 'label' => $label, 'source' => $source];
            };
            try {
                $inventory = self::ipInventory($registry);
                foreach ($inventory['blocks'] ?? [] as $block) {
                    $routed = (string) ($block['routedTo'] ?? '');
                    foreach ($block['addresses'] ?? [] as $row) {
                        $ip = (string) ($row['ip'] ?? '');
                        $add($ip, trim('OVH' . ($routed !== '' ? ' · ' . $routed : '') . ' · ' . $ip), 'ovh');
                    }
                    if (($block['address_count'] ?? 0) === 0 && filter_var((string) ($block['id'] ?? ''), FILTER_VALIDATE_IP)) {
                        $add((string) $block['id'], 'OVH · ' . $block['id'], 'ovh');
                    }
                }
            } catch (\Throwable) {
            }
            foreach (['vps', 'dedicated'] as $kind) {
                try {
                    $snap = self::snapshot($registry);
                    foreach (self::serviceCatalog($registry, $kind, $snap[$kind] ?? []) as $row) {
                        if (($row['ip'] ?? '') !== '') {
                            $add((string) $row['ip'], 'OVH · ' . ($row['name'] ?: $row['id']) . ' · ' . $row['ip'], 'ovh');
                        }
                    }
                } catch (\Throwable) {
                }
            }
            if ($registry->get('ispconfig')) {
                try {
                    $provider = $registry->get('ispconfig');
                    $sites = Inventory::data($provider->listWebsites(['primary_id' => []]));
                    if (is_array($sites)) {
                        if (isset($sites['domain'])) {
                            $sites = [$sites];
                        }
                        foreach (array_slice($sites, 0, 200) as $site) {
                            if (!is_array($site)) {
                                continue;
                            }
                            $ip = (string) ($site['ip_address'] ?? '');
                            if ($ip === '' || $ip === '*') {
                                continue;
                            }
                            $label = (string) ($site['domain'] ?? $site['system_url'] ?? $ip);
                            $add($ip, 'ISPConfig · ' . $label . ' · ' . $ip, 'ispconfig');
                        }
                    }
                } catch (\Throwable) {
                }
            }
            if ($registry->get('proxmox')) {
                try {
                    foreach (self::proxmoxAddressHints($registry) as $hint) {
                        $add($hint['ip'], $hint['label'], 'proxmox');
                    }
                } catch (\Throwable) {
                }
            }
            usort($hints, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
            return array_slice($hints, 0, 200);
        }, $refresh);
    }

    /**
     * Parse static IPs from Proxmox guest config (ipconfigN / netN).
     * @return list<string>
     */
    public static function ipsFromGuestConfig(array $config): array
    {
        $ips = [];
        foreach ($config as $key => $value) {
            if (!is_string($key) || !is_string($value) || !preg_match('/^(?:ipconfig|net)\d+$/D', $key)) {
                continue;
            }
            if (!preg_match_all('/\bip6?=([^,\s]+)/', $value, $matches)) {
                continue;
            }
            foreach ($matches[1] as $candidate) {
                $candidate = preg_replace('#/\d+$#', '', $candidate) ?? $candidate;
                if (in_array(strtolower($candidate), ['dhcp', 'manual', 'auto'], true)) {
                    continue;
                }
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $ips[] = $candidate;
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /** @return list<array{ip:string,label:string}> */
    private static function proxmoxAddressHints(ProviderRegistry $registry): array
    {
        $provider = $registry->get('proxmox');
        if (!$provider) {
            return [];
        }
        $resources = Inventory::data($provider->request('GET', '/cluster/resources', null, ['type' => 'vm']));
        if (!is_array($resources)) {
            return [];
        }
        $hints = [];
        foreach (array_slice($resources, 0, 40) as $row) {
            if (!is_array($row) || !in_array($row['type'] ?? '', ['qemu', 'lxc'], true)) {
                continue;
            }
            $node = (string) ($row['node'] ?? '');
            $vmid = (string) ($row['vmid'] ?? '');
            $name = (string) ($row['name'] ?? $vmid);
            $kind = (string) $row['type'];
            if ($node === '' || $vmid === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/D', $node)
                || !preg_match('/^\d{1,8}$/D', $vmid)) {
                continue;
            }
            try {
                $config = Inventory::data($provider->request(
                    'GET',
                    '/nodes/' . rawurlencode($node) . '/' . $kind . '/' . rawurlencode($vmid) . '/config'
                ));
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($config)) {
                continue;
            }
            foreach (self::ipsFromGuestConfig($config) as $ip) {
                $hints[] = [
                    'ip' => $ip,
                    'label' => 'Proxmox · ' . ($name !== '' ? $name : $vmid) . ' · ' . $ip,
                ];
            }
        }
        return $hints;
    }

    /** Enriched IP blocks with per-address MAC mapping from the routed dedicated service. */
    public static function ipInventory(ProviderRegistry $registry, bool $refresh = false): array
    {
        return ReadCache::remember('ovh:ip-inventory', static function () use ($registry): array {
            $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
            try {
                $blocks = self::names(Inventory::data($provider->listIps()));
                $macByService = [];
                $rows = [];
                foreach ($blocks as $block) {
                    try {
                        $data = Inventory::data($provider->getIps($block));
                    } catch (\Throwable) {
                        $rows[] = [
                            'id' => $block, 'ok' => false, 'type' => '', 'routedTo' => '', 'description' => '',
                            'isAdditionalIp' => false, 'address_count' => 0, 'mac_count' => 0,
                            'addresses' => [], 'expanded' => false,
                        ];
                        continue;
                    }
                    $routed = (string) ($data['routedTo']['serviceName'] ?? '');
                    if ($routed !== '' && !isset($macByService[$routed])) {
                        $macByService[$routed] = self::serviceMacMap($provider, $routed);
                    }
                    $macMap = $routed !== '' ? $macByService[$routed] : [];
                    $hosts = self::blockHosts($block);
                    $addresses = [];
                    if ($hosts !== null) {
                        foreach ($hosts as $host) {
                            $addresses[] = ['ip' => $host, 'mac' => (string) ($macMap[$host] ?? '')];
                        }
                    } else {
                        foreach ($macMap as $host => $mac) {
                            if (self::ipInBlock((string) $host, $block)) {
                                $addresses[] = ['ip' => (string) $host, 'mac' => (string) $mac];
                            }
                        }
                        usort($addresses, static fn (array $a, array $b): int => strnatcmp($a['ip'], $b['ip']));
                    }
                    $rows[] = [
                        'id' => $block,
                        'ok' => true,
                        'type' => (string) ($data['type'] ?? ''),
                        'routedTo' => $routed,
                        'description' => (string) ($data['description'] ?? ''),
                        'isAdditionalIp' => (bool) ($data['isAdditionalIp'] ?? false),
                        'address_count' => count($addresses),
                        'mac_count' => count(array_filter($addresses, static fn (array $row): bool => $row['mac'] !== '')),
                        'addresses' => $addresses,
                        'expanded' => $hosts !== null,
                    ];
                }
                return ['ok' => true, 'blocks' => $rows];
            } catch (\Throwable) {
                return ['ok' => false, 'blocks' => []];
            }
        }, $refresh);
    }

    private static function ipBlockDetail(array $inventory, string $ip): array
    {
        $decoded = rawurldecode($ip);
        if (!filter_var($decoded, FILTER_VALIDATE_IP) && !preg_match('#^[0-9a-fA-F:.]+/[0-9]{1,3}$#', $decoded)) {
            throw new RuntimeException('resource_target_invalid');
        }
        foreach ($inventory['blocks'] as $block) {
            if (($block['id'] ?? '') === $decoded) {
                return [
                    'id' => $decoded,
                    'name' => $decoded,
                    'type' => (string) ($block['type'] ?? ''),
                    'routedTo' => (string) ($block['routedTo'] ?? ''),
                    'description' => (string) ($block['description'] ?? ''),
                    'isAdditionalIp' => (bool) ($block['isAdditionalIp'] ?? false),
                    'addresses' => $block['addresses'] ?? [],
                    'expanded' => (bool) ($block['expanded'] ?? false),
                    'mac_count' => (int) ($block['mac_count'] ?? 0),
                    'ok' => (bool) ($block['ok'] ?? false),
                ];
            }
        }
        throw new RuntimeException('resource_target_invalid');
    }

    /** @return list<string>|null IPv4 hosts for /24…/32 blocks; null when not expanded. */
    public static function blockHosts(string $cidr): ?array
    {
        if (filter_var($cidr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return [$cidr];
        }
        if (!preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#D', $cidr, $match)) {
            return null;
        }
        $prefix = (int) $match[2];
        if ($prefix < 24 || $prefix > 32) {
            return null;
        }
        $long = ip2long($match[1]);
        if ($long === false) {
            return null;
        }
        $size = 1 << (32 - $prefix);
        $mask = $prefix === 32 ? 0xFFFFFFFF : ((0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF);
        $network = $long & $mask;
        $hosts = [];
        for ($offset = 0; $offset < $size; $offset++) {
            $hosts[] = long2ip(($network + $offset) & 0xFFFFFFFF);
        }
        return $hosts;
    }

    public static function ipInBlock(string $ip, string $cidr): bool
    {
        if ($ip === $cidr || str_starts_with($cidr, $ip . '/')) {
            return true;
        }
        $hosts = self::blockHosts($cidr);
        return $hosts !== null && in_array($ip, $hosts, true);
    }

    /** @param object $provider */
    private static function serviceMacMap(object $provider, string $service): array
    {
        try {
            $macs = Inventory::data($provider->listVirtualMacs($service));
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($macs)) {
            return [];
        }
        $map = [];
        foreach ($macs as $mac) {
            if (!is_string($mac) || $mac === '') {
                continue;
            }
            try {
                $addresses = Inventory::data($provider->listVirtualMacAddresses($service, $mac));
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($addresses)) {
                continue;
            }
            foreach ($addresses as $address) {
                if (is_string($address) && $address !== '') {
                    $map[$address] = $mac;
                }
            }
        }
        return $map;
    }

    private static function dnsRecords(ProviderRegistry $registry, string $zone): array
    {
        if (!DnsTargets::domain($zone)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
        $ids = Inventory::data($provider->listDnsRecords($zone));
        if (!is_array($ids)) {
            throw new RuntimeException('provider_error');
        }
        $rows = [];
        foreach (array_slice($ids, 0, 200) as $id) {
            if (!is_scalar($id)) {
                continue;
            }
            try {
                $record = Inventory::data($provider->getDnsRecords($zone, (string) $id));
                $rows[] = [
                    'id' => (string) $id,
                    'fieldType' => (string) ($record['fieldType'] ?? ''),
                    'subDomain' => (string) ($record['subDomain'] ?? ''),
                    'target' => (string) ($record['target'] ?? ''),
                    'ttl' => (int) ($record['ttl'] ?? 0),
                ];
            } catch (\Throwable) {
                $rows[] = ['id' => (string) $id, 'fieldType' => '', 'subDomain' => '', 'target' => '', 'ttl' => 0];
            }
        }
        return $rows;
    }

    private static function virtualMacs(ProviderRegistry $registry, string $service): array
    {
        $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
        try {
            $rows = Inventory::data($provider->listVirtualMacs($service));
            return is_array($rows) ? array_values(array_filter($rows, 'is_string')) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function action(ProviderRegistry $registry, Inventory $inventory, Auth $auth, DatabaseManager $database): void
    {
        $requested = is_string($_GET['instance'] ?? null) ? (string) $_GET['instance'] : self::$activeInstance;
        self::$activeInstance = $requested !== '' ? $requested : 'default';
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        if (!is_string($action) || !in_array($action, self::ACTIONS, true)) {
            throw new RuntimeException('action_forbidden');
        }
        $fields = [];
        foreach (['service', 'zone', 'id', 'ip', 'mac', 'target', 'fieldType', 'subDomain', 'ttl', 'virtualAddress', 'type', 'records'] as $name) {
            $value = $_GET[$name] ?? ($_POST[$name] ?? '');
            if (!is_string($value)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fields[$name] = $value;
        }
        if ($action === 'dns_bulk') {
            $fields['records'] = self::encodeBulkRecords(self::parseBulkRecordsInput());
        }
        $target = self::actionTarget($action, $fields);
        $bulkPreview = $action === 'dns_bulk' ? self::decodeBulkRecords($fields['records']) : [];
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                ActionPolicy::write($auth);
                $intent = $_SESSION['ovh_action'] ?? null;
                if (!$intent || !hash_equals($intent['token'], View::text('intent_token'))
                    || $intent['action'] !== $action || $intent['fields'] !== $fields
                    || $intent['actor'] !== $auth->username() || time() - $intent['created'] > 600) {
                    throw new RuntimeException('draft_expired');
                }
                if (in_array($action, ['dns_delete', 'delete_virtual_mac', 'reboot_vps', 'reboot_dedicated'], true)
                    && !hash_equals($target['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                unset($_SESSION['ovh_action']);
                $provider = self::provider($registry) ?? throw new RuntimeException('provider_not_found');
                if ($action === 'dns_bulk') {
                    $rows = self::decodeBulkRecords($fields['records']);
                    $results = [];
                    $anyOk = false;
                    foreach ($rows as $row) {
                        try {
                            $response = $provider->createDnsRecords($fields['zone'], [
                                'fieldType' => $row['fieldType'],
                                'subDomain' => $row['subDomain'],
                                'target' => $row['target'],
                                'ttl' => $row['ttl'],
                            ]);
                            $ok = (bool) $response->jsonSerialize()['success'];
                            $results[] = $row + ['ok' => $ok, 'error' => $ok ? '' : 'provider_error'];
                            if ($ok) {
                                $anyOk = true;
                            }
                        } catch (\Throwable $rowError) {
                            $results[] = $row + ['ok' => false, 'error' => View::error($rowError)];
                        }
                    }
                    $refreshed = false;
                    $refreshError = '';
                    if ($anyOk) {
                        try {
                            $refresh = $provider->refreshDns($fields['zone']);
                            $refreshed = (bool) $refresh->jsonSerialize()['success'];
                            if (!$refreshed) {
                                $refreshError = 'provider_error';
                            }
                        } catch (\Throwable $refreshException) {
                            $refreshError = View::error($refreshException);
                        }
                    }
                    $database->record($auth->username(), 'ovh', $action, $target['name'], $anyOk);
                    ReadCache::clear();
                    $providerId = 'ovh';
                    $module = 'ovh';
                    $zone = $fields['zone'];
                    require dirname(__DIR__, 3) . '/views/ovh-bulk-result.php';
                    return;
                }
                $response = match ($action) {
                    'reboot_vps' => $provider->rebootVps($fields['service']),
                    'reboot_dedicated' => $provider->rebootDedicated($fields['service']),
                    'dns_create' => $provider->createDnsRecords($fields['zone'], [
                        'fieldType' => $fields['fieldType'],
                        'subDomain' => $fields['subDomain'],
                        'target' => $fields['target'],
                        'ttl' => max(60, (int) ($fields['ttl'] !== '' ? $fields['ttl'] : 300)),
                    ]),
                    'dns_update' => $provider->updateDnsRecords($fields['zone'], $fields['id'], [
                        'target' => $fields['target'],
                        'ttl' => max(60, (int) ($fields['ttl'] !== '' ? $fields['ttl'] : 300)),
                    ]),
                    'dns_delete' => $provider->deleteDnsRecords($fields['zone'], $fields['id']),
                    'dns_refresh' => $provider->refreshDns($fields['zone']),
                    'move_failover' => $provider->moveFailoverIp($fields['ip'], ['to' => $fields['target']]),
                    'create_virtual_mac' => $provider->createVirtualMac($fields['service'], [
                        'ipAddress' => $fields['virtualAddress'],
                        'type' => $fields['type'] !== '' ? $fields['type'] : 'ovh',
                    ]),
                    'delete_virtual_mac' => $provider->deleteVirtualMac($fields['service'], $fields['mac'], $fields['ip']),
                    default => throw new RuntimeException('action_forbidden'),
                };
                $success = $response->jsonSerialize()['success'];
                $database->record($auth->username(), 'ovh', $action, $target['name'], $success);
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                ReadCache::clear();
                $redirect = match ($action) {
                    'reboot_vps' => ['view' => 'vps', 'service' => $fields['service']],
                    'reboot_dedicated', 'create_virtual_mac', 'delete_virtual_mac' => ['view' => 'dedicated', 'service' => $fields['service']],
                    'dns_create', 'dns_update', 'dns_delete', 'dns_refresh' => ['view' => 'domains', 'zone' => $fields['zone']],
                    'move_failover' => ['view' => 'ips', 'ip' => $fields['ip']],
                    default => ['view' => 'overview'],
                };
                header('Location: ' . View::url('ovh', $redirect), true, 303);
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
            'action' => $action,
            'fields' => $fields,
            'name' => $target['name'],
        ];
        $_SESSION['ovh_action'] = $intent;
        $providerId = 'ovh';
        $deleteLike = in_array($action, ['dns_delete', 'delete_virtual_mac', 'reboot_vps', 'reboot_dedicated'], true);
        $cancelView = match ($action) {
            'reboot_vps' => ['view' => 'vps', 'service' => $fields['service']],
            'reboot_dedicated', 'create_virtual_mac', 'delete_virtual_mac' => ['view' => 'dedicated', 'service' => $fields['service']],
            'dns_create', 'dns_bulk', 'dns_update', 'dns_delete', 'dns_refresh' => ['view' => 'domains', 'zone' => $fields['zone']],
            'move_failover' => ['view' => 'ips', 'ip' => $fields['ip']],
            default => ['view' => 'overview'],
        };
        require dirname(__DIR__, 3) . '/views/ovh-confirm.php';
    }

    /** @return list<array{subDomain:string,fieldType:string,target:string,ttl:int}> */
    private static function parseBulkRecordsInput(): array
    {
        $raw = $_GET['records'] ?? $_POST['records'] ?? '';
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('resource_target_invalid');
            }
            return self::normalizeBulkRecords($decoded);
        }
        $subs = $_GET['bulk_subDomain'] ?? $_POST['bulk_subDomain'] ?? [];
        $types = $_GET['bulk_fieldType'] ?? $_POST['bulk_fieldType'] ?? [];
        $targets = $_GET['bulk_target'] ?? $_POST['bulk_target'] ?? [];
        $ttls = $_GET['bulk_ttl'] ?? $_POST['bulk_ttl'] ?? [];
        if (!is_array($subs) || !is_array($types) || !is_array($targets) || !is_array($ttls)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $rows = [];
        $count = max(count($subs), count($types), count($targets), count($ttls));
        for ($i = 0; $i < $count; $i++) {
            $target = trim((string) ($targets[$i] ?? ''));
            if ($target === '') {
                continue;
            }
            $rows[] = [
                'subDomain' => trim((string) ($subs[$i] ?? '')),
                'fieldType' => strtoupper(trim((string) ($types[$i] ?? 'A'))),
                'target' => $target,
                'ttl' => (int) ($ttls[$i] ?? 300),
            ];
        }
        return self::normalizeBulkRecords($rows);
    }

    /** @param list<mixed> $rows @return list<array{subDomain:string,fieldType:string,target:string,ttl:int}> */
    public static function normalizeBulkRecords(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fieldType = strtoupper(trim((string) ($row['fieldType'] ?? '')));
            $target = trim((string) ($row['target'] ?? ''));
            $subDomain = trim((string) ($row['subDomain'] ?? ''));
            $ttl = (int) ($row['ttl'] ?? 300);
            if ($target === '' || !in_array($fieldType, self::DNS_TYPES, true)) {
                throw new RuntimeException('resource_target_invalid');
            }
            if ($ttl < 60 || $ttl > 86400) {
                throw new RuntimeException('resource_target_invalid');
            }
            if (strlen($subDomain) > 253 || strlen($target) > 255) {
                throw new RuntimeException('resource_target_invalid');
            }
            $normalized[] = [
                'subDomain' => $subDomain,
                'fieldType' => $fieldType,
                'target' => $target,
                'ttl' => $ttl,
            ];
            if (count($normalized) > self::BULK_MAX_ROWS) {
                throw new RuntimeException('resource_target_invalid');
            }
        }
        if ($normalized === []) {
            throw new RuntimeException('resource_target_invalid');
        }
        return $normalized;
    }

    /** @param list<array{subDomain:string,fieldType:string,target:string,ttl:int}> $rows */
    public static function encodeBulkRecords(array $rows): string
    {
        return json_encode(self::normalizeBulkRecords($rows), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return list<array{subDomain:string,fieldType:string,target:string,ttl:int}> */
    public static function decodeBulkRecords(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('resource_target_invalid');
        }
        return self::normalizeBulkRecords($decoded);
    }

    private static function actionTarget(string $action, array $fields): array
    {
        return match ($action) {
            'reboot_vps', 'reboot_dedicated', 'create_virtual_mac' => [
                'id' => $fields['service'],
                'name' => $fields['service'],
            ],
            'dns_create', 'dns_bulk', 'dns_refresh' => [
                'id' => $fields['zone'],
                'name' => $fields['zone'],
            ],
            'dns_update', 'dns_delete' => [
                'id' => $fields['id'],
                'name' => $fields['zone'] . '#' . $fields['id'],
            ],
            'move_failover' => [
                'id' => $fields['ip'],
                'name' => $fields['ip'],
            ],
            'delete_virtual_mac' => [
                'id' => $fields['mac'],
                'name' => $fields['mac'] . '@' . $fields['ip'],
            ],
            default => throw new RuntimeException('action_forbidden'),
        };
    }
}
