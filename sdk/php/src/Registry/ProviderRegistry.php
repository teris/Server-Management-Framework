<?php
declare(strict_types=1);

namespace Smf\Sdk\Registry;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Providers\{Provider, Proxmox, ISPConfig3, OpenGamePanel, OVH, OpenSearch, Nextcloud, Docker, Portainer, LetsEncrypt};

final class ProviderRegistry
{
    public const CLASSES = [
        'proxmox' => Proxmox::class,
        'ispconfig' => ISPConfig3::class,
        'opengamepanel' => OpenGamePanel::class,
        'ovh' => OVH::class,
        'opensearch' => OpenSearch::class,
        'nextcloud' => Nextcloud::class,
        'docker' => Docker::class,
        'portainer' => Portainer::class,
        'letsencrypt' => LetsEncrypt::class,
    ];

    /** @var array<string, Provider> runtime key → provider */
    private array $providers = [];

    /** @var array<string, array<string, mixed>> runtime key → settings metadata */
    private array $meta = [];

    public function __construct(array $config, ?callable $transportFactory = null)
    {
        foreach (ConfigLoader::enabled($config) as $runtimeKey => $settings) {
            $type = (string) ($settings['_provider_type'] ?? ConfigLoader::providerType($runtimeKey));
            $class = self::CLASSES[$type];
            $this->meta[$runtimeKey] = [
                'type' => $type,
                'instance' => (string) ($settings['_instance_id'] ?? ConfigLoader::instanceId($runtimeKey)),
                'display_name' => (string) ($settings['display_name'] ?? ConfigLoader::defaultDisplayName($type)),
            ];
            $this->providers[$runtimeKey] = new $class(
                $settings,
                $transportFactory === null ? null : $transportFactory($runtimeKey, $settings)
            );
        }
    }

    public static function fromFile(string $path): self
    {
        return new self(ConfigLoader::read($path));
    }

    /**
     * Exact runtime key, or type alias resolving to default / first enabled instance.
     */
    public function get(string $id, ?string $instance = null): ?Provider
    {
        if ($instance !== null && $instance !== '') {
            return $this->providers[ConfigLoader::runtimeKey($id, $instance)] ?? null;
        }
        if (isset($this->providers[$id])) {
            return $this->providers[$id];
        }
        if (!isset(self::CLASSES[$id])) {
            return null;
        }
        $preferred = ConfigLoader::runtimeKey($id, 'default');
        if (isset($this->providers[$preferred])) {
            return $this->providers[$preferred];
        }
        foreach ($this->providers as $key => $provider) {
            if (ConfigLoader::providerType($key) === $id) {
                return $provider;
            }
        }
        return null;
    }

    /** @return array<string, Provider> */
    public function byType(string $type): array
    {
        $matched = [];
        foreach ($this->providers as $key => $provider) {
            if (ConfigLoader::providerType($key) === $type) {
                $matched[$key] = $provider;
            }
        }
        return $matched;
    }

    /** @return array<string, Provider> */
    public function all(): array
    {
        return $this->providers;
    }

    /** @return array{type:string,instance:string,display_name:string}|null */
    public function meta(string $runtimeKey): ?array
    {
        return $this->meta[$runtimeKey] ?? null;
    }

    /** @return list<string> */
    public function types(): array
    {
        $types = [];
        foreach ($this->providers as $key => $_) {
            $types[ConfigLoader::providerType($key)] = true;
        }
        return array_keys($types);
    }
}
