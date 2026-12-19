<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\Playbooks;

require_once __DIR__ . '/PlaybookCatalog.php';

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy,Auth,ContainerWorkspace,DatabaseManager,HostingCloudWorkspace,Inventory,IspconfigCrud,ProviderHealth,ProxmoxTasks,ReadCache,ResourceWizard};

/** Local orchestration state; every external operation uses the public PHP SDK. */
final class PlaybookEngine
{
    public const DNS_PROVIDERS = ['ispconfig', 'ovh'];
    /** Certificate lineage name: host name, optionally with a leading wildcard label. */
    private const CERT_NAME = '/^(?:\*\.)?[A-Za-z0-9][A-Za-z0-9._-]{0,251}$/D';

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly Inventory $inventory,
        private readonly DatabaseManager $database,
    ) {}

    private function active(): void
    {
        if ($this->database->setting('module:playbooks', false) !== true) {
            throw new RuntimeException('pb_disabled');
        }
    }

    private static function data(\Smf\Sdk\Contracts\ResponseInterface $response, bool $pve = false): mixed
    {
        $result = $response->jsonSerialize();
        if (!$result['success']) {
            throw new RuntimeException('pb_provider_failed');
        }
        return $pve ? ($result['data']['data'] ?? null) : $result['data'];
    }

    public function dnsChoices(): array
    {
        return array_values(array_filter(self::DNS_PROVIDERS, fn ($id) => $this->registry->get($id) !== null));
    }

    /**
     * Suggest DNS names/zones for a guest or host name (OVH and ISPConfig zones alike).
     * @param array<string,array{origin?:string}> $zones
     * @return list<array{zone:string,origin:string,domain:string,exact:bool}>
     */
    public static function dnsSuggestions(array $zones, string $guestName): array
    {
        $name = strtolower(rtrim(trim($guestName), '.'));
        if ($name === '' || strlen($name) > 253) {
            return [];
        }
        $rows = [];
        foreach ($zones as $id => $zone) {
            $origin = (string) ($zone['origin'] ?? '');
            if ($origin === '') {
                continue;
            }
            if ($name === $origin || str_ends_with($name, '.' . $origin)) {
                $domain = $name;
            } elseif (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/D', $name)) {
                $domain = $name . '.' . $origin;
            } else {
                continue;
            }
            $rows[] = ['zone' => (string) $id, 'origin' => $origin, 'domain' => $domain, 'exact' => $domain === $name];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['exact'], strlen($b['origin'])] <=> [$a['exact'], strlen($a['origin'])]);
        return array_slice($rows, 0, 5);
    }

    /** Static IPv4 from a Proxmox guest config (LXC net0 / QEMU ipconfig0); null for DHCP or unknown. */
    public static function guestIp(array $config, string $type): ?string
    {
        $line = (string) ($type === 'lxc' ? ($config['net0'] ?? '') : ($config['ipconfig0'] ?? ''));
        if (preg_match('/(?:^|,)ip=((?:\d{1,3}\.){3}\d{1,3})(?:\/\d+)?(?:,|$)/', $line, $match)
            && filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $match[1];
        }
        return null;
    }

    /** Read-only suggestion; any failure just means "no hint". */
    public function guestIpHint(string $node, string $id, string $type): ?string
    {
        $provider = $this->registry->get('proxmox');
        if (!$provider || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $node) || !ctype_digit($id) || !in_array($type, ['lxc', 'qemu'], true)) {
            return null;
        }
        try {
            $config = self::data($provider->request('GET', '/nodes/' . rawurlencode($node) . '/' . $type . '/' . $id . '/config'), true);
        } catch (\Throwable) {
            return null;
        }
        return is_array($config) ? self::guestIp($config, $type) : null;
    }

    /** Re-read the Proxmox inventory: the guest must exist on this node and not be a template. */
    public function handoffGuest(string $node, string $id): array
    {
        $snapshot = $this->inventory->snapshot('proxmox', true);
        foreach ($snapshot['guests'] ?? [] as $row) {
            if ((string) $row['id'] === $id && (string) $row['node'] === $node && empty($row['template'])) {
                return ['id' => (string) $row['id'], 'name' => (string) $row['name'], 'node' => (string) $row['node'], 'type' => (string) $row['type']];
            }
        }
        throw new RuntimeException('pb_guest_invalid');
    }

    public function catalog(): array
    {
        $this->active();
        return PlaybookCatalog::list($this->registry);
    }

    /** Fresh Docker container list (never cached) for the redeploy playbook. @return list<array{id:string,name:string,image:string,status:string,ports:string}> */
    private function dockerContainers(): array
    {
        $provider = $this->registry->get('docker') ?? throw new RuntimeException('pb_dependencies_failed');
        return ContainerWorkspace::project(Inventory::data($provider->listContainers()));
    }

    private function dockerContainer(string $id): array
    {
        if (!preg_match('/^[a-f0-9]{12,64}$/D', $id)) {
            throw new RuntimeException('pb_invalid');
        }
        foreach ($this->dockerContainers() as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }
        throw new RuntimeException('pb_container_invalid');
    }

    /** Selectable containers: running or stopped only (paused ones need manual attention). @return list<array{id:string,name:string,image:string,status:string}> */
    public function containerChoices(): array
    {
        $this->active();
        $rows = [];
        foreach ($this->dockerContainers() as $row) {
            if (preg_match('/^[a-f0-9]{12,64}$/D', $row['id']) && in_array($row['status'], ['running', 'stopped'], true)) {
                $rows[] = ['id' => $row['id'], 'name' => substr($row['name'], 0, 128), 'image' => substr($row['image'], 0, 255), 'status' => $row['status']];
            }
        }
        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return array_slice($rows, 0, 200);
    }

    /** Certificate names from the Let's Encrypt inventory (read-only). @return list<string> */
    public function certificateChoices(): array
    {
        $this->active();
        $provider = $this->registry->get('letsencrypt') ?? throw new RuntimeException('pb_dependencies_failed');
        $data = self::data($provider->listCertificates());
        $list = is_array($data) ? ($data['certificates'] ?? $data) : null;
        if (!is_array($list) || !array_is_list($list)) {
            throw new RuntimeException('pb_provider_failed');
        }
        $names = [];
        foreach ($list as $row) {
            $name = is_string($row) ? $row : (is_array($row) ? (string) ($row['name'] ?? $row['certificateId'] ?? $row['id'] ?? '') : '');
            if (preg_match(self::CERT_NAME, $name)) {
                $names[$name] = true;
            }
        }
        $sorted = array_map('strval', array_keys($names));
        natcasesort($sorted);
        return array_slice(array_values($sorted), 0, 500);
    }

    private function certificate(string $name): string
    {
        if (!preg_match(self::CERT_NAME, $name)) {
            throw new RuntimeException('pb_invalid');
        }
        if (!in_array($name, $this->certificateChoices(), true)) {
            throw new RuntimeException('pb_cert_invalid');
        }
        return $name;
    }

    public function preflight(string $dns, bool $cert, string $template = 'lxc-dns'): array
    {
        $this->active();
        $definition = PlaybookCatalog::definition($template) ?? throw new RuntimeException('pb_invalid');
        if ($definition['needs_dns'] && !in_array($dns, self::DNS_PROVIDERS, true)) {
            throw new RuntimeException('pb_choose_dns');
        }
        $providers = $definition['required'];
        if ($definition['needs_dns']) {
            $providers[] = $dns;
        }
        if ($cert || (!$definition['cert_optional'] && in_array('letsencrypt', $definition['required'], true))) {
            $providers[] = 'letsencrypt';
        }
        if ($template === 'dns-cert') {
            $providers[] = 'letsencrypt';
        }
        $checks = [];
        foreach (array_unique($providers) as $id) {
            $checks[$id] = $this->registry->get($id)
                ? ProviderHealth::check($id, $this->registry)
                : ['ok' => false, 'status' => 0, 'error' => 'provider_not_found', 'duration_ms' => 0];
        }
        return $checks;
    }

    private function connected(array $plan): void
    {
        foreach ($this->preflight($plan['dns']['provider'] ?? '', (bool) ($plan['check_certificate'] ?? false), (string) ($plan['template'] ?? 'lxc-dns')) as $check) {
            if (!$check['ok']) {
                throw new RuntimeException('pb_dependencies_failed');
            }
        }
    }

    public function zones(string $dns): array
    {
        if (!in_array($dns, $this->dnsChoices(), true)) {
            throw new RuntimeException('pb_choose_dns');
        }
        $provider = $this->registry->get($dns);
        $zones = [];
        $rows = $dns === 'ispconfig'
            ? self::data($provider->listDnsZones(['primary_id' => []]))
            : self::data($provider->request('GET', '/domain/zone'));
        if (!is_array($rows)) {
            throw new RuntimeException('pb_provider_failed');
        }
        foreach (array_slice($rows, 0, 1000) as $row) {
            if ($dns === 'ispconfig') {
                if (!is_array($row) || !ctype_digit((string) ($row['id'] ?? ''))) {
                    continue;
                }
                $id = (string) $row['id'];
                $origin = strtolower(rtrim((string) ($row['origin'] ?? ''), '.'));
                $zones[$id] = ['origin' => $origin, 'server_id' => (int) ($row['server_id'] ?? 0), 'client_id' => IspconfigCrud::owner($provider, $row)];
            } elseif (is_string($row)) {
                $zones[$row] = ['origin' => strtolower(rtrim($row, '.'))];
            }
        }
        return $zones;
    }

    private function dnsPlan(string $dns, string $zone, string $domain, string $ip): array
    {
        $domain = strtolower(trim($domain));
        if (!filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($domain, '.') || strlen($domain) > 253) {
            throw new RuntimeException('pb_invalid');
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new RuntimeException('pb_static_ip');
        }
        $selected = $this->zones($dns)[$zone] ?? throw new RuntimeException('pb_zone_invalid');
        $origin = $selected['origin'];
        if ($domain !== $origin && !str_ends_with($domain, '.' . $origin)) {
            throw new RuntimeException('pb_zone_invalid');
        }
        return [
            'provider' => $dns,
            'zone' => $zone,
            'origin' => $origin,
            'domain' => $domain,
            'subdomain' => $domain === $origin ? '' : substr($domain, 0, -strlen($origin) - 1),
            'ip' => $ip,
        ] + $selected;
    }

    public function prepare(string $template, string $node, string $dns, string $zone, string $domain, bool $cert, array $values): array
    {
        $this->active();
        $definition = PlaybookCatalog::definition($template) ?? throw new RuntimeException('pb_invalid');
        foreach ($definition['required'] as $provider) {
            if ($this->registry->get($provider) === null) {
                throw new RuntimeException('pb_dependencies_failed');
            }
        }
        if ($template === 'lxc-dns') {
            $ip = explode('/', $values['ip4'] ?? '')[0];
            $dnsPlan = $this->dnsPlan($dns, $zone, $domain, $ip);
            $nodes = $this->inventory->snapshot('proxmox', true);
            if (!in_array($node, array_column($nodes['nodes'] ?? [], 'node'), true)) {
                throw new RuntimeException('resource_target_invalid');
            }
            $fields = ResourceWizard::fields('lxc', $this->inventory->metadata('proxmox', $node, 'lxc'));
            $payload = ResourceWizard::payload('lxc', $values, $fields);
            if (in_array((string) $payload['vmid'], array_column($nodes['guests'] ?? [], 'id'), true)) {
                throw new RuntimeException('pve_id_in_use');
            }
            $plan = [
                'template' => 'lxc-dns',
                'node' => $node,
                'lxc' => $payload,
                'dns' => $dnsPlan,
                'check_certificate' => $cert,
                'values' => array_intersect_key($values, $fields),
            ];
            $this->connected($plan);
            $this->noDuplicate($plan);
            return $plan;
        }
        if ($template === 'guest-dns-handoff') {
            $guest = $this->handoffGuest($node, (string) ($values['guest'] ?? ''));
            $dnsPlan = $this->dnsPlan($dns, $zone, $domain, (string) ($values['dns_ip'] ?? ''));
            $plan = [
                'template' => 'guest-dns-handoff',
                'node' => $node,
                'guest' => $guest,
                'dns' => $dnsPlan,
                'check_certificate' => $cert,
                'values' => ['guest' => $guest['id'], 'dns_ip' => $dnsPlan['ip']],
            ];
            $this->connected($plan);
            $this->noDuplicate($plan);
            return $plan;
        }
        if ($template === 'website-dns') {
            $provider = $this->registry->get('ispconfig') ?? throw new RuntimeException('pb_dependencies_failed');
            $choices = HostingCloudWorkspace::choices('ispconfig', $provider);
            $fields = HostingCloudWorkspace::fields('ispconfig', 'website', $choices);
            $recipe = HostingCloudWorkspace::recipe('ispconfig', 'website', $values, $fields);
            $ip = $values['dns_ip'] ?? '';
            if ($ip === '' && ($values['ip_address'] ?? '') !== '*' && filter_var($values['ip_address'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ip = $values['ip_address'];
            }
            $dnsPlan = $this->dnsPlan($dns, $zone, $domain !== '' ? $domain : (string) $recipe['target'], $ip);
            if ($dnsPlan['domain'] !== strtolower((string) $recipe['target'])) {
                throw new RuntimeException('pb_invalid');
            }
            $plan = [
                'template' => 'website-dns',
                'website' => $recipe,
                'dns' => $dnsPlan,
                'check_certificate' => false,
                'values' => array_intersect_key($values, $fields + ['dns_ip' => []]),
            ];
            $this->connected($plan);
            $this->noDuplicate($plan);
            return $plan;
        }
        if ($template === 'dns-cert') {
            $dnsPlan = $this->dnsPlan($dns, $zone, $domain, (string) ($values['dns_ip'] ?? ''));
            $plan = [
                'template' => 'dns-cert',
                'dns' => $dnsPlan,
                'check_certificate' => true,
                'values' => ['dns_ip' => $dnsPlan['ip']],
            ];
            $this->connected($plan);
            $this->noDuplicate($plan);
            return $plan;
        }
        if ($template === 'container-redeploy') {
            $id = is_string($values['container'] ?? null) ? trim($values['container']) : '';
            $timeout = filter_var($values['stop_timeout'] ?? '10', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
            if ($timeout === false) {
                throw new RuntimeException('pb_invalid');
            }
            $row = $this->dockerContainer($id);
            if (!in_array($row['status'], ['running', 'stopped'], true)) {
                throw new RuntimeException('pb_container_invalid');
            }
            $plan = [
                'template' => 'container-redeploy',
                'container' => ['id' => $row['id'], 'name' => substr($row['name'], 0, 128), 'image' => substr($row['image'], 0, 255)],
                'stop_timeout' => $timeout,
                'check_certificate' => false,
                'values' => ['container' => $row['id'], 'stop_timeout' => (string) $timeout],
            ];
            $this->connected($plan);
            return $plan;
        }
        if ($template === 'le-renew-reload') {
            $name = $this->certificate(is_string($values['certificate'] ?? null) ? trim($values['certificate']) : '');
            // Safe default: provider dry-run unless explicitly disabled.
            $dry = ($values['dry_run'] ?? '1') !== '0';
            $hint = ($values['reload_hint'] ?? '0') === '1';
            $plan = [
                'template' => 'le-renew-reload',
                'certificate' => ['name' => $name],
                'dry_run' => $dry,
                'reload_hint' => $hint,
                'check_certificate' => false,
                'values' => ['certificate' => $name, 'dry_run' => $dry ? '1' : '0', 'reload_hint' => $hint ? '1' : '0'],
            ];
            $this->connected($plan);
            return $plan;
        }
        throw new RuntimeException('pb_invalid');
    }

    private function noDuplicate(array $plan): void
    {
        $dns = $plan['dns'];
        $provider = $this->registry->get($dns['provider']);
        if ($dns['provider'] === 'ovh') {
            $existing = self::data($provider->listDnsRecords($dns['zone'], ['fieldType' => 'A', 'subDomain' => $dns['subdomain']]));
            if (!is_array($existing)) {
                throw new RuntimeException('pb_provider_failed');
            }
            if ($existing) {
                throw new RuntimeException('pb_dns_exists');
            }
        } else {
            $rows = self::data($provider->rpc('dns_a_get', ['primary_id' => ['zone' => (int) $dns['zone']]]));
            if (!is_array($rows)) {
                throw new RuntimeException('pb_provider_failed');
            }
            if (isset($rows['id'])) {
                $rows = [$rows];
            }
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    throw new RuntimeException('pb_provider_failed');
                }
                $name = strtolower(rtrim((string) ($row['name'] ?? ''), '.'));
                if (in_array($name, ['', '@'], true)) {
                    $name = $dns['origin'];
                } elseif (!str_contains($name, '.')) {
                    $name .= '.' . $dns['origin'];
                }
                if ($name === $dns['domain']) {
                    throw new RuntimeException('pb_dns_exists');
                }
            }
        }
    }

    public function start(Auth $auth, array $plan): string
    {
        ActionPolicy::write($auth);
        $this->active();
        $this->connected($plan);
        $id = bin2hex(random_bytes(16));
        $template = (string) ($plan['template'] ?? 'lxc-dns');
        $this->database->getConnection()->prepare(
            'INSERT INTO webui_playbook_runs (id,owner,template,state,step,revision,config_revision,plan_json,results_json,created_at,updated_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $auth->username(), $template, 'ready', 0, 1, $this->inventory->configurationRevision(),
            json_encode($plan, JSON_THROW_ON_ERROR), '{}', time(), time(), time() + 86400,
        ]);
        $this->database->record($auth->username(), '', 'playbook_started', $id, true);
        return $id;
    }

    public function get(Auth $auth, string $id): array
    {
        $this->active();
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('pb_not_found');
        }
        $statement = $this->database->getConnection()->prepare('SELECT * FROM webui_playbook_runs WHERE id=? AND owner=?');
        $statement->execute([$id, $auth->username()]);
        $row = $statement->fetch();
        if (!$row || (int) $row['expires_at'] < time()) {
            throw new RuntimeException('pb_not_found');
        }
        $row['plan'] = json_decode($row['plan_json'], true, 64, JSON_THROW_ON_ERROR);
        $row['results'] = json_decode($row['results_json'], true, 32, JSON_THROW_ON_ERROR);
        return $row;
    }

    public function list(Auth $auth): array
    {
        $this->active();
        $this->database->getConnection()->prepare('DELETE FROM webui_playbook_runs WHERE expires_at<?')->execute([time()]);
        $statement = $this->database->getConnection()->prepare(
            'SELECT id,template,state,step,created_at FROM webui_playbook_runs WHERE owner=? AND expires_at>? ORDER BY created_at DESC LIMIT 50'
        );
        $statement->execute([$auth->username(), time()]);
        return $statement->fetchAll();
    }

    /** @return list<array{index:int,id:string,label:string,state:string}> */
    public function stepTimeline(array $run): array
    {
        $plan = $run['plan'];
        $steps = PlaybookCatalog::stepsForPlan($plan);
        $current = (int) $run['step'];
        $state = (string) $run['state'];
        $timeline = [];
        foreach ($steps as $index => $step) {
            if ($state === 'completed') {
                $mark = 'done';
            } elseif ($state === 'failed' && $index === $current) {
                $mark = 'failed';
            } elseif ($state === 'failed' && $index < $current) {
                $mark = 'done';
            } elseif ($state === 'failed' && $index > $current) {
                $mark = 'aborted';
            } elseif ($index < $current) {
                $mark = 'done';
            } elseif ($index === $current) {
                $mark = in_array($state, ['waiting', 'running'], true) ? $state : 'current';
            } else {
                $mark = 'pending';
            }
            $timeline[] = ['index' => $index, 'id' => $step['id'], 'label' => $step['label'], 'state' => $mark];
        }
        return $timeline;
    }

    private function update(array $run, string $state, int $step, array $results): void
    {
        $this->database->getConnection()->prepare(
            'UPDATE webui_playbook_runs SET state=?,step=?,results_json=?,updated_at=?,revision=revision+1 WHERE id=? AND owner=?'
        )->execute([$state, $step, json_encode($results, JSON_THROW_ON_ERROR), time(), $run['id'], $run['owner']]);
    }

    private function createDns(array $plan, array &$results): void
    {
        $dns = $plan['dns'];
        $current = $this->zones($dns['provider'])[$dns['zone']] ?? null;
        if (
            !$current || $current['origin'] !== $dns['origin']
            || ($current['server_id'] ?? null) !== ($dns['server_id'] ?? null)
            || ($current['client_id'] ?? null) !== ($dns['client_id'] ?? null)
        ) {
            throw new RuntimeException('pb_zone_invalid');
        }
        $this->noDuplicate($plan);
        $provider = $this->registry->get($dns['provider']);
        if ($dns['provider'] === 'ispconfig') {
            $record = self::data($provider->rpc('dns_a_add', [
                'client_id' => $dns['client_id'],
                'params' => [
                    'server_id' => $dns['server_id'], 'zone' => (int) $dns['zone'], 'name' => $dns['domain'] . '.',
                    'type' => 'A', 'data' => $dns['ip'], 'ttl' => 300, 'active' => 'y',
                ],
                'update_serial' => true,
            ]));
        } else {
            $record = self::data($provider->createDnsRecords($dns['zone'], [
                'fieldType' => 'A', 'subDomain' => $dns['subdomain'], 'target' => $dns['ip'], 'ttl' => 300,
            ]));
            self::data($provider->refreshDns($dns['zone']));
        }
        $results['dns_record'] = is_scalar($record) ? substr((string) $record, 0, 64) : (string) ($record['id'] ?? '');
    }

    public function execute(Auth $auth, string $id, int $revision): void
    {
        ActionPolicy::write($auth);
        $run = $this->get($auth, $id);
        $plan = $run['plan'];
        if ($run['state'] !== 'ready' || (int) $run['revision'] !== $revision || $run['config_revision'] !== $this->inventory->configurationRevision()) {
            throw new RuntimeException('pb_conflict');
        }
        $this->connected($plan);
        $claim = $this->database->getConnection()->prepare(
            "UPDATE webui_playbook_runs SET state='running',revision=revision+1,updated_at=? WHERE id=? AND owner=? AND state='ready' AND revision=?"
        );
        $claim->execute([time(), $id, $auth->username(), $revision]);
        if ($claim->rowCount() !== 1) {
            throw new RuntimeException('pb_conflict');
        }
        $step = (int) $run['step'];
        $results = $run['results'];
        $template = (string) ($plan['template'] ?? 'lxc-dns');
        try {
            if ($template === 'lxc-dns') {
                if ($step === 0) {
                    $snapshot = $this->inventory->snapshot('proxmox', true);
                    if (in_array((string) $plan['lxc']['vmid'], array_column($snapshot['guests'] ?? [], 'id'), true)) {
                        throw new RuntimeException('pve_id_in_use');
                    }
                    $fields = ResourceWizard::fields('lxc', $this->inventory->metadata('proxmox', $plan['node'], 'lxc'));
                    $payload = ResourceWizard::payload('lxc', $plan['values'], $fields);
                    if ($payload !== $plan['lxc']) {
                        throw new RuntimeException('pb_conflict');
                    }
                    $upid = self::data($this->registry->get('proxmox')->createLxc($plan['node'], $payload), true);
                    if (!is_string($upid) || !ProxmoxTasks::valid($plan['node'], $upid)) {
                        throw new RuntimeException('pb_task_unknown');
                    }
                    $results['lxc_task'] = $upid;
                    $this->update($run, 'waiting', 0, $results);
                } elseif ($step === 1) {
                    $this->createDns($plan, $results);
                    $this->update($run, $plan['check_certificate'] ? 'ready' : 'completed', 2, $results);
                } elseif ($step === 2 && $plan['check_certificate']) {
                    self::data($this->registry->get('letsencrypt')->certificateStatus());
                    $results['certificate_inventory_checked'] = true;
                    $this->update($run, 'completed', 3, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } elseif ($template === 'guest-dns-handoff') {
                if ($step === 0) {
                    $guest = $this->handoffGuest((string) $plan['node'], (string) ($plan['guest']['id'] ?? ''));
                    $results['guest_verified'] = $guest['node'] . '/' . $guest['id'];
                    $this->update($run, 'ready', 1, $results);
                } elseif ($step === 1) {
                    $this->createDns($plan, $results);
                    $this->update($run, $plan['check_certificate'] ? 'ready' : 'completed', 2, $results);
                } elseif ($step === 2 && $plan['check_certificate']) {
                    self::data($this->registry->get('letsencrypt')->certificateStatus());
                    $results['certificate_inventory_checked'] = true;
                    $this->update($run, 'completed', 3, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } elseif ($template === 'website-dns') {
                if ($step === 0) {
                    $provider = $this->registry->get('ispconfig') ?? throw new RuntimeException('pb_dependencies_failed');
                    $recipe = $plan['website'];
                    $reply = $provider->{$recipe['operation']}($recipe['payload']);
                    if (!$reply->jsonSerialize()['success']) {
                        throw new RuntimeException('pb_provider_failed');
                    }
                    $results['website'] = substr((string) $recipe['target'], 0, 253);
                    $this->update($run, 'ready', 1, $results);
                } elseif ($step === 1) {
                    $this->createDns($plan, $results);
                    $this->update($run, 'completed', 2, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } elseif ($template === 'dns-cert') {
                if ($step === 0) {
                    $this->createDns($plan, $results);
                    $this->update($run, 'ready', 1, $results);
                } elseif ($step === 1) {
                    self::data($this->registry->get('letsencrypt')->certificateStatus());
                    $results['certificate_inventory_checked'] = true;
                    $this->update($run, 'completed', 2, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } elseif ($template === 'container-redeploy') {
                $docker = $this->registry->get('docker') ?? throw new RuntimeException('pb_dependencies_failed');
                $planned = $plan['container'];
                // Every step re-reads the container; a renamed, removed or paused target aborts before any write.
                $current = $this->dockerContainer((string) ($planned['id'] ?? ''));
                if ($current['name'] !== ($planned['name'] ?? null) || !in_array($current['status'], ['running', 'stopped'], true)) {
                    throw new RuntimeException('pb_container_invalid');
                }
                if ($step === 0) {
                    $results['container_verified'] = substr($current['name'], 0, 128) . ' (' . $current['status'] . ')';
                    $this->update($run, 'ready', 1, $results);
                } elseif ($step === 1) {
                    if ($current['status'] === 'running') {
                        self::data($docker->stopContainer($planned['id'], ['t' => (int) ($plan['stop_timeout'] ?? 10)]));
                        $results['container_stop'] = 'accepted';
                    } else {
                        $results['container_stop'] = 'already_stopped';
                    }
                    $this->update($run, 'ready', 2, $results);
                } elseif ($step === 2) {
                    if ($current['status'] === 'running') {
                        $results['container_start'] = 'already_running';
                    } else {
                        self::data($docker->startContainer($planned['id']));
                        $results['container_start'] = 'accepted';
                    }
                    $this->update($run, 'completed', 3, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } elseif ($template === 'le-renew-reload') {
                $provider = $this->registry->get('letsencrypt') ?? throw new RuntimeException('pb_dependencies_failed');
                $hint = !empty($plan['reload_hint']);
                if ($step === 0) {
                    $this->certificate((string) ($plan['certificate']['name'] ?? ''));
                    $results['certificate_inventory_checked'] = true;
                    $this->update($run, 'ready', 1, $results);
                } elseif ($step === 1) {
                    $name = $this->certificate((string) ($plan['certificate']['name'] ?? ''));
                    self::data($provider->renewCertificate(['certificateId' => $name, 'dryRun' => !empty($plan['dry_run'])]));
                    $results['renewal'] = !empty($plan['dry_run']) ? 'dry_run_accepted' : 'accepted';
                    $this->update($run, $hint ? 'ready' : 'completed', 2, $results);
                } elseif ($step === 2 && $hint) {
                    // Informational only: SMF never reloads services; no provider call is made.
                    $results['reload_hint'] = !empty($plan['dry_run']) ? 'not_needed_dry_run' : 'manual_reload_required';
                    $this->update($run, 'completed', 3, $results);
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            } else {
                throw new RuntimeException('pb_invalid');
            }
            $this->database->record($auth->username(), '', 'playbook_step_accepted', $id . ':' . $step, true);
            ReadCache::clear();
        } catch (\Throwable $exception) {
            $results['failed_step'] = $step;
            $results['error_key'] = in_array($exception->getMessage(), [
                'pb_zone_invalid', 'pb_dns_exists', 'pb_provider_failed', 'pb_guest_invalid', 'pve_id_in_use', 'pb_task_unknown', 'pb_static_ip', 'pb_invalid', 'pb_conflict', 'pb_container_invalid', 'pb_cert_invalid',
            ], true) ? $exception->getMessage() : 'pb_step_failed';
            $this->update($run, 'failed', $step, $results);
            $this->database->record($auth->username(), '', 'playbook_step_failed', $id . ':' . $step, false);
            throw new RuntimeException('pb_step_failed');
        }
    }

    public function poll(Auth $auth, string $id): void
    {
        $run = $this->get($auth, $id);
        if ($run['state'] !== 'waiting') {
            return;
        }
        $plan = $run['plan'];
        $provider = $this->registry->get('proxmox') ?? throw new RuntimeException('pb_dependencies_failed');
        if ($run['config_revision'] !== $this->inventory->configurationRevision()) {
            throw new RuntimeException('pb_conflict');
        }
        $status = ProxmoxTasks::status($provider, $plan['node'], $run['results']['lxc_task'], (string) $plan['lxc']['vmid']);
        if ($status['terminal']) {
            $statement = $this->database->getConnection()->prepare(
                "UPDATE webui_playbook_runs SET state=?,step=?,revision=revision+1,updated_at=? WHERE id=? AND owner=? AND state='waiting' AND revision=?"
            );
            $statement->execute([
                $status['state'] === 'completed' ? 'ready' : 'failed',
                $status['state'] === 'completed' ? 1 : 0,
                time(), $id, $auth->username(), $run['revision'],
            ]);
            if ($statement->rowCount() === 1) {
                $this->database->record($auth->username(), '', 'playbook_step_completed', $id . ':0', $status['state'] === 'completed');
                ReadCache::clear();
            }
        }
    }
}
