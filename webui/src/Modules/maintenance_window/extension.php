<?php
declare(strict_types=1);

/**
 * Webhook-consumer entrypoint for maintenance_window (N12).
 * Returns a callable — ModuleLoader/Registry require this file locally only.
 */

require_once __DIR__ . '/MaintenanceWindowStore.php';

use Smf\WebUi\Core\DatabaseManager;
use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowStore;

return static function (DatabaseManager $database, string $type, array $payload, array $manifest): void {
    MaintenanceWindowStore::recordEvent($database, $type, $payload);
};
