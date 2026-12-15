<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\ProviderSetup;

use RuntimeException;

/** Machine-readable install/bind guides for each provider (no secrets). */
final class ProviderSetupCatalog
{
    private const OS = ['debian', 'ubuntu', 'rhel', 'windows', 'unix', 'any'];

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
        $entry['os_install'] = ($entry['os_install'] ?? true) === true;
        $entry['summary_key'] = is_string($entry['summary_key'] ?? null) ? $entry['summary_key'] : 'summary_' . $id;
        $entry['links'] = array_values(array_filter($entry['links'] ?? [], static fn ($row) => is_array($row) && is_string($row['anchor'] ?? null)));
        $variants = [];
        foreach ($entry['variants'] ?? [] as $raw) {
            if (is_array($raw)) {
                $variants[] = self::normalizeVariant($raw);
            }
        }
        if ($variants === []) {
            throw new RuntimeException('provider_not_found');
        }
        $entry['variants'] = $variants;
        // Legacy summary lists (catalog cards / older contracts): first variant + top-level notes.
        $first = $variants[0];
        $entry['prerequisites'] = array_values(array_filter($entry['prerequisites'] ?? [], 'is_string'));
        if ($entry['prerequisites'] === []) {
            $entry['prerequisites'] = array_map(static fn (array $sw): string => $sw['name_key'], $first['software']);
        }
        $entry['ports'] = array_values(array_unique(array_merge(
            array_values(array_filter($entry['ports'] ?? [], 'is_string')),
            $first['ports']
        )));
        $entry['packages'] = array_values(array_filter($entry['packages'] ?? [], 'is_string'));
        if ($entry['packages'] === []) {
            $entry['packages'] = array_map(static fn (array $sw): string => $sw['name_key'], $first['software']);
        }
        $entry['config_steps'] = array_values(array_filter($entry['config_steps'] ?? [], 'is_string'));
        if ($entry['config_steps'] === []) {
            $entry['config_steps'] = array_map(static fn (array $step): string => $step['title_key'], $first['steps']);
        }
        $entry['smf_auth_fields'] = array_values(array_unique(array_merge(
            array_values(array_filter($entry['smf_auth_fields'] ?? [], 'is_string')),
            $first['smf_auth_fields']
        )));
        $entry['notes'] = array_values(array_filter($entry['notes'] ?? [], 'is_string'));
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

    public static function variant(array $entry, string $variantId): ?array
    {
        foreach ($entry['variants'] as $variant) {
            if ($variant['id'] === $variantId) {
                return $variant;
            }
        }
        return null;
    }

    /** @return list<string> translation keys referenced by catalog content */
    public static function translationKeys(array $entry): array
    {
        $keys = [$entry['summary_key']];
        foreach ($entry['notes'] as $note) {
            $keys[] = $note;
        }
        foreach ($entry['variants'] as $variant) {
            foreach (['label_key', 'description_key', 'purpose_key', 'smf_hint_key'] as $field) {
                if (($variant[$field] ?? '') !== '') {
                    $keys[] = $variant[$field];
                }
            }
            foreach ($variant['notes'] as $note) {
                $keys[] = $note;
            }
            foreach ($variant['software'] as $sw) {
                $keys[] = $sw['name_key'];
                $keys[] = $sw['role_key'];
            }
            foreach ($variant['commands'] as $cmd) {
                $keys[] = $cmd['title_key'];
            }
            foreach ($variant['steps'] as $step) {
                $keys[] = $step['title_key'];
                $keys[] = $step['body_key'];
                foreach ($step['commands'] as $cmd) {
                    $keys[] = $cmd['title_key'];
                }
            }
        }
        return array_values(array_unique(array_filter($keys, 'is_string')));
    }

    private static function normalizeVariant(array $raw): array
    {
        $id = $raw['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $id)) {
            throw new RuntimeException('provider_not_found');
        }
        $label = $raw['label_key'] ?? '';
        $description = $raw['description_key'] ?? '';
        $purpose = $raw['purpose_key'] ?? '';
        if (!is_string($label) || $label === '' || !is_string($description) || $description === '' || !is_string($purpose) || $purpose === '') {
            throw new RuntimeException('provider_not_found');
        }
        return [
            'id' => $id,
            'label_key' => $label,
            'description_key' => $description,
            'purpose_key' => $purpose,
            'software' => self::normalizeSoftware($raw['software'] ?? []),
            'commands' => self::normalizeCommands($raw['commands'] ?? []),
            'steps' => self::normalizeSteps($raw['steps'] ?? []),
            'ports' => array_values(array_filter($raw['ports'] ?? [], 'is_string')),
            'smf_auth_fields' => array_values(array_filter($raw['smf_auth_fields'] ?? [], 'is_string')),
            'smf_hint_key' => is_string($raw['smf_hint_key'] ?? null) ? $raw['smf_hint_key'] : '',
            'notes' => array_values(array_filter($raw['notes'] ?? [], 'is_string')),
        ];
    }

    /** @param mixed $rows */
    private static function normalizeSoftware(mixed $rows): array
    {
        $out = [];
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['name_key'] ?? null) || $row['name_key'] === '') {
                continue;
            }
            $systems = array_values(array_filter($row['systems'] ?? [], static fn ($os) => is_string($os) && in_array($os, self::OS, true)));
            $out[] = [
                'name_key' => $row['name_key'],
                'role_key' => is_string($row['role_key'] ?? null) && $row['role_key'] !== '' ? $row['role_key'] : 'sw_role_required',
                'systems' => $systems !== [] ? $systems : ['any'],
            ];
        }
        return $out;
    }

    /** @param mixed $rows */
    private static function normalizeCommands(mixed $rows): array
    {
        $out = [];
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['shell'] ?? null) || trim($row['shell']) === '') {
                continue;
            }
            $os = $row['os'] ?? 'any';
            if (!is_string($os) || !in_array($os, self::OS, true)) {
                continue;
            }
            $out[] = [
                'os' => $os,
                'title_key' => is_string($row['title_key'] ?? null) && $row['title_key'] !== '' ? $row['title_key'] : 'cmd_title_run',
                'shell' => mb_substr(trim(str_replace("\r\n", "\n", $row['shell'])), 0, 4000),
            ];
        }
        return $out;
    }

    /** @param mixed $rows */
    private static function normalizeSteps(mixed $rows): array
    {
        $out = [];
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['title_key'] ?? null) || $row['title_key'] === ''
                || !is_string($row['body_key'] ?? null) || $row['body_key'] === '') {
                continue;
            }
            $out[] = [
                'title_key' => $row['title_key'],
                'body_key' => $row['body_key'],
                'commands' => self::normalizeCommands($row['commands'] ?? []),
            ];
        }
        return $out;
    }
}
