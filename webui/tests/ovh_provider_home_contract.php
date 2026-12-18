<?php
declare(strict_types=1);

use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth, Csrf, DashboardOverview, DatabaseManager, Inventory, LanguageManager, ProviderHome, ReadCache, ShellNavigation, View};
use Smf\WebUi\Modules\Ovh\OvhWorkspace;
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
            if (str_contains($url, 'user_games/list_servers')) {
                return Response::http(200, json_encode([
                    'status' => '200',
                    'message' => [[
                        'home_id' => '42', 'home_name' => 'Demo CS', 'game_name' => 'cs2',
                        'ip' => '203.0.113.10', 'port' => '27015', 'remote_server_id' => '1',
                    ]],
                ], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'server/status')) {
                return Response::http(200, json_encode(['status' => '200', 'message' => 'online'], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'user_games/list_games')) {
                return Response::http(200, json_encode([
                    'status' => '200',
                    'message' => [[
                        'home_cfg_id' => '9', 'game_name' => 'CS2',
                        'mods' => [['mod_cfg_id' => '11', 'mod_key' => 'cs2', 'mod_name' => 'CS2']],
                    ]],
                ], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'server/list_ips')) {
                return Response::http(200, json_encode([
                    'status' => '200',
                    'message' => [['ip' => '203.0.113.10', 'ip_id' => '7']],
                ], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'litefm/list')) {
                return Response::http(200, json_encode([
                    'status' => '200',
                    'message' => [['filename' => 'screenlog.0'], ['filename' => 'server.log'], ['filename' => 'cfg/server.cfg']],
                ], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'litefm/get')) {
                return Response::http(200, json_encode([
                    'status' => '200',
                    'message' => ['contents' => "line1\nline2\nfixture-log"],
                ], JSON_THROW_ON_ERROR));
            }
            if (str_contains($url, 'gamemanager/') || str_contains($url, 'user_games/create')) {
                return Response::http(200, json_encode(['status' => '200', 'message' => ['state' => 'online']], JSON_THROW_ON_ERROR));
            }
            return Response::http(200, json_encode([
                'status' => '200',
                'message' => ['servers' => [['name' => 'agent-1', 'remote_server_id' => '1', 'id' => '1']]],
            ], JSON_THROW_ON_ERROR));
        }
        if ($method !== 'GET') {
            $this->writes[] = [$method, $path, $body];
            if ($method === 'POST' && str_ends_with($path, '/domain/zone/example.test/record')) {
                $creates = count(array_filter($this->writes, static fn (array $row): bool => $row[0] === 'POST' && str_ends_with((string) $row[1], '/domain/zone/example.test/record')));
                if ($creates === 2 && str_contains((string) $body, 'will-fail')) {
                    return Response::http(500, '{"message":"fixture-fail"}');
                }
            }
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
            str_ends_with($path, '/ips') && str_contains($path, '/vps/') => ['198.51.100.20', '2001:db8::20'],
            str_contains($path, '/vps/') => ['displayName' => 'VPS A', 'state' => 'running', 'model' => 'starter', 'memoryLimit' => 2048, 'vcore' => 2, 'zone' => 'gra'],
            str_contains($path, '/virtualMac/') && str_contains($path, '/virtualAddress') => ['203.0.113.1'],
            str_contains($path, '/dedicated/server/') && str_ends_with($path, '/virtualMac') => ['02:00:00:11:22:33'],
            str_contains($path, '/dedicated/server/') && str_contains($path, '/virtualMac/') => ['macAddress' => '02:00:00:11:22:33', 'type' => 'ovh'],
            str_ends_with($path, '/specifications/hardware') => [
                'processorName' => 'Fixture CPU', 'numberOfCores' => 8, 'numberOfThreads' => 16,
                'memorySize' => ['value' => 32768],
            ],
            str_ends_with($path, '/specifications/network') => [
                'routing' => ['ipv4' => ['ip' => '203.0.113.50', 'gateway' => '203.0.113.254']],
                'bandwidth' => ['OvhToInternet' => ['value' => '1G']],
            ],
            str_contains($path, '/dedicated/server/') => [
                'name' => 'ns123', 'displayName' => 'Prod Dedicated', 'state' => 'ok', 'ip' => '203.0.113.50',
                'os' => 'debian11_64', 'datacenter' => 'gra2', 'commercialRange' => 'advance-1', 'linkSpeed' => 1000,
                'monitoring' => true, 'reverse' => 'ns123.ip-1-2-3.eu',
            ],
            str_contains($path, '/ip/203.0.113.0%2F30') || str_contains($path, '/ip/203.0.113.0/30') => [
                'type' => 'failover', 'isAdditionalIp' => true, 'description' => 'failover-block',
                'routedTo' => ['serviceName' => 'ns123.ip-1-2-3.eu'],
            ],
            str_contains($path, '/ip/') => ['type' => 'dedicated', 'routedTo' => ['serviceName' => 'ns123.ip-1-2-3.eu'], 'description' => 'main'],
            str_contains($path, '/api/public/sentry/inventory') => ['certificates' => [
                ['name' => 'demo.example.test', 'expires_at' => gmdate('c', time() + 5 * 86400)],
                ['name' => 'stable.example.test', 'expires_at' => gmdate('c', time() + 90 * 86400)],
            ]],
            str_contains($path, '/certificates/archive') => ['certificates' => [
                ['name' => 'old.example.test', 'expires_at' => gmdate('c', time() - 10 * 86400)],
            ]],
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
    'opengamepanel' => ['enabled' => true, 'endpoint' => 'https://ogp.test', 'auth' => ['username' => 'fixture', 'password' => 'fixture-secret', 'token' => 'fixture-token']],
    'letsencrypt' => ['enabled' => true, 'endpoint' => 'https://certs.test', 'protocol' => 'sentry', 'auth' => [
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
    $html = ovhRender('ovh', ['view' => 'vps']);
    ovhCheck(str_contains($html, 'VPS A') && str_contains($html, 'vps-a.vps.ovh.net'), 'VPS list shows display name and service id');
    $html = ovhRender('ovh', ['view' => 'vps', 'service' => 'vps-a.vps.ovh.net']);
    ovhCheck(str_contains($html, '198.51.100.20') && str_contains($html, 'starter'), 'VPS detail shows IPs and model');
    $html = ovhRender('ovh', ['view' => 'dedicated']);
    ovhCheck(str_contains($html, 'Prod Dedicated') && str_contains($html, '203.0.113.50'), 'Dedicated list shows label and IP');
    $html = ovhRender('ovh', ['view' => 'dedicated', 'service' => 'ns123.ip-1-2-3.eu']);
    ovhCheck(str_contains($html, 'Fixture CPU') && str_contains($html, '203.0.113.254') && str_contains($html, 'debian11_64'), 'Dedicated detail shows hardware, gateway, OS');
    $hints = OvhWorkspace::addressHints($registry, true);
    ovhCheck($hints !== [] && filter_var($hints[0]['ip'], FILTER_VALIDATE_IP), 'Address hints include OVH IPs');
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
    ovhCheck(str_contains($html, 'ovh-address-hints') || str_contains($html, '203.0.113.'), 'DNS form offers address hints');
    ovhCheck(str_contains($html, 'dns_bulk') && str_contains($html, 'bulk_target'), 'DNS bulk form present');
    $html = ovhRender('ovh', ['view' => 'vps', 'service' => 'vps-a.vps.ovh.net']);
    ovhCheck(str_contains($html, 'Rescue') || str_contains($html, 'rescue') || str_contains($html, 'Raw API') || str_contains($html, 'Raw-API'), 'VPS shows rescue/docs CTA');
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'reboot_vps', 'service' => 'vps-a.vps.ovh.net']);
    ovhCheck(str_contains($html, 'target_name') && str_contains($html, 'intent_token'), 'Reboot requires typed target name');

    ovhCheck(OvhWorkspace::ipsFromGuestConfig([
        'ipconfig0' => 'ip=10.77.0.10/24,gw=10.77.0.1',
        'net0' => 'name=eth0,bridge=vmbr0,ip=10.77.0.20/24',
        'net1' => 'name=eth1,ip=dhcp',
    ]) === ['10.77.0.10', '10.77.0.20'], 'Proxmox guest config IP parse');

    $before = count($spy->writes);
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'dns_refresh', 'zone' => 'example.test']);
    ovhCheck(str_contains($html, 'intent_token') && str_contains($html, 'Refresh DNS'), 'DNS refresh confirm');
    $token = $_SESSION['ovh_action']['token'];
    $emptyFields = ['service' => '', 'zone' => 'example.test', 'id' => '', 'ip' => '', 'mac' => '', 'target' => '', 'fieldType' => '', 'subDomain' => '', 'ttl' => '', 'virtualAddress' => '', 'type' => '', 'records' => ''];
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

    $bulkRecords = OvhWorkspace::encodeBulkRecords([
        ['subDomain' => 'a', 'fieldType' => 'A', 'target' => '203.0.113.10', 'ttl' => 300],
        ['subDomain' => 'b', 'fieldType' => 'A', 'target' => 'will-fail', 'ttl' => 300],
    ]);
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'dns_bulk', 'zone' => 'example.test', 'records' => $bulkRecords]);
    ovhCheck(str_contains($html, 'intent_token') && str_contains($html, 'will-fail'), 'DNS bulk confirm lists rows');
    $token = $_SESSION['ovh_action']['token'];
    $bulkFields = $emptyFields;
    $bulkFields['records'] = $bulkRecords;
    $_SESSION['ovh_action'] = ['token' => $token, 'created' => time(), 'actor' => 'admin', 'action' => 'dns_bulk', 'fields' => $bulkFields, 'name' => 'example.test'];
    $beforeBulk = count($spy->writes);
    $html = ovhRender('ovh', ['view' => 'action', 'action' => 'dns_bulk', 'zone' => 'example.test'], [
        'csrf' => Csrf::token(), 'intent_token' => $token, 'confirm' => '1', 'zone' => 'example.test', 'records' => $bulkRecords,
    ]);
    ovhCheck(str_contains($html, 'will-fail') && (str_contains($html, 'fixture-fail') || str_contains($html, 'provider_error') || str_contains($html, 'HTTP 500')), 'DNS bulk shows partial failure');
    ovhCheck(str_contains($html, 'ovh_dns_bulk') || str_contains($html, 'bulk') || str_contains($html, 'Zone'), 'DNS bulk result rendered');
    $recordWrites = array_filter($spy->writes, static fn (array $row): bool => $row[0] === 'POST' && str_ends_with((string) $row[1], '/domain/zone/example.test/record'));
    $refreshWrites = array_filter($spy->writes, static fn (array $row): bool => $row[0] === 'POST' && str_ends_with((string) $row[1], '/domain/zone/example.test/refresh'));
    ovhCheck(count($recordWrites) >= 2, 'DNS bulk attempted both creates');
    ovhCheck(count($refreshWrites) >= 1, 'DNS bulk refresh after partial success');
    ovhCheck(count($spy->writes) > $beforeBulk, 'DNS bulk performed writes');

    $html = ovhRender('opengamepanel');
    ovhCheck(str_contains($html, 'agent-1'), 'OGP home loads agents');
    ovhCheck(str_contains($html, 'Demo CS') && str_contains($html, 'home_id=42'), 'OGP home lists game servers with detail link');
    ovhCheck(str_contains($html, 'view=create') && !str_contains($html, 'home_ogp_manual_help'), 'OGP create CTA without manual ID forms');
    $html = ovhRender('opengamepanel', ['view' => 'detail', 'home_id' => '42']);
    ovhCheck(str_contains($html, 'Demo CS') && str_contains($html, 'start_game_server'), 'OGP detail shows lifecycle');
    ovhCheck(str_contains($html, 'ogp_api') || str_contains($html, 'source') || str_contains($html, '203.0.113.10'), 'OGP status works without bridge');
    ovhCheck(str_contains($html, 'badge') && (str_contains($html, 'running') || str_contains($html, 'home_status_') || str_contains($html, 'online')), 'OGP detail status badge');
    ovhCheck(str_contains($html, 'screenlog.0') || str_contains($html, 'server.log'), 'OGP detail lists LiteFM logs');
    ovhCheck(str_contains($html, 'view=api') || str_contains($html, 'api_tools'), 'OGP detail raw API link');
    ovhCheck(str_contains($html, 'smf-instance-switcher') || str_contains($html, 'instance-switcher'), 'OGP detail instance switcher');
    $html = ovhRender('opengamepanel', ['view' => 'detail', 'home_id' => '42', 'log' => 'server.log']);
    ovhCheck(str_contains($html, 'fixture-log'), 'OGP detail reads selected log via getFile');
    $html = ovhRender('opengamepanel', ['view' => 'create', 'remote_server_id' => '1']);
    ovhCheck(str_contains($html, 'home_cfg_id') && str_contains($html, '203.0.113.10'), 'OGP create loads games and IPs from API');
    $beforeOgp = count($spy->writes);
    $token = bin2hex(random_bytes(8));
    $_SESSION['provider_home_action'] = [
        'token' => $token, 'created' => time(), 'actor' => 'admin', 'provider' => 'opengamepanel',
        'action' => 'start_game_server', 'fields' => [
            'home_id' => '42', 'ip_id' => '', 'server_id' => '1', 'ip' => '203.0.113.10', 'port' => '27015', 'mod_key' => '',
            'remote_server_id' => '', 'name' => '', 'certificateId' => '', 'dryRun' => '', 'type' => '',
        ], 'name' => '42',
    ];
    putenv('SMF_WEBUI_READ_ONLY=1');
    $html = ovhRender('opengamepanel', ['view' => 'action', 'action' => 'start_game_server', 'home_id' => '42', 'ip' => '203.0.113.10', 'port' => '27015'], [
        'csrf' => Csrf::token(), 'intent_token' => $token, 'confirm' => '1', 'home_id' => '42', 'ip' => '203.0.113.10', 'port' => '27015',
    ]);
    ovhCheck(str_contains($html, t('read_only_notice')) || str_contains($html, 'read_only'), 'read-only blocks OGP mutation');
    ovhCheck(count($spy->writes) === $beforeOgp, 'read-only causes no OGP write');
    putenv('SMF_WEBUI_READ_ONLY=0');
    $html = ovhRender('letsencrypt');
    ovhCheck(str_contains($html, 'demo.example.test'), 'LetsEncrypt home lists certificates');
    ovhCheck((str_contains($html, 'protocol-compare') || str_contains($html, 'protocol-card')) && str_contains($html, 'is-active') && str_contains($html, 'sentry'), 'LE protocol compare marks active sentry');
    ovhCheck(str_contains($html, 'renew_certificate') && str_contains($html, 'archive_certificate'), 'LE guided renew/archive from calendar');
    ovhCheck(str_contains($html, 'old.example.test'), 'LE archived certificates listed');
    ovhCheck(str_contains($html, 'le-level-critical') || str_contains($html, 'badge danger') || str_contains($html, 'danger'), 'LE expiry warning level rendered');
    ovhCheck(str_contains($html, 'le_level') && str_contains($html, 'archive_q'), 'LE calendar/archive filters');
    $html = ovhRender('letsencrypt', ['focus' => 'demo.example.test', 'le_level' => 'critical']);
    ovhCheck(str_contains($html, 'is-focused') || str_contains($html, 'le-focus') || str_contains($html, 'demo.example.test'), 'LE deep-link focus');
    $html = ovhRender('letsencrypt', ['archive_q' => 'old.example']);
    ovhCheck(str_contains($html, 'old.example.test'), 'LE archive filter keeps match');
    $beforeLe = count($spy->writes);
    $leToken = bin2hex(random_bytes(8));
    $_SESSION['provider_home_action'] = [
        'token' => $leToken, 'created' => time(), 'actor' => 'admin', 'provider' => 'letsencrypt',
        'action' => 'renew_certificate', 'fields' => [
            'home_id' => '', 'ip_id' => '', 'server_id' => '', 'ip' => '', 'port' => '', 'mod_key' => '',
            'remote_server_id' => '', 'name' => '', 'certificateId' => 'demo.example.test', 'dryRun' => '', 'type' => '',
        ], 'name' => 'demo.example.test',
    ];
    putenv('SMF_WEBUI_READ_ONLY=1');
    $html = ovhRender('letsencrypt', ['view' => 'action', 'action' => 'renew_certificate', 'certificateId' => 'demo.example.test'], [
        'csrf' => Csrf::token(), 'intent_token' => $leToken, 'confirm' => '1', 'certificateId' => 'demo.example.test',
    ]);
    ovhCheck(str_contains($html, t('read_only_notice')) || str_contains($html, 'read_only'), 'read-only blocks LE renew');
    ovhCheck(count($spy->writes) === $beforeLe, 'read-only causes no LE write');
    putenv('SMF_WEBUI_READ_ONLY=0');
    $_SESSION['provider_home_action'] = [
        'token' => $leToken, 'created' => time(), 'actor' => 'admin', 'provider' => 'letsencrypt',
        'action' => 'renew_certificate', 'fields' => [
            'home_id' => '', 'ip_id' => '', 'server_id' => '', 'ip' => '', 'port' => '', 'mod_key' => '',
            'remote_server_id' => '', 'name' => '', 'certificateId' => 'demo.example.test', 'dryRun' => '', 'type' => '',
        ], 'name' => 'demo.example.test',
    ];
    try {
        ovhRender('letsencrypt', ['view' => 'action', 'action' => 'renew_certificate', 'certificateId' => 'demo.example.test'], [
            'csrf' => 'invalid-csrf', 'intent_token' => $leToken, 'confirm' => '1', 'certificateId' => 'demo.example.test',
        ]);
        ovhCheck(false, 'LE renew must reject invalid CSRF');
    } catch (Throwable $csrfError) {
        ovhCheck($csrfError->getMessage() === 'csrf_failed', 'LE renew CSRF enforced');
    }
    ovhCheck(count($spy->writes) === $beforeLe, 'invalid CSRF causes no LE write');

    foreach (['de', 'en'] as $language) {
        LanguageManager::getInstance()->setLanguage($language);
        $ovh = LanguageManager::getInstance()->loadModuleTranslations('ovh');
        foreach (['ovh_tab_overview', 'ovh_tab_vps', 'ovh_action_dns_refresh', 'ovh_dns_refresh_impact', 'ovh_model', 'ovh_gateway', 'ovh_dns_target_pick_help', 'ovh_order_services_hint', 'ovh_action_dns_bulk', 'ovh_dns_bulk_help', 'ovh_reboot_warning', 'ovh_rescue_docs_hint', 'operation_list_vps_ips', 'operation_get_dedicated_network'] as $key) {
            ovhCheck(isset($ovh[$key]) && trim($ovh[$key]) !== '', 'missing ' . $language . ':' . $key);
        }
        $ogp = LanguageManager::getInstance()->loadModuleTranslations('opengamepanel');
        ovhCheck(isset($ogp['home_action_start_game_server'], $ogp['home_lifecycle'], $ogp['home_open_detail'], $ogp['home_logs_title'], $ogp['home_status_running']), 'OGP detail strings ' . $language);
        $le = LanguageManager::getInstance()->loadModuleTranslations('letsencrypt');
        ovhCheck(isset($le['home_action_renew_certificate'], $le['home_le_calendar'], $le['home_protocol_certbot'], $le['home_protocol_ssh'], $le['home_protocol_sentry'], $le['home_protocol_compare_help'], $le['home_le_archived_title']), 'LE calendar/protocol strings ' . $language);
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
