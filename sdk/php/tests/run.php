<?php
declare(strict_types=1);

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;

require dirname(__DIR__) . '/autoload.php';

function check(bool $valid, string $reason): void
{
    if (!$valid) {
        throw new RuntimeException($reason);
    }
}

final class FixtureTransport implements TransportInterface
{
    public array $calls = [];
    public array $responses = [];

    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $this->calls[] = [$method, $url, $body, $headers];
        return array_shift($this->responses) ?? Response::http(200, '{"fixture":true}');
    }
}

$root = dirname(__DIR__, 3);
$catalog = json_decode(file_get_contents("$root/sdk/spec/operations.json"), true, flags: JSON_THROW_ON_ERROR);
$example = ConfigLoader::read("$root/config/providers.example.json");
check(count($example['providers']) === 9, 'example contains all providers');
check((new ProviderRegistry($example))->all() === [], 'disabled providers skipped before resolving secrets');
check((new \Smf\Sdk\Providers\Proxmox([]))->hostRequest('arbitrary',[])->jsonSerialize()['error']==='ssh_invalid','optional host runtime rejects unknown actions without network');

$settings = [
    'proxmox' => ['auth' => ['token_id' => 'user@pve!api', 'token_secret' => 'pve']],
    'ispconfig' => ['auth' => ['username' => 'user', 'password' => 'password']],
    'opengamepanel' => ['auth' => ['username' => 'ogp', 'password' => 'secret', 'token' => 'token', 'bridge_key' => 'bridge']],
    'ovh' => ['auth' => ['application_key' => 'application', 'application_secret' => 'secret', 'consumer_key' => 'consumer']],
    'opensearch' => ['auth' => ['username' => 'search', 'password' => 'password']],
    'nextcloud' => ['auth' => ['username' => 'nextcloud', 'password' => 'password']],
    'docker' => [],
    'portainer' => ['auth' => ['api_key' => 'key']],
    'letsencrypt' => ['auth' => ['inventory_token' => 'inventory', 'control_token' => 'control']],
];
$entries = array_map(static fn ($entry) => $entry + ['endpoint' => 'https://provider.test/api', 'enabled' => true], $settings);
$fixture = new FixtureTransport();
$registry = new ProviderRegistry(['providers' => $entries], static fn () => $fixture);
check(count($registry->all()) === 9, 'registry initializes all providers');
foreach ($registry->all() as $runtimeKey => $provider) {
    $id = ConfigLoader::providerType($runtimeKey);
    foreach ($catalog[$id]['operations'] as $name => $operation) {
        $words = explode('_', $name);
        $camel = array_shift($words) . implode('', array_map('ucfirst', $words));
        check(method_exists($provider, $camel), "missing typed operation $id/$name");
    }
}
$docker = $registry->get('docker');
foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
    $reply = $docker->request($method, '/fixture', '{"hello":true}', ['query' => 'a b'], ['X-Test' => 'ok']);
    $call = $fixture->calls[array_key_last($fixture->calls)];
    check($reply->jsonSerialize()['success'] && $call[0] === $method && $call[1] === 'https://provider.test/api/fixture?query=a%20b'
        && $call[2] === '{"hello":true}' && $call[3]['x-test'] === 'ok', "$method wire contract");
}
check(!$docker->request('GET', '//foreign.test')->jsonSerialize()['success'], 'reject foreign paths');
check(!$docker->request('GET', '/fixture', headers: ['Host' => 'foreign.test'])->jsonSerialize()['success'], 'reserved header rejected');
$fixture->calls = [];
$registry->get('proxmox')->startQemu('n/a', '42');
check($fixture->calls[0][1] === 'https://provider.test/api/nodes/n%2Fa/qemu/42/status/start', 'PVE path segments');
check($fixture->calls[0][3]['authorization'] === 'PVEAPIToken=user@pve!api=pve', 'PVE token');

$fixture->calls = [];
$registry->get('portainer')->createEnvironments(['Name' => 'demo', 'EndpointCreationType' => 1]);
$multipart = $fixture->calls[0];
check(str_starts_with($multipart[3]['content-type'], 'multipart/form-data; boundary=')
    && str_contains($multipart[2], "name=\"Name\"\r\n\r\ndemo"), 'Portainer environment multipart');

$fixture->calls = [];
$fixture->responses = [Response::http(200, '1700000000'), Response::http(200, '{}')];
$registry->get('ovh')->request('PATCH', '/service', ['name' => 'new'], ['id' => 'a b']);
[$method, $url, $body, $headers] = $fixture->calls[1];
check($headers['x-ovh-signature'] === '$1$' . sha1("secret+consumer+$method+$url+$body+1700000000"), 'OVH signature exact bytes');

