<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class Session
{
    /** Cookie: HttpOnly + SameSite=Strict; Secure when HTTPS or SMF_WEBUI_SECURE_COOKIE=1. Idle expiry 30 minutes. */
    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_lifetime', '0'); // browser session cookie; idle expiry still enforced below
        if (PHP_VERSION_ID >= 80300) {
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
        }
        session_name('smf_webui');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || getenv('SMF_WEBUI_SECURE_COOKIE') === '1',
        ]);
        session_start();
        if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 1800) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_seen'] = time();
    }
}
