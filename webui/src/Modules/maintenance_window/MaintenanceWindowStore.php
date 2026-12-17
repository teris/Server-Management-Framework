<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\MaintenanceWindow;

use Smf\WebUi\Core\DatabaseManager;

/** Persist maintenance window config + last consumed event (settings only). */
final class MaintenanceWindowStore
{
    public const SETTING = 'ext:maintenance_window';
    public const EVENT_SETTING = 'ext:maintenance_window:last_event';

    /** @return array{enabled:bool,label:string,starts_at:int|null,ends_at:int|null} */
    public static function get(DatabaseManager $database): array
    {
        $raw = $database->setting(self::SETTING, []);
        if (!is_array($raw)) {
            $raw = [];
        }
        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'label' => is_string($raw['label'] ?? null) ? mb_substr(trim($raw['label']), 0, 80) : '',
            'starts_at' => isset($raw['starts_at']) && is_int($raw['starts_at']) ? $raw['starts_at'] : null,
            'ends_at' => isset($raw['ends_at']) && is_int($raw['ends_at']) ? $raw['ends_at'] : null,
        ];
    }

    /** @param array{enabled?:bool,label?:string,starts_at?:int|null,ends_at?:int|null} $data */
    public static function save(DatabaseManager $database, array $data): array
    {
        $current = self::get($database);
        $next = [
            'enabled' => ($data['enabled'] ?? $current['enabled']) === true,
            'label' => isset($data['label']) && is_string($data['label'])
                ? mb_substr(trim($data['label']), 0, 80) : $current['label'],
            'starts_at' => array_key_exists('starts_at', $data)
                ? (is_int($data['starts_at']) ? $data['starts_at'] : null) : $current['starts_at'],
            'ends_at' => array_key_exists('ends_at', $data)
                ? (is_int($data['ends_at']) ? $data['ends_at'] : null) : $current['ends_at'],
        ];
        $database->saveSetting(self::SETTING, $next);
        return $next;
    }

    public static function isActive(DatabaseManager $database, ?int $now = null): bool
    {
        $cfg = self::get($database);
        if (!$cfg['enabled']) {
            return false;
        }
        $now ??= time();
        if ($cfg['starts_at'] !== null && $now < $cfg['starts_at']) {
            return false;
        }
        if ($cfg['ends_at'] !== null && $now > $cfg['ends_at']) {
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $payload */
    public static function recordEvent(DatabaseManager $database, string $type, array $payload): void
    {
        $database->saveSetting(self::EVENT_SETTING, [
            'type' => $type,
            'at' => time(),
            'ok' => ($payload['ok'] ?? null),
            'provider' => is_string($payload['provider'] ?? null) ? substr((string) $payload['provider'], 0, 64) : null,
            'during_window' => self::isActive($database),
        ]);
    }

    /** @return array<string,mixed>|null */
    public static function lastEvent(DatabaseManager $database): ?array
    {
        $raw = $database->setting(self::EVENT_SETTING, null);
        return is_array($raw) ? $raw : null;
    }
}
