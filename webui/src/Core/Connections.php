<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

final class Connections
{
    public const HISTORY_LIMIT = 10;

    public static function rememberCheck(DatabaseManager $database, string $id, array $check, string $revision): void
    {
        $row = [
            'revision' => $revision,
            'checked_at' => time(),
            'ok' => ($check['ok'] ?? false) === true,
            'status' => (int) ($check['status'] ?? 0),
            'duration_ms' => (float) ($check['duration_ms'] ?? 0),
            'error' => in_array($check['error'] ?? null, [
                'overview_auth_failed',
                'overview_forbidden',
                'provider_error',
                'wizard_letsencrypt_certbot_missing',
                'wizard_letsencrypt_certbot_failed',
                'wizard_letsencrypt_local_certbot_missing',
                'wizard_docker_unreachable',
                'wizard_docker_ssh_curl_missing',
                'wizard_docker_ssh_api_failed',
                'pve_ssh_auth_failed',
                'pve_ssh_host_key_mismatch',
                'pve_ssh_timeout',
                'pve_ssh_probe_failed',
                'pve_ssh_failed',
                'pve_ssh_invalid',
            ], true) ? $check['error'] : null,
        ];
        $database->saveSetting('connection-check:' . $id, $row);
        $history = $database->setting('connection-history:' . $id, []);
        if (!is_array($history) || !array_is_list($history)) {
            $history = [];
        }
        $history[] = $row;
        $database->saveSetting('connection-history:' . $id, array_values(array_slice($history, -self::HISTORY_LIMIT)));
        ProviderSla::recordProbe($database, $id, $row['ok'] === true, $row['duration_ms']);
        // N10: failed probes feed the notification center (deduped hourly).
        if ($row['ok'] !== true) {
            try {
                $dedupeKey = 'notification_health_dedupe:' . $id;
                $previous = $database->setting($dedupeKey, null);
                $now = time();
                if (!is_array($previous) || !is_int($previous['at'] ?? null) || $now - (int) $previous['at'] >= 3600) {
                    EventBus::emit($database, 'provider.health', 'system', $id, $id, [
                        'ok' => false,
                        'status' => $row['status'],
                        'error' => $row['error'],
                        'url' => '?route=connections',
                    ]);
                    $database->saveSetting($dedupeKey, ['at' => $now]);
                }
            } catch (\Throwable) {
                // Event/notification tables may be missing mid-migration.
            }
        }
    }

    public static function clearHealth(DatabaseManager $database, string $id): void
    {
        $database->deleteSetting('connection-check:' . $id);
        $database->deleteSetting('connection-history:' . $id);
    }

    /** @param array<string, mixed> $document */
    private static function persistProviders(ConfigManager $config, array $document, string $revision): void
    {
        $document = ProviderInstances::normalizeDocument($document);
        foreach ($document['providers'] as &$wrapper) {
            if (!is_array($wrapper['instances'] ?? null)) {
                continue;
            }
            foreach ($wrapper['instances'] as &$entry) {
                $entry['auth'] = (object) ($entry['auth'] ?? []);
            }
            unset($entry);
        }
        unset($wrapper);
        $config->save(json_encode($document, JSON_THROW_ON_ERROR), $revision);
    }

    /** @return list<array<string,mixed>> */
    public static function history(DatabaseManager $database, string $id): array
    {
        return self::historyFromRows($database->setting('connection-history:' . $id, []));
    }

