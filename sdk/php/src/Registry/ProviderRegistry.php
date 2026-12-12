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

    /** @var array<string, Provider> */
    private array $providers = [];

    public function __construct(array $config, ?callable $transportFactory = null)
    {
        foreach (ConfigLoader::enabled($config) as $id => $settings) {
            $class = self::CLASSES[$id];
            $this->providers[$id] = new $class($settings, $transportFactory === null ? null : $transportFactory($id, $settings));
        }
    }

    public static function fromFile(string $path): self
    {
        return new self(ConfigLoader::read($path));
    }

    public function get(string $id): ?Provider
    {
        return $this->providers[$id] ?? null;
    }

    public function all(): array
    {
        return $this->providers;
    }
}
