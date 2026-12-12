<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class Csrf
{
    public static function field(): string
    {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
    }

    public static function valid(mixed $value): bool
    {
        return is_string($value) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $value);
    }
}