$fixture->calls = [];
$fixture->responses = [Response::http(200, '{"status":200,"message":[42]}')];
$reply = $registry->get('opengamepanel')->rpc('bridge/status', ['token' => 'override', 'home' => 42]);
parse_str($fixture->calls[0][2], $ogpArgs);
check($reply->jsonSerialize()['data'] === [42] && $ogpArgs['token'] === 'token' && $ogpArgs['bridge_key'] === 'bridge', 'OGP bridge body auth');

$fixture->calls = [];
$token = str_repeat('ab', 32);
$fixture->responses = [
    Response::http(200, json_encode(['status' => '200', 'message' => $token], JSON_THROW_ON_ERROR)),
    Response::http(200, '{"status":"200","message":"ok"}'),
    Response::http(200, '{"status":"200","message":[{"home_id":1}]}'),
];
$ogp = new \Smf\Sdk\Providers\OpenGamePanel(
    ['endpoint' => 'https://provider.test/api', 'auth' => ['username' => 'ogp', 'password' => 'secret']],
    $fixture
);
$created = $ogp->createToken();
check($created->jsonSerialize()['data'] === $token, 'OGP token/create returns 64-hex');
parse_str($fixture->calls[0][2], $createArgs);
check(($createArgs['user'] ?? '') === 'ogp' && ($createArgs['password'] ?? '') === 'secret' && !isset($createArgs['token']), 'OGP token/create uses user+password');
check(str_ends_with($fixture->calls[0][1], '/ogp_api.php?token/create'), 'OGP token/create path');
$tested = $ogp->testToken();
check($tested->jsonSerialize()['success'] && str_ends_with($fixture->calls[1][1], '/ogp_api.php?token/test'), 'OGP token/test path');
parse_str($fixture->calls[1][2], $testArgs);
check(($testArgs['token'] ?? '') === $token, 'OGP token/test reuses session token');
$listed = $ogp->listAgents();
check($listed->jsonSerialize()['success'], 'OGP list after create');
parse_str($fixture->calls[2][2], $listArgs);
check(($listArgs['token'] ?? '') === $token && !isset($listArgs['password']), 'OGP list sends token only');

$fixture->calls = [];
$fixture->responses = [
    Response::http(200, '{"code":"ok","response":"session"}'),
    Response::http(200, '{"code":"denied","response":null}'),
    Response::http(200, '{"code":"ok","response":true}'),
];
$reply = $registry->get('ispconfig')->getClient(['client_id' => 42, 'session_id' => 'override']);
check(!$reply->jsonSerialize()['success'] && count($fixture->calls) === 3, 'ISPConfig RPC failure and logout');
check(json_decode($fixture->calls[1][2], true)['session_id'] === 'session', 'ISPConfig inserts session');

