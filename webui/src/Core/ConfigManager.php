<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConfigManager
{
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
        $config = ConfigLoader::parse($json);
        ConfigLoader::enabled($config);
        $directory = dirname($this->path);
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Provider configuration is not writable.');
        }
        try {
            if (!flock($lock, LOCK_EX) || !hash_equals(hash('sha256', $this->contents()), $revision)) {
                throw new RuntimeException('Configuration changed. Reload the page before saving.');
            }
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
}
