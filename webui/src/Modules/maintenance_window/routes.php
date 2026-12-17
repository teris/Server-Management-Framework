<?php
declare(strict_types=1);

require_once __DIR__ . '/MaintenanceWindowStore.php';
require_once __DIR__ . '/MaintenanceWindowController.php';

use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowController;

return [
    'controller' => MaintenanceWindowController::show(...),
];
