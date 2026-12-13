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
