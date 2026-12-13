<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Local account policy, shared by account forms and the setup CLI. */
final class PasswordPolicy
{
    public const DEFAULT_MINIMUM = 12;
    public const MAXIMUM_BYTES = 72;

    public static function minimumLength(): int
    {
        $raw = getenv('SMF_WEBUI_PASSWORD_MIN_LENGTH');
        if ($raw === false || trim($raw) === '') return self::DEFAULT_MINIMUM;
        $minimum = filter_var(trim($raw), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::DEFAULT_MINIMUM, 'max_range' => self::MAXIMUM_BYTES],
        ]);
        if ($minimum === false) throw new RuntimeException('password_policy_configuration');
        return $minimum;
    }

    public static function hash(string $password): string
    {
        if (strlen($password) < self::minimumLength() || strlen($password) > self::MAXIMUM_BYTES || str_contains($password, "\0")) {
            throw new RuntimeException('password_policy');
        }
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
