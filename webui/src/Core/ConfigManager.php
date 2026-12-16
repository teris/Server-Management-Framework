<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConfigManager
{
    public const MASK = '***REDACTED***';
    private const SAFE = ['enabled','endpoint','timeout','protocol','config_dir','archive_dir','socket','rpc_path','bridge_path','soap_uri','tls','display_name'];
    public function __construct(private readonly string $path, private readonly string $example) {}

    public function examplePath(): string
    {
        return $this->example;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function contents(): string
    {
        $contents = @file_get_contents($this->exists() ? $this->path : $this->example);
        if ($contents === false) {
            throw new RuntimeException('Provider configuration cannot be read.');
        }
        return $contents;
    }

    public function registry(): array
    {
        $errors = [];
        try {
            $config = $this->exists() ? ConfigLoader::parse($this->contents()) : ['providers' => []];
        } catch (\Exception) {
            return [new ProviderRegistry(['providers' => []]), ['Provider configuration is invalid.']];
        }

        $enabled = [];
        foreach ($config['providers'] as $id => $entry) {
            try {
                ConfigLoader::enabled(['providers' => [$id => $entry]]);
                $enabled[$id] = $entry;
            } catch (\InvalidArgumentException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
        return [new ProviderRegistry(['providers' => $enabled]), $errors];
    }

    public function save(string $json, string $revision): void
    {
        if (strlen($json) > 262144) {
            throw new RuntimeException('Provider configuration is too large.');
        }
        try { $incoming = json_decode($json, false, flags: JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new JsonConfigError($json); }
        $directory = dirname($this->path);
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Provider configuration is not writable.');
        }
        try {
            if (!flock($lock, LOCK_EX) || !hash_equals(hash('sha256', $this->contents()), $revision)) {
                throw new RuntimeException('configuration_changed');
            }
            // Align legacy single-object files with instances.* so ***REDACTED*** restores.
            $stored = ConfigLoader::normalize(json_decode($this->contents(), true, flags: JSON_THROW_ON_ERROR));
            $incoming = self::restoreMasks(
                $incoming,
                json_decode(json_encode($stored, JSON_THROW_ON_ERROR), false, flags: JSON_THROW_ON_ERROR)
            );
            $json = json_encode($incoming, JSON_THROW_ON_ERROR);
            $parsed = ConfigLoader::normalize(ConfigLoader::parse($json));
            ConfigLoader::enabled($parsed);
            // Persist only the instances form after a successful save.
            $json = json_encode($parsed, JSON_THROW_ON_ERROR);
            $temporary = tempnam($directory, '.providers-');
            if ($temporary === false) {
                throw new RuntimeException('Cannot create a temporary configuration file.');
            }
            try {
                // Keep object-valued fields as JSON objects, including empty auth maps.
                $formatted = json_encode(json_decode($json, false, flags: JSON_THROW_ON_ERROR),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $formatted) !== strlen($formatted)
                    || !rename($temporary, $this->path)) {
                    throw new RuntimeException('Cannot save provider configuration.');
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    private static function restoreMasks(mixed $value, mixed $old): mixed
    {
        if ($value === self::MASK) {
            if ($old === null) throw new RuntimeException('configuration_mask_unknown');
            return $old;
        }
        if (is_object($value)) {
            foreach ($value as $key => $child) $value->$key = self::restoreMasks($child, is_object($old) ? ($old->$key ?? null) : null);
        } elseif (is_array($value)) {
            foreach ($value as $key => $child) $value[$key] = self::restoreMasks($child, is_array($old) ? ($old[$key] ?? null) : null);
        }
        return $value;
    }

    public static function publicEntry(array $entry): array
    {
        $safe = [];
        foreach ($entry as $key => $value) {
            if (in_array($key, ['auth','headers'], true) && is_array($value)) {
                $safe[$key] = (object) array_fill_keys(array_keys($value), self::MASK);
            } elseif ($key === 'endpoint' && is_string($value)) {
                if (preg_match('/^\$\{[A-Z_][A-Z0-9_]*\}$/D', $value)) $safe[$key] = $value;
                else {
                    $url = parse_url($value);
                    $safe[$key] = $url && isset($url['host']) && in_array($url['scheme'] ?? '', ['https','http'], true)
                        ? $url['scheme'].'://'.$url['host'].(isset($url['port'])?':'.$url['port']:'').($url['path']??'') : self::MASK;
                }
            } elseif ($key === 'tls' && is_array($value)) {
                $tls = [];
                foreach ($value as $field => $setting) {
                    $tls[$field] = $field === 'verify_ssl' && is_bool($setting) ? $setting
                        : (in_array($field, ['ca_bundle','client_cert','client_key'], true) ? self::path($setting) : self::MASK);
                }
                $safe[$key] = $tls;
            } elseif (($key === 'enabled' && is_bool($value)) || ($key === 'timeout' && is_int($value))) $safe[$key] = $value;
            elseif ($key === 'display_name' && is_string($value) && $value !== '' && mb_strlen($value) <= 64) $safe[$key] = $value;
            elseif ($key === 'protocol' && in_array($value, ['json','soap','sentry','certbot','ssh'], true)) $safe[$key] = $value;
            elseif (in_array($key, ['config_dir','archive_dir','socket','rpc_path','bridge_path'], true)) $safe[$key] = self::path($value);
            elseif ($key === 'soap_uri' && $value === 'urn:ISPConfig') $safe[$key] = $value;
            else $safe[$key] = self::MASK;
        }
        return $safe;
    }

    private static function path(mixed $value): string
    {
        return is_string($value) && (str_starts_with($value, '/') || preg_match('/^\$\{[A-Z_][A-Z0-9_]*\}$/D', $value))
            && !preg_match('/[\x00-\x1f\x7f]/', $value) ? $value : self::MASK;
    }

    public static function duplicateEntry(array $entry): array
    {
        $safe = array_intersect_key(self::publicEntry($entry), array_flip(self::SAFE));
        $safe['auth'] = []; $safe['enabled'] = false;
        return $safe;
    }

    /**
     * Disabled stub without secrets: example structure minus auth/headers.
     * Used when an admin resets a connection “to null”.
     */
    public static function resetEntry(?array $example = null): array
    {
        $entry = [
            'enabled' => false,
            'timeout' => 30,
            'auth' => [],
            'tls' => ['verify_ssl' => true],
        ];
        if (!is_array($example)) {
            return $entry;
        }
        if (isset($example['timeout']) && is_int($example['timeout'])) {
            $entry['timeout'] = $example['timeout'];
        }
        if (isset($example['instances']) && is_array($example['instances'])) {
            $example = $example['instances']['default'] ?? (reset($example['instances']) ?: []);
            if (!is_array($example)) {
                $example = [];
            }
        }
        if (isset($example['display_name']) && is_string($example['display_name']) && $example['display_name'] !== '') {
            $entry['display_name'] = $example['display_name'];
        }
        foreach (['protocol', 'config_dir', 'archive_dir', 'socket', 'rpc_path', 'bridge_path', 'soap_uri'] as $key) {
            if (isset($example[$key]) && is_string($example[$key]) && $example[$key] !== '') {
                $entry[$key] = $example[$key];
            }
        }
        if (isset($example['endpoint']) && is_string($example['endpoint']) && $example['endpoint'] !== '') {
            $entry['endpoint'] = $example['endpoint'];
        }
        if (isset($example['tls']['verify_ssl']) && is_bool($example['tls']['verify_ssl'])) {
            $entry['tls']['verify_ssl'] = $example['tls']['verify_ssl'];
        }
        return $entry;
    }

    public function redacted(): string
    {
        $document = ProviderInstances::normalizeDocument(json_decode($this->contents(), true, flags: JSON_THROW_ON_ERROR));
        foreach ($document as $key => &$value) {
            if ($key !== 'providers') { $value = self::MASK; continue; }
            foreach ($value as &$wrapper) {
                if (!is_array($wrapper) || !is_array($wrapper['instances'] ?? null)) {
                    $wrapper = self::MASK;
                    continue;
                }
                foreach ($wrapper['instances'] as &$entry) {
                    $entry = self::publicEntry(is_array($entry) ? $entry : []);
                    if (isset($entry['tls'])) $entry['tls'] = (object) $entry['tls'];
                    if (isset($entry['auth'])) $entry['auth'] = (object) $entry['auth'];
                }
                unset($entry);
                $wrapper['instances'] = (object) $wrapper['instances'];
                $wrapper = (object) $wrapper;
            }
            unset($wrapper); $value = (object) $value;
        }
        unset($value);
        return json_encode((object) $document, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Line-oriented diff of already-redacted JSON texts (no secrets).
     * @return list<array{type:string,text:string}>
     */
    public static function redactedDiff(string $before, string $after): array
    {
        $left = preg_split("/\r\n|\n|\r/", rtrim($before)) ?: [];
        $right = preg_split("/\r\n|\n|\r/", rtrim($after)) ?: [];
        $max = max(count($left), count($right));
        $rows = [];
        for ($i = 0; $i < $max; $i++) {
            $a = $left[$i] ?? null;
            $b = $right[$i] ?? null;
            if ($a === $b) {
                if ($a !== null) {
                    $rows[] = ['type' => 'same', 'text' => $a];
                }
                continue;
            }
            if ($a !== null) {
                $rows[] = ['type' => 'remove', 'text' => $a];
            }
            if ($b !== null) {
                $rows[] = ['type' => 'add', 'text' => $b];
            }
        }
        return $rows;
    }

    /** Redact an arbitrary providers.json string the same way as redacted(). */
    public static function redactDocument(string $json): string
    {
        try {
            $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new JsonConfigError($json);
        }
        if (!is_array($document)) {
            throw new RuntimeException('validation_failed');
        }
        foreach ($document as $key => &$value) {
            if ($key !== 'providers') {
                $value = self::MASK;
                continue;
            }
            if (!is_array($value)) {
                throw new RuntimeException('validation_failed');
            }
            foreach ($value as &$entry) {
                if (!is_array($entry)) {
                    throw new RuntimeException('validation_failed');
                }
                if (isset($entry['instances']) && is_array($entry['instances'])) {
                    foreach ($entry['instances'] as &$instance) {
                        if (!is_array($instance)) {
                            throw new RuntimeException('validation_failed');
                        }
                        $instance = self::publicEntry($instance);
                        if (isset($instance['tls'])) {
                            $instance['tls'] = (object) $instance['tls'];
                        }
                        if (isset($instance['auth'])) {
                            $instance['auth'] = (object) $instance['auth'];
                        }
                    }
                    unset($instance);
                    $entry['instances'] = (object) $entry['instances'];
                    $entry = (object) $entry;
                    continue;
                }
                $entry = self::publicEntry($entry);
                if (isset($entry['tls'])) {
                    $entry['tls'] = (object) $entry['tls'];
                }
            }
            unset($entry);
            $value = (object) $value;
        }
        unset($value);
        return json_encode((object) $document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }
}
