<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/ProviderResult.php';

final class EndpointTester
{
    /** Names and parameters are fixed here so the browser cannot pass a provider URL or method. */
    private static function routes(): array
    {
        $node = ['node' => 'name'];
        $vm = $node + ['vmid' => 'id', 'type?' => 'qemu|lxc'];
        $domain = ['domain' => 'name'];
        $vps = ['vps_name' => 'name'];
        $server = ['service_name' => 'name'];
        $mail = ['email' => 'email', 'login' => 'name', 'password' => 'password', 'quota' => 'number'] + $domain;
        return [
            'proxmox' => [
                'get_proxmox_nodes' => [false, [], fn($s) => $s->ProxmoxAPI('GET', '/nodes')],
                'get_proxmox_guests' => [false, [], fn($s) => $s->getProxmoxGuests()],
                'get_proxmox_storages' => [false, $node, fn($s, $p) => $s->ProxmoxAPI('GET', "/nodes/{$p['node']}/storage")],
                'get_vm_config' => [false, $vm, fn($s, $p) => $s->ProxmoxAPI('GET', self::vm($p) . '/config')],
                'get_vm_status' => [false, $vm, fn($s, $p) => $s->ProxmoxAPI('GET', self::vm($p) . '/status/current')],
                'clone_vm' => [true, $node + ['vmid' => 'id'] + ['newid' => 'id', 'name' => 'name'], fn($s, $p) =>
                    $s->ProxmoxAPI('POST', self::vm($p) . '/clone', ['newid' => $p['newid'], 'name' => $p['name'], 'full' => 1])],
            ],
            'ispconfig' => [
                'get_ispconfig_clients' => [false, [], fn($s) => $s->getISPConfigClients()],
                'get_ispconfig_server_config' => [false, ['server_id?' => 'id'], fn($s, $p) => $s->IspconfigSOAP('server_get', [$p['server_id'] ?? 1])],
                'get_website_details' => [false, ['domain_id' => 'id'], fn($s, $p) => $s->IspconfigSOAP('sites_web_domain_get', [$p['domain_id']])],
                'create_ftp_user' => [true, ['domain_id' => 'id', 'client_id' => 'id', 'username' => 'name', 'password' => 'password', 'quota' => 'number'],
                    self::createFtp(...)],
            ],
            'ovh' => [
                'get_ovh_domains' => [false, [], fn($s) => $s->OvhAPI('GET', '/domain/zone')],
                'get_ovh_vps' => [false, [], fn($s) => $s->OvhAPI('GET', '/vps')],
                'get_ovh_domain_zone' => [false, $domain, fn($s, $p) => $s->OvhAPI('GET', '/domain/zone/' . $p['domain'])],
                'get_ovh_dns_records' => [false, $domain, fn($s, $p) => $s->OvhAPI('GET', '/domain/zone/' . $p['domain'] . '/record')],
                'get_vps_ips' => [false, $vps, fn($s, $p) => $s->OvhAPI('GET', '/vps/' . $p['vps_name'] . '/ips')],
                'get_vps_ip_details' => [false, $vps + ['ip' => 'ip'], fn($s, $p) =>
                    $s->OvhAPI('GET', '/vps/' . $p['vps_name'] . '/ips/' . rawurlencode($p['ip']))],
                'control_ovh_vps' => [true, $vps + ['vps_action' => 'start|stop|reboot|reset'], fn($s, $p) =>
                    $s->OvhAPI('POST', '/vps/' . $p['vps_name'] . '/' . ($p['vps_action'] === 'reset' ? 'reboot' : $p['vps_action']), [])],
                'create_dns_record' => [true, $domain + ['type' => 'name', 'subdomain' => 'text', 'target' => 'text', 'ttl?' => 'number'],
                    fn($s, $p) => $s->OvhAPI('POST', '/domain/zone/' . $p['domain'] . '/record',
                        ['fieldType' => $p['type'], 'subDomain' => $p['subdomain'], 'target' => $p['target'], 'ttl' => $p['ttl'] ?? 3600])],
                'refresh_dns_zone' => [true, $domain, fn($s, $p) => $s->OvhAPI('POST', '/domain/zone/' . $p['domain'] . '/refresh')],
                'get_ovh_failover_ips' => [false, [], fn($s) => $s->OvhAPI('GET', '/ip')],
            ],
            'virtual-mac' => [
                'get_all_virtual_macs' => [false, [], fn($s) => $s->getCompleteVirtualMacInfo()],
                'get_dedicated_servers' => [false, [], fn($s) => $s->OvhAPI('GET', '/dedicated/server')],
                'get_virtual_mac_details' => [false, $server + ['mac_address?' => 'mac'], fn($s, $p) => isset($p['mac_address'])
                    ? $s->getVirtualMacDetails($p['service_name'], $p['mac_address']) : $s->getVirtualMacAddresses($p['service_name'])],
                'create_virtual_mac' => [true, $server + ['virtual_network_interface' => 'name', 'type' => 'ovh|vmware', 'ip_address' => 'ipv4'], fn($s, $p) =>
                    $s->createVirtualMac($p['service_name'], $p['virtual_network_interface'], $p['type'], $p['ip_address'])],
                'assign_ip_to_virtual_mac' => [true, $server + ['mac_address' => 'mac', 'ip_address' => 'ipv4', 'virtual_machine_name' => 'name'],
                    fn($s, $p) => $s->addIPToVirtualMac($p['service_name'], $p['mac_address'], $p['ip_address'], $p['virtual_machine_name'])],
                'create_reverse_dns' => [true, ['ip_address' => 'ip', 'reverse' => 'name'], fn($s, $p) => $s->createIPReverse($p['ip_address'], $p['reverse'])],
            ],
            'database' => [
                'get_all_databases' => [false, [], fn($s) => $s->getISPConfigDatabases()],
                'create_database' => [true, ['name' => 'name', 'user' => 'name', 'password' => 'password'], fn($s, $p) =>
                    $s->createISPConfigDatabase(['server_id' => 1, 'type' => 'mysql', 'database_name' => $p['name'],
                        'database_user' => $p['user'], 'database_password' => $p['password'], 'database_charset' => 'utf8mb4',
                        'remote_access' => 'n', 'remote_ips' => '', 'active' => 'y'])],
                'delete_database' => [true, ['database_id' => 'id'], fn($s, $p) => $s->deleteISPConfigDatabase($p['database_id'])],
            ],
            'email' => [
                'get_all_emails' => [false, [], fn($s) => $s->getISPConfigEmails()],
                'create_email' => [true, $mail, fn($s, $p) => $s->createISPConfigEmail([
                    'server_id' => 1, 'email' => $p['email'], 'login' => $p['login'] . '@' . $p['domain'],
                    'password' => $p['password'], 'quota' => $p['quota'] * 1048576, 'active' => 'y', 'postfix' => 'y',
                ])],
                'delete_email' => [true, ['mailuser_id' => 'id'], fn($s, $p) => $s->deleteISPConfigEmail($p['mailuser_id'])],
            ],
            'ogp' => [
                'list_servers' => [false, [], fn($s) => $s->getOGPServerList()],
                'list_games' => [false, [], fn($s) => $s->getOGPGamesList()],
                'list_user_servers' => [false, [], fn($s) => $s->getOGPGameServers()],
                'server_status' => [false, ['server_id' => 'id'], fn($s, $p) => $s->getOGPServerStatus($p['server_id'])],
            ],
            'portainer' => [
                'get_inventory' => [false, [], static fn() => FrameworkServices::portainer()->inventory()],
            ],
            'monitor' => [
                'get_servers' => [false, [], static fn() => array_map(static fn(array $server) =>
                    array_intersect_key($server, array_flip(['id', 'name', 'status', 'seen', 'os'])),
                    FrameworkServices::monitoring()->servers())],
            ],
            'admin' => [
                'get_activity_log' => [false, [], static fn() => DatabaseManager::getInstance()->getActivityLog(50, 0)],
            ],
        ];
    }

