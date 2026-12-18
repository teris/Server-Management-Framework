<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

/**
 * Cross-instance fleet table (N6). Read-only compare + safe bulk probe.
 * Tags: providers.json entry.tags and/or WebUI setting instance_tags.
 */
final class FleetOverview
{
    public const TAG_SETTING = 'instance_tags';

    /**
     * @return list<string>
     */
    public static function normalizeTags(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $tags = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $tag = strtolower(trim($item));
            if ($tag === '' || !preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $tag)) {
                continue;
            }
            $tags[$tag] = $tag;
        }
        $list = array_values($tags);
        sort($list);
        return $list;
    }

    /** @return array<string, list<string>> */
    public static function storedTags(DatabaseManager $database): array
    {
        $map = $database->setting(self::TAG_SETTING, []);
        if (!is_array($map)) {
            return [];
        }
        $out = [];
        foreach ($map as $runtimeKey => $tags) {
            if (!is_string($runtimeKey) || $runtimeKey === '') {
                continue;
            }
            $normalized = self::normalizeTags($tags);
            if ($normalized !== []) {
                $out[$runtimeKey] = $normalized;
            }
        }
        return $out;
    }

    /**
     * @param list<string> $tags
     * @return array<string, list<string>>
     */
    public static function saveTags(DatabaseManager $database, string $runtimeKey, array $tags): array
    {
        $map = self::storedTags($database);
        $normalized = self::normalizeTags($tags);
        if ($normalized === []) {
            unset($map[$runtimeKey]);
        } else {
            $map[$runtimeKey] = $normalized;
        }
        ksort($map);
        $database->saveSetting(self::TAG_SETTING, $map);
        return $map;
    }

    /**
     * @param array<string, mixed> $document providers.json
     * @return list<array<string, mixed>>
     */
    public static function rows(
        array $document,
        DatabaseManager $database,
        ProviderRegistry $registry,
        ?string $typeFilter = null,
        ?string $tagFilter = null
    ): array {
        $stored = self::storedTags($database);
        $rows = [];
        foreach (ProviderInstances::list($document) as $card) {
            if ($typeFilter !== null && $typeFilter !== '' && $card['type'] !== $typeFilter) {
                continue;
            }
            $runtimeKey = $card['runtime_key'];
            $entryTags = self::normalizeTags($card['entry']['tags'] ?? []);
            $uiTags = $stored[$runtimeKey] ?? [];
            $tags = self::normalizeTags(array_merge($entryTags, $uiTags));
            if ($tagFilter !== null && $tagFilter !== '' && !in_array($tagFilter, $tags, true)) {
                continue;
            }
            $enabled = ($card['entry']['enabled'] ?? false) === true;
            $check = $database->setting('connection-check:' . $runtimeKey, null);
            $probe = is_array($check) ? [
                'ok' => ($check['ok'] ?? false) === true,
                'status' => (int) ($check['status'] ?? 0),
                'duration_ms' => (float) ($check['duration_ms'] ?? 0),
                'checked_at' => is_int($check['checked_at'] ?? null) ? (int) $check['checked_at'] : null,
                'error' => is_string($check['error'] ?? null) ? $check['error'] : null,
            ] : null;
            $live = $enabled && $registry->get($card['type'], $card['instance']) !== null;
            $rows[] = [
                'type' => $card['type'],
                'instance' => $card['instance'],
                'runtime_key' => $runtimeKey,
                'display_name' => $card['display_name'],
                'enabled' => $enabled,
                'live' => $live,
                'tags' => $tags,
                'probe' => $probe,
                'module_url' => View::url($card['type'], ['instance' => $card['instance']]),
                'card_key' => InstanceContext::cardKeyFor($runtimeKey, $registry),
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            $byType = strcasecmp($a['type'], $b['type']);
            return $byType !== 0 ? $byType : strcasecmp($a['display_name'], $b['display_name']);
        });
        return $rows;
    }

    /**
     * Safe bulk: connection probe only (no provider mutations).
     * @param list<string> $runtimeKeys
     * @return array{ok:int,fail:int,skipped:int,results:array<string,bool>}
     */
    public static function bulkProbe(
        array $document,
        DatabaseManager $database,
        Auth $auth,
        array $runtimeKeys,
        string $revision
    ): array {
        ActionPolicy::write($auth);
        $summary = self::probe($document, $database, $runtimeKeys, $revision);
        $database->record(
            $auth->username(),
            '',
            'fleet_bulk_probe',
            (string) $summary['ok'],
            $summary['fail'] === 0
        );
        return $summary;
    }

    /**
     * Read-only connection probe (no policy check, no audit row): shared by bulkProbe and the
     * D2 bulk-operate review step, which must read fresh health before offering Start/Stop.
     * @param list<string> $runtimeKeys
     * @return array{ok:int,fail:int,skipped:int,results:array<string,bool>}
     */
    public static function probe(
        array $document,
        DatabaseManager $database,
        array $runtimeKeys,
        string $revision
    ): array {
        $wanted = [];
        foreach ($runtimeKeys as $key) {
            if (is_string($key) && $key !== '' && str_contains($key, ':')) {
                $wanted[$key] = true;
            }
        }
        $summary = ['ok' => 0, 'fail' => 0, 'skipped' => 0, 'results' => []];
        foreach (ProviderInstances::list($document) as $card) {
            if (!isset($wanted[$card['runtime_key']])) {
                continue;
            }
            if (($card['entry']['enabled'] ?? false) !== true) {
                $summary['skipped']++;
                continue;
            }
            $start = hrtime(true);
            try {
                $check = ProviderHealth::check(
                    $card['runtime_key'],
                    new ProviderRegistry(['providers' => [$card['type'] => [
                        'instances' => [$card['instance'] => $card['entry']],
                    ]]])
                );
            } catch (\Throwable) {
                $check = [
                    'ok' => false,
                    'status' => 0,
                    'duration_ms' => (hrtime(true) - $start) / 1_000_000,
                    'error' => 'provider_error',
                ];
            }
            Connections::rememberCheck($database, $card['runtime_key'], $check, $revision);
            $ok = ($check['ok'] ?? false) === true;
            $summary['results'][$card['runtime_key']] = $ok;
            if ($ok) {
                $summary['ok']++;
            } else {
                $summary['fail']++;
            }
        }
        return $summary;
    }

    /** @return list<string> */
    public static function allTags(array $document, DatabaseManager $database): array
    {
        $tags = [];
        $stored = self::storedTags($database);
        foreach (ProviderInstances::list($document) as $card) {
            foreach (self::normalizeTags($card['entry']['tags'] ?? []) as $tag) {
                $tags[$tag] = $tag;
            }
            foreach ($stored[$card['runtime_key']] ?? [] as $tag) {
                $tags[$tag] = $tag;
            }
        }
        $list = array_values($tags);
        sort($list);
        return $list;
    }
}
