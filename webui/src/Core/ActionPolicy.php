<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class ActionPolicy
{
    private static ?DatabaseManager $database = null;

    public static function bind(?DatabaseManager $database): void
    {
        self::$database = $database;
    }

    public static function readOnly(): bool
    {
        if (getenv('SMF_WEBUI_READ_ONLY') !== '0') {
            return true;
        }
        return self::writeLockSetting();
    }

    /** Admin-controlled lock stored in webui_settings (independent of env unlock). */
    public static function writeLockSetting(): bool
    {
        if (self::$database === null) {
            return false;
        }
        try {
            return (string) (self::$database->setting('webui_write_lock', '0') ?? '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function setWriteLock(DatabaseManager $database, bool $locked): void
    {
        $database->saveSetting('webui_write_lock', $locked ? '1' : '0');
        self::$database = $database;
    }

    /** True when writes are blocked and the UI should show the read-only banner. */
    public static function showBanner(Auth $auth): bool
    {
        if ($auth->role() === null) {
            return false;
        }
        if (!($auth->allows('view') || $auth->allows('operate') || $auth->allows('configure'))) {
            return false;
        }
        return self::readOnly() || HaRole::isStandby();
    }

    public static function confirmation(): void
    {
        if (($_POST['confirm'] ?? '') !== '1') {
            throw new RuntimeException('confirmation_required');
        }
    }

    public static function write(Auth $auth): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        if (HaRole::isStandby()) {
            throw new RuntimeException('ha_standby_read_only');
        }
        if (self::readOnly()) {
            throw new RuntimeException('read_only_notice');
        }
        self::confirmation();
    }
}
