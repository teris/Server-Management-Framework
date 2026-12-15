<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class ActionPolicy
{
    public static function readOnly(): bool
    {
        return getenv('SMF_WEBUI_READ_ONLY') !== '0';
    }

    /** True when writes are blocked and the UI should show the read-only banner. */
    public static function showBanner(Auth $auth): bool
    {
        return self::readOnly() && $auth->role() !== null
            && ($auth->allows('view') || $auth->allows('operate') || $auth->allows('configure'));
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
        if (self::readOnly()) {
            throw new RuntimeException('read_only_notice');
        }
        self::confirmation();
    }
}
