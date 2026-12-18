<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** Slim home + detail for OpenGamePanel and LetsEncrypt: tiles, warnings, confirmed SDK actions, Raw API. */
final class ProviderHome
{
    private const PROVIDERS = ['opengamepanel', 'letsencrypt'];

    private const ACTIONS = [
        'opengamepanel' => [
            'start_game_server', 'stop_game_server', 'restart_game_server', 'install_game_server',
            'game_server_status', 'delete_game_server', 'restart_agent',
        ],
        'letsencrypt' => ['renew_certificate', 'archive_certificate', 'delete_certificate'],
    ];

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = (string) ($route['provider'] ?? '');
        if (!in_array($providerId, self::PROVIDERS, true) || !isset($providers[$providerId]) || !$registry->get($providerId)) {
            throw new RuntimeException('provider_not_found');
        }
        $instanceContext = $route['instance_context'] ?? InstanceContext::resolve($providerId, $registry);
        $instanceId = (string) ($instanceContext['instance'] ?? '');
        if ($instanceId === '' || $registry->get($providerId, $instanceId) === null) {
            throw new RuntimeException('provider_not_found');
        }
        $runtimeKey = ConfigLoader::runtimeKey($providerId, $instanceId);
        $view = $_GET['view'] ?? 'overview';
        if (!is_string($view)) {
            throw new RuntimeException('not_found');
        }
        if ($view === 'api') {
            ProviderController::show($route, $auth, $catalog, $submitted);
            return;
        }
        if ($view === 'action') {
            self::action($providerId, $registry, $auth, $database, $instanceId);
            return;
        }
        if ($providerId === 'opengamepanel' && $view === 'detail') {
            self::ogpDetail($registry, $auth, $database, $providers, $instanceId);
            return;
        }
        if ($providerId === 'opengamepanel' && $view === 'create') {
            self::ogpCreate($registry, $auth, $database, $submitted, $instanceId);
            return;
        }
        if ($view !== '' && $view !== 'overview') {
            http_response_code(404);
            throw new RuntimeException('not_found');
        }
        $refresh = ($_GET['refresh'] ?? '') === '1';
        $snapshot = self::snapshot($runtimeKey, $registry, $refresh);
        $protocol = (string) ($snapshot['protocol'] ?? '');
        $bridgeConfigured = $providerId === 'opengamepanel' && self::ogpBridgeConfiguredFromRegistry($registry, $providerId, $instanceId);
        $error = $snapshot['ok'] ? null : 'provider_error';
        $module = $providerId;
        $leFocus = is_string($_GET['focus'] ?? null) ? trim((string) $_GET['focus']) : '';
        $leLevelFilter = is_string($_GET['le_level'] ?? null) ? trim((string) $_GET['le_level']) : '';
        $archiveQuery = is_string($_GET['archive_q'] ?? null) ? trim((string) $_GET['archive_q']) : '';
        if ($providerId === 'letsencrypt' && $snapshot['ok']) {
            self::lePublishExpiryAlerts($database, $auth, $snapshot, $instanceId);
        }
        require dirname(__DIR__, 2) . '/views/provider-home.php';
    }

    /**
     * Publish certificate.expiry notifications (deduped 24h via events) with deep-link to LE calendar.
     * @param array<string, mixed> $snapshot
     */
    private static function lePublishExpiryAlerts(DatabaseManager $database, Auth $auth, array $snapshot, string $instanceId): void
    {
        $certs = is_array($snapshot['certificates'] ?? null) ? $snapshot['certificates'] : [];
        $pdo = $database->getConnection();
        $since = time() - 86400;
        foreach ($certs as $cert) {
            if (!is_array($cert)) {
                continue;
            }
            $level = (string) ($cert['level'] ?? '');
            if (!in_array($level, ['critical', 'warning', 'soon'], true)) {
                continue;
            }
            $name = (string) ($cert['name'] ?? '');
            if ($name === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,253}$/D', $name)) {
                continue;
            }
            $check = $pdo->prepare(
                "SELECT 1 FROM webui_events
                 WHERE type LIKE 'certificate.expiry%' AND target = ? AND created_at >= ? LIMIT 1"
            );
            $check->execute([$name, $since]);
            if ($check->fetchColumn()) {
                continue;
            }
            $link = View::url('letsencrypt', array_filter([
                'instance' => $instanceId !== 'default' ? $instanceId : null,
                'focus' => $name,
                'le_level' => $level,
            ], static fn ($v) => $v !== null && $v !== ''));
            $type = $level === 'critical' ? 'certificate.expiry.critical' : 'certificate.expiry';
            EventBus::emit(
                $database,
                $type,
                $auth->username(),
                'letsencrypt',
                $name,
                [
                    'detail' => [
                        'days_left' => $cert['days_left'] ?? null,
                        'level' => $level,
                        'expires_at' => $cert['expires_at'] ?? null,
                        'url' => $link,
                    ],
                    'url' => $link,
                ]
            );
        }
    }

    private static function ogpBridgeConfiguredFromRegistry(ProviderRegistry $registry, string $type, string $instance): bool
    {
        // Bridge key presence is validated at connect time; home only needs a live provider.
        return $registry->get($type, $instance) !== null;
    }

    /** @param array<string, mixed> $entry */
    private static function ogpBridgeConfigured(array $entry): bool
    {
        $key = $entry['auth']['bridge_key'] ?? null;
        return is_string($key) && $key !== '';
    }

    public static function snapshot(string $providerId, ProviderRegistry $registry, bool $refresh = false): array
    {
        $type = ConfigLoader::providerType($providerId);
        return ReadCache::remember($providerId . ':home', static function () use ($providerId, $type, $registry): array {
            $provider = $registry->get($providerId) ?? throw new RuntimeException('provider_not_found');
            try {
                if ($type === 'opengamepanel') {
                    return self::ogpSnapshot($provider);
                }
                return self::leSnapshot($provider);
            } catch (\Throwable) {
                return [
                    'ok' => false, 'metrics' => [], 'agents' => [], 'servers' => [],
                    'certificates' => [], 'archived' => [], 'warnings' => [], 'protocol' => '',
                ];
            }
        }, $refresh);
    }

    /** Read protocol from the provider config without exposing secrets. */
    private static function providerProtocol(object $provider): string
    {
        $reader = \Closure::bind(function (): array {
            return $this->config;
        }, $provider, $provider);
        $config = is_callable($reader) ? $reader() : [];
        $protocol = (string) ($config['protocol'] ?? 'sentry');
        return in_array($protocol, ['certbot', 'ssh', 'sentry'], true) ? $protocol : 'sentry';
    }

    private static function ogpSnapshot(object $provider): array
    {
        $agentsRaw = Inventory::data($provider->listAgents());
        $agentRows = is_array($agentsRaw['servers'] ?? null) ? $agentsRaw['servers']
            : (is_array($agentsRaw['message']['servers'] ?? null) ? $agentsRaw['message']['servers']
            : (array_is_list($agentsRaw) ? $agentsRaw : []));
        $agents = [];
        foreach ($agentRows as $row) {
            if (is_string($row) && $row !== '') {
                $agents[] = ['id' => $row, 'name' => $row];
            } elseif (is_array($row)) {
                $id = (string) ($row['remote_server_id'] ?? $row['id'] ?? $row['agent_id'] ?? '');
                $name = (string) ($row['name'] ?? $row['agent_name'] ?? $row['ip'] ?? $id);
                if ($name !== '' || $id !== '') {
                    $agents[] = ['id' => $id !== '' ? $id : $name, 'name' => $name !== '' ? $name : $id];
                }
            }
        }
        $gamesRaw = Inventory::data($provider->listGameServers([]));
        $gameRows = is_array($gamesRaw['servers'] ?? null) ? $gamesRaw['servers']
            : (is_array($gamesRaw['message'] ?? null) && array_is_list($gamesRaw['message']) ? $gamesRaw['message']
            : (array_is_list($gamesRaw) ? $gamesRaw : []));
        $servers = [];
        foreach ($gameRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $homeId = (string) ($row['home_id'] ?? $row['id'] ?? '');
            if ($homeId === '') {
                continue;
            }
            [$ip, $port, $ipId] = self::ogpAddress($row);
            $servers[] = [
                'home_id' => $homeId,
                'name' => (string) ($row['home_name'] ?? $row['name'] ?? $homeId),
                'game' => (string) ($row['game_name'] ?? $row['game_key'] ?? $row['mod_key'] ?? ''),
                'ip' => $ip,
                'port' => $port,
                'server_id' => (string) ($row['remote_server_id'] ?? $row['server_id'] ?? ''),
                'ip_id' => $ipId,
                'mod_key' => (string) ($row['mod_key'] ?? ''),
            ];
        }
        return [
            'ok' => true,
            'metrics' => [
                ['label' => 'overview_game_agents', 'value' => count($agents)],
                ['label' => 'home_game_servers', 'value' => count($servers)],
            ],
            'agents' => $agents,
            'servers' => $servers,
        ];
    }

    private static function leSnapshot(object $provider): array
    {
        $certificates = Inventory::data($provider->listCertificates());
        $list = $certificates['certificates'] ?? $certificates;
        if (!array_is_list($list)) {
            throw new RuntimeException('provider_error');
        }
        $jobs = [];
        try {
            $renewal = Inventory::data($provider->renewalJobs());
            $jobs = array_is_list($renewal) ? $renewal : (array_is_list($renewal['jobs'] ?? null) ? $renewal['jobs'] : []);
        } catch (\Throwable) {
            $jobs = [];
        }
        $rows = [];
        $warnings = ['critical' => 0, 'warning' => 0, 'soon' => 0, 'unknown' => 0];
        foreach ($list as $row) {
            $entry = self::certificateRow($row);
            if ($entry === null) {
                continue;
            }
            $rows[] = $entry;
            $level = $entry['level'];
            $warnings[$level] = ($warnings[$level] ?? 0) + 1;
        }
        usort($rows, static function (array $a, array $b): int {
            $order = ['critical' => 0, 'warning' => 1, 'soon' => 2, 'ok' => 3, 'unknown' => 4];
            $cmp = ($order[$a['level']] ?? 9) <=> ($order[$b['level']] ?? 9);
            return $cmp !== 0 ? $cmp : strcasecmp($a['name'], $b['name']);
        });
        $archived = [];
        try {
            $archiveRaw = Inventory::data($provider->listArchivedCertificates());
            $archiveList = $archiveRaw['certificates'] ?? $archiveRaw;
            if (array_is_list($archiveList)) {
                foreach ($archiveList as $row) {
                    $entry = self::certificateRow($row);
                    if ($entry !== null) {
                        $archived[] = $entry;
                    }
                }
            }
        } catch (\Throwable) {
            $archived = [];
        }
        return [
            'ok' => true,
            'protocol' => self::providerProtocol($provider),
            'metrics' => [
                ['label' => 'overview_certificates', 'value' => count($rows)],
                ['label' => 'home_renewal_jobs', 'value' => count($jobs)],
                ['label' => 'home_le_expiring', 'value' => ($warnings['critical'] ?? 0) + ($warnings['warning'] ?? 0) + ($warnings['soon'] ?? 0)],
                ['label' => 'home_le_archived', 'value' => count($archived)],
            ],
            'certificates' => $rows,
            'archived' => $archived,
            'warnings' => $warnings,
        ];
    }

    /** @return ?array{name:string,expires_at:?string,days_left:?int,level:string} */
    private static function certificateRow(mixed $row): ?array
    {
        if (is_string($row) && $row !== '') {
            return ['name' => $row, 'expires_at' => null, 'days_left' => null, 'level' => 'unknown'];
        }
        if (!is_array($row)) {
            return null;
        }
        $name = (string) ($row['name'] ?? $row['certificateId'] ?? $row['id'] ?? '');
        if ($name === '') {
            return null;
        }
        $expires = $row['expires_at'] ?? $row['expiry'] ?? $row['not_after'] ?? $row['valid_to'] ?? null;
        $days = isset($row['days_left']) && is_numeric($row['days_left']) ? (int) $row['days_left'] : null;
        $expiresAt = is_string($expires) && $expires !== '' ? $expires : null;
        if ($days === null && $expiresAt !== null) {
            $stamp = strtotime($expiresAt);
            if ($stamp !== false) {
                $days = (int) floor(($stamp - time()) / 86400);
                $expiresAt = gmdate('c', $stamp);
            }
        }
        $level = 'unknown';
        if ($days !== null) {
            $level = $days <= 7 ? 'critical' : ($days <= 14 ? 'warning' : ($days <= 30 ? 'soon' : 'ok'));
        }
        return ['name' => $name, 'expires_at' => $expiresAt, 'days_left' => $days, 'level' => $level];
    }

    /** @param array<string, mixed> $row @return array{0:string,1:string,2:string} */
    private static function ogpAddress(array $row): array
    {
        $ip = (string) ($row['ip'] ?? $row['agent_ip'] ?? '');
        $port = (string) ($row['port'] ?? $row['port_base'] ?? '');
        $ipId = (string) ($row['ip_id'] ?? '');
        if (($ip === '' || $port === '') && isset($row['ips']) && is_array($row['ips'])) {
            foreach ($row['ips'] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $candIp = (string) ($entry['ip'] ?? '');
                $candPort = (string) ($entry['port'] ?? '');
                if ($candIp === '') {
                    continue;
                }
                $ip = $ip !== '' ? $ip : $candIp;
                $port = $port !== '' ? $port : $candPort;
                $ipId = $ipId !== '' ? $ipId : (string) ($entry['ip_id'] ?? '');
                break;
            }
        }
        return [$ip, $port, $ipId];
    }

    /** @param array<string, mixed> $providers */
    private static function ogpDetail(ProviderRegistry $registry, Auth $auth, DatabaseManager $database, array $providers, string $instanceId = 'default'): void
    {
        $homeId = $_GET['home_id'] ?? '';
        if (!is_string($homeId) || $homeId === '' || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $homeId)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $refresh = ($_GET['refresh'] ?? '') === '1';
        $runtimeKey = ConfigLoader::runtimeKey('opengamepanel', $instanceId);
        $snapshot = self::snapshot($runtimeKey, $registry, $refresh);
        $server = null;
        foreach ($snapshot['servers'] ?? [] as $row) {
            if (($row['home_id'] ?? '') === $homeId) {
                $server = $row;
                break;
            }
        }
        if ($server === null) {
            $server = [
                'home_id' => $homeId, 'name' => $homeId, 'game' => '', 'ip' => '', 'port' => '',
                'server_id' => '', 'ip_id' => '', 'mod_key' => '',
            ];
        }
        $status = null;
        $statusError = null;
        $statusBadge = ['state' => 'unknown', 'label' => 'unknown', 'source' => ''];
        $logFiles = [];
        $logContent = null;
        $logPath = is_string($_GET['log'] ?? null) ? trim((string) $_GET['log']) : '';
        if ($logPath !== '' && (!preg_match('#^[A-Za-z0-9_./-]{1,200}$#D', $logPath) || str_contains($logPath, '..'))) {
            $logPath = '';
        }
        $logError = null;
        try {
            $provider = $registry->get('opengamepanel', $instanceId) ?? throw new RuntimeException('provider_not_found');
            $payload = array_filter([
                'home_id' => $server['home_id'],
                'ip_id' => $server['ip_id'] !== '' ? $server['ip_id'] : null,
                'server_id' => $server['server_id'] !== '' ? $server['server_id'] : null,
                'remote_server_id' => $server['server_id'] !== '' ? $server['server_id'] : null,
                'ip' => $server['ip'] !== '' ? $server['ip'] : null,
                'port' => $server['port'] !== '' ? $server['port'] : null,
                'mod_key' => $server['mod_key'] !== '' ? $server['mod_key'] : null,
            ], static fn ($v) => $v !== null && $v !== '');
            $reply = $provider->gameServerStatus($payload)->jsonSerialize();
            if ($reply['success']) {
                $status = $reply['data'];
                $statusBadge = self::ogpStatusBadge($status);
            } else {
                $statusError = View::error(new RuntimeException((string) ($reply['error'] ?? 'provider_error')));
            }
            [$logFiles, $logContent, $logError] = self::ogpLogs($provider, $payload, $logPath);
        } catch (\Throwable $exception) {
            if ($status === null && $statusError === null) {
                $statusError = View::error($exception);
            } elseif ($logError === null) {
                $logError = View::error($exception);
            }
        }
        $providerId = 'opengamepanel';
        $module = 'opengamepanel';
        $instanceContext = InstanceContext::resolve('opengamepanel', $registry);
        $bridgeConfigured = self::ogpBridgeConfiguredFromRegistry($registry, 'opengamepanel', $instanceId);
        $canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
        $canOperate = $auth->allows('operate');
        require dirname(__DIR__, 2) . '/views/provider-ogp-detail.php';
    }

    /**
     * Map gameServerStatus payload to badge state (running|stopped|offline|unknown).
     * @return array{state:string,label:string,source:string}
     */
    private static function ogpStatusBadge(mixed $status): array
    {
        $source = '';
        $raw = '';
        if (is_array($status)) {
            $source = (string) ($status['source'] ?? ($status['bridge'] ?? false ? 'bridge' : 'ogp_api'));
            foreach (['state', 'status', 'process_status', 'running'] as $key) {
                if (array_key_exists($key, $status) && (is_string($status[$key]) || is_bool($status[$key]) || is_int($status[$key]))) {
                    $raw = is_bool($status[$key]) ? ($status[$key] ? 'running' : 'stopped') : (string) $status[$key];
                    break;
                }
            }
            if ($raw === '' && isset($status['home']) && is_array($status['home'])) {
                foreach (['status', 'state', 'running'] as $key) {
                    if (isset($status['home'][$key]) && (is_string($status['home'][$key]) || is_bool($status['home'][$key]))) {
                        $raw = is_bool($status['home'][$key]) ? ($status['home'][$key] ? 'running' : 'stopped') : (string) $status['home'][$key];
                        break;
                    }
                }
            }
            if ($raw === '' && isset($status['agent'])) {
                $agent = $status['agent'];
                if (is_string($agent)) {
                    $raw = $agent;
                } elseif (is_array($agent)) {
                    $raw = (string) ($agent['status'] ?? $agent['state'] ?? $agent['message'] ?? '');
                }
            }
        } elseif (is_string($status)) {
            $raw = $status;
        }
        $normalized = strtolower(trim($raw));
        $state = match (true) {
            $normalized === '' => 'unknown',
            in_array($normalized, ['1', 'true', 'online', 'running', 'started', 'up', 'active'], true) => 'running',
            in_array($normalized, ['0', 'false', 'offline', 'stopped', 'stop', 'down', 'inactive'], true) => 'stopped',
            str_contains($normalized, 'run') || str_contains($normalized, 'online') => 'running',
            str_contains($normalized, 'stop') || str_contains($normalized, 'off') => 'stopped',
            default => 'unknown',
        };
        if ($state === 'stopped' && in_array($normalized, ['offline'], true)) {
            $state = 'offline';
        }
        return ['state' => $state, 'label' => $state, 'source' => $source];
    }

    /**
     * LiteFM log listing + optional file body (typed listFiles/getFile only).
     * @param array<string, mixed> $payload
     * @return array{0:list<string>,1:?string,2:?string}
     */
    private static function ogpLogs(object $provider, array $payload, string $logPath): array
    {
        $files = [];
        $content = null;
        $error = null;
        try {
            $raw = Inventory::data($provider->listFiles($payload));
            $rows = [];
            if (is_array($raw)) {
                $rows = array_is_list($raw) ? $raw
                    : (is_array($raw['files'] ?? null) ? $raw['files']
                    : (is_array($raw['message'] ?? null) ? (array_is_list($raw['message']) ? $raw['message'] : []) : []));
            }
            foreach ($rows as $row) {
                $name = '';
                if (is_string($row)) {
                    $name = $row;
                } elseif (is_array($row)) {
                    $name = (string) ($row['filename'] ?? $row['name'] ?? $row['file'] ?? $row['path'] ?? '');
                }
                $name = ltrim(str_replace('\\', '/', $name), '/');
                if ($name === '' || str_contains($name, '..')) {
                    continue;
                }
                $base = strtolower(basename($name));
                if (str_ends_with($base, '.log') || str_starts_with($base, 'screenlog') || $base === 'console.log' || $base === 'server.log') {
                    $files[] = $name;
                }
            }
            $files = array_values(array_unique($files));
            sort($files);
            if ($logPath !== '' && in_array($logPath, $files, true)) {
                $fileRaw = Inventory::data($provider->getFile($payload + ['file' => $logPath, 'path' => $logPath, 'filename' => $logPath]));
                if (is_string($fileRaw)) {
                    $content = $fileRaw;
                } elseif (is_array($fileRaw)) {
                    $nested = $fileRaw['contents'] ?? $fileRaw['content'] ?? $fileRaw['data'] ?? $fileRaw['message'] ?? null;
                    if (is_string($nested)) {
                        $content = $nested;
                    } elseif (is_array($nested) && isset($nested['contents']) && is_string($nested['contents'])) {
                        $content = $nested['contents'];
                    } else {
                        $content = json_encode($fileRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
                    }
                }
                if (is_string($content) && strlen($content) > 200000) {
                    $content = substr($content, -200000);
                }
            }
        } catch (\Throwable $exception) {
            $error = View::error($exception);
        }
        return [$files, $content, $error];
    }

    private static function ogpCreate(ProviderRegistry $registry, Auth $auth, DatabaseManager $database, bool $submitted, string $instanceId = 'default'): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $provider = $registry->get('opengamepanel', $instanceId) ?? throw new RuntimeException('provider_not_found');
        $runtimeKey = ConfigLoader::runtimeKey('opengamepanel', $instanceId);
        $snapshot = self::snapshot($runtimeKey, $registry, false);
        $agents = $snapshot['agents'] ?? [];
        $remoteServerId = is_string($_POST['remote_server_id'] ?? $_GET['remote_server_id'] ?? null)
            ? (string) ($_POST['remote_server_id'] ?? $_GET['remote_server_id']) : '';
        $system = is_string($_POST['system'] ?? $_GET['system'] ?? null) ? (string) ($_POST['system'] ?? $_GET['system']) : 'linux';
        $architecture = is_string($_POST['architecture'] ?? $_GET['architecture'] ?? null)
            ? (string) ($_POST['architecture'] ?? $_GET['architecture']) : '64';
        if (!in_array($system, ['linux', 'windows'], true)) {
            $system = 'linux';
        }
        if (!in_array($architecture, ['32', '64'], true)) {
            $architecture = '64';
        }
        $ips = [];
        $games = [];
        $error = null;
        if ($remoteServerId !== '' && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $remoteServerId)) {
            try {
                $ipRaw = Inventory::data($provider->listAgentIps(['remote_server_id' => $remoteServerId]));
                $ipRows = is_array($ipRaw) ? (array_is_list($ipRaw) ? $ipRaw : (is_array($ipRaw['message'] ?? null) ? $ipRaw['message'] : [])) : [];
                foreach ($ipRows as $row) {
                    if (is_string($row) && $row !== '') {
                        $ips[] = ['ip' => $row, 'ip_id' => ''];
                    } elseif (is_array($row)) {
                        $ip = (string) ($row['ip'] ?? '');
                        if ($ip !== '') {
                            $ips[] = ['ip' => $ip, 'ip_id' => (string) ($row['ip_id'] ?? '')];
                        }
                    }
                }
                $gameRaw = Inventory::data($provider->listGames(['system' => $system, 'architecture' => $architecture]));
                $gameRows = is_array($gameRaw) ? (array_is_list($gameRaw) ? $gameRaw : (is_array($gameRaw['message'] ?? null) ? $gameRaw['message'] : [])) : [];
                foreach ($gameRows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $homeCfg = (string) ($row['home_cfg_id'] ?? '');
                    if ($homeCfg === '') {
                        continue;
                    }
                    $mods = [];
                    foreach (is_array($row['mods'] ?? null) ? $row['mods'] : [] as $mod) {
                        if (!is_array($mod)) {
                            continue;
                        }
                        $modId = (string) ($mod['mod_cfg_id'] ?? '');
                        if ($modId !== '') {
                            $mods[] = [
                                'mod_cfg_id' => $modId,
                                'mod_key' => (string) ($mod['mod_key'] ?? $modId),
                                'mod_name' => (string) ($mod['mod_name'] ?? $mod['mod_key'] ?? $modId),
                            ];
                        }
                    }
                    $games[] = [
                        'home_cfg_id' => $homeCfg,
                        'name' => (string) ($row['game_name'] ?? $row['name'] ?? $homeCfg),
                        'mods' => $mods,
                    ];
                }
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }
        if ($submitted) {
            try {
                ActionPolicy::write($auth);
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                $payload = [
                    'remote_server_id' => View::text('remote_server_id'),
                    'server_name' => View::text('server_name'),
                    'home_cfg_id' => View::text('home_cfg_id'),
                    'mod_cfg_id' => View::text('mod_cfg_id'),
                    'ip' => View::text('ip'),
                    'port' => View::text('port'),
                    'control_password' => View::text('control_password'),
                    'enable_ftp' => isset($_POST['enable_ftp']) ? '1' : '0',
                    'ftp_password' => View::text('ftp_password'),
                    'slots' => View::text('slots') !== '' ? View::text('slots') : '0',
                    'affinity' => View::text('affinity') !== '' ? View::text('affinity') : '0',
                    'nice' => View::text('nice') !== '' ? View::text('nice') : '0',
                ];
                foreach (['remote_server_id', 'server_name', 'home_cfg_id', 'mod_cfg_id', 'ip', 'port'] as $required) {
                    if ($payload[$required] === '') {
                        throw new RuntimeException('validation_failed');
                    }
                }
                if (!preg_match('/^\d{1,5}$/D', $payload['port']) || (int) $payload['port'] < 1 || (int) $payload['port'] > 65535) {
                    throw new RuntimeException('validation_failed');
                }
                $response = $provider->createGameServer($payload);
                $success = $response->jsonSerialize()['success'];
                $database->record($auth->username(), 'opengamepanel', 'create_game_server', $payload['server_name'], $success);
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                ReadCache::clear();
                header('Location: ' . View::url('opengamepanel', ['refresh' => '1']), true, 303);
                return;
            } catch (\Throwable $exception) {
                if (in_array($exception->getMessage(), ['csrf_failed', 'action_forbidden', 'read_only_notice'], true)) {
                    throw $exception;
                }
                $error = View::error($exception);
            }
        }
        $module = 'opengamepanel';
        $canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
        require dirname(__DIR__, 2) . '/views/provider-ogp-create.php';
    }

    private static function action(string $providerId, ProviderRegistry $registry, Auth $auth, DatabaseManager $database, string $instanceId = 'default'): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $action = $_GET['action'] ?? '';
        if (!is_string($action) || !in_array($action, self::ACTIONS[$providerId], true)) {
            throw new RuntimeException('action_forbidden');
        }
        $fields = [];
        foreach (['home_id', 'ip_id', 'server_id', 'ip', 'port', 'mod_key', 'remote_server_id', 'name', 'certificateId', 'dryRun', 'type'] as $name) {
            $value = $_GET[$name] ?? ($_POST[$name] ?? '');
            if (!is_string($value)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fields[$name] = $value;
        }
        $target = self::actionTarget($providerId, $action, $fields);
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                if (in_array($action, ['game_server_status'], true)) {
                    ActionPolicy::confirmation();
                } else {
                    ActionPolicy::write($auth);
                }
                $intent = $_SESSION['provider_home_action'] ?? null;
                if (!$intent || !hash_equals($intent['token'], View::text('intent_token'))
                    || $intent['provider'] !== $providerId || $intent['action'] !== $action
                    || $intent['fields'] !== $fields || $intent['actor'] !== $auth->username()
                    || time() - $intent['created'] > 600) {
                    throw new RuntimeException('draft_expired');
                }
                if (in_array($action, ['delete_certificate', 'delete_game_server', 'remove_agent'], true)
                    && !hash_equals($target['name'], View::text('target_name'))) {
                    throw new RuntimeException('confirmation_required');
                }
                unset($_SESSION['provider_home_action']);
                $provider = $registry->get($providerId, $instanceId) ?? throw new RuntimeException('provider_not_found');
                $response = match ($action) {
                    'start_game_server' => $provider->startGameServer(self::ogpPayload($fields, $action)),
                    'stop_game_server' => $provider->stopGameServer(self::ogpPayload($fields, $action)),
                    'restart_game_server' => $provider->restartGameServer(self::ogpPayload($fields, $action)),
                    'install_game_server' => $provider->installGameServer(self::ogpPayload($fields, $action) + (
                        $fields['type'] !== '' ? ['type' => $fields['type']] : ['type' => 'steam']
                    )),
                    'game_server_status' => $provider->gameServerStatus(self::ogpPayload($fields, $action)),
                    'delete_game_server' => $provider->deleteGameServer(self::ogpPayload($fields, $action)),
                    'restart_agent' => $provider->restartAgent(['remote_server_id' => $fields['remote_server_id'] !== '' ? $fields['remote_server_id'] : $fields['server_id']]),
                    'renew_certificate' => $provider->renewCertificate([
                        'certificateId' => $fields['certificateId'] !== '' ? $fields['certificateId'] : $fields['name'],
                        'dryRun' => $fields['dryRun'] === '1',
                    ]),
                    'archive_certificate' => $provider->archiveCertificate($fields['name']),
                    'delete_certificate' => $provider->deleteCertificate($fields['name']),
                };
                $success = $response->jsonSerialize()['success'];
                // Audit stores action + target id only; secrets never enter record().
                $database->record($auth->username(), $providerId, $action, $target['name'], $success);
                if (!$success) {
                    throw new RuntimeException('provider_error');
                }
                ReadCache::clear();
                $redirect = $providerId === 'opengamepanel' && $fields['home_id'] !== ''
                    ? View::url($providerId, ['view' => 'detail', 'home_id' => $fields['home_id']])
                    : View::url($providerId);
                header('Location: ' . $redirect, true, 303);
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
            'provider' => $providerId,
            'action' => $action,
            'fields' => $fields,
            'name' => $target['name'],
        ];
        $_SESSION['provider_home_action'] = $intent;
        $deleteLike = in_array($action, ['delete_certificate', 'delete_game_server', 'remove_agent'], true);
        $readOnlyAction = $action === 'game_server_status';
        require dirname(__DIR__, 2) . '/views/provider-home-confirm.php';
    }

    private static function ogpPayload(array $fields, string $action = ''): array
    {
        $payload = [];
        foreach (['home_id', 'ip_id', 'server_id', 'ip', 'port', 'mod_key', 'remote_server_id'] as $key) {
            if (($fields[$key] ?? '') !== '') {
                $payload[$key] = $fields[$key];
            }
        }
        if ($payload === []) {
            throw new RuntimeException('resource_target_invalid');
        }
        if (in_array($action, ['start_game_server', 'stop_game_server', 'restart_game_server', 'install_game_server'], true)
            && (($payload['ip'] ?? '') === '' || ($payload['port'] ?? '') === '')) {
            throw new RuntimeException('ogp_ip_port_required');
        }
        return $payload;
    }

    private static function actionTarget(string $providerId, string $action, array $fields): array
    {
        if ($providerId === 'opengamepanel') {
            if ($action === 'restart_agent') {
                $id = $fields['remote_server_id'] !== '' ? $fields['remote_server_id'] : $fields['server_id'];
            } else {
                $id = $fields['home_id'] !== '' ? $fields['home_id'] : ($fields['server_id'] !== '' ? $fields['server_id'] : $fields['ip_id']);
            }
            if ($id === '') {
                throw new RuntimeException('resource_target_invalid');
            }
            return ['id' => $id, 'name' => $id];
        }
        $name = $fields['name'] !== '' ? $fields['name'] : $fields['certificateId'];
        if ($name === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,253}$/D', $name)) {
            throw new RuntimeException('resource_target_invalid');
        }
        return ['id' => $name, 'name' => $name];
    }
}