    private const ALIASES = [
        'get_all_databases' => 'database', 'delete_database' => 'database',
        'get_all_emails' => 'email', 'delete_email' => 'email',
    ];

    public static function catalog(): array
    {
        $catalog = [];
        foreach (self::routes() as $module => $routes) {
            foreach ($routes as $action => [$write, $parameters]) {
                $catalog[$module][$action] = ['writes' => $write, 'parameters' => array_keys($parameters)];
            }
        }
        foreach (self::ALIASES as $action => $module) $catalog['admin'][$action] = $catalog[$module][$action];
        return $catalog;
    }

    public function run(string $module, string $action, array $parameters = [], bool $confirmed = false): array
    {
        $module = $module === 'admin' ? (self::ALIASES[$action] ?? $module) : $module;
        $route = self::routes()[$module][$action] ?? null;
        if ($route === null) return self::failure('Dieser Endpoint ist im Framework nicht registriert.');
        [$write, $rules, $handler] = $route;
        if ($write && !$confirmed) return self::failure('Bestätige die Änderung am Provider vor dem Aufruf.');

        try {
            $input = self::parameters($parameters, $rules);
        } catch (InvalidArgumentException $error) {
            return self::failure($error->getMessage());
        }
        try {
            $services = in_array($module, ['admin', 'monitor', 'portainer'], true) ? null : new ServiceManager();
            $raw = $handler($services, $input);
            if ($module === 'ogp' && is_array($raw) && isset($raw['status'])) {
                $status = (string) $raw['status'];
                if (!preg_match('/^2[0-9]{2}$/D', $status)) return self::failure('OGP hat den Aufruf abgelehnt (Status ' . (int) $status . ').');
                if (($raw['message'] ?? null) === false) return self::failure('OGP hat für diesen Aufruf keine Daten geliefert.');
            }
            $result = ProviderResult::normalize($raw, $module, $write);
            if ($result['success']) {
                // Normalize serializable DTOs before filtering sensitive fields.
                $result['data'] = HttpSecurity::redact(json_decode(json_encode($raw, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), true, 512, JSON_THROW_ON_ERROR));
            }
            if (!$result['success']) {
                $code = $result['error'];
                $result['error'] = is_string($code) && preg_match('/^[A-Z][A-Z0-9_]{2,64}$/D', $code)
                    ? $code : 'Der Provider hat den Aufruf nicht bestätigt.';
            }
            return $result;
        } catch (InvalidArgumentException $error) {
            return self::failure($error->getMessage());
        } catch (Throwable $error) {
            error_log('Endpoint tester ' . $module . '/' . $action . ': ' . $error::class);
            return self::failure('Die Anfrage konnte im aktuellen Framework- oder Provider-Modus nicht ausgeführt werden.');
        }
    }

