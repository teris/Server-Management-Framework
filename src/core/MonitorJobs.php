<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/MonitorInventory.php';
require_once __DIR__ . '/AgentActions.php';

final class MonitorJobs
{
    private readonly MonitorState $state;

    public function __construct()
    {
        $this->state = new MonitorState();
    }

    private function expire(array &$jobs): void
    {
        $now = time();
        foreach ($jobs as $id => &$job) {
            $ttl = $job['status'] === 'running' && in_array($job['kind'], ['agent', 'certificates', 'updates'], true) ? 480 : 180;
            if (in_array($job['status'], ['queued', 'running'], true) && $now - $job['updated'] > $ttl) {
                $job['status'] = $job['status'] === 'queued' ? 'expired' : 'unconfirmed';
                $job['updated'] = $now;
            }
            if ($now - $job['updated'] > 30 * 86400) {
                unset($jobs[$id]);
            }
        }
        unset($job);
    }

    public function queue(array $input): array
    {
        $host = $input['id'] ?? null;
        $kind = $input['kind'] ?? null;
        $target = $input['target'] ?? null;
        $action = $input['operation'] ?? null;
        if (!is_string($host) || !is_string($kind) || !is_string($target) || strlen($target) > 100 ||
            !is_string($action) || !in_array($action, AgentActions::OPERATIONS[$kind] ?? [], true)) {
            throw new InvalidArgumentException('Ungültiger Auftrag.');
        }
        if (function_exists('isPluginEnabled') && (!isPluginEnabled('monitor') || !isPluginEnabled(AgentActions::module($kind)))) {
            throw new InvalidArgumentException('Das benötigte Modul ist deaktiviert.');
        }
        $cleanup = AgentActions::certificateCleanup($kind, $action);
        if (($cleanup || $kind === 'agent') &&
            (($input['confirmed'] ?? null) !== '1' || !preg_match('/^[a-f0-9]{64}$/D', $target))) {
            throw new InvalidArgumentException('Bestätige die Aktion für genau dieses Ziel.');
        }
        $servers = array_column((new MonitorInventory())->servers(), null, 'id');
        $server = $servers[$host] ?? [];
        if (time() - ($server['seen'] ?? 0) > 180) {
            throw new InvalidArgumentException('Der Agent ist nicht erreichbar.');
        }
        $label = $target;
        $version = null;
        if ($kind === 'agent') {
            $release = AgentRelease::load();
            if (!$release || $target !== $release['digest'] || !AgentRelease::canUpgrade($server['agent_release'], $release)) {
                throw new InvalidArgumentException('Kein passendes signiertes Agenten-Update verfügbar.');
            }
            $version = $release['version'];
            $label = 'Agent ' . $version;
        } elseif (!in_array($target, AgentActions::advertisedTargets($kind, $action, $server['checks']), true)) {
            throw new InvalidArgumentException('Das Ziel ist am Agenten nicht freigegeben.');
        }
        if ($cleanup) {
            $field = $action === 'check' ? 'check_key' : 'archive_key';
            $match = null;
            foreach (($server['checks']['certificates']['metrics']['certificates'] ?? []) as $certificate) {
                if (($certificate[$field] ?? '') !== $target) continue;
                $match = $certificate;
                break;
            }
            if ($action === 'delete' && (!is_string($match['id'] ?? null) ||
                $match['id'] !== ($input['confirmation_name'] ?? null))) {
                throw new InvalidArgumentException('Gib zur Bestätigung den exakten Zertifikatsnamen ein.');
            }
            if (is_string($match['domain'] ?? null)) $label = substr($match['domain'], 0, 180);
        }
        return $this->state->change('monitor-jobs', function (array &$jobs) use ($host, $kind, $target, $action, $server, $label, $version): array {
            $this->expire($jobs);
            foreach ($jobs as $job) {
                if ($job['host'] === $host && $job['kind'] === $kind && ($job['target'] === $target || $kind === 'agent') &&
                    (in_array($job['status'], ['queued', 'running'], true) ||
                        ($action === 'archive' && $job['action'] === 'archive' && $job['status'] === 'succeeded'))) {
                    if ($job['action'] !== $action) throw new InvalidArgumentException('Für dieses Ziel läuft bereits eine andere Aktion.');
                    return $job;
                }
            }
            if (count($jobs) >= 500) {
                throw new InvalidArgumentException('Die Auftragsliste hat ihr Limit erreicht.');
            }
            $id = bin2hex(random_bytes(12));
            return $jobs[$id] = ['id' => $id, 'host' => $host, 'host_name' => $server['name'], 'kind' => $kind,
                'target' => $target, 'target_label' => $label, 'action' => $action, 'version' => $version, 'status' => 'queued', 'created' => time(), 'updated' => time()];
        });
    }