    /**
     * Missing non-secret setup fields vs providers.example defaults.
     * @return list<string> translation-friendly field keys
     */
    public static function missingFields(string $id, array $entry, array $example): array
    {
        $missing = [];
        $auth = is_array($entry['auth'] ?? null) ? $entry['auth'] : [];
        foreach (array_keys(is_array($example['auth'] ?? null) ? $example['auth'] : []) as $key) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $value = $auth[$key] ?? null;
            if (!is_string($value) || $value === '') {
                $missing[] = 'auth_' . $key;
            }
        }
        // display_name is always synced to the instance id on save; not a separate checklist field.
        if ($id === 'docker') {
            $protocol = (string) ($entry['protocol'] ?? '');
            $endpoint = is_string($entry['endpoint'] ?? null) ? $entry['endpoint'] : '';
            $socket = is_string($entry['socket'] ?? null) ? $entry['socket'] : '';
            if ($protocol === 'ssh') {
                foreach (['host', 'username', 'fingerprint'] as $field) {
                    if (!is_string($entry['auth'][$field] ?? null) || $entry['auth'][$field] === '') {
                        $missing[] = 'auth_' . $field;
                    }
                }
                if (($entry['auth']['password'] ?? '') === '' && ($entry['auth']['private_key'] ?? '') === '') {
                    $missing[] = 'auth_password';
                }
                if ($socket === '') {
                    $missing[] = 'socket';
                }
            } elseif ($protocol === 'tcp') {
                if ($endpoint === '') {
                    $missing[] = 'endpoint';
                }
            } elseif ($endpoint === '' && $socket === '') {
                $missing[] = 'socket';
            }
        } elseif ($id === 'letsencrypt' && in_array($entry['protocol'] ?? '', ['certbot', 'ssh'], true)) {
            foreach (['config_dir', 'archive_dir'] as $field) {
                if (!is_string($entry[$field] ?? null) || $entry[$field] === '') {
                    $missing[] = $field;
                }
            }
            if (($entry['protocol'] ?? '') === 'ssh') {
                foreach (['host', 'username', 'fingerprint'] as $field) {
                    if (!is_string($entry['auth'][$field] ?? null) || $entry['auth'][$field] === '') {
                        $missing[] = 'auth_' . $field;
                    }
                }
                if (($entry['auth']['password'] ?? '') === '' && ($entry['auth']['private_key'] ?? '') === '') {
                    $missing[] = 'auth_password';
                }
            }
        } elseif (!in_array($id, ['docker'], true)) {
            if (!is_string($entry['endpoint'] ?? null) || $entry['endpoint'] === '') {
                $missing[] = 'endpoint';
            }
        }
        return array_values(array_unique($missing));
    }

    public static function show(ConfigManager $config, array $catalog, array $providers, Auth $auth, DatabaseManager $database, bool $submitted): void
    {
        if ($auth->role() !== 'admin') {
            throw new RuntimeException('action_forbidden');
        }
        $source = $config->contents();
        $document = ProviderInstances::normalizeDocument(json_decode($source, true, flags: JSON_THROW_ON_ERROR));
        $revision = hash('sha256', $source);
        $error = null;
        $bulkSummary = null;
        $examples = json_decode((string) file_get_contents($config->examplePath()), true, flags: JSON_THROW_ON_ERROR);
        $exampleProviders = is_array($examples['providers'] ?? null) ? $examples['providers'] : [];
        $cards = ProviderInstances::list($document);

        if ($submitted) {
            try {
                $action = View::text('action');
                if (!hash_equals($revision, View::text('revision'))) {
                    throw new RuntimeException('configuration_changed');
                }
                if ($action === 'bulk_test') {
                    ActionPolicy::write($auth);
                    $bulkSummary = ['ok' => 0, 'fail' => 0, 'skipped' => 0, 'results' => []];
                    foreach ($cards as $card) {
                        $settings = $card['entry'];
                        $runtimeKey = $card['runtime_key'];
                        if (($settings['enabled'] ?? false) !== true) {
                            $bulkSummary['skipped']++;
                            continue;
                        }
                        $start = hrtime(true);
                        try {
                            $check = ProviderProbe::check(
                                $runtimeKey,
                                new ProviderRegistry(['providers' => [$card['type'] => [
                                    'instances' => [$card['instance'] => $settings],
                                ]]])
                            );
                        } catch (\Throwable) {
                            $check = ['ok' => false, 'status' => 0, 'duration_ms' => (hrtime(true) - $start) / 1000000, 'error' => 'provider_error'];
                        }
                        self::rememberCheck($database, $runtimeKey, $check, $revision);
                        $bulkSummary['results'][$runtimeKey] = $check['ok'] === true;
                        if ($check['ok'] === true) {
                            $bulkSummary['ok']++;
                        } else {
                            $bulkSummary['fail']++;
                        }
                    }
                    $database->record($auth->username(), '', 'connection_bulk_test', (string) $bulkSummary['ok'], $bulkSummary['fail'] === 0);
                } elseif ($action === 'bulk_disable') {
                    ActionPolicy::write($auth);
                    $changed = 0;
                    foreach ($cards as $card) {
                        if (($document['providers'][$card['type']]['instances'][$card['instance']]['enabled'] ?? false) === true) {
                            $document['providers'][$card['type']]['instances'][$card['instance']]['enabled'] = false;
                            $changed++;
                        }
                    }
                    self::persistProviders($config, $document, View::text('revision'));
                    $database->record($auth->username(), '', 'connection_bulk_disable', (string) $changed, true);
                    ReadCache::clear();
                    unset($_SESSION['connection_draft'], $_SESSION['inventory']);
                    $bulkSummary = ['ok' => $changed, 'fail' => 0, 'skipped' => count($cards) - $changed];
                    header('Location: ?route=connections', true, 303);
                    return;
                } elseif ($action === 'bulk_reset') {
                    ActionPolicy::write($auth);
                    $changed = 0;
                    foreach ($catalog as $type => $_) {
                        $example = ProviderInstances::exampleEntry($type, $exampleProviders);
                        $document = ProviderInstances::put($document, $type, 'default', ConfigManager::resetEntry($example));
                        self::clearHealth($database, ConfigLoader::runtimeKey($type, 'default'));
                        $changed++;
                    }
                    // Drop extra instances on bulk reset.
                    foreach (ProviderInstances::list($document) as $card) {
                        if ($card['instance'] === 'default') {
                            continue;
                        }
                        $document = ProviderInstances::remove($document, $card['type'], $card['instance']);
                        self::clearHealth($database, $card['runtime_key']);
                    }
                    self::persistProviders($config, $document, View::text('revision'));
                    $database->record($auth->username(), '', 'connection_bulk_reset', (string) $changed, true);
                    ReadCache::clear();
                    unset($_SESSION['connection_draft'], $_SESSION['inventory']);
                    $bulkSummary = ['ok' => $changed, 'fail' => 0, 'skipped' => 0];
                    header('Location: ?route=connections', true, 303);
                    return;
                } else {
                    $type = View::text('provider');
                    $instance = View::text('instance');
                    if ($instance === '') {
                        $instance = 'default';
                    }
                    if (!isset($catalog[$type]) || !ConfigLoader::isInstanceId($instance)) {
                        throw new RuntimeException('provider_not_found');
                    }
                    $runtimeKey = ConfigLoader::runtimeKey($type, $instance);
                    if ($action === 'add_instance') {
                        ActionPolicy::write($auth);
                        $slug = ProviderInstances::suggestSlug($document, $type, View::text('instance_base') !== '' ? View::text('instance_base') : $type);
                        $example = ProviderInstances::exampleEntry($type, $exampleProviders);
                        $entry = ConfigManager::resetEntry($example);
                        $entry['display_name'] = $slug;
                        $entry['enabled'] = false;
                        $_SESSION['connection_draft'] = [
                            'provider' => $type,
                            'instance' => $slug,
                            'create' => true,
                            'entry' => $entry,
                            'created' => time(),
                            'checked' => false,
                            'revision' => $revision,
                            'token' => bin2hex(random_bytes(24)),
                            'duplicate' => false,
                        ];
                        header('Location: ' . View::url('setup', ['provider' => $type, 'instance' => $slug, 'create' => '1']), true, 303);
                        return;
                    }
                    if ($action === 'duplicate') {
                        $entry = ProviderInstances::get($document, $type, $instance);
                        if ($entry === null) {
                            throw new RuntimeException('provider_not_found');
                        }
                        ActionPolicy::write($auth);
                        $slug = ProviderInstances::suggestSlug($document, $type, $instance);
                        $dup = ConfigManager::duplicateEntry($entry);
                        $dup['display_name'] = $slug;
                        $_SESSION['connection_draft'] = [
                            'provider' => $type,
                            'instance' => $slug,
                            'create' => true,
                            'entry' => $dup,
                            'created' => time(),
                            'checked' => false,
                            'revision' => $revision,
                            'token' => bin2hex(random_bytes(24)),
                            'duplicate' => true,
                        ];
                        header('Location: ' . View::url('setup', ['provider' => $type, 'instance' => $slug, 'create' => '1']), true, 303);
                        return;
                    }
                    if ($action === 'toggle') {
                        $entry = ProviderInstances::get($document, $type, $instance);
                        if ($entry === null) {
                            throw new RuntimeException('provider_not_found');
                        }
                        ActionPolicy::write($auth);
                        $entry['enabled'] = View::text('enabled') === '1';
                        $document = ProviderInstances::put($document, $type, $instance, $entry);
                        self::persistProviders($config, $document, View::text('revision'));
                        $database->record($auth->username(), $runtimeKey, 'provider_saved', $runtimeKey, true);
                        ReadCache::clear();
                        header('Location: ?route=connections', true, 303);
                        return;
                    }
                    if ($action === 'reset') {
                        ActionPolicy::write($auth);
                        $example = ProviderInstances::exampleEntry($type, $exampleProviders);
                        $document = ProviderInstances::put($document, $type, $instance, ConfigManager::resetEntry($example));
                        self::clearHealth($database, $runtimeKey);
                        self::persistProviders($config, $document, View::text('revision'));
                        $database->record($auth->username(), $runtimeKey, 'connection_reset', $runtimeKey, true);
                        ReadCache::clear();
                        if (($_SESSION['connection_draft']['provider'] ?? null) === $type
                            && (($_SESSION['connection_draft']['instance'] ?? 'default') === $instance)) {
                            unset($_SESSION['connection_draft']);
                        }
                        unset($_SESSION['inventory']);
                        header('Location: ?route=connections', true, 303);
                        return;
                    }
                    if ($action === 'delete') {
                        ActionPolicy::write($auth);
                        if ($instance === 'default' && count(($document['providers'][$type]['instances'] ?? [])) <= 1) {
                            throw new RuntimeException('validation_failed');
                        }
                        $document = ProviderInstances::remove($document, $type, $instance);
                        self::clearHealth($database, $runtimeKey);
                        self::persistProviders($config, $document, View::text('revision'));
                        $database->record($auth->username(), $runtimeKey, 'connection_deleted', $runtimeKey, true);
                        ReadCache::clear();
                        unset($_SESSION['inventory']);
                        header('Location: ?route=connections', true, 303);
                        return;
                    }
                    if ($action !== 'test') {
                        throw new RuntimeException('request_failed');
                    }
                    $entry = ProviderInstances::get($document, $type, $instance);
                    if ($entry === null) {
                        throw new RuntimeException('provider_not_found');
                    }
                    if (($entry['enabled'] ?? false) !== true) {
                        throw new RuntimeException('connection_disabled_test');
                    }
                    $start = hrtime(true);
                    try {
                        $check = ProviderProbe::check(
                            $runtimeKey,
                            new ProviderRegistry(['providers' => [$type => [
                                'instances' => [$instance => $entry],
                            ]]])
                        );
                    } catch (\Throwable) {
                        $check = ['ok' => false, 'status' => 0, 'duration_ms' => (hrtime(true) - $start) / 1000000, 'error' => 'provider_error'];
                    }
                    self::rememberCheck($database, $runtimeKey, $check, $revision);
                }
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }
        $document = ProviderInstances::normalizeDocument(json_decode($config->contents(), true, flags: JSON_THROW_ON_ERROR));
        $cards = ProviderInstances::list($document);
        $checks = $database->settingsWithPrefix('connection-check:');
        // One prefix read instead of N setting() round-trips (critical on remote MySQL).
        $historyBag = $database->settingsWithPrefix('connection-history:');
        $histories = [];
        $checklists = [];
        foreach ($cards as $card) {
            $runtimeKey = $card['runtime_key'];
            $histories[$runtimeKey] = self::historyFromRows($historyBag['connection-history:' . $runtimeKey] ?? []);
            $checklists[$runtimeKey] = self::missingFields(
                $card['type'],
                $card['entry'],
                ProviderInstances::exampleEntry($card['type'], $exampleProviders)
            );
        }
        require dirname(__DIR__, 2) . '/views/connections.php';
    }

    /** @param mixed $history */
    private static function historyFromRows(mixed $history): array
    {
        if (!is_array($history) || !array_is_list($history)) {
            return [];
        }
        $rows = [];
        foreach ($history as $row) {
            if (!is_array($row) || !isset($row['checked_at'])) {
                continue;
            }
            $rows[] = [
                'checked_at' => (int) $row['checked_at'],
                'ok' => ($row['ok'] ?? false) === true,
                'status' => (int) ($row['status'] ?? 0),
                'duration_ms' => (float) ($row['duration_ms'] ?? 0),
                'error' => is_string($row['error'] ?? null) ? $row['error'] : null,
                'revision' => is_string($row['revision'] ?? null) ? $row['revision'] : '',
            ];
        }
        return $rows;
    }
}
