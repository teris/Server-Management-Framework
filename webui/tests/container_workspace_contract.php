<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\ContainerWorkspace;

function cwCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$plain = "line-one\nline-two";
cwCheck(ContainerWorkspace::decodeLogs($plain) === $plain, 'plain logs passthrough');

$payload = 'fixture-log';
$frame = "\x01\x00\x00\x00\x00\x00\x00" . chr(strlen($payload)) . $payload;
cwCheck(ContainerWorkspace::decodeLogs($frame) === $payload, 'multiplexed docker frame decoded');

$projected = ContainerWorkspace::project([[
    'Id' => str_repeat('a', 64),
    'Names' => ['/edge-api'],
    'Image' => 'nginx:stable',
    'State' => 'running',
    'Ports' => [['PublicPort' => 8080, 'PrivatePort' => 80, 'Type' => 'tcp']],
]]);
cwCheck($projected[0]['name'] === 'edge-api', 'container name trimmed');
cwCheck($projected[0]['status'] === 'running', 'running state mapped');
cwCheck(str_contains($projected[0]['ports'], '8080 → 80/tcp'), 'ports projected');

echo "container_workspace_contract ok\n";
