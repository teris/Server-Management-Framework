<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Providers\Provider;
use Smf\Sdk\Registry\ProviderRegistry;

/** Docker images / volumes / networks via public SDK typed methods (N11). */
final class DockerResources
{
    private static function data(ResponseInterface $response): mixed
    {
        $wire = $response->jsonSerialize();
        if (!$wire['success']) {
            throw new RuntimeException('provider_error');
        }
        return $wire['data'];
    }

    public static function provider(ProviderRegistry $registry, string $instanceId): Provider
    {
        return $registry->get('docker', $instanceId) ?? throw new RuntimeException('provider_not_found');
    }

    /** @return list<array{id:string,name:string,tags:string,size:int|null,created:int|null}> */
    public static function images(Provider $provider): array
    {
        $rows = self::data($provider->listImages());
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['Id'] ?? '');
            $tags = [];
            foreach ($row['RepoTags'] ?? [] as $tag) {
                if (is_string($tag) && $tag !== '' && $tag !== '<none>:<none>') {
                    $tags[] = $tag;
                }
            }
            $out[] = [
                'id' => $id,
                'name' => $tags[0] ?? substr($id, 0, 19),
                'tags' => implode(', ', $tags) ?: '—',
                'size' => isset($row['Size']) && is_numeric($row['Size']) ? (int) $row['Size'] : null,
                'created' => isset($row['Created']) && is_numeric($row['Created']) ? (int) $row['Created'] : null,
            ];
        }
        return $out;
    }

    /** @return list<array{id:string,name:string,driver:string,mountpoint:string}> */
    public static function volumes(Provider $provider): array
    {
        $data = self::data($provider->listVolumes());
        $rows = is_array($data) ? ($data['Volumes'] ?? $data) : [];
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                continue;
            }
            $out[] = [
                'id' => $name,
                'name' => $name,
                'driver' => (string) ($row['Driver'] ?? 'local'),
                'mountpoint' => (string) ($row['Mountpoint'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return list<array{id:string,name:string,driver:string,scope:string}> */
    public static function networks(Provider $provider): array
    {
        $rows = self::data($provider->listNetworks());
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['Id'] ?? '');
            $name = (string) ($row['Name'] ?? $id);
            if ($name === '') {
                continue;
            }
            $out[] = [
                'id' => $id !== '' ? $id : $name,
                'name' => $name,
                'driver' => (string) ($row['Driver'] ?? ''),
                'scope' => (string) ($row['Scope'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * @return array{images:list,volumes:list,networks:list,image_count:int,volume_count:int,network_count:int}
     */
    public static function inventory(ProviderRegistry $registry, string $instanceId, bool $refresh = false): array
    {
        $runtimeKey = ConfigLoader::runtimeKey('docker', $instanceId);
        $cacheKey = 'docker-assets:' . $runtimeKey;
        return ReadCache::remember($cacheKey, static function () use ($registry, $instanceId): array {
            $provider = self::provider($registry, $instanceId);
            $images = self::images($provider);
            $volumes = self::volumes($provider);
            $networks = self::networks($provider);
            return [
                'ok' => true,
                'images' => $images,
                'volumes' => $volumes,
                'networks' => $networks,
                'image_count' => count($images),
                'volume_count' => count($volumes),
                'network_count' => count($networks),
            ];
        }, $refresh);
    }

    /**
     * Portainer per-environment assets (same projection as Docker).
     * @return array{images:list,volumes:list,networks:list,image_count:int,volume_count:int,network_count:int}
     */
    public static function portainerInventory(
        ProviderRegistry $registry,
        string $instanceId,
        string $environment,
        bool $refresh = false
    ): array {
        if ($environment === '' || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $environment)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $runtimeKey = ConfigLoader::runtimeKey('portainer', $instanceId);
        $cacheKey = 'portainer-assets:' . $runtimeKey . ':' . $environment;
        return ReadCache::remember($cacheKey, static function () use ($registry, $instanceId, $environment): array {
            $provider = $registry->get('portainer', $instanceId) ?? throw new RuntimeException('provider_not_found');
            $images = self::imagesFromList(self::data($provider->listImages($environment)));
            $volumes = self::volumesFromList(self::data($provider->listVolumes($environment)));
            $networks = self::networksFromList(self::data($provider->listNetworks($environment)));
            return [
                'ok' => true,
                'images' => $images,
                'volumes' => $volumes,
                'networks' => $networks,
                'image_count' => count($images),
                'volume_count' => count($volumes),
                'network_count' => count($networks),
            ];
        }, $refresh);
    }

    /** @param mixed $rows @return list<array{id:string,name:string,tags:string,size:int|null,created:int|null}> */
    private static function imagesFromList(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['Id'] ?? '');
            $tags = [];
            foreach ($row['RepoTags'] ?? [] as $tag) {
                if (is_string($tag) && $tag !== '' && $tag !== '<none>:<none>') {
                    $tags[] = $tag;
                }
            }
            $out[] = [
                'id' => $id,
                'name' => $tags[0] ?? substr($id, 0, 19),
                'tags' => implode(', ', $tags) ?: '—',
                'size' => isset($row['Size']) && is_numeric($row['Size']) ? (int) $row['Size'] : null,
                'created' => isset($row['Created']) && is_numeric($row['Created']) ? (int) $row['Created'] : null,
            ];
        }
        return $out;
    }

    /** @param mixed $data @return list<array{id:string,name:string,driver:string,mountpoint:string}> */
    private static function volumesFromList(mixed $data): array
    {
        $rows = is_array($data) ? ($data['Volumes'] ?? $data) : [];
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                continue;
            }
            $out[] = [
                'id' => $name,
                'name' => $name,
                'driver' => (string) ($row['Driver'] ?? 'local'),
                'mountpoint' => (string) ($row['Mountpoint'] ?? ''),
            ];
        }
        return $out;
    }

    /** @param mixed $rows @return list<array{id:string,name:string,driver:string,scope:string}> */
    private static function networksFromList(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['Id'] ?? '');
            $name = (string) ($row['Name'] ?? $id);
            if ($name === '') {
                continue;
            }
            $out[] = [
                'id' => $id !== '' ? $id : $name,
                'name' => $name,
                'driver' => (string) ($row['Driver'] ?? ''),
                'scope' => (string) ($row['Scope'] ?? ''),
            ];
        }
        return $out;
    }
}