if (class_exists(SoapClient::class)) {
    $soap = static fn (string $operation, string $value) => Response::http(200,
        '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
        . "<s:Body><{$operation}Response><return xsi:type=\"xsd:string\">$value</return></{$operation}Response></s:Body></s:Envelope>");
    $fixture->calls = [];
    $fixture->responses = [$soap('login', 'session'), $soap('client_get', 'client'), $soap('logout', 'done')];
    $registry = new ProviderRegistry(['providers' => ['ispconfig' => $entries['ispconfig'] + ['protocol' => 'soap']]], static fn () => $fixture);
    $reply = $registry->get('ispconfig')->getClient(['client_id' => 42])->jsonSerialize();
    check($reply['success'] && $reply['data'] === 'client' && count($fixture->calls) === 3, 'SOAP session lifecycle');
    check(str_contains($fixture->calls[1][2], '<session_id') && str_contains($fixture->calls[1][2], '<client_id'), 'SOAP typed arguments');
    check($reply['status_code'] === 200 && $reply['error'] === null && str_contains($reply['raw'], '<client_getResponse>'), 'SOAP response contract');
    check($fixture->calls[1][0] === 'POST' && $fixture->calls[1][1] === $entries['ispconfig']['endpoint']
        && $fixture->calls[1][3]['soapaction'] === '"urn:ISPConfig#client_get"', 'SOAP uses the injected transport');

    $fault = '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
        . '<s:Fault><faultcode>s:Server</faultcode><faultstring>Fixture failure</faultstring></s:Fault>'
        . '</s:Body></s:Envelope>';
    $fixture->calls = [];
    $fixture->responses = [$soap('login', 'session'), Response::http(500, $fault), $soap('logout', 'done')];
    $reply = $registry->get('ispconfig')->getClient(['client_id' => 42])->jsonSerialize();
    check(!$reply['success'] && $reply['status_code'] === 500 && $reply['data'] === null
        && $reply['error'] === 'ISPConfig SOAP request failed' && $reply['raw'] === $fault, 'SOAP fault response contract');
    check(count($fixture->calls) === 3 && $fixture->calls[2][3]['soapaction'] === '"urn:ISPConfig#logout"', 'SOAP logs out after an operation fault');

    $fixture->calls = [];
    $fixture->responses = [Response::http(500, $fault)];
    $reply = $registry->get('ispconfig')->getClient(['client_id' => 42])->jsonSerialize();
    check(!$reply['success'] && count($fixture->calls) === 1, 'SOAP login fault prevents the operation and logout');
}
$certbot = ConfigLoader::enabled(['providers' => ['letsencrypt' => [
    'enabled' => true,
    'protocol' => 'certbot',
    'auth' => [],
    'config_dir' => '/etc/letsencrypt',
    'archive_dir' => '/etc/letsencrypt/archive',
]]]);
check(isset($certbot['letsencrypt:default']) && ($certbot['letsencrypt:default']['protocol'] ?? '') === 'certbot', 'certbot protocol without tokens');
$ssh = ConfigLoader::enabled(['providers' => ['letsencrypt' => [
    'enabled' => true,
    'protocol' => 'ssh',
    'auth' => [
        'host' => 'certs.example',
        'username' => 'root',
        'password' => 'secret',
        'fingerprint' => 'SHA256:' . str_repeat('A', 43),
    ],
    'config_dir' => '/etc/letsencrypt',
    'archive_dir' => '/etc/letsencrypt/archive',
]]]);
check(isset($ssh['letsencrypt:default']) && ($ssh['letsencrypt:default']['protocol'] ?? '') === 'ssh', 'ssh certbot protocol validates');
try {
    ConfigLoader::enabled(['providers' => ['letsencrypt' => [
        'enabled' => true,
        'protocol' => 'ssh',
        'auth' => ['host' => 'certs.example', 'username' => 'root', 'fingerprint' => 'SHA256:' . str_repeat('A', 43)],
        'config_dir' => '/etc/letsencrypt',
        'archive_dir' => '/etc/letsencrypt/archive',
    ]]]);
    check(false, 'ssh without password or key must fail');
} catch (\InvalidArgumentException) {
    check(true, 'ssh without password or key rejected');
}
$multi = ConfigLoader::enabled(['providers' => ['letsencrypt' => [
    'instances' => [
        'default' => [
            'enabled' => true,
            'display_name' => 'Lokal',
            'protocol' => 'certbot',
            'auth' => [],
            'config_dir' => '/etc/letsencrypt',
            'archive_dir' => '/etc/letsencrypt/archive',
        ],
        'edge-01' => [
            'enabled' => true,
            'display_name' => 'Edge SSH',
            'protocol' => 'ssh',
            'auth' => [
                'host' => 'edge.example',
                'username' => 'root',
                'password' => 'secret',
                'fingerprint' => 'SHA256:' . str_repeat('B', 43),
            ],
            'config_dir' => '/etc/letsencrypt',
            'archive_dir' => '/etc/letsencrypt/archive',
        ],
        'offline' => [
            'enabled' => false,
            'display_name' => 'Offline',
            'protocol' => 'certbot',
            'auth' => [],
            'config_dir' => '/etc/letsencrypt',
            'archive_dir' => '/etc/letsencrypt/archive',
        ],
    ],
]]]);
check(isset($multi['letsencrypt:default'], $multi['letsencrypt:edge-01']) && !isset($multi['letsencrypt:offline']), 'two LE instances enabled, disabled skipped');
check(($multi['letsencrypt:edge-01']['display_name'] ?? '') === 'Edge SSH', 'instance display_name retained');
$multiRegistry = new ProviderRegistry(['providers' => ['letsencrypt' => [
    'instances' => [
        'default' => $multi['letsencrypt:default'],
        'edge-01' => $multi['letsencrypt:edge-01'],
    ],
]]], static fn () => $fixture);
check($multiRegistry->get('letsencrypt') !== null && $multiRegistry->get('letsencrypt', 'edge-01') !== null, 'registry type alias and instance lookup');
check(count($multiRegistry->byType('letsencrypt')) === 2, 'byType returns both instances');
try {
    ConfigLoader::enabled(['providers' => ['letsencrypt' => [
        'instances' => ['Bad_Slug' => [
            'enabled' => true,
            'display_name' => 'Bad',
            'protocol' => 'certbot',
            'auth' => [],
            'config_dir' => '/etc/letsencrypt',
            'archive_dir' => '/etc/letsencrypt/archive',
        ]],
    ]]]);
    check(false, 'invalid instance slug must fail');
} catch (\InvalidArgumentException) {
    check(true, 'invalid instance slug rejected');
}
$allow = (new \Smf\Sdk\Providers\Proxmox([]))->hostRequest('certbot', [])->jsonSerialize();
check(($allow['error'] ?? '') !== 'ssh_invalid', 'host runtime accepts certbot action name');
fwrite(STDOUT, "PHP provider contracts passed.\n");
