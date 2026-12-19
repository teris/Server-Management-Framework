<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Cache-busting and optional shell asset bundle (no Node toolchain).
 * Bundle via ?route=ui-shell-css|ui-shell-js when SMF_WEBUI_SHELL_BUNDLE is not "0".
 */
final class UiAssets
{
    public const SHELL_CSS = ['/ui/design.css'];
    public const SHELL_JS = ['/ui/ui.js', '/ui/shell.js'];

    public static function version(): string
    {
        return WebUiVersion::VERSION;
    }

    public static function bundleEnabled(): bool
    {
        $flag = getenv('SMF_WEBUI_SHELL_BUNDLE');
        return $flag === false || $flag === '' || $flag === '1' || strcasecmp((string) $flag, 'true') === 0;
    }

    public static function url(string $path): string
    {
        $sep = str_contains($path, '?') ? '&' : '?';
        return $path . $sep . 'v=' . rawurlencode(self::version());
    }

    public static function css(string $href, string $nonceAttr, callable $escape): string
    {
        return '<link rel="stylesheet" href="' . $escape(self::url($href)) . '"' . $nonceAttr . '>';
    }

    public static function js(string $src, string $nonceAttr, callable $escape): string
    {
        return '<script defer src="' . $escape(self::url($src)) . '"' . $nonceAttr . '></script>';
    }

    /** Head tags for design.css + ui.js + shell.js (bundled or individual). */
    public static function shellCritical(string $nonceAttr, callable $escape): string
    {
        if (self::bundleEnabled()) {
            return self::css('?route=ui-shell-css', $nonceAttr, $escape)
                . self::js('?route=ui-shell-js', $nonceAttr, $escape);
        }
        $out = '';
        foreach (self::SHELL_CSS as $path) {
            $out .= self::css($path, $nonceAttr, $escape);
        }
        foreach (self::SHELL_JS as $path) {
            $out .= self::js($path, $nonceAttr, $escape);
        }
        return $out;
    }

    /** Early route handler for bundled shell CSS/JS. Returns true when handled. */
    public static function dispatchBundle(string $routeId, string $publicDir): bool
    {
        if ($routeId === 'ui-shell-css') {
            self::emit($publicDir, self::SHELL_CSS, 'text/css; charset=UTF-8');
            return true;
        }
        if ($routeId === 'ui-shell-js') {
            self::emit($publicDir, self::SHELL_JS, 'application/javascript; charset=UTF-8');
            return true;
        }
        return false;
    }

    /** @param list<string> $paths */
    private static function emit(string $publicDir, array $paths, string $contentType): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            http_response_code(405);
            header('Allow: GET');
            exit;
        }
        $body = '';
        foreach ($paths as $path) {
            $file = $publicDir . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (!is_file($file)) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'asset missing';
                exit;
            }
            $body .= "/* {$path} */\n" . (string) file_get_contents($file) . "\n";
        }
        header('Content-Type: ' . $contentType);
        header('Cache-Control: public, max-age=86400, immutable');
        header('ETag: "' . hash('sha256', self::version() . ':' . $body) . '"');
        echo $body;
        exit;
    }
}