    private static function failure(string $error): array
    {
        return ['success' => false, 'error' => $error, 'data' => null];
    }

    private static function parameters(array $parameters, array $rules): array
    {
        $input = [];
        foreach ($rules as $field => $rule) {
            $name = rtrim($field, '?');
            if ($name !== $field && !array_key_exists($name, $parameters)) continue;
            $value = $parameters[$name] ?? null;
            $text = is_string($value) || is_int($value) ? (string) $value : '';
            $valid = match ($rule) {
                'id' => preg_match('/^[1-9][0-9]{0,8}$/D', $text),
                'number' => preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $text),
                'name' => preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,252}$/D', $text),
                'mac' => filter_var($text, FILTER_VALIDATE_MAC),
                'ip' => filter_var($text, FILTER_VALIDATE_IP),
                'ipv4' => filter_var($text, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4),
                'email' => filter_var($text, FILTER_VALIDATE_EMAIL),
                'password' => strlen($text) >= 6 && strlen($text) <= 255 && !str_contains($text, "\0"),
                'text' => $text !== '' && strlen($text) <= 2048,
                default => in_array($text, explode('|', $rule), true),
            };
            if (!$valid) throw new InvalidArgumentException('Ungültiger oder fehlender Parameter: ' . $name);
            $input[$name] = in_array($rule, ['id', 'number'], true) ? (int) $text : $text;
        }
        return $input;
    }

    private static function vm(array $parameters): string
    {
        $type = $parameters['type'] ?? 'qemu';
        return "/nodes/{$parameters['node']}/$type/{$parameters['vmid']}";
    }

    private static function createFtp(ServiceManager $services, array $parameters): mixed
    {
        $domain = $services->IspconfigSOAP('sites_web_domain_get', [$parameters['domain_id']]);
        if (empty($domain['system_user']) || empty($domain['system_group']) || empty($domain['document_root']) ||
            empty($domain['server_id'])) {
            throw new InvalidArgumentException('Die Webhosting-Zuordnung für diesen FTP-Benutzer konnte nicht bestimmt werden.');
        }
        return $services->IspconfigSOAP('sites_ftp_user_add', [$parameters['client_id'], [
            'server_id' => (int) $domain['server_id'], 'parent_domain_id' => $parameters['domain_id'],
            'username' => $parameters['username'], 'password' => $parameters['password'], 'quota_size' => $parameters['quota'],
            'uid' => $domain['system_user'], 'gid' => $domain['system_group'], 'dir' => $domain['document_root'], 'active' => 'y',
        ]]);
    }
}
