<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * E4 Phase-1 HA role: active (default) or standby. Standby must not write.
 * Config: SMF_WEBUI_HA_ROLE=active|standby
 */
final class HaRole
{
    public const ACTIVE = 'active';
    public const STANDBY = 'standby';

    public static function current(): string
    {
        $raw = strtolower(trim((string) (getenv('SMF_WEBUI_HA_ROLE') ?: self::ACTIVE)));
        return $raw === self::STANDBY ? self::STANDBY : self::ACTIVE;
    }

    public static function isStandby(): bool
    {
        return self::current() === self::STANDBY;
    }

    public static function isActive(): bool
    {
        return self::current() === self::ACTIVE;
    }

    /**
     * Operator checklist for shared-DB active/passive (no Redis required).
     * @return list<array{id:string,ok:bool,hint:string}>
     */
    public static function sharedDbChecklist(DatabaseManager $database): array
    {
        $driver = $database->getDriverType();
        $shared = in_array($driver, ['mysql', 'pgsql'], true);
        return [
            [
                'id' => 'shared_sql',
                'ok' => $shared,
                'hint' => $shared
                    ? 'pdo_' . $driver
                    : 'sqlite_local_only',
            ],
            [
                'id' => 'role_configured',
                'ok' => in_array(self::current(), [self::ACTIVE, self::STANDBY], true),
                'hint' => 'SMF_WEBUI_HA_ROLE=' . self::current(),
            ],
            [
                'id' => 'single_writer',
                'ok' => true,
                'hint' => self::isStandby() ? 'standby_writes_blocked' : 'active_writes_allowed',
            ],
            [
                'id' => 'redis_optional',
                'ok' => true,
                'hint' => 'no_redis_required',
            ],
        ];
    }
}
