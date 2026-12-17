<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Static HTML docs under /docs/ (shipped with the release tree).
 * The Admin UI only exposes a link when the portal files are present on disk.
 */
final class DocsPortal
{
    public static function installRoot(): string
    {
        $env = getenv('SMF_INSTALL_ROOT');
        if (is_string($env) && $env !== '') {
            $root = rtrim($env, "/\\");
            // Debian/LXC: tree lives under current/; Docker uses $root/docs directly.
            if (is_dir($root . '/current/docs')) {
                return $root . '/current';
            }

            return $root;
        }

        return dirname(__DIR__, 3);
    }

    /** True when DE+EN portal index files exist (docs package uploaded with the release). */
    public static function isAvailable(): bool
    {
        $root = self::installRoot() . '/docs';
        return is_file($root . '/de/index.html') && is_file($root . '/en/index.html');
    }

    private static function language(?string $language = null): string
    {
        $lang = $language ?? LanguageManager::getInstance()->getCurrentLanguage();

        return ($lang === 'en' || $lang === 'de') ? $lang : 'de';
    }

    /** Public URL path for the current UI language, or null if docs are missing. */
    public static function url(?string $language = null): ?string
    {
        if (!self::isAvailable()) {
            return null;
        }

        return '/docs/' . self::language($language) . '/';
    }

    /** Prefer Swagger SDK when present; otherwise the language portal. */
    public static function entryUrl(?string $language = null): ?string
    {
        if (!self::isAvailable()) {
            return null;
        }
        $lang = self::language($language);
        if (is_file(self::installRoot() . '/docs/' . $lang . '/swagger-sdk.html')) {
            return '/docs/' . $lang . '/swagger-sdk.html';
        }

        return '/docs/' . $lang . '/';
    }
}
