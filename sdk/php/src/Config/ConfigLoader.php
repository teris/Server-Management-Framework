<?php
declare(strict_types=1);

namespace Smf\Sdk\Config;

use InvalidArgumentException;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConfigLoader
{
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

    public static function enabled(array $config): array
    {
        $enabled = [];
        foreach ($config['providers'] ?? [] as $id => $settings) {
            if (!isset(ProviderRegistry::CLASSES[$id]) || !is_array($settings) || !is_bool($settings['enabled'] ?? null)) {
                throw new InvalidArgumentException("Invalid provider entry: $id");
            }
            if ($settings['enabled']) {
                try {
                    $enabled[$id] = self::validate($id, $settings);
                } catch (InvalidArgumentException $exception) {
                    throw new InvalidArgumentException("$id: " . $exception->getMessage(), previous: $exception);
                }
            }
        }
        return $enabled;
    }

    public static function validate(string $id, array $settings): array
    {
        $settings = self::resolve($settings);
        $protocol = $settings['protocol'] ?? match ($id) {
            'ispconfig' => 'json',
            'letsencrypt' => 'sentry',
            default => '',
        };
        $allowed = match ($id) {
            'ispconfig' => ['json', 'soap'],
            'letsencrypt' => ['sentry', 'certbot'],
            default => [''],
        };
        if (!in_array($protocol, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported protocol');
        }
        $local = $protocol === 'certbot';
        if ($local) {
            foreach (['config_dir', 'archive_dir'] as $field) {
                if (!is_string($settings[$field] ?? null) || !str_starts_with($settings[$field], '/')) {
                    throw new InvalidArgumentException("$field must be an absolute path");
                }
            }
        } else {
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
            'opengamepanel' => ['token'],
            'ovh' => ['application_key', 'application_secret', 'consumer_key'],
            'portainer' => ['api_key'],
            'letsencrypt' => $local ? [] : ['inventory_token'],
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
        if (isset($auth['username']) !== isset($auth['password'])) {
            throw new InvalidArgumentException('Both username and password are required');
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
