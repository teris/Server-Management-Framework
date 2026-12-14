<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\ProviderSetup;

use RuntimeException;

/** Machine-readable install/bind guides for each provider (no secrets). */
final class ProviderSetupCatalog
{
    public static function directory(): string
    {
        return __DIR__ . '/catalog';
    }

    /** @return list<string> */
    public static function ids(): array
    {
        $ids = [];
        foreach (glob(self::directory() . '/*.json') ?: [] as $file) {
            $ids[] = basename($file, '.json');
        }
        sort($ids);
        return $ids;
    }

    public static function get(string $id): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $id)) {
            throw new RuntimeException('provider_not_found');
        }
        $path = self::directory() . '/' . $id . '.json';
        if (!is_file($path)) {
            throw new RuntimeException('provider_not_found');
        }
        $entry = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($entry) || ($entry['id'] ?? null) !== $id) {
            throw new RuntimeException('provider_not_found');
        }
        $automation = is_array($entry['automation'] ?? null) ? $entry['automation'] : [];
        $entry['automation'] = [
            'supported' => ($automation['supported'] ?? false) === true,
            'requires' => array_values(array_filter($automation['requires'] ?? [], 'is_string')),
            'modes' => array_values(array_filter($automation['modes'] ?? [], static fn ($m) => in_array($m, ['lxc', 'vm'], true))),
            'defaults' => is_array($automation['defaults'] ?? null) ? $automation['defaults'] : [],
        ];
        foreach (['prerequisites', 'ports', 'packages', 'config_steps', 'smf_auth_fields', 'notes'] as $list) {
            $entry[$list] = array_values(array_filter($entry[$list] ?? [], 'is_string'));
        }
        $entry['os_install'] = ($entry['os_install'] ?? true) === true;
        $entry['links'] = array_values(array_filter($entry['links'] ?? [], static fn ($row) => is_array($row) && is_string($row['anchor'] ?? null)));
        return $entry;
    }

    /** @return list<array> */
    public static function all(): array
    {
        return array_map(self::get(...), self::ids());
    }

    public static function automationAvailable(array $entry, array $activeProviders): bool
    {
        if (($entry['automation']['supported'] ?? false) !== true) {
            return false;
        }
        foreach ($entry['automation']['requires'] as $required) {
            if (!isset($activeProviders[$required])) {
                return false;
            }
        }
        return $entry['automation']['modes'] !== [];
    }
}
