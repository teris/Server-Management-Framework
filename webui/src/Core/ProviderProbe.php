<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;
use WeakMap;

/** Request-scoped memoization of live provider probes. */
final class ProviderProbe
{
    /** @var WeakMap<ProviderRegistry, array<string, array>>|null */
    private static ?WeakMap $results = null;

    public static function check(string $id, ProviderRegistry $registry, bool $fresh = false): array
    {
        self::$results ??= new WeakMap();
        $known = self::$results[$registry] ?? [];
        if (!$fresh && isset($known[$id])) {
            return $known[$id];
        }
        $known[$id] = ProviderHealth::check($id, $registry);
        self::$results[$registry] = $known;
        return $known[$id];
    }

    public static function reset(): void
    {
        self::$results = null;
    }
}
