<?php
declare(strict_types=1);

/**
 * Registered api_route handler for maintenance_window (F1).
 * Paths: GET api/v1/ext/maintenance_window/status
 */

require_once __DIR__ . '/MaintenanceWindowStore.php';

use Smf\WebUi\Core\{Auth, DatabaseManager};
use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowStore;

return static function (string $method, string $segment, Auth $auth, DatabaseManager $database, array $manifest): array {
    if ($segment !== 'status' || $method !== 'GET') {
        throw new RuntimeException('api_not_found');
    }
    $config = MaintenanceWindowStore::get($database);
    $last = $database->setting(MaintenanceWindowStore::EVENT_SETTING, null);
    return [
        'status' => [
            'enabled' => $config['enabled'],
            'label' => $config['label'],
            'starts_at' => $config['starts_at'],
            'ends_at' => $config['ends_at'],
            'last_event_type' => is_array($last) ? ($last['type'] ?? null) : null,
        ],
    ];
};
