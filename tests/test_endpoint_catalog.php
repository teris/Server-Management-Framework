<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/core/Security.php';
require_once __DIR__ . '/../src/core/EndpointTester.php';

// Every catalogue action runs against a local provider double, including confirmed writes.
final class ServiceManager
{
    public static array $calls = [];
    public function __call(string $method, array $args): mixed
    {
        self::$calls[] = [$method, $args];
        if ($method === 'IspconfigSOAP' && $args[0] === 'sites_web_domain_get') {
            return ['system_user' => 'web1', 'system_group' => 'client1', 'document_root' => '/fixture', 'server_id' => 1];
        }
        return ['fixture' => true];
    }
}
final class DatabaseManager
{
    public static function getInstance(): self { return new self(); }
    public function getActivityLog(int $limit, int $offset): array { return []; }
}
final class FrameworkServices
{
    public static function portainer(): object
    {
        return new class { public function inventory(): array { return ['configured' => false]; } };
    }
    public static function monitoring(): object
    {
        return new class {
            public function servers(): array { return [['id' => 'fixture', 'name' => 'Fixture', 'token' => 'hidden']]; }
        };
    }
}

$fixture = [
    'node' => 'node-a', 'vmid' => 100, 'type' => 'lxc', 'newid' => 101, 'name' => 'fixture',
    'server_id' => 1, 'domain_id' => 1, 'client_id' => 1, 'username' => 'fixture',
    'password' => 'fixture-password', 'quota' => 10, 'domain' => 'example.invalid',
    'vps_name' => 'fixture', 'ip' => '192.0.2.1', 'vps_action' => 'reboot',
    'subdomain' => 'test', 'target' => '192.0.2.1', 'ttl' => 300, 'service_name' => 'fixture',
    'mac_address' => '02:00:00:00:00:01', 'virtual_network_interface' => 'test',
    'ip_address' => '192.0.2.1', 'virtual_machine_name' => 'fixture', 'reverse' => 'example.invalid',
    'user' => 'fixture', 'database_id' => 1, 'email' => 'test@example.invalid', 'login' => 'test', 'mailuser_id' => 1,
];
$writes = ['create_virtual_mac' => 'ovh', 'create_dns_record' => 'A'];
$tester = new EndpointTester();
$total = 0;
foreach (EndpointTester::catalog() as $module => $routes) {
    foreach ($routes as $action => $contract) {
        $parameters = [];
        foreach ($contract['parameters'] as $name) {
            $name = rtrim($name, '?');
            $parameters[$name] = $name === 'type' ? ($writes[$action] ?? 'lxc') : $fixture[$name];
        }
        if ($contract['writes']) {
            $before = count(ServiceManager::$calls);
            $result = $tester->run($module, $action, $parameters);
            if ($result['success'] || count(ServiceManager::$calls) !== $before) {
                throw new RuntimeException("Unconfirmed write reached provider: $module/$action");
            }
        }
        $result = $tester->run($module, $action, $parameters, true);
        if (!$result['success']) throw new RuntimeException("Fixture failed: $module/$action");
        if ($module === 'monitor' && isset($result['data'][0]['token'])) throw new RuntimeException('Monitor token exposed');
        $total++;
    }
}
echo json_encode(['passed' => true, 'registered_endpoints' => $total], JSON_THROW_ON_ERROR);
