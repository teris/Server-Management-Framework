<?php
declare(strict_types=1);

use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth, Csrf, DashboardOverview, DatabaseManager, Inventory, LanguageManager, OvhWorkspace, ProviderHome, ReadCache, ShellNavigation, View};
use function Smf\WebUi\Core\t;

require dirname(__DIR__) . '/bootstrap.php';

function ovhCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

$spy = new class implements TransportInterface {
    public array $calls = [];
    public array $writes = [];

    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $this->calls[] = [$method, $path];
        if (str_ends_with($path, '/auth/time')) {
            return Response::http(200, '1700000000');
        }
        if (str_contains($url, 'ogp_api.php')) {
            return Response::http(200, json_encode([
                'status' => '200',
                'message' => ['servers' => [['name' => 'agent-1']]],
            ], JSON_THROW_ON_ERROR));
        }
        if ($method !== 'GET') {
            $this->writes[] = [$method, $path, $body];
            return Response::http(200, 'null');
        }
        $data = match (true) {
            str_ends_with($path, '/vps') => ['vps-a.vps.ovh.net'],
            str_ends_with($path, '/dedicated/server') => ['ns123.ip-1-2-3.eu'],
            str_ends_with($path, '/domain') => ['example.test'],
            str_ends_with($path, '/domain/zone') => ['example.test'],
            str_ends_with($path, '/ip') => ['203.0.113.0/30', '198.51.100.10/32'],
            str_contains($path, '/domain/zone/example.test/record/') => ['fieldType' => 'A', 'subDomain' => 'www', 'target' => '203.0.113.10', 'ttl' => 300],
            str_ends_with($path, '/domain/zone/example.test/record') => [42],
            str_contains($path, '/vps/') => ['displayName' => 'VPS A', 'state' => 'running'],
            str_contains($path, '/virtualMac/') && str_contains($path, '/virtualAddress') => ['203.0.113.1'],
            str_contains($path, '/dedicated/server/') && str_ends_with($path, '/virtualMac') => ['02:00:00:11:22:33'],
            str_contains($path, '/dedicated/server/') && str_contains($path, '/virtualMac/') => ['macAddress' => '02:00:00:11:22:33', 'type' => 'ovh'],
            str_contains($path, '/dedicated/server/') => ['name' => 'ns123', 'state' => 'ok'],
            str_contains($path, '/ip/203.0.113.0%2F30') || str_contains($path, '/ip/203.0.113.0/30') => [
                'type' => 'failover', 'isAdditionalIp' => true, 'description' => 'failover-block',
                'routedTo' => ['serviceName' => 'ns123.ip-1-2-3.eu'],
            ],
            str_contains($path, '/ip/') => ['type' => 'dedicated', 'routedTo' => ['serviceName' => 'ns123.ip-1-2-3.eu'], 'description' => 'main'],
            str_contains($path, '/api/public/sentry/inventory') => ['certificates' => ['demo.example.test']],
            str_contains($path, '/api/public/sentry/renewal') => ['jobs' => [['id' => 1]]],
            default => throw new RuntimeException('Unexpected fixture request: ' . $method . ' ' . $path),
        };
        return Response::http(200, json_encode($data, JSON_THROW_ON_ERROR));
    }
};

