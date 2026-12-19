<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\MaintenanceWindow;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy, Auth, DatabaseManager, Inventory, StatusMonitor, View};

final class MaintenanceWindowController
{
    public static function show(
        array $route,
        Auth $auth,
        array $catalog,
        bool $submitted,
        array $providers,
        ProviderRegistry $registry,
        Inventory $inventory,
        DatabaseManager $database
    ): void {
        if (!$auth->allows('view')) {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $error = null;
        $notice = null;
        if ($submitted) {
            if (!$auth->allows('configure')) {
                http_response_code(403);
                throw new RuntimeException('action_forbidden');
            }
            try {
                ActionPolicy::write($auth);
                $starts = self::parseTime(View::text('starts_at'));
                $ends = self::parseTime(View::text('ends_at'));
                if ($starts !== null && $ends !== null && $ends < $starts) {
                    throw new RuntimeException('validation_failed');
                }
                if (View::text('confirm') !== '1') {
                    throw new RuntimeException('confirmation_required');
                }
                $enabled = View::text('window_enabled') === '1';
                $saved = MaintenanceWindowStore::save($database, [
                    'enabled' => $enabled,
                    'label' => View::text('label'),
                    'starts_at' => $starts,
                    'ends_at' => $ends,
                ]);
                $database->record($auth->username(), 'maintenance_window', 'window_saved', View::text('label'), true);
                $activeNow = MaintenanceWindowStore::isActive($database);
                StatusMonitor::applyMaintenanceWindow($database, $activeNow, (string) ($saved['label'] ?? ''));
                $notice = 'mw_saved';
            } catch (\Throwable $exception) {
                $error = View::error($exception);
            }
        }
        $config = MaintenanceWindowStore::get($database);
        $active = MaintenanceWindowStore::isActive($database);
        $lastEvent = MaintenanceWindowStore::lastEvent($database);
        $module = 'maintenance_window';
        require $route['directory'] . '/view.php';
    }

    private static function parseTime(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{10}$/D', $value)) {
            return (int) $value;
        }
        $ts = strtotime($value . ' UTC');
        return $ts === false ? null : $ts;
    }
}
