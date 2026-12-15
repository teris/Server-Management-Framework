<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** Helpers for multi-instance providers.json documents. */
final class ProviderInstances
{
    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public static function normalizeDocument(array $document): array
    {
        return ConfigLoader::normalize($document);
    }

    /**
     * Flatten all instances for UI cards.
     * @param array<string, mixed> $document
     * @return list<array{type:string,instance:string,runtime_key:string,entry:array<string,mixed>,display_name:string}>
     */
    public static function list(array $document): array
    {
        $document = self::normalizeDocument($document);
        $rows = [];
        foreach ($document['providers'] as $type => $wrapper) {
            if (!is_string($type) || !isset(ProviderRegistry::CLASSES[$type]) || !is_array($wrapper['instances'] ?? null)) {
                continue;
            }
            foreach ($wrapper['instances'] as $instanceId => $entry) {
                if (!is_string($instanceId) || !is_array($entry)) {
                    continue;
                }
                $rows[] = [
                    'type' => $type,
                    'instance' => $instanceId,
                    'runtime_key' => ConfigLoader::runtimeKey($type, $instanceId),
                    'entry' => $entry,
                    'display_name' => is_string($entry['display_name'] ?? null) && $entry['display_name'] !== ''
                        ? $entry['display_name']
                        : ConfigLoader::defaultDisplayName($type),
                ];
            }
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>|null
     */
    public static function get(array $document, string $type, string $instance): ?array
    {
        $document = self::normalizeDocument($document);
        $entry = $document['providers'][$type]['instances'][$instance] ?? null;
        return is_array($entry) ? $entry : null;
    }

    /**
     * @param array<string, mixed> $document
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public static function put(array $document, string $type, string $instance, array $entry): array
    {
        $document = self::normalizeDocument($document);
        if (!isset($document['providers'][$type]) || !is_array($document['providers'][$type])) {
            $document['providers'][$type] = ['instances' => []];
        }
        if (!isset($document['providers'][$type]['instances']) || !is_array($document['providers'][$type]['instances'])) {
            $document['providers'][$type] = ['instances' => []];
        }
        if (!isset($entry['display_name']) || !is_string($entry['display_name']) || $entry['display_name'] === '') {
            $entry['display_name'] = ConfigLoader::defaultDisplayName($type);
        }
        $document['providers'][$type]['instances'][$instance] = $entry;
        return $document;
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public static function remove(array $document, string $type, string $instance): array
    {
        $document = self::normalizeDocument($document);
        unset($document['providers'][$type]['instances'][$instance]);
        if (($document['providers'][$type]['instances'] ?? null) === []) {
            unset($document['providers'][$type]);
        }
        return $document;
    }

    /** @param array<string, mixed> $document */
    public static function suggestSlug(array $document, string $type, string $base = 'instance'): string
    {
        $document = self::normalizeDocument($document);
        $base = strtolower($base);
        $base = preg_replace('/[^a-z0-9-]+/', '-', $base) ?? 'instance';
        $base = trim($base, '-');
        if ($base === '' || !ConfigLoader::isInstanceId($base)) {
            $base = 'instance';
        }
        if (!isset($document['providers'][$type]['instances'][$base])) {
            return $base;
        }
        for ($i = 2; $i < 100; $i++) {
            $candidate = substr($base, 0, 28) . '-' . $i;
            if (ConfigLoader::isInstanceId($candidate) && !isset($document['providers'][$type]['instances'][$candidate])) {
                return $candidate;
            }
        }
        return 'i' . bin2hex(random_bytes(4));
    }

    /**
     * Unwrap example default instance for field templates.
     * @param array<string, mixed> $exampleProviders
     * @return array<string, mixed>
     */
    public static function exampleEntry(string $type, array $exampleProviders): array
    {
        $raw = $exampleProviders[$type] ?? [];
        if (!is_array($raw)) {
            return ConfigManager::resetEntry(null);
        }
        if (isset($raw['instances']) && is_array($raw['instances'])) {
            $first = $raw['instances']['default'] ?? reset($raw['instances']);
            return is_array($first) ? $first : ConfigManager::resetEntry(null);
        }
        return $raw;
    }

    /** Active instance for a module route: query, else default, else first enabled. */
    public static function resolveActive(string $type, ProviderRegistry $registry, ?string $requested): ?string
    {
        if (is_string($requested) && $requested !== '' && $registry->get($type, $requested) !== null) {
            return $requested;
        }
        if ($registry->get($type, 'default') !== null) {
            return 'default';
        }
        foreach ($registry->byType($type) as $runtimeKey => $_) {
            return ConfigLoader::instanceId($runtimeKey);
        }
        return null;
    }
}
