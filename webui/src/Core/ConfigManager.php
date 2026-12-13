<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConfigManager
{
    public const MASK = '***REDACTED***';
    private const SAFE = ['enabled','endpoint','timeout','protocol','config_dir','archive_dir','socket','rpc_path','bridge_path','soap_uri','tls'];
    public function __construct(private readonly string $path, private readonly string $example) {}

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
            return [new ProviderRegistry([]), ['Provider configuration is invalid.']];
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
            $incoming = self::restoreMasks($incoming, json_decode($this->contents(), false, flags: JSON_THROW_ON_ERROR));
            $json = json_encode($incoming, JSON_THROW_ON_ERROR);
            ConfigLoader::enabled(ConfigLoader::parse($json));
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
            elseif ($key === 'protocol' && in_array($value, ['json','soap','sentry','certbot'], true)) $safe[$key] = $value;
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

    public function redacted(): string
    {
        $document = json_decode($this->contents(), true, flags: JSON_THROW_ON_ERROR);
        foreach ($document as $key => &$value) {
            if ($key !== 'providers') { $value = self::MASK; continue; }
            foreach ($value as &$entry) {
                $entry = self::publicEntry($entry);
                if (isset($entry['tls'])) $entry['tls'] = (object) $entry['tls'];
            }
            unset($entry); $value = (object) $value;
        }
        unset($value);
        return json_encode((object) $document, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    }
}
