<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Providers\Provider;
use Smf\Sdk\Registry\ProviderRegistry;

/** ISPConfig/Nextcloud presentation and workflows; network access stays in the SDK. */
final class HostingCloudWorkspace
{
    private const PAGE_SIZE = 25;
    private const KINDS = [
        'ispconfig' => ['website', 'dns_zone'],
        'nextcloud' => ['user', 'group', 'membership'],
    ];

    private static function data(ResponseInterface $response): array
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) {
            $message = is_array($result['data']) ? ($result['data']['message'] ?? '') : '';
            $auth = $result['status_code'] === 401
                || (is_string($message) && str_contains(strtolower($message), 'login failed'));
            throw new RuntimeException($auth ? 'hc_auth_failed' : 'hc_permission_or_connection');
        }
        if (!is_array($result['data'])) {
            throw new RuntimeException('hc_response_invalid');
        }
        return $result['data'];
    }

    private static function identifiers(array $data, string $key): array
    {
        $rows = $data[$key] ?? [];
        return is_array($rows) ? array_values(array_filter($rows, 'is_string')) : [];
    }

    public static function summary(string $id, ProviderRegistry $registry, ?string $instance = null): array
    {
        $provider = $instance ? $registry->get($id, $instance) : $registry->get($id);
        if (!$provider || !isset(self::KINDS[$id])) {
            return ['ok' => false, 'error' => 'provider_not_found'];
        }
        try {
            if ($id === 'nextcloud') {
                self::data($provider->request('GET', '/ocs/v2.php/cloud/user'));
            } else {
                self::data($provider->listWebsites(['primary_id' => ['type' => 'vhost']]));
            }
            return ['ok' => true];
        } catch (\Throwable) {
            return ['ok' => false, 'error' => 'provider_error'];
        }
    }

    public static function snapshot(string $id, Provider $provider, int $offset = 0, string $search = '', ?string $instance = null): array
    {
        $cacheId = $instance ? ($id . ':' . $instance) : $id;
        return ReadCache::remember('hosting:' . $cacheId . ':' . $offset . ':' . $search,
            static fn () => self::loadSnapshot($id, $provider, $offset, $search));
    }

    private static function loadSnapshot(string $id, Provider $provider, int $offset, string $search): array
    {
        if ($id === 'nextcloud') {
            $account = self::data($provider->request('GET', '/ocs/v2.php/cloud/user'));
            $result = ['ok' => true, 'account_id' => (string) ($account['id'] ?? ''), 'users' => [], 'groups' => [], 'warnings' => []];
            foreach (['users' => 'listUsers', 'groups' => 'listGroups'] as $name => $method) {
                try {
                    $data = self::data($provider->{$method}(['limit' => self::PAGE_SIZE, 'offset' => $offset, 'search' => $search]));
                    $result[$name] = self::identifiers($data, $name);
                    $result[$name . '_available'] = true;
                } catch (RuntimeException) {
                    $result[$name . '_available'] = false;
                    $result['warnings'][] = 'hc_limited_permissions';
                }
            }
            return $result;
        }
        if ($id !== 'ispconfig') {
            throw new RuntimeException('provider_not_found');
        }
        $sites = self::data($provider->listWebsites(['primary_id' => ['type' => 'vhost']]));
        $result = ['ok' => true, 'websites' => [], 'zones' => [], 'warnings' => []];
        foreach ($sites as $row) {
            if (is_array($row) && ($row['type'] ?? 'vhost') === 'vhost') {
                $result['websites'][] = [
                    'id' => (string) ($row['domain_id'] ?? ''), 'domain' => (string) ($row['domain'] ?? ''),
                    'server' => (string) ($row['server_id'] ?? ''), 'active' => ($row['active'] ?? '') === 'y',
                    'php' => (string) ($row['php'] ?? ''), 'quota' => (string) ($row['hd_quota'] ?? ''),
                ];
            }
        }
        try {
            foreach (self::data($provider->listDnsZones(['primary_id' => []])) as $row) {
                if (is_array($row)) {
                    $result['zones'][] = [
                        'id' => (string) ($row['id'] ?? ''), 'domain' => (string) ($row['origin'] ?? ''),
                        'nameserver' => (string) ($row['ns'] ?? ''), 'active' => ($row['active'] ?? '') === 'Y' || ($row['active'] ?? '') === 'y',
                    ];
                }
            }
        } catch (RuntimeException) {
            $result['warnings'][] = 'hc_limited_permissions';
        }
        return $result;
    }

    public static function choices(string $id, Provider $provider): array
    {
        if ($id === 'nextcloud') {
            $groups = self::identifiers(self::data($provider->listGroups(['limit' => 100, 'offset' => 0])), 'groups');
            return ['groups' => array_combine($groups, $groups) ?: []];
        }
        $servers = [];
        foreach (self::data($provider->rpc('server_get_all')) as $row) {
            if (is_array($row) && isset($row['server_id']) && ctype_digit((string) $row['server_id']) && (int) $row['server_id'] > 0) {
                $servers[(string) $row['server_id']] = [
                    'name' => (string) ($row['server_name'] ?? $row['server_id']),
                    'web' => !isset($row['web_server']) || (bool) $row['web_server'],
                    'dns' => !isset($row['dns_server']) || (bool) $row['dns_server'],
                ];
            }
        }
        $clients = ['0' => t('hc_admin_owner', module: 'ispconfig')];
        foreach (self::data($provider->rpc('client_get_all')) as $row) {
            $clientId = is_array($row) ? ($row['client_id'] ?? null) : $row;
            if (is_scalar($clientId) && ctype_digit((string) $clientId)) {
                $clients[(string) $clientId] = is_array($row) && !empty($row['company_name'])
                    ? (string) $row['company_name'] : t('hc_client_number', ['id' => (string) $clientId], 'ispconfig');
            }
        }
        return ['servers' => $servers, 'clients' => $clients];
    }

    public static function fields(string $id, string $kind, array $choices): array
    {
        if (!in_array($kind, self::KINDS[$id] ?? [], true)) {
            throw new RuntimeException('hc_kind_invalid');
        }
        $field = static fn (string $label, string $type = 'text', bool $required = true, string $default = '') =>
            ['label' => $label, 'type' => $type, 'required' => $required, 'default' => $default];
        if ($kind === 'user') {
            return [
                'userid' => $field('hc_userid'), 'display_name' => $field('hc_display_name'),
                'email' => $field('hc_email', 'email'), 'password' => $field('hc_initial_password', 'password'),
                'quota_gib' => $field('hc_quota_gib', 'number', true, '5'),
                'groupid' => $field('hc_optional_group', 'select', false) + ['options' => $choices['groups'] ?? []],
            ];
        }
        if ($kind === 'group') {
            return ['groupid' => $field('hc_groupid')];
        }
        if ($kind === 'membership') {
            return [
                'userid' => $field('hc_existing_userid'),
                'groupid' => $field('hc_groupid', 'select') + ['options' => $choices['groups'] ?? []],
            ];
        }
        $servers = [];
        foreach ($choices['servers'] ?? [] as $serverId => $server) {
            if ($server[$kind === 'website' ? 'web' : 'dns']) {
                $servers[$serverId] = $server['name'];
            }
        }
        $fields = [
            'domain' => $field('hc_domain'),
            'client_id' => $field('hc_client', 'select', true, '0') + ['options' => $choices['clients'] ?? []],
            'server_id' => $field('hc_server', 'select') + ['options' => $servers],
        ];
        if ($kind === 'website') {
            return $fields + [
                'ip_address' => $field('hc_ip_address', 'text', true, '*'),
                'disk_mb' => $field('hc_disk_mb', 'number', true, '1024'),
                'traffic_mb' => $field('hc_traffic_mb', 'number', true, '10240'),
                'php' => $field('hc_php_mode', 'select', true, 'no') + ['options' => ['no' => t('hc_php_off', module: $id), 'php-fpm' => t('hc_php_fpm', module: $id)]],
            ];
        }
        return $fields + ['nameserver' => $field('hc_nameserver'), 'email' => $field('hc_admin_email', 'email')];
    }

    public static function recipe(string $id, string $kind, array $values, array $fields): array
    {
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? '';
            if (!is_string($value) || strlen($value) > ($key === 'password' ? 4096 : 255)
                || (($field['required'] ?? false) && $value === '')
                || ($field['type'] === 'select' && $value !== '' && !array_key_exists($value, $field['options']))
                || ($field['type'] === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                || ($field['type'] === 'number' && (!ctype_digit($value) || (int) $value < 1 || (int) $value > 1048576))) {
                throw new RuntimeException('hc_validation');
            }
        }
        if ($id === 'nextcloud') {
            foreach (['userid', 'groupid'] as $key) {
                if (!empty($values[$key]) && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._@-]{0,127}$/uD', $values[$key])) {
                    throw new RuntimeException('hc_validation');
                }
            }
            if ($kind === 'group') {
                return ['operation' => 'createGroups', 'payload' => ['groupid' => $values['groupid']], 'target' => $values['groupid']];
            }
            if ($kind === 'membership') {
                return ['operation' => 'addUserToGroup', 'payload' => ['groupid' => $values['groupid']], 'target' => $values['userid']];
            }
            if (!mb_check_encoding($values['password'], 'UTF-8') || mb_strlen($values['password'], 'UTF-8') < 12 || str_contains($values['password'], "\0")) {
                throw new RuntimeException('hc_password_invalid');
            }
            $payload = [
                'userid' => $values['userid'], 'displayName' => $values['display_name'], 'email' => $values['email'],
                'password' => $values['password'], 'quota' => $values['quota_gib'] . ' GB',
            ];
            if ($values['groupid'] !== '') {
                $payload['groups'] = [$values['groupid']];
            }
            return ['operation' => 'createUsers', 'payload' => $payload, 'target' => $values['userid']];
        }
        if ($id !== 'ispconfig' || !preg_match('/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}$/D', $values['domain'])) {
            throw new RuntimeException('hc_validation');
        }
        $params = ['server_id' => (int) $values['server_id']];
        if ($kind === 'website') {
            if ($values['ip_address'] !== '*' && !filter_var($values['ip_address'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                throw new RuntimeException('hc_validation');
            }
            $params += [
                'domain' => strtolower($values['domain']), 'ip_address' => $values['ip_address'], 'type' => 'vhost',
                'parent_domain_id' => 0, 'vhost_type' => 'name', 'hd_quota' => (int) $values['disk_mb'],
                'traffic_quota' => (int) $values['traffic_mb'], 'php' => $values['php'],
                'active' => 'y', 'ssl' => 'n', 'ssl_letsencrypt' => 'n', 'suexec' => 'y',
            ];
            return ['operation' => 'createWebsite', 'payload' => ['client_id' => (int) $values['client_id'], 'params' => $params], 'target' => $params['domain']];
        }
        if (!preg_match('/^(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}\.?$/D', $values['nameserver'])) {
            throw new RuntimeException('hc_validation');
        }
        $params += [
            'origin' => strtolower($values['domain']) . '.', 'ns' => rtrim(strtolower($values['nameserver']), '.') . '.',
            'mbox' => str_replace('.', '\\.', explode('@', $values['email'], 2)[0]) . '.' . explode('@', $values['email'], 2)[1] . '.', 'serial' => (int) (gmdate('Ymd') . '01'),
            'refresh' => 7200, 'retry' => 540, 'expire' => 604800, 'minimum' => 3600, 'ttl' => 3600,
            'active' => 'Y', 'xfer' => '', 'also_notify' => '', 'update_acl' => '',
        ];
        return ['operation' => 'createDnsZone', 'payload' => ['client_id' => (int) $values['client_id'], 'params' => $params], 'target' => $values['domain']];
    }

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        $providerId = $route['provider'];
        $provider = $registry->get($providerId) ?? throw new RuntimeException('provider_not_found');
        $view = $_GET['view'] ?? '';
        if($providerId==='nextcloud'&&!in_array($view,['wizard','api'],true)){
            NextcloudWorkspace::show($route,$auth,$catalog,$submitted,$providers,$registry,$inventory,$database);return;
        }
        if ($view === 'api') {
            ProviderController::show($route, $auth, $catalog, $submitted);
            return;
        }
        $errorKey = null;
        $detail = null;
        $snapshot = ['ok' => false];
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
        $offset = $offset === false ? 0 : $offset;
        $search = is_string($_GET['search'] ?? '') ? substr($_GET['search'] ?? '', 0, 128) : '';
        if ($submitted && !Csrf::valid($_POST['csrf'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('csrf_failed');
        }
        if ($view === 'wizard') {
            self::wizard($route, $provider, $auth, $database, $inventory,$registry);
            return;
        }
        try {
            $snapshot = self::snapshot($providerId, $provider, $offset, $search);
            if ($providerId === 'nextcloud' && $view === 'user') {
                $id = is_string($_GET['id'] ?? '') ? $_GET['id'] : '';
                if ($id === '' || strlen($id) > 255) {
                    throw new RuntimeException('hc_validation');
                }
                $raw = ReadCache::remember('nextcloud:user:' . $id, static fn () => self::data($provider->getUsers($id)));
                $detail = [
                    'id' => (string) ($raw['id'] ?? $id), 'name' => (string) ($raw['displayname'] ?? $raw['display-name'] ?? $id),
                    'email' => (string) ($raw['email'] ?? ''), 'groups' => array_values(array_filter($raw['groups'] ?? [], 'is_string')),
                    'quota' => is_array($raw['quota'] ?? null) ? $raw['quota'] : [],
                ];
            }
        } catch (RuntimeException $exception) {
            $errorKey = $exception->getMessage();
        }
        require $route['directory'] . '/view.php';
    }

    private static function wizard(array $route, Provider $provider, Auth $auth, DatabaseManager $database, Inventory $inventory,ProviderRegistry $registry): void
    {
        if (!$auth->allows('operate')) {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $providerId = $route['provider'];
        $kind = $_GET['kind'] ?? self::KINDS[$providerId][0];
        if (!is_string($kind) || !in_array($kind, self::KINDS[$providerId], true)) {
            throw new RuntimeException('resource_kind_invalid');
        }
        $fields = $values = [];
        $errorKey = null;
        $draft = null;
        $draftResumed = false;
        $step = 'edit';
        $revision = $inventory->configurationRevision();
        try {
            $choices = self::choices($providerId, $provider);
            $fields = self::fields($providerId, $kind, $choices);
            if($providerId==='ispconfig'&&$kind==='website')$fields['dns_provider']=DnsTargets::choiceField($registry);
            $values = array_map(static fn ($field) => $field['default'] ?? '', $fields);
            $previous = $_SESSION['hosting_cloud_draft'][$providerId] ?? null;
            if ($previous && $previous['kind'] === $kind && $previous['actor'] === $auth->username()
                && time() - $previous['created'] <= WizardDraftStore::TTL) {
                $values = $previous['values'];
            } else {
                $resumed = WizardDraftStore::resumeValues($database, $auth, 'hosting', $providerId, $revision, $kind, null);
                if ($resumed !== null) {
                    $values = array_replace($values, $resumed['values']);
                    $draftResumed = true;
                }
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $action = View::text('action');
                if ($action === 'commit') {
                    ActionPolicy::write($auth);
                    $draft = $_SESSION['hosting_cloud_draft'][$providerId] ?? null;
                    if (!$draft || $draft['actor'] !== $auth->username() || $draft['provider'] !== $providerId || $draft['kind'] !== $kind
                        || time() - $draft['created'] > WizardDraftStore::TTL || !hash_equals($draft['token'], View::text('draft_token'))) {
                        throw new RuntimeException('hc_draft_expired');
                    }
                    // Revalidate provider-side choices; never trust a submitted payload.
                    $recipe = self::recipe($providerId, $kind, $draft['values'], $fields);
                    if ($providerId === 'nextcloud' && $kind === 'membership') {
                        self::data($provider->getUsers($recipe['target']));
                    }
                    unset($_SESSION['hosting_cloud_draft'][$providerId]);
                    WizardDraftStore::forget($database, $auth, 'hosting', $providerId);
                    $reply = $kind === 'membership'
                        ? $provider->addUserToGroup($recipe['target'], $recipe['payload'])
                        : $provider->{$recipe['operation']}($recipe['payload']);
                    $success = $reply->jsonSerialize()['success'];
                    $database->record($auth->username(), $providerId, 'resource_create', $recipe['target'], $success);
                    if (!$success) {
                        throw new RuntimeException('hc_commit_failed');
                    }
                    unset($_SESSION['inventory']);
                    ReadCache::clear();
                    WizardExperience::complete($providerId,$kind,['userid'=>$kind==='group'?'':$recipe['target']],$auth,$inventory);
                    $next=$providerId==='ispconfig'&&$kind==='website'&&($draft['values']['dns_provider']??'')!==''
                        ?IspconfigDnsWizard::handoff($auth,$inventory,$draft['values']['dns_provider'],$recipe['target'],$draft['values']):View::url($providerId);
                    header('Location: ' . $next, true, 303);
                    return;
                }
                foreach ($fields as $key => $field) {
                    $incoming = View::text($key);
                    $values[$key] = $field['type'] === 'password' && $incoming === '' ? ($values[$key] ?? '') : ($field['type'] === 'password' ? $incoming : trim($incoming));
                }
                $recipe = self::recipe($providerId, $kind, $values, $fields);
                $draft = [
                    'provider' => $providerId, 'kind' => $kind, 'actor' => $auth->username(), 'values' => $values,
                    'created' => time(), 'token' => bin2hex(random_bytes(24)), 'target' => $recipe['target'],
                ];
                $_SESSION['hosting_cloud_draft'][$providerId] = $draft;
                WizardDraftStore::remember($database, $auth, 'hosting', $draft, $revision);
                $draftResumed = false;
                $step = 'review';
            }
        } catch (RuntimeException $exception) {
            $errorKey = $exception->getMessage();
            if ($draft) {
                $step = 'review';
            }
        }
        $draftUsable=WizardExperience::draftReady($draft,$_SESSION['hosting_cloud_draft'][$providerId]??null,$auth);
        require dirname(__DIR__, 2) . '/views/hosting-cloud-wizard.php';
    }
}