$config = ['providers' => [
    'ovh' => ['enabled' => true, 'endpoint' => 'https://eu.api.ovh.com/1.0', 'auth' => [
        'application_key' => 'ak', 'application_secret' => 'as', 'consumer_key' => 'ck',
    ]],
    'opengamepanel' => ['enabled' => true, 'endpoint' => 'https://ogp.test', 'auth' => ['token' => 'fixture-token']],
    'letsencrypt' => ['enabled' => true, 'endpoint' => 'https://certs.test', 'auth' => [
        'inventory_token' => 'inv', 'control_token' => 'ctl',
    ]],
]];
$registry = new ProviderRegistry($config, static fn () => $spy);
$temp = sys_get_temp_dir() . '/smf-ovh-home-' . bin2hex(random_bytes(6));
mkdir($temp, 0700);
ReadCache::configure($temp, 'ovh-fixture');
$database = new DatabaseManager('sqlite::memory:');
$database->migrate(dirname(__DIR__, 2));
$hash = password_hash('fixture-password', PASSWORD_DEFAULT);
$_SESSION = ['user' => 'admin', 'credential' => hash('sha256', $hash), 'csrf' => 'fixture-csrf'];
$auth = new Auth(['admin' => ['role' => 'admin', 'password_hash' => $hash]], sys_get_temp_dir());
$catalog = json_decode(file_get_contents(dirname(__DIR__, 2) . '/sdk/spec/operations.json'), true, flags: JSON_THROW_ON_ERROR);
$inventory = new Inventory($registry, 'ovh-fixture');
LanguageManager::getInstance()->setLanguage('en');
putenv('SMF_WEBUI_READ_ONLY=0');