    public function permitsAgentDownload(string $host, mixed $jobId, string $digest): bool
    {
        if (!is_string($jobId) || !preg_match('/^[a-f0-9]{24}$/D', $jobId)) return false;
        $job = $this->state->get('monitor-jobs')[$jobId] ?? [];
        return ($job['host'] ?? null) === $host && $job['kind'] === 'agent' &&
            $job['status'] === 'running' && $job['target'] === $digest && time() - $job['updated'] <= 480;
    }

    public function acceptReport(array $agent, array $report, bool $certificatesEnabled = true): ?array
    {
        if (($report['management_protocol'] ?? null) !== 1) {
            return null;
        }
        return $this->state->change('monitor-jobs', function (array &$jobs) use ($agent, $report, $certificatesEnabled): ?array {
            $this->expire($jobs);
            $result = $report['operation_result'] ?? null;
            $resultId = is_array($result) ? ($result['id'] ?? null) : null;
            if (is_string($resultId) && isset($jobs[$resultId]) && $jobs[$resultId]['host'] === $agent['id'] &&
                $jobs[$resultId]['status'] === 'running' &&
                in_array($result['status'] ?? null, ['succeeded', 'accepted', 'failed', 'unconfirmed'], true)) {
                $status = $result['status'];
                if ($jobs[$resultId]['kind'] === 'agent' && $status === 'succeeded' &&
                    (AgentRelease::agent($report['agent_release'] ?? null)['version'] ?? null) !== $jobs[$resultId]['version']) {
                    $status = 'unconfirmed';
                    $result['detail'] = 'Die erwartete Version wurde vom Agenten nicht gemeldet.';
                }
                $jobs[$resultId]['status'] = $status;
                $jobs[$resultId]['updated'] = time();
                if (is_string($result['detail'] ?? null)) {
                    $jobs[$resultId]['detail'] = substr($result['detail'], 0, 240);
                }
            }
            if (($report['claim_operations'] ?? true) !== true) return null;
            foreach ($jobs as &$job) {
                if ($job['host'] !== $agent['id'] || $job['status'] !== 'queued'
                    || (!$certificatesEnabled && $job['kind'] === 'certificates')) continue;
                if ($job['kind'] === 'agent') {
                    $release = AgentRelease::load();
                    $allowed = $release && $release['digest'] === $job['target']
                        && AgentRelease::canUpgrade(AgentRelease::agent($report['agent_release'] ?? null), $release);
                } else {
                    $allowed = !in_array($job['kind'], $agent['disabled'], true) &&
                        in_array($job['target'], AgentActions::advertisedTargets(
                            $job['kind'], $job['action'], $report['checks'] ?? []), true);
                }
                if (!$allowed) {
                    $job['detail'] = 'Die Aktion ist auf diesem Agenten nicht mehr verfügbar.';
                    $job['status'] = 'failed';
                    $job['updated'] = time();
                    continue;
                }
                $job['status'] = 'running';
                $job['updated'] = time();
                return array_intersect_key($job, array_flip(['id', 'kind', 'target', 'action']));
            }
            return null;
        });
    }

    public function list(?string $host = null, ?string $kind = null): array
    {
        $jobs = $this->state->get('monitor-jobs');
        $this->expire($jobs);
        if ($host !== null || $kind !== null) {
            $jobs = array_filter($jobs, static fn(array $job): bool =>
                ($host === null || $job['host'] === $host) && ($kind === null || $job['kind'] === $kind));
        }
        usort($jobs, static fn(array $a, array $b): int => $b['created'] <=> $a['created']);
        return array_slice($jobs, 0, 80);
    }
}
