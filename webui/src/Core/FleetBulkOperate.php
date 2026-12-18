<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/**
 * D2 fleet bulk operate: Start/Stop for Proxmox guests and Docker containers across instances.
 *
 * Flow (double confirm, like ProxmoxBulk): fresh probe + inventory read (review, draft token in
 * session) → commit with confirm checkbox + token. Only instances whose probe succeeded contribute
 * targets. Requires the `operate` permission, write mode and CSRF; every target is audited.
 */
final class FleetBulkOperate
{
    public const TYPES = ['proxmox', 'docker'];
    public const OPERATIONS = ['start', 'stop'];
    public const MAX_INSTANCES = 20;
    public const MAX_TARGETS = 50;
    public const DRAFT_TTL = 600;
    public const SESSION_KEY = 'fleet_operate_draft';

    /**
     * Row from FleetOverview::rows(): enabled, loaded, last probe OK and a supported type.
     * @param array<string,mixed> $row
     */
    public static function eligible(array $row): bool
    {
        return in_array($row['type'] ?? '', self::TYPES, true)
            && ($row['enabled'] ?? false) === true
            && ($row['live'] ?? false) === true
            && is_array($row['probe'] ?? null)
            && ($row['probe']['ok'] ?? false) === true;
    }

    /**
     * @param array<string,mixed> $document providers.json
     * @return list<string> validated, de-duplicated runtime keys
     */
    public static function normalizeKeys(mixed $raw, array $document): array
    {
        if (!is_array($raw)) {
            throw new RuntimeException('fleet_operate_invalid');
        }
        $keys = [];
        foreach ($raw as $key) {
            if (!is_string($key) || !str_contains($key, ':')) {
                throw new RuntimeException('fleet_operate_invalid');
            }
            $type = ConfigLoader::providerType($key);
            $entry = ProviderInstances::get($document, $type, ConfigLoader::instanceId($key));
            if (!in_array($type, self::TYPES, true) || $entry === null || ($entry['enabled'] ?? false) !== true) {
                throw new RuntimeException('fleet_operate_invalid');
            }
            $keys[$key] = $key;
        }
        if ($keys === [] || count($keys) > self::MAX_INSTANCES) {
            throw new RuntimeException('fleet_operate_invalid');
        }
        return array_values($keys);
    }

