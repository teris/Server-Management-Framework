<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/MonitorState.php';

final class PortainerInventory
{
    private readonly MonitorState $state;

    public function __construct()
    {
        $this->state = new MonitorState('portainer');
    }

    public function configure(mixed $origin, mixed $credential): array
    {
        if (!is_string($origin) || !is_string($credential)) {
            throw new InvalidArgumentException('HTTPS-Adresse und Portainer-API-Schlüssel angeben.');
        }
        $origin = strtolower(rtrim(trim($origin), '/'));
        $credential = trim($credential);
        if (!preg_match('~^https://((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62})(?::([0-9]{1,5}))?$~D', $origin, $parts)
            || strlen($parts[1]) > 253 || (isset($parts[2]) && ((int) $parts[2] < 1 || (int) $parts[2] > 65535))
            || !preg_match('/^[\x21-\x7e]{16,512}$/D', $credential)) {
            throw new InvalidArgumentException('Eine gültige HTTPS-Basisadresse und einen Portainer-API-Schlüssel angeben.');
        }
        $config = ['origin' => $origin, 'host' => $parts[1], 'port' => (int) ($parts[2] ?? 443),
            'token' => $credential, 'revision' => bin2hex(random_bytes(8))];
        $inventory = self::collect($config);
        $this->state->put('inventory-' . $config['revision'], $inventory);
        $this->state->change('connection', function (array &$current) use ($config): void {
            if (isset($current['revision'])) $this->state->forget('inventory-' . $current['revision']);
            $current = $config;
        });
        return $inventory;
    }

    public function inventory(): array
    {
        $config = $this->state->get('connection');
        if (!$config) return ['configured' => false];
        $key = 'inventory-' . $config['revision'];
        $cache = $this->state->get($key);
        if ($cache && isset($cache['targets']) && time() - $cache['observed'] < 50) return $cache;
        try {
            $fresh = self::collect($config);
            if ($this->state->get('connection') === $config) $this->state->put($key, $fresh);
            return $fresh;
        } catch (RuntimeException $error) {
            return ['configured' => true, 'origin' => $config['origin'], 'error' => $error->getMessage()]
                + $cache;
        }
    }

    public function updates(string $action, array $data, int $userId): array
    {
        require_once __DIR__ . '/PortainerUpdates.php';
        $config = $this->state->get('connection');
        if (!$config) throw new RuntimeException('Portainer ist noch nicht verbunden.');
        $pinned = self::address($config);
        $updates = new PortainerUpdates($this->state, $config['revision'], $userId,
            static fn(string $path, string $method = 'GET', ?array $payload = null, int $timeout = 3500): array =>
                self::request($config, $pinned, $path, $timeout, $method, $payload));
        if ($action === 'versions') return $updates->versions($data['endpoint'] ?? null);
        if ($action === 'check-update') return $updates->check($data['endpoint'] ?? null, $data['container'] ?? null);
        try {
            return $updates->apply($data['confirmation'] ?? null);
        } finally {
            $this->state->forget('inventory-' . $config['revision']);
        }
    }

