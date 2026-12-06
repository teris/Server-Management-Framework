<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/MonitorState.php';
require_once __DIR__ . '/AgentRelease.php';

final class MonitorInventory
{
    public const CHECKS = ['system', 'updates', 'php', 'mysql', 'redis', 'ftp', 'docker', 'cron',
        'proxmox', 'endpoints', 'disks', 'services', 'certificates'];
    private const LIMIT = 80;
    private readonly MonitorState $state;

    public function __construct()
    {
        $this->state = new MonitorState();
    }

    private function agents(): array
    {
        $rows = $this->state->get('agents');
        $agents = [];
        foreach ($rows as $id => $entry) {
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,60}$/D', $id) ||
                !is_array($entry) || !is_string($entry['token_sha256'] ?? null) ||
                !preg_match('/^[a-f0-9]{64}$/D', $entry['token_sha256']) || !is_string($entry['name'] ?? null)) {
                continue;
            }
            if (in_array($id, ['agents', 'monitor-jobs'], true)) continue;
            $disabled = $entry['disabled'] ?? [];
            $agents[$id] = ['id' => $id, 'name' => $entry['name'], 'hash' => $entry['token_sha256'],
                'disabled' => is_array($disabled) ? array_values(array_intersect(self::CHECKS, array_filter($disabled, 'is_string'))) : []];
        }
        return $agents;
    }

    public function authenticate(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{32,160}$/D', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        foreach ($this->agents() as $entry) {
            if (hash_equals($entry['hash'], $hash)) {
                return $entry;
            }
        }
        return null;
    }

    public function save(array $agent, mixed $payload): void
    {
        if (!is_array($payload) || !is_array($payload['checks'] ?? null)) {
            throw new InvalidArgumentException('Ungültiger Agentenbericht.');
        }
        $checks = [];
        foreach ($payload['checks'] as $name => $check) {
            if (!in_array($name, self::CHECKS, true) || in_array($name, $agent['disabled'], true)) continue;
            if (!is_array($check) || !is_string($check['summary'] ?? null) ||
                !in_array($check['state'] ?? null, ['ok', 'warning', 'critical', 'unknown', 'absent'], true)) {
                throw new InvalidArgumentException('Ungültiger Dienststatus.');
            }
            $metrics = $check['metrics'] ?? [];
            if (!is_array($metrics)) {
                throw new InvalidArgumentException('Ungültige Dienstmesswerte.');
            }
            $checks[$name] = ['state' => $check['state'], 'summary' => substr($check['summary'], 0, 350), 'metrics' => $metrics];
        }
        $snapshot = ['seen' => time(), 'agent_release' => AgentRelease::agent($payload['agent_release'] ?? null),
            'os' => is_string($payload['os'] ?? null) ? substr($payload['os'], 0, 160) : '', 'checks' => $checks];
        $this->state->put($agent['id'], $snapshot);
    }

    public function changeAgent(string $action, array $input): array
    {
        $id = $input['id'] ?? '';
        if (!is_string($id) || ($action !== 'create' && !preg_match('/^[a-z0-9][a-z0-9_-]{0,60}$/D', $id)) ||
            in_array($id, ['agents', 'monitor-jobs'], true)) {
            throw new InvalidArgumentException('Ungültiger Agent.');
        }
        $name = $input['name'] ?? '';
        $disabled = $input['disabled'] ?? [];
        if (in_array($action, ['create', 'save'], true) &&
            (!is_string($name) || !trim($name) || strlen(trim($name)) > 80 || !is_array($disabled) ||
                array_diff(array_filter($disabled, 'is_string'), self::CHECKS) || count(array_filter($disabled, 'is_string')) !== count($disabled))) {
            throw new InvalidArgumentException('Ungültige Agentenkonfiguration.');
        }
        $token = in_array($action, ['create', 'rotate'], true) ? bin2hex(random_bytes(32)) : null;
        $result = $this->state->change('agents', function (array &$agents) use ($action, $id, $name, $disabled, $token): array {
            if ($action === 'create') {
                if (count($agents) >= self::LIMIT) throw new InvalidArgumentException('Die maximale Agentenzahl ist erreicht.');
                $id = 'agent-' . bin2hex(random_bytes(12));
                $agents[$id] = ['name' => trim($name), 'disabled' => array_values(array_unique($disabled)),
                    'token_sha256' => hash('sha256', $token)];
                return ['id' => $id, 'token' => $token];
            }
            if (!isset($agents[$id])) {
                throw new InvalidArgumentException('Agent nicht gefunden.');
            }
            if ($action === 'remove') {
                unset($agents[$id]);
            } elseif ($action === 'save') {
                $agents[$id]['name'] = trim($name);
                $agents[$id]['disabled'] = array_values(array_unique($disabled));
            } elseif ($action === 'rotate') {
                $agents[$id]['token_sha256'] = hash('sha256', $token);
            } else {
                throw new InvalidArgumentException('Unbekannte Aktion.');
            }
            return $token !== null ? ['id' => $id, 'token' => $token] : ['id' => $id];
        });
        if ($action === 'remove') {
            $this->state->forget($id);
        }
        return $result;
    }

    public function hosting(): array
    {
        $db = DatabaseManager::getInstance()->getConnection();
        $start = hrtime(true);
        $db->query('SELECT 1')->fetchColumn();
        $queryMs = round((hrtime(true) - $start) / 1000000, 2);
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        $free = function_exists('disk_free_space') ? @disk_free_space(__DIR__) : false;
        return ['php' => PHP_VERSION, 'database' => (string) $db->getAttribute(PDO::ATTR_DRIVER_NAME),
            'query_ms' => $queryMs, 'load1' => is_array($load) ? round($load[0], 2) : null,
            'free_gib' => is_numeric($free) ? round($free / 1073741824, 1) : null];
    }

    public function servers(): array
    {
        $servers = [];
        foreach ($this->agents() as $id => $agent) {
            $snapshot = $this->state->get($id);
            $seen = (int) ($snapshot['seen'] ?? 0);
            $checks = array_diff_key($snapshot['checks'] ?? [], array_flip($agent['disabled']));
            $states = array_column($checks, 'state');
            $status = !$seen ? 'pending' : (time() - $seen > 180 ? 'offline' :
                (in_array('critical', $states, true) ? 'critical' : (in_array('warning', $states, true) ? 'warning' : 'ok')));
            $servers[] = ['name' => $agent['name'], 'id' => $id, 'status' => $status, 'seen' => $seen,
                'os' => $snapshot['os'] ?? '', 'agent_release' => $snapshot['agent_release'] ?? [], 'checks' => $checks, 'disabled' => $agent['disabled']];
        }
        return $servers;
    }
}
