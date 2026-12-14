<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

/** OVH first-class workspace: inventory tabs and confirmed mutations via public SDK APIs. */
final class OvhWorkspace
{
    private const TABS = ['overview', 'vps', 'dedicated', 'domains', 'ips'];
    private const ACTIONS = [
        'reboot_vps', 'reboot_dedicated', 'dns_create', 'dns_update', 'dns_delete', 'dns_refresh',
        'move_failover', 'create_virtual_mac', 'delete_virtual_mac',
    ];

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = 'ovh';
        if (!isset($providers[$providerId]) || !$registry->get($providerId)) {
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
        $error = $snapshot['ok'] ? null : 'provider_error';
        $zone = is_string($_GET['zone'] ?? null) ? (string) $_GET['zone'] : '';
        $service = is_string($_GET['service'] ?? null) ? (string) $_GET['service'] : '';
        $ip = is_string($_GET['ip'] ?? null) ? (string) $_GET['ip'] : '';
        try {
            if ($view === 'vps' && $service !== '') {
                $detail = self::serviceDetail($registry, 'vps', $service);
            } elseif ($view === 'dedicated' && $service !== '') {
                $detail = self::serviceDetail($registry, 'dedicated', $service);
                $virtualMacs = self::virtualMacs($registry, $service);
            } elseif ($view === 'domains' && $zone !== '') {
                if (!in_array($zone, $snapshot['zones'], true)) {
                    throw new RuntimeException('resource_target_invalid');
                }
                $records = self::dnsRecords($registry, $zone);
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
        return ReadCache::remember('ovh:workspace', static function () use ($registry): array {
            $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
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

    private static function serviceDetail(ProviderRegistry $registry, string $kind, string $service): array
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $service)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
        $response = $kind === 'vps' ? $provider->getVps($service) : $provider->getDedicated($service);
        $data = Inventory::data($response);
        return [
            'id' => $service,
            'name' => (string) ($data['displayName'] ?? $data['name'] ?? $service),
            'state' => (string) ($data['state'] ?? $data['status'] ?? ''),
            'raw' => $data,
        ];
    }

    /** Enriched IP blocks with per-address MAC mapping from the routed dedicated service. */
    public static function ipInventory(ProviderRegistry $registry, bool $refresh = false): array
    {
        return ReadCache::remember('ovh:ip-inventory', static function () use ($registry): array {
            $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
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
        $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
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
        $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
        try {
            $rows = Inventory::data($provider->listVirtualMacs($service));
            return is_array($rows) ? array_values(array_filter($rows, 'is_string')) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function action(ProviderRegistry $registry, Inventory $inventory, Auth $auth, DatabaseManager $database): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        if (!is_string($action) || !in_array($action, self::ACTIONS, true)) {
            throw new RuntimeException('action_forbidden');
        }
        $fields = [];
        foreach (['service', 'zone', 'id', 'ip', 'mac', 'target', 'fieldType', 'subDomain', 'ttl', 'virtualAddress', 'type'] as $name) {
            $value = $_GET[$name] ?? ($_POST[$name] ?? '');
            if (!is_string($value)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fields[$name] = $value;
        }
        $target = self::actionTarget($action, $fields);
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
                if (in_array($action, ['dns_delete', 'delete_virtual_mac'], true)
                    && !hash_equals($target['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                unset($_SESSION['ovh_action']);
                $provider = $registry->get('ovh') ?? throw new RuntimeException('provider_not_found');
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
        $deleteLike = in_array($action, ['dns_delete', 'delete_virtual_mac'], true);
        $cancelView = match ($action) {
            'reboot_vps' => ['view' => 'vps', 'service' => $fields['service']],
            'reboot_dedicated', 'create_virtual_mac', 'delete_virtual_mac' => ['view' => 'dedicated', 'service' => $fields['service']],
            'dns_create', 'dns_update', 'dns_delete', 'dns_refresh' => ['view' => 'domains', 'zone' => $fields['zone']],
            'move_failover' => ['view' => 'ips', 'ip' => $fields['ip']],
            default => ['view' => 'overview'],
        };
        require dirname(__DIR__, 2) . '/views/ovh-confirm.php';
    }

    private static function actionTarget(string $action, array $fields): array
    {
        return match ($action) {
            'reboot_vps', 'reboot_dedicated', 'create_virtual_mac' => [
                'id' => $fields['service'],
                'name' => $fields['service'],
            ],
            'dns_create', 'dns_refresh' => [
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
