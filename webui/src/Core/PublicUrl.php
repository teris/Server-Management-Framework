<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Resolves the browser-reachable WebUI base URL (env override or current request). */
final class PublicUrl
{
    public static function base(): string
    {
        $env = getenv('SMF_WEBUI_PUBLIC_URL');
        if (is_string($env)) {
            $env = rtrim(trim($env), '/');
            if (preg_match('#^https?://[a-zA-Z0-9.:_-]+(?:/[a-zA-Z0-9._~/-]*)?$#D', $env) === 1) {
                return $env;
            }
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (!is_string($host) || !preg_match('/^[a-zA-Z0-9.:-]+$/', $host)) {
            $host = 'localhost';
        }

        return ($https ? 'https' : 'http') . '://' . $host;
    }
}
