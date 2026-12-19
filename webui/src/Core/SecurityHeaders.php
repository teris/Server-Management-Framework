<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Central security response headers for the PHP WebUI.
 * Static /docs/ is served by nginx without these headers — keep CSP compatible
 * with 'self' assets only so a future shared policy does not break the portal.
 */
final class SecurityHeaders
{
    public static function apply(string $cspNonce): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        // Restrictive; no camera/mic/geo. Docs portal is static and unaffected.
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        // External assets use 'self'. GridStack may inject styles only with this request nonce (no unsafe-inline).
        header(
            "Content-Security-Policy: default-src 'self'; base-uri 'none'; object-src 'none'; form-action 'self'; "
            . "frame-ancestors 'none'; connect-src 'self'; img-src 'self' data:; script-src 'self'; "
            . "style-src 'self' 'nonce-{$cspNonce}'"
        );
        header('Cache-Control: no-store');
    }
}
