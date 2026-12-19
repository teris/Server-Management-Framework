<?php
declare(strict_types=1);

namespace Smf\Sdk\Config;

use InvalidArgumentException;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConfigLoader
{
    public const INSTANCE_ID_PATTERN = '/^[a-z][a-z0-9-]{0,31}$/D';

    public static function read(string $path): array
    {
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException('Cannot read provider configuration');
        }
        return self::parse($json);
    }

    public static function parse(string $json): array
    {
        $config = json_decode($json, false, flags: JSON_THROW_ON_ERROR);
        if (!is_object($config) || !isset($config->providers) || !is_object($config->providers)) {
            throw new InvalidArgumentException('providers must be an object');
        }
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function isInstanceId(string $id): bool
    {
        return preg_match(self::INSTANCE_ID_PATTERN, $id) === 1;
    }

    public static function runtimeKey(string $type, string $instance): string
    {
        return $type . ':' . $instance;
    }

    /** @return array{type:string,instance:string}|null */
    public static function splitRuntimeKey(string $key): ?array
    {
        if (!str_contains($key, ':')) {
            return null;
        }
        [$type, $instance] = explode(':', $key, 2);
        if ($type === '' || $instance === '' || !isset(ProviderRegistry::CLASSES[$type]) || !self::isInstanceId($instance)) {
            return null;
        }
        return ['type' => $type, 'instance' => $instance];
    }

    public static function providerType(string $key): string
    {
        return self::splitRuntimeKey($key)['type'] ?? $key;
    }

    public static function instanceId(string $key): string
    {
        return self::splitRuntimeKey($key)['instance'] ?? 'default';
    }

    /**
     * Legacy single-object entries become instances.default (one release compatibility).
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function normalize(array $config): array
    {
        $providers = $config['providers'] ?? [];
        if (!is_array($providers)) {
            throw new InvalidArgumentException('providers must be an object');
        }
        foreach ($providers as $type => $entry) {
            if (!is_string($type) || !isset(ProviderRegistry::CLASSES[$type])) {
                throw new InvalidArgumentException("Invalid provider entry: $type");
            }
            if (!is_array($entry)) {
                throw new InvalidArgumentException("Invalid provider entry: $type");
            }
            if (isset($entry['instances']) && is_array($entry['instances'])) {
                continue;
            }
            if (!array_key_exists('enabled', $entry) || !is_bool($entry['enabled'])) {
                throw new InvalidArgumentException("Invalid provider entry: $type");
            }
            $instance = $entry;
            if (!isset($instance['display_name']) || !is_string($instance['display_name']) || $instance['display_name'] === '') {
                $instance['display_name'] = 'default';
            }
            $providers[$type] = ['instances' => ['default' => $instance]];
        }
        $config['providers'] = $providers;
        return $config;
    }

    public static function defaultDisplayName(string $type): string
    {
        return match ($type) {
            'proxmox' => 'Proxmox',
            'ispconfig' => 'ISPConfig',
            'opengamepanel' => 'OpenGamePanel',
            'ovh' => 'OVH',
            'opensearch' => 'OpenSearch',
            'nextcloud' => 'Nextcloud',
            'docker' => 'Docker',
            'portainer' => 'Portainer',
            'letsencrypt' => 'Let\'s Encrypt',
            default => $type,
        };
    }

    /**
     * @return array<string, array<string, mixed>> runtime key → validated settings (+ display_name, _provider_type, _instance_id)
     */
    public static function enabled(array $config): array
    {
        $config = self::normalize($config);
        $enabled = [];
        foreach ($config['providers'] as $type => $wrapper) {
            if (!isset(ProviderRegistry::CLASSES[$type]) || !is_array($wrapper) || !is_array($wrapper['instances'] ?? null)) {
                throw new InvalidArgumentException("Invalid provider entry: $type");
            }
            if ($wrapper['instances'] === []) {
                throw new InvalidArgumentException("Invalid provider entry: $type");
            }
            foreach ($wrapper['instances'] as $instanceId => $settings) {
                if (!is_string($instanceId) || !self::isInstanceId($instanceId)) {
                    throw new InvalidArgumentException("Invalid instance id: $type/$instanceId");
                }
                if (!is_array($settings) || !is_bool($settings['enabled'] ?? null)) {
                    throw new InvalidArgumentException("Invalid provider entry: $type:$instanceId");
                }
                if (!$settings['enabled']) {
                    continue;
                }
                $display = $settings['display_name'] ?? null;
                if (!is_string($display) || $display === '') {
                    $display = $instanceId;
                }
                if (mb_strlen($display) > 64) {
                    throw new InvalidArgumentException("$type:$instanceId: display_name is required (max 64 characters)");
                }
                try {
                    $validated = self::validate($type, $settings);
                } catch (InvalidArgumentException $exception) {
                    throw new InvalidArgumentException("$type:$instanceId: " . $exception->getMessage(), previous: $exception);
                }
                $validated['display_name'] = $display;
                $validated['_provider_type'] = $type;
                $validated['_instance_id'] = $instanceId;
                $enabled[self::runtimeKey($type, $instanceId)] = $validated;
            }
        }
        return $enabled;
    }

    public static function validate(string $id, array $settings): array
    {
        $settings = self::resolve($settings);
        unset($settings['_provider_type'], $settings['_instance_id']);
        $protocol = $settings['protocol'] ?? match ($id) {
            'ispconfig' => 'json',
            'letsencrypt' => 'sentry',
            'docker' => '',
            default => '',
        };
        if ($id === 'docker' && $protocol === '') {
            $host = strtolower((string) (parse_url((string) ($settings['endpoint'] ?? ''), PHP_URL_HOST) ?? ''));
            $localHost = $host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            if (isset($settings['auth']['host'], $settings['auth']['fingerprint'], $settings['auth']['username'])) {
                $protocol = 'ssh';
            } elseif (isset($settings['socket']) && $localHost) {
                $protocol = 'socket';
            } else {
                $protocol = 'tcp';
            }
            $settings['protocol'] = $protocol;
        }
        $allowed = match ($id) {
            'ispconfig' => ['json', 'soap'],
            'letsencrypt' => ['sentry', 'certbot', 'ssh'],
            'docker' => ['', 'socket', 'tcp', 'ssh'],
            default => [''],
        };
        if (!in_array($protocol, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported protocol');
        }
        $leLocal = $id === 'letsencrypt' && in_array($protocol, ['certbot', 'ssh'], true);
        $dockerLocal = $id === 'docker' && in_array($protocol, ['socket', 'ssh'], true);
        if ($leLocal) {
            foreach (['config_dir', 'archive_dir'] as $field) {
                if (!is_string($settings[$field] ?? null) || !self::absolutePath($settings[$field], $protocol === 'ssh')) {
                    throw new InvalidArgumentException("$field must be an absolute path");
                }
            }
        } elseif ($dockerLocal) {
            if ($protocol === 'socket') {
                $settings['endpoint'] = is_string($settings['endpoint'] ?? null) && $settings['endpoint'] !== ''
                    ? $settings['endpoint'] : 'http://localhost';
            } else {
                $settings['endpoint'] = 'https://unused.invalid';
                $settings['socket'] = is_string($settings['socket'] ?? null) && $settings['socket'] !== ''
                    ? $settings['socket'] : '/var/run/docker.sock';
            }
        } else {
            if ($id === 'docker' && $protocol === 'tcp') {
                unset($settings['socket']);
            }
            $endpoint = $settings['endpoint'] ?? null;
            $url = is_string($endpoint) ? parse_url($endpoint) : false;
            if (!$url || !in_array($url['scheme'] ?? '', ['https', 'http'], true)
                || !isset($url['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($url))
                || preg_match('~[\x00-\x20\x7f\\\\]~', $endpoint)) {
                throw new InvalidArgumentException('Invalid HTTP endpoint');
            }
        }
        $required = match ($id) {
            'proxmox' => ['token_id', 'token_secret'],
            'ispconfig', 'nextcloud' => ['username', 'password'],
            'opengamepanel' => ['username', 'password'],
            'ovh' => ['application_key', 'application_secret', 'consumer_key'],
            'portainer' => ['api_key'],
            'letsencrypt' => match ($protocol) {
                'certbot' => [],
                'ssh' => ['host', 'username', 'fingerprint'],
                default => ['inventory_token'],
            },
            'docker' => $protocol === 'ssh' ? ['host', 'username', 'fingerprint'] : [],
            default => [],
        };
        $auth = $settings['auth'] ?? [];
        if (!is_array($auth) || array_filter($auth, static fn ($value) => !is_string($value) || $value === '')) {
            throw new InvalidArgumentException('Invalid auth values');
        }
        foreach ($required as $name) {
            if (!isset($auth[$name])) {
                throw new InvalidArgumentException("Missing auth.$name");
            }
        }
        $sshAuth = ($id === 'letsencrypt' || $id === 'docker') && $protocol === 'ssh';
        if ($sshAuth) {
            if (!isset($auth['password']) && !isset($auth['private_key'])) {
                throw new InvalidArgumentException('Missing auth.password or auth.private_key');
            }
            if (isset($auth['port']) && filter_var($auth['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
                throw new InvalidArgumentException('Invalid SSH port');
            }
        }
        if (!$sshAuth) {
            if (isset($auth['username']) !== isset($auth['password'])) {
                throw new InvalidArgumentException('Both username and password are required');
            }
        }
        if ($id === 'docker' && in_array($protocol, ['socket', ''], true)) {
            if (!isset($settings['socket']) || !is_string($settings['socket']) || !str_starts_with($settings['socket'], '/')) {
                throw new InvalidArgumentException('Invalid Docker socket path');
            }
        }
        $headers = $settings['headers'] ?? [];
        if (!is_array($headers) || array_filter($headers, static fn ($value) => !is_string($value))) {
            throw new InvalidArgumentException('Invalid HTTP header values');
        }
        $tls = $settings['tls'] ?? [];
        if (!is_array($tls) || !is_bool($tls['verify_ssl'] ?? true)
            || (isset($tls['client_key']) && !isset($tls['client_cert']))) {
            throw new InvalidArgumentException('Invalid TLS options');
        }
        foreach (['ca_bundle', 'client_cert', 'client_key'] as $file) {
            if (isset($tls[$file]) && (!is_string($tls[$file]) || !is_readable($tls[$file]) || !is_file($tls[$file]))) {
                throw new InvalidArgumentException("Cannot read tls.$file");
            }
        }
        $timeout = $settings['timeout'] ?? 30;
        if (!is_int($timeout) || $timeout < 1 || $timeout > 300) {
            throw new InvalidArgumentException('Invalid timeout');
        }
        if (isset($settings['socket']) && ($id !== 'docker' || !is_string($settings['socket']) || !str_starts_with($settings['socket'], '/'))) {
            throw new InvalidArgumentException('Invalid Docker socket path');
        }
        foreach (['rpc_path', 'bridge_path'] as $field) {
            if (isset($settings[$field]) && (!is_string($settings[$field]) || !preg_match('~^/[a-zA-Z0-9_/-]+\.php$~D', $settings[$field]))) {
                throw new InvalidArgumentException("Invalid $field");
            }
        }
        return $settings;
    }

    /** Remote SSH paths stay Unix; local certbot also accepts Windows drive paths. */
    private static function absolutePath(string $path, bool $unixOnly): bool
    {
        if (str_starts_with($path, '/')) {
            return true;
        }
        return !$unixOnly && PHP_OS_FAMILY === 'Windows' && preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1;
    }

    private static function resolve(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::resolve(...), $value);
        }
        if (is_string($value) && preg_match('/^\$\{([A-Z_][A-Z0-9_]*)\}$/D', $value, $match)) {
            $resolved = getenv($match[1]);
            if ($resolved === false || $resolved === '') {
                throw new InvalidArgumentException("Missing environment variable $match[1]");
            }
            return $resolved;
        }
        return $value;
    }
}