function ovhRender(string $provider, array $get = [], array $post = []): string
{
    global $registry, $inventory, $database, $auth, $catalog;
    $_GET = $get + ['route' => $provider];
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    $route = ['provider' => $provider, 'language_module' => $provider, 'directory' => dirname(__DIR__) . '/src/Modules/' . $provider];
    ob_start();
    try {
        if ($provider === 'ovh') {
            OvhWorkspace::show($route, $auth, $catalog, (bool) $post, [$provider => $route], $registry, $inventory, $database);
        } else {
            ProviderHome::show($route, $auth, $catalog, (bool) $post, [$provider => $route], $registry, $inventory, $database);
        }
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    return ob_get_clean();
}

try {
    $snap = OvhWorkspace::snapshot($registry);
    ovhCheck($snap['ok'] && $snap['counts']['vps'] === 1 && $snap['counts']['zones'] === 1, 'OVH snapshot counts');
    $html = ovhRender('ovh', ['view' => 'overview']);
    ovhCheck(str_contains($html, 'ovh_tab_vps') || str_contains($html, 'VPS'), 'OVH overview loads');
    ovhCheck(str_contains($html, 'view=api'), 'OVH overview keeps Raw API link');
    foreach (['vps', 'dedicated', 'domains', 'ips'] as $tab) {
        $html = ovhRender('ovh', ['view' => $tab]);
        ovhCheck($html !== '', 'OVH tab ' . $tab . ' loads');
    }
    ovhCheck(OvhWorkspace::blockHosts('203.0.113.0/30') === ['203.0.113.0', '203.0.113.1', '203.0.113.2', '203.0.113.3'], 'IPv4 /30 expands');
    ovhCheck(OvhWorkspace::blockHosts('2001:db8::/64') === null, 'IPv6 block not expanded');
    $ipInventory = OvhWorkspace::ipInventory($registry, true);
    ovhCheck($ipInventory['ok'] && count($ipInventory['blocks']) === 2, 'IP inventory blocks');
    $failover = $ipInventory['blocks'][0];
    ovhCheck($failover['type'] === 'failover' && $failover['address_count'] === 4 && $failover['mac_count'] === 1, 'failover addresses and MAC mapped');
    ovhCheck($failover['addresses'][1]['ip'] === '203.0.113.1' && $failover['addresses'][1]['mac'] === '02:00:00:11:22:33', 'MAC tied to member IP');
    $html = ovhRender('ovh', ['view' => 'ips']);
    ovhCheck(str_contains($html, '203.0.113.0/30') && str_contains($html, 'failover'), 'IP list shows failover block');
    $html = ovhRender('ovh', ['view' => 'ips', 'ip' => '203.0.113.0/30']);
    ovhCheck(str_contains($html, '203.0.113.1') && str_contains($html, '02:00:00:11:22:33'), 'IP detail lists members and MACs');
    $html = ovhRender('ovh', ['view' => 'domains', 'zone' => 'example.test']);
    ovhCheck(str_contains($html, 'www') && str_contains($html, 'dns_refresh'), 'DNS records and refresh control');

    $before = count($spy->writes);
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'dns_refresh', 'zone' => 'example.test']);
    ovhCheck(str_contains($html, 'intent_token') && str_contains($html, 'Refresh DNS'), 'DNS refresh confirm');
    $token = $_SESSION['ovh_action']['token'];
    $emptyFields = ['service' => '', 'zone' => 'example.test', 'id' => '', 'ip' => '', 'mac' => '', 'target' => '', 'fieldType' => '', 'subDomain' => '', 'ttl' => '', 'virtualAddress' => '', 'type' => ''];
    try {
        ovhRender('ovh', ['view' => 'action', 'action' => 'dns_refresh', 'zone' => 'example.test'], ['intent_token' => $token, 'confirm' => '1', 'zone' => 'example.test']);
        throw new RuntimeException('Missing CSRF accepted');
    } catch (RuntimeException $error) {
        ovhCheck($error->getMessage() === 'csrf_failed', 'CSRF required for OVH writes');
    }
    ovhCheck(count($spy->writes) === $before, 'CSRF failure causes no write');

    putenv('SMF_WEBUI_READ_ONLY=1');
    $_SESSION['ovh_action'] = ['token' => $token, 'created' => time(), 'actor' => 'admin', 'action' => 'dns_refresh', 'fields' => $emptyFields, 'name' => 'example.test'];
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'dns_refresh', 'zone' => 'example.test'], ['csrf' => Csrf::token(), 'intent_token' => $token, 'confirm' => '1', 'zone' => 'example.test']);
    ovhCheck(str_contains($html, t('read_only_notice')) || str_contains($html, 'read_only'), 'read-only blocks OVH mutation');
    ovhCheck(count($spy->writes) === $before, 'read-only causes no OVH write');
    putenv('SMF_WEBUI_READ_ONLY=0');

    $html = ovhRender('opengamepanel');
    ovhCheck(str_contains($html, 'agent-1'), 'OGP home loads agents');
    $html = ovhRender('letsencrypt');
    ovhCheck(str_contains($html, 'demo.example.test'), 'LetsEncrypt home lists certificates');

    foreach (['de', 'en'] as $language) {
        LanguageManager::getInstance()->setLanguage($language);
        $ovh = LanguageManager::getInstance()->loadModuleTranslations('ovh');
        foreach (['ovh_tab_overview', 'ovh_tab_vps', 'ovh_action_dns_refresh', 'ovh_dns_refresh_impact'] as $key) {
            ovhCheck(isset($ovh[$key]) && trim($ovh[$key]) !== '', 'missing ' . $language . ':' . $key);
        }
        $ogp = LanguageManager::getInstance()->loadModuleTranslations('opengamepanel');
        ovhCheck(isset($ogp['home_action_start_game_server']), 'OGP action strings ' . $language);
        $le = LanguageManager::getInstance()->loadModuleTranslations('letsencrypt');
        ovhCheck(isset($le['home_action_renew_certificate']), 'LE action strings ' . $language);
    }

    ovhCheck(DashboardOverview::workspaceUrl('ovh') === '?route=ovh&view=overview', 'OVH dashboard URL');
    ovhCheck(DashboardOverview::workspaceUrl('ovh', 'domains') === '?route=ovh&view=domains', 'OVH domains deep link');
    $nav = ShellNavigation::context('ovh', ['view' => 'vps'], ['ovh' => []], $auth);
    ovhCheck($nav['recent'] === '?route=ovh&view=vps', 'OVH tab recent navigation');

    echo "OVH workspace + OGP/LE home contracts passed.\n";
} finally {
    $cache = $temp . '/read-cache/' . hash('sha256', 'ovh-fixture');
    foreach (glob($cache . '/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    @rmdir($cache);
    @rmdir($temp . '/read-cache');
    @rmdir($temp);
    putenv('SMF_WEBUI_READ_ONLY=0');
}
