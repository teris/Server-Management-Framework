<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/core/AdminCore.php';

$core = (new ReflectionClass(AdminCore::class))->newInstanceWithoutConstructor();
$provider = new class {
    public function getOGPServerList(): array {
        return ['status' => 200, 'message' => [['agent_ip' => '10.0.0.10'], 'invalid', ['agent_ip' => '10.0.0.2']]];
    }
    public function getOGPGameServers(): array {
        return ['status' => 200, 'message' => 'No servers'];
    }
    public function getOGPGamesList(string $system, string $architecture): array {
        return ['status' => 200, 'message' => ['invalid row']];
    }
};
(new ReflectionProperty(AdminCore::class, 'serviceManager'))->setValue($core, $provider);

if ($core->getResources('ogp_gameservers') !== [] || $core->getResources('ogp_games') !== [] ||
    array_column($core->getResources('ogp_servers'), 'agent_ip') !== ['10.0.0.2', '10.0.0.10']) {
    throw new RuntimeException('Unexpected OGP resource list.');
}

echo json_encode(['checks' => 3, 'failed' => 0]) . PHP_EOL;