    private static function address(array $config): string
    {
        $addresses = @dns_get_record($config['host'], DNS_A | DNS_AAAA);
        $public = [];
        foreach ($addresses ?: [] as $address) {
            $ip = $address['ip'] ?? $address['ipv6'] ?? '';
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                $public[] = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
            }
        }
        if (!$public) throw new RuntimeException('Portainer hat keine erreichbare öffentliche Adresse.');
        return $config['host'] . ':' . $config['port'] . ':' . implode(',', $public);
    }

    private static function collect(array $config): array
    {
        $pinned = self::address($config);
        $endpoints = self::request($config, $pinned, '/api/endpoints', 3500);
        if (!array_is_list($endpoints)) throw new RuntimeException('Portainer lieferte keine Umgebungsliste.');
        $targets = [];
        foreach ($endpoints as $endpoint) {
            if (!is_array($endpoint) || !is_int($endpoint['Id'] ?? null) || $endpoint['Id'] <= 0 ||
                !in_array($endpoint['Type'] ?? null, [1, 2, 4], true)) continue;
            $targets[] = $endpoint;
        }
        $rows = [];
        $notices = [];
        $deadline = microtime(true) + 7;
        foreach (array_slice($targets, 0, 20) as $endpoint) {
            $name = is_string($endpoint['Name'] ?? null) ? substr($endpoint['Name'], 0, 120) : 'Umgebung ' . $endpoint['Id'];
            $remaining = (int) (($deadline - microtime(true)) * 1000);
            if ($remaining < 250) {
                $notices[] = $name . ': Abrufzeit überschritten.';
                continue;
            }
            try {
                $containers = self::request($config, $pinned, '/api/endpoints/' . $endpoint['Id'] . '/docker/containers/json?all=true',
                    min(2800, $remaining));
                if (!array_is_list($containers)) throw new RuntimeException('Portainer lieferte keine Containerliste.');
                foreach ($containers as $row) {
                    if (!is_array($row)) continue;
                    $state = is_string($row['State'] ?? null) ? $row['State'] : 'unknown';
                    $container = is_string($row['Names'][0] ?? null) ? ltrim($row['Names'][0], '/') : '–';
                    $rows[] = ['name' => substr($container, 0, 150), 'environment' => $name, 'endpoint' => $endpoint['Id'],
                        'id' => is_string($row['Id'] ?? null) ? $row['Id'] : null,
                        'image' => is_string($row['Image'] ?? null) ? substr($row['Image'], 0, 160) : '', 'state' => substr($state, 0, 32),
                        'detail' => is_string($row['Status'] ?? null) ? substr($row['Status'], 0, 160) : ''];
                    if (count($rows) >= 500) break 2;
                }
            } catch (RuntimeException $error) {
                $notices[] = $name . ': ' . $error->getMessage();
            }
        }
        if (count($targets) > 20 || count($rows) >= 500) $notices[] = 'Anzeige begrenzt auf 20 Umgebungen und 500 Container.';
        $active = count(array_filter($rows, static fn(array $row): bool => $row['state'] === 'running'));
        return ['configured' => true, 'origin' => $config['origin'], 'observed' => time(), 'environments' => count($targets),
            'active' => $active, 'inactive' => count($rows) - $active, 'warnings' => $notices, 'containers' => $rows,
            'targets' => array_map(static fn(array $endpoint): array => [
                'id' => $endpoint['Id'],
                'name' => is_string($endpoint['Name'] ?? null) ? substr($endpoint['Name'], 0, 120) : 'Umgebung ' . $endpoint['Id'],
            ], $targets)];
    }

    private static function request(array $config, string $address, string $path, int $timeout,
        string $method = 'GET', ?array $payload = null): array
    {
        $handle = curl_init($config['origin'] . $path);
        $body = '';
        $headers = ['Accept: application/json', 'X-API-Key: ' . $config['token']];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($handle, [
            CURLOPT_HTTPHEADER => $headers, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RESOLVE => [$address], CURLOPT_PROXY => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => min(1500, $timeout), CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 3_000_000) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if (in_array($status, [401, 403], true)) throw new RuntimeException('API-Schlüssel ungültig oder Zugriff nicht freigegeben.');
        if (!$ok || $status < 200 || $status >= 300) {
            $message = $method !== 'GET' && !$ok
                ? 'Der Abschluss des Updates ist unbekannt. Prüfe den Zustand in Portainer, bevor du es erneut auslöst.'
                : 'Portainer-API antwortet nicht erfolgreich' . ($status ? " (HTTP $status)." : '.');
            throw new RuntimeException($message);
        }
        if ($method !== 'GET' && trim($body) === '') return [];
        $rows = json_decode($body, true);
        if (!is_array($rows)) throw new RuntimeException('Die Portainer-API lieferte keine verwertbaren Daten.');
        return $rows;
    }
}
