<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/core/MonitorState.php';
require_once __DIR__ . '/../src/core/PortainerUpdates.php';

final class HttpSecurity
{
    public static string $root;

    public static function privateDirectory(string $area): string
    {
        return self::$root;
    }
}

HttpSecurity::$root = sys_get_temp_dir() . '/smf-portainer-test-' . bin2hex(random_bytes(6));
mkdir(HttpSecurity::$root, 0700);
$checks = 0;
function check(bool $valid, string $reason): void
{
    global $checks;
    if (!$valid) throw new RuntimeException($reason);
    $checks++;
}
function rejected(callable $action, string $text): void
{
    try {
        $action();
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), $text), 'Wrong rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Request was accepted unexpectedly');
}

try {
    $id = str_repeat('a', 64);
    $replacement = str_repeat('c', 64);
    $old = 'sha256:' . str_repeat('1', 64);
    $latest = 'sha256:' . str_repeat('2', 64);
    $imageId = 'sha256:' . str_repeat('3', 64);
    $repository = 'docker.io/library/nginx';
    $prefix = '/api/endpoints/7/docker';
    $media = 'application/vnd.oci.image.manifest.v1+json';
    $container = ['Name' => '/site', 'Image' => $imageId, 'Config' => ['Image' => 'nginx:stable', 'Labels' => []],
        'State' => ['Running' => true]];
    $routes = [
        "$prefix/containers/$id/json" => $container,
        "$prefix/images/" . rawurlencode($imageId) . '/json' => [
            'Os' => 'linux', 'Architecture' => 'amd64', 'RepoDigests' => ["nginx@$old"]],
        "$prefix/distribution/" . rawurlencode("$repository:stable") . '/json' => [
            'Descriptor' => ['digest' => $latest, 'mediaType' => $media],
            'Platforms' => [['os' => 'linux', 'architecture' => 'amd64']]],
        "$prefix/containers/$replacement/json" => ['State' => ['Running' => true, 'Health' => ['Status' => 'healthy']]],
        '/api/system/status' => ['Version' => '2.39.0'],
        '/api/system/version' => ['UpdateAvailable' => true, 'LatestVersion' => '2.39.1'],
        "$prefix/version" => ['Version' => '29.0', 'ApiVersion' => '1.52'],
    ];
    $mutations = [];
    $request = static function (string $path, string $method = 'GET', ?array $payload = null, int $timeout = 3500)
        use (&$routes, &$mutations, $replacement): array {
        if ($method !== 'GET') {
            $mutations[] = [$path, $method, $payload];
            return ['Id' => $replacement];
        }
        if (!isset($routes[$path])) throw new RuntimeException('Fixture route unavailable');
        return $routes[$path];
    };
    $state = new MonitorState('portainer');
    $state->put('connection', ['revision' => 'original']);
    $updates = new PortainerUpdates($state, 'original', 1, $request);
    check($updates->versions('7') === [
        'portainer' => '2.39.0', 'latest' => '2.39.1', 'updateAvailable' => true, 'docker' => '29.0', 'api' => '1.52',
    ], 'Portainer and environment versions remain separate');

    $routes['/api/endpoints'] = [
        ['Id' => 3, 'Name' => 'Direct', 'Type' => 1, 'Agent' => []],
        ['Id' => 7, 'Name' => 'Remote', 'Type' => 2, 'Agent' => ['Version' => '2.27.6'],
            'Snapshots' => [['DockerVersion' => '29.0']]],
        ['Id' => 8, 'Name' => 'Edge', 'Type' => 4, 'Agent' => ['Version' => '2.39.0']],
        ['Id' => 9, 'Name' => 'Missing', 'Type' => 2],
        ['Id' => 10, 'Name' => 'Newer', 'Type' => 2, 'Agent' => ['Version' => '2.39.1']],
    ];
    $overview = $updates->versions(null);
    check(array_column($overview['environments'], 'state') === ['direct', 'outdated', 'current', 'unknown', 'newer'],
        'Agent states distinguish direct, outdated, current, unknown and newer environments');
    check($overview['environments'][1]['agent'] === '2.27.6' && $overview['environments'][1]['target'] === '2.39.0'
        && $overview['environments'][1]['docker'] === '29.0' && $overview['latest'] === '2.39.1',
        'The agent compares against the installed Portainer version, independently of Docker and the server release');

    $routes["$prefix/images/" . rawurlencode("$repository:stable") . '/json'] = [
        'Id' => 'sha256:' . str_repeat('5', 64), 'RepoDigests' => ["nginx@$latest"],
    ];
    $routes["$prefix/images/" . rawurlencode($imageId) . '/json']['Config']['Labels'] = [
        'org.opencontainers.image.version' => '1.27.1',
    ];
    $plan = $updates->check('7', $id);
    check($plan['state'] === 'available' && $plan['target'] === 'site' && !$mutations, 'Image check is read-only');
    check($plan['downloaded'] === true && $plan['currentVersion'] === '1.27.1',
        'An already downloaded digest and the installed OCI version are reported');
    unset($routes["$prefix/images/" . rawurlencode("$repository:stable") . '/json']);
    rejected(fn() => (new PortainerUpdates($state, 'original', 2, $request))->apply($plan['confirmation']), 'ungültig');
    check(!$mutations, 'Confirmation is bound to the admin');
    $agentContainer = str_repeat('b', 64);
    $routes["$prefix/containers/$agentContainer/json"] = [
        'Name' => '/portainer_agent', 'Image' => $imageId, 'Config' => ['Image' => 'portainer/agent:2.27.6', 'Labels' => []],
    ];
    $routes['/api/endpoints/7'] = ['Agent' => ['Version' => '2.27.6']];
    $routes["$prefix/distribution/" . rawurlencode('docker.io/portainer/agent:2.39.0') . '/json'] = [
        'Descriptor' => ['digest' => $latest],
    ];
    $agentPlan = $updates->check('7', $agentContainer);
    check($agentPlan['state'] === 'available' && $agentPlan['installedVersion'] === '2.27.6'
        && $agentPlan['targetImage'] === 'docker.io/portainer/agent:2.39.0' && $agentPlan['latest'] === $latest
        && !isset($agentPlan['confirmation']) && !$mutations,
        'Portainer Agent check confirms the server-matching tag and never recreates the old tag');

    $outcome = $updates->apply($plan['confirmation']);
    check(str_contains($outcome['message'], 'healthy'), 'Health check is reported');
    check($mutations === [["/api/docker/7/containers/$id/recreate", 'POST', ['PullImage' => true]]],
        'Standalone update uses Portainer recreate');
    rejected(fn() => $updates->apply($plan['confirmation']), 'ungültig');
    check(count($mutations) === 1, 'Confirmation is single use');

    $changed = $updates->check('7', $id);
    $routes["$prefix/containers/$id/json"]['Config']['Image'] = 'nginx:latest';
    rejected(fn() => $updates->apply($changed['confirmation']), 'geändert');
    check(count($mutations) === 1, 'Changed image requires a fresh confirmation');
    $routes["$prefix/containers/$id/json"] = $container;

    $stack = $container;
    $stack['Config']['Labels'] = ['com.docker.compose.project' => 'wiki'];
    $routes["$prefix/containers/$id/json"] = $stack;
    $routes['/api/stacks'] = [['Id' => 5, 'EndpointId' => 7, 'Name' => 'wiki']];
    $routes['/api/stacks/5'] = ['EndpointId' => 7, 'Name' => 'wiki', 'Type' => 2, 'Status' => 1,
        'Env' => [['name' => 'DATABASE_PASSWORD', 'value' => 'test-only']]];
    $routes['/api/stacks/5/file'] = ['StackFileContent' => 'services: {}'];
    $stackPlan = $updates->check(7, $id);
    check($stackPlan['kind'] === 'stack' && $stackPlan['target'] === 'wiki' &&
        !str_contains(json_encode($stackPlan), 'test-only'), 'Stack plan announces whole scope and keeps environment private');
    $updates->apply($stackPlan['confirmation']);
    check($mutations[1] === ['/api/stacks/5?endpointId=7', 'PUT', [
        'PullImage' => true, 'RepullImageAndRedeploy' => true, 'Prune' => false,
        'Env' => [['name' => 'DATABASE_PASSWORD', 'value' => 'test-only']], 'StackFileContent' => 'services: {}',
    ]], 'Compose update uses the stored definition and environment');
    $routes['/api/stacks/5']['GitConfig'] = ['ReferenceName' => 'refs/heads/main'];
    $gitPlan = $updates->check(7, $id);
    $updates->apply($gitPlan['confirmation']);
    check($mutations[2] === ['/api/stacks/5/git/redeploy?endpointId=7', 'PUT',
        ['PullImage' => true, 'RepullImageAndRedeploy' => true, 'Prune' => false,
            'Env' => [['name' => 'DATABASE_PASSWORD', 'value' => 'test-only']],
            'RepositoryReferenceName' => 'refs/heads/main', 'RepositoryAuthentication' => false]],
        'Git stacks pass the existing branch and environment even on older Portainer releases');
    $routes['/api/stacks/5']['GitConfig']['Authentication'] = ['GitCredentialID' => 42];
    check(!isset($updates->check(7, $id)['confirmation']), 'Stacks with managed Git credentials are not overwritten');
    $routes['/api/stacks'] = [];
    check(!isset($updates->check(7, $id)['confirmation']), 'Unmanaged Compose never falls back to container recreation');

    $serviceId = str_repeat('s', 25);
    $swarm = $container;
    $swarm['Config']['Labels'] = ['com.docker.swarm.service.id' => $serviceId];
    $routes["$prefix/containers/$id/json"] = $swarm;
    $routes["$prefix/services/$serviceId"] = ['Version' => ['Index' => 41], 'Spec' => [
        'Name' => 'web', 'TaskTemplate' => ['ContainerSpec' => ['Image' => "nginx:stable@$old"]],
    ]];
    $swarmPlan = $updates->check(7, $id);
    $updates->apply($swarmPlan['confirmation']);
    check($mutations[3] === ["$prefix/services/$serviceId/update?version=41&registryAuthFrom=spec", 'POST',
        ['Name' => 'web', 'TaskTemplate' => ['ContainerSpec' => ['Image' => "$repository:stable@$latest"]]]],
        'Swarm updates the versioned service with the resolved digest');

    $routes["$prefix/containers/$id/json"] = $container;
    $routes["$prefix/containers/$id/json"]['State']['Running'] = false;
    check($updates->check(7, $id)['startsContainer'], 'Stopped standalone containers explicitly announce the start');
    $routes["$prefix/containers/$id/json"] = $container;
    $distribution = "$prefix/distribution/" . rawurlencode("$repository:stable") . '/json';
    $routes[$distribution]['Descriptor']['mediaType'] = 'application/vnd.oci.image.index.v1+json';
    check($updates->check(7, $id)['state'] === 'unknown', 'An index does not compare blindly against a platform digest');
    $routes["$prefix/distribution/" . rawurlencode("$repository@$old") . '/json'] = [
        'Descriptor' => ['digest' => $old, 'mediaType' => 'application/vnd.docker.distribution.manifest.list.v2+json'],
    ];
    check($updates->check(7, $id)['state'] === 'available', 'Legacy Docker can compare confirmed index digests');
    $routes[$distribution]['Descriptor']['digest'] = $old;
    check($updates->check(7, $id)['state'] === 'current', 'Matching registry digest is current');

    echo json_encode(['checks' => $checks, 'failed' => 0]) . PHP_EOL;
} finally {
    foreach (glob(HttpSecurity::$root . '/*') as $file) unlink($file);
    rmdir(HttpSecurity::$root);
}
