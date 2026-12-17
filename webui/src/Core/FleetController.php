<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** N6 fleet route: compare instances, tags, safe bulk probe. */
final class FleetController
{
    public static function show(
        ConfigManager $config,
        Auth $auth,
        DatabaseManager $database,
        ProviderRegistry $registry,
        bool $submitted
    ): void {
        if (!$auth->allows('view')) {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $raw = $config->contents();
        $document = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($document)) {
            throw new RuntimeException('configuration_invalid');
        }
        $document = ProviderInstances::normalizeDocument($document);
        $revision = hash('sha256', $raw);
        $bulkSummary = null;
        $notice = null;

        if ($submitted) {
            if (!hash_equals($revision, View::text('revision'))) {
                throw new RuntimeException('configuration_changed');
            }
            $action = View::text('action');
            if ($action === 'fleet_bulk_probe') {
                if (!$auth->allows('configure')) {
                    http_response_code(403);
                    throw new RuntimeException('action_forbidden');
                }
                $keys = $_POST['runtime_keys'] ?? [];
                if (!is_array($keys)) {
                    $keys = [];
                }
                $bulkSummary = FleetOverview::bulkProbe($document, $database, $auth, $keys, $revision);
                $notice = 'fleet_probe_done';
            } elseif ($action === 'fleet_save_tags') {
                if (!$auth->allows('configure')) {
                    http_response_code(403);
                    throw new RuntimeException('action_forbidden');
                }
                ActionPolicy::write($auth);
                $runtimeKey = View::text('runtime_key');
                if (!str_contains($runtimeKey, ':')) {
                    throw new RuntimeException('validation_failed');
                }
                $type = ConfigLoader::providerType($runtimeKey);
                $instance = ConfigLoader::instanceId($runtimeKey);
                if (ProviderInstances::get($document, $type, $instance) === null) {
                    throw new RuntimeException('provider_not_found');
                }
                $tagText = View::text('tags');
                $parts = preg_split('/[\s,;]+/', $tagText) ?: [];
                FleetOverview::saveTags($database, $runtimeKey, $parts);
                $database->record($auth->username(), $type, 'fleet_tags_saved', $instance, true);
                $query = [];
                if (View::text('filter_type') !== '') {
                    $query['type'] = View::text('filter_type');
                }
                if (View::text('filter_tag') !== '') {
                    $query['tag'] = View::text('filter_tag');
                }
                header('Location: ' . View::url('fleet', $query), true, 303);
                return;
            } else {
                throw new RuntimeException('action_forbidden');
            }
        }

        $typeFilter = is_string($_GET['type'] ?? null) ? (string) $_GET['type'] : '';
        $tagFilter = is_string($_GET['tag'] ?? null) ? (string) $_GET['tag'] : '';
        if ($typeFilter !== '' && !isset(ProviderRegistry::CLASSES[$typeFilter])) {
            $typeFilter = '';
        }
        if ($tagFilter !== '' && !preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $tagFilter)) {
            $tagFilter = '';
        }

        $rows = FleetOverview::rows(
            $document,
            $database,
            $registry,
            $typeFilter !== '' ? $typeFilter : null,
            $tagFilter !== '' ? $tagFilter : null
        );
        $allTags = FleetOverview::allTags($document, $database);
        $types = array_values(array_unique(array_map(
            static fn (array $r): string => $r['type'],
            ProviderInstances::list($document)
        )));
        sort($types);
        $canConfigure = $auth->allows('configure');
        require dirname(__DIR__, 2) . '/views/fleet.php';
    }
}
