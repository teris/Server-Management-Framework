<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;

/** Admin UI for public status monitor configuration. */
final class StatusConfigController
{
    public static function show(Auth $auth, DatabaseManager $database, ConfigManager $config, bool $submitted): void
    {
        if ($auth->role() !== 'admin') {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $error = null;
        $notice = null;
        $issuedToken = null;
        if ($submitted) {
            try {
                ActionPolicy::write($auth);
                if (View::text('confirm') !== '1') {
                    throw new RuntimeException('confirmation_required');
                }
                $action = View::text('action');
                if ($action === 'settings') {
                    StatusMonitor::saveSettings($database, [
                        'public_enabled' => View::text('public_enabled'),
                        'maintenance_mode' => View::text('maintenance_mode'),
                        'maintenance_banner' => View::text('maintenance_banner'),
                        'operator_note' => View::text('operator_note'),
                        'poll_interval_hint' => View::text('poll_interval_hint'),
                        'show_incidents' => View::text('show_incidents'),
                        'incident_limit' => View::text('incident_limit'),
                        'cache_ttl' => View::text('cache_ttl'),
                    ]);
                    $database->record($auth->username(), 'status', 'settings_saved', 'status_monitor', true);
                    $notice = 'status_settings_saved';
                } elseif ($action === 'component_add') {
                    StatusMonitor::upsertComponent(
                        $database,
                        View::text('component_key'),
                        View::text('label'),
                        View::text('source_type'),
                        View::text('source_ref'),
                        View::text('enabled') === '1',
                        (int) View::text('sort_order'),
                        View::text('last_status') !== '' ? View::text('last_status') : 'unknown'
                    );
                    $database->record($auth->username(), 'status', 'component_added', View::text('component_key'), true);
                    $notice = 'status_component_saved';
                } elseif ($action === 'component_delete') {
                    StatusMonitor::deleteComponent($database, View::text('component_id'));
                    $database->record($auth->username(), 'status', 'component_deleted', View::text('component_id'), true);
                    $notice = 'status_component_deleted';
                } elseif ($action === 'heartbeat_token') {
                    $issuedToken = StatusMonitor::issueHeartbeatToken($database, View::text('component_id'));
                    $database->record($auth->username(), 'status', 'heartbeat_token_issued', $issuedToken['component_key'], true, null);
                    $notice = 'status_heartbeat_token_issued';
                } elseif ($action === 'incident_open') {
                    StatusMonitor::openIncident(
                        $database,
                        View::text('title'),
                        View::text('message'),
                        View::text('severity'),
                        View::text('component_id') !== '' ? View::text('component_id') : null
                    );
                    $database->record($auth->username(), 'status', 'incident_opened', View::text('title'), true);
                    $notice = 'status_incident_opened';
                } elseif ($action === 'incident_resolve') {
                    StatusMonitor::resolveIncident($database, View::text('incident_id'));
                    $database->record($auth->username(), 'status', 'incident_resolved', View::text('incident_id'), true);
                    $notice = 'status_incident_resolved';
                } elseif ($action === 'sync_providers') {
                    self::syncProviders($database, $config);
                    $notice = 'status_synced';
                } else {
                    throw new RuntimeException('validation_failed');
                }
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }

        $settings = StatusMonitor::settings($database);
        $components = StatusMonitor::listComponents($database, false);
        $incidents = StatusMonitor::listIncidents($database, 20, false);
        $preview = StatusMonitor::publicSnapshot($database, true);
        $providerOptions = self::providerOptions($config);
        $baseUrl = PublicUrl::base();
        $publicUrls = [
            'page' => $baseUrl . '/?route=status',
            'embed' => $baseUrl . '/?route=status-embed',
            'json' => $baseUrl . '/?route=api/v1/status/public',
        ];
        $embedSnippet = self::embedSnippet($baseUrl);
        require dirname(__DIR__, 2) . '/views/status-config.php';
    }

    private static function syncProviders(DatabaseManager $database, ConfigManager $config): void
    {
        $snapshots = [];
        foreach (self::enabledRuntimeKeys($config) as $runtimeKey => $_meta) {
            $cached = ReadCache::peek('snapshot:' . $runtimeKey);
            if (!is_array($cached)) {
                // Legacy cache key from pre-instances snapshots.
                $type = ConfigLoader::providerType($runtimeKey);
                $legacy = ReadCache::peek('snapshot:' . $type);
                $cached = is_array($legacy) ? $legacy : null;
            }
            if (is_array($cached)) {
                $snapshots[$runtimeKey] = $cached;
                // Also accept components that still store the bare type id.
                $type = ConfigLoader::providerType($runtimeKey);
                if (ConfigLoader::instanceId($runtimeKey) === 'default' && !isset($snapshots[$type])) {
                    $snapshots[$type] = $cached;
                }
            }
        }
        StatusMonitor::syncFromSnapshots($database, $snapshots);
        $database->record('admin', 'status', 'providers_synced', 'status_monitor', true);
    }

    /** @return list<array{id:string,label:string}> */
    private static function providerOptions(ConfigManager $config): array
    {
        $out = [];
        foreach (self::enabledRuntimeKeys($config) as $runtimeKey => $meta) {
            $out[] = ['id' => $runtimeKey, 'label' => $meta['label']];
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
        return $out;
    }

    /**
     * Enabled SMF connections without credential validation (UI listing only).
     * @return array<string, array{label:string,type:string,instance:string}>
     */
    private static function enabledRuntimeKeys(ConfigManager $config): array
    {
        $parsed = json_decode($config->contents(), true);
        if (!is_array($parsed)) {
            return [];
        }
        try {
            $normalized = ConfigLoader::normalize($parsed);
        } catch (\Throwable) {
            return [];
        }
        $providers = is_array($normalized['providers'] ?? null) ? $normalized['providers'] : [];
        $out = [];
        foreach ($providers as $type => $wrapper) {
            if (!is_string($type) || !is_array($wrapper) || !is_array($wrapper['instances'] ?? null)) {
                continue;
            }
            foreach ($wrapper['instances'] as $instanceId => $settings) {
                if (!is_string($instanceId) || !ConfigLoader::isInstanceId($instanceId) || !is_array($settings)) {
                    continue;
                }
                if (($settings['enabled'] ?? false) !== true) {
                    continue;
                }
                $runtimeKey = ConfigLoader::runtimeKey($type, $instanceId);
                $display = is_string($settings['display_name'] ?? null) && trim($settings['display_name']) !== ''
                    ? trim($settings['display_name'])
                    : ConfigLoader::defaultDisplayName($type);
                $label = $instanceId === 'default'
                    ? $display
                    : ($display . ' (' . $instanceId . ')');
                $out[$runtimeKey] = [
                    'label' => $label,
                    'type' => $type,
                    'instance' => $instanceId,
                ];
            }
        }
        return $out;
    }

    public static function embedSnippet(string $baseUrl): string
    {
        $iframe = $baseUrl . '/?route=status-embed';
        $page = $baseUrl . '/?route=status';
        $json = $baseUrl . '/?route=api/v1/status/public';
        return "<!-- SMF Status Embed -->\n"
            . '<iframe src="' . $iframe . '" title="Status" width="220" height="44" style="border:0;overflow:hidden" loading="lazy" referrerpolicy="no-referrer"></iframe>' . "\n"
            . '<!-- Full page: ' . $page . " -->\n"
            . '<!-- JSON: ' . $json . " -->\n";
    }
}