    /**
     * Pure projection of one instance inventory into operable targets for the requested operation.
     * @param list<array<string,mixed>> $rows proxmox guests or docker containers
     * @return list<array{runtime_key:string,type:string,id:string,name:string,node:string,kind:string,status:string}>
     */
    public static function project(string $runtimeKey, array $rows, string $operation): array
    {
        if (!in_array($operation, self::OPERATIONS, true)) {
            throw new RuntimeException('fleet_operate_invalid');
        }
        $type = ConfigLoader::providerType($runtimeKey);
        $targets = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            $name = is_string($row['name'] ?? null) && $row['name'] !== '' ? $row['name'] : $id;
            $status = is_string($row['status'] ?? null) ? $row['status'] : '';
            if ($type === 'proxmox') {
                $node = is_string($row['node'] ?? null) ? $row['node'] : '';
                $kind = is_string($row['type'] ?? null) ? $row['type'] : '';
                if (!ctype_digit($id) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $node)
                    || !in_array($kind, ['qemu', 'lxc'], true) || !empty($row['template'])) {
                    continue;
                }
                $applies = $operation === 'start' ? $status !== 'running' : $status === 'running';
            } elseif ($type === 'docker') {
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $id)) {
                    continue;
                }
                $node = '';
                $kind = '';
                $applies = $operation === 'start' ? $status === 'stopped' : in_array($status, ['running', 'paused'], true);
            } else {
                continue;
            }
            if ($applies) {
                $targets[] = [
                    'runtime_key' => $runtimeKey,
                    'type' => $type,
                    'id' => $id,
                    'name' => substr($name, 0, 128),
                    'node' => $node,
                    'kind' => $kind,
                    'status' => $status,
                ];
            }
        }
        return $targets;
    }

    /**
     * Review step: bulk probe first (fresh), then read inventory of healthy instances only.
     * @param array<string,mixed> $document
     * @return array{targets:list<array<string,mixed>>,skipped:list<string>,probe:array{ok:int,fail:int,skipped:int}}
     */
    public static function review(
        array $document,
        DatabaseManager $database,
        Inventory $inventory,
        Auth $auth,
        mixed $rawKeys,
        string $operation,
        string $revision
    ): array {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        if (!in_array($operation, self::OPERATIONS, true)) {
            throw new RuntimeException('fleet_operate_invalid');
        }
        $keys = self::normalizeKeys($rawKeys, $document);
        ReadCache::clear();
        $probe = FleetOverview::probe($document, $database, $keys, $revision);
        $targets = [];
        $skipped = [];
        foreach ($keys as $runtimeKey) {
            if (($probe['results'][$runtimeKey] ?? false) !== true) {
                $skipped[] = $runtimeKey;
                continue;
            }
            try {
                if (ConfigLoader::providerType($runtimeKey) === 'proxmox') {
                    $snapshot = $inventory->snapshot($runtimeKey, true);
                    if (($snapshot['ok'] ?? false) !== true) {
                        throw new RuntimeException('provider_error');
                    }
                    $rows = is_array($snapshot['guests'] ?? null) ? $snapshot['guests'] : [];
                } else {
                    $rows = $inventory->containers('', $runtimeKey);
                }
            } catch (\Throwable) {
                $skipped[] = $runtimeKey;
                continue;
            }
            foreach (self::project($runtimeKey, $rows, $operation) as $target) {
                $targets[] = $target;
            }
            if (count($targets) > self::MAX_TARGETS) {
                throw new RuntimeException('fleet_operate_limit');
            }
        }
        return [
            'targets' => $targets,
            'skipped' => $skipped,
            'probe' => ['ok' => $probe['ok'], 'fail' => $probe['fail'], 'skipped' => $probe['skipped']],
        ];
    }

    /**
     * @param array<string,mixed> $session usually $_SESSION
     * @param array{targets:list<array<string,mixed>>} $review
     * @return array<string,mixed>
     */
    public static function createDraft(array &$session, Auth $auth, string $operation, array $review, string $revision): array
    {
        $draft = [
            'token' => bin2hex(random_bytes(24)),
            'actor' => $auth->username(),
            'created' => time(),
            'revision' => $revision,
            'operation' => $operation,
            'targets' => $review['targets'],
            'credential' => (string) ($session['credential'] ?? ''),
        ];
        $session[self::SESSION_KEY] = $draft;
        return $draft;
    }

    /**
     * Validates and consumes (single use) the review draft.
     * @param array<string,mixed> $session
     * @return array<string,mixed>
     */
    public static function consumeDraft(array &$session, string $actor, string $token, string $revision): array
    {
        $draft = $session[self::SESSION_KEY] ?? null;
        if (!is_array($draft)
            || ($draft['actor'] ?? null) !== $actor
            || !hash_equals((string) ($draft['credential'] ?? ''), (string) ($session['credential'] ?? ''))
            || time() - (int) ($draft['created'] ?? 0) > self::DRAFT_TTL
            || !is_string($draft['token'] ?? null) || !hash_equals($draft['token'], $token)
            || ($draft['revision'] ?? null) !== $revision
            || !is_array($draft['targets'] ?? null) || $draft['targets'] === []
            || !in_array($draft['operation'] ?? '', self::OPERATIONS, true)) {
            throw new RuntimeException('draft_expired');
        }
        unset($session[self::SESSION_KEY]);
        return $draft;
    }

    /**
     * Commit step: re-checks the live state per target, then starts/stops. Audits every target.
     * @param array<string,mixed> $draft from consumeDraft()
     * @return list<array{runtime_key:string,id:string,name:string,node:string,state:string}>
     */
    public static function commit(
        array $draft,
        ProviderRegistry $registry,
        Inventory $inventory,
        DatabaseManager $database,
        Auth $auth
    ): array {
        $operation = (string) $draft['operation'];
        ReadCache::clear();
        $containers = [];
        $results = [];
        foreach ($draft['targets'] as $target) {
            $state = 'failed';
            $runtimeKey = (string) $target['runtime_key'];
            try {
                $provider = $registry->get((string) $target['type'], ConfigLoader::instanceId($runtimeKey))
                    ?? throw new RuntimeException('provider_not_found');
                if ($target['type'] === 'proxmox') {
                    $guest = ['id' => $target['id'], 'node' => $target['node'], 'type' => $target['kind']];
                    $current = Inventory::data($provider->request('GET', ProxmoxManagement::path($guest) . '/status/current'), true);
                    if (($current['status'] ?? '') !== ($operation === 'start' ? 'stopped' : 'running')) {
                        $state = 'skipped';
                    } else {
                        $reply = $provider->request('POST', ProxmoxManagement::path($guest) . '/status/' . $operation)->jsonSerialize();
                        $state = ($reply['success'] ?? false) ? 'accepted' : 'failed';
                    }
                } else {
                    $containers[$runtimeKey] ??= $inventory->containers('', $runtimeKey);
                    $status = '';
                    foreach ($containers[$runtimeKey] as $row) {
                        if (($row['id'] ?? null) === $target['id']) {
                            $status = (string) ($row['status'] ?? '');
                            break;
                        }
                    }
                    $applies = $operation === 'start' ? $status === 'stopped' : in_array($status, ['running', 'paused'], true);
                    if (!$applies) {
                        $state = 'skipped';
                    } else {
                        $method = $operation === 'start' ? 'startContainer' : 'stopContainer';
                        $reply = $provider->{$method}((string) $target['id'])->jsonSerialize();
                        $state = ($reply['success'] ?? false) ? 'accepted' : 'failed';
                    }
                }
            } catch (\Throwable) {
                $state = 'failed';
            }
            $label = (string) $target['name'];
            $database->record(
                $auth->username(),
                $runtimeKey,
                'fleet_bulk_' . $operation,
                $label !== '' ? $label : (string) $target['id'],
                $state === 'accepted'
            );
            $results[] = [
                'runtime_key' => $runtimeKey,
                'id' => (string) $target['id'],
                'name' => $label,
                'node' => (string) $target['node'],
                'state' => $state,
            ];
        }
        $accepted = count(array_filter($results, static fn (array $r): bool => $r['state'] === 'accepted'));
        $database->record(
            $auth->username(),
            '',
            'fleet_bulk_operate',
            $operation . ':' . $accepted . '/' . count($results),
            $accepted === count($results)
        );
        ReadCache::clear();
        return $results;
    }
}
