<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * One-shot pairing payload for native clients (Android Monitoring QR / deep link).
 * Format: smfmonitor://sync?v=1&url=…&token=smf_…
 */
final class ClientPairing
{
    public const SCHEME = 'smfmonitor';
    public const VERSION = 1;

    public static function uri(string $baseUrl, string $token): string
    {
        $base = rtrim(trim($baseUrl), '/');
        $token = trim($token);
        if ($base === '' || !preg_match('#^https?://#i', $base)) {
            throw new \InvalidArgumentException('pairing_url_invalid');
        }
        if ($token === '' || !str_starts_with($token, 'smf_')) {
            throw new \InvalidArgumentException('pairing_token_invalid');
        }
        $query = http_build_query([
            'v' => self::VERSION,
            'url' => $base,
            'token' => $token,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::SCHEME . '://sync?' . $query;
    }

    public static function qrSvg(string $baseUrl, string $token): string
    {
        return QrSvg::render(self::uri($baseUrl, $token), 4, 4);
    }
}
