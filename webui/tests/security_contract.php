<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{ActionPolicy, Auth, Csrf, Session, WebUiVersion};

function securityCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

securityCheck(version_compare(WebUiVersion::VERSION, '5.0.9', '>='), 'webui >= 5.0.9');
securityCheck(ActionPolicy::readOnly() === (getenv('SMF_WEBUI_READ_ONLY') !== '0'), 'readOnly mirrors env');

$perms = Auth::permissions();
securityCheck(($perms['viewer'] ?? []) === ['view', 'analytics'], 'viewer permissions');
securityCheck(($perms['operator'] ?? []) === ['view', 'operate', 'analytics'], 'operator permissions');
securityCheck(($perms['admin'] ?? []) === ['view', 'operate', 'raw', 'configure', 'users', 'analytics'], 'admin permissions');
securityCheck(($perms['analytics'] ?? []) === ['analytics'], 'analytics permissions');

$state = sys_get_temp_dir() . '/smf-security-' . bin2hex(random_bytes(4));
mkdir($state, 0700);
$users = [
    'alice' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('correct-password', PASSWORD_DEFAULT),
    ],
];
$auth = new Auth($users, $state);
$_SESSION = [];

securityCheck($auth->attemptLogin('alice', 'wrong-password', '127.0.0.1') === 'invalid', 'bad password invalid');
for ($i = 0; $i < Auth::LOGIN_MAX_ATTEMPTS - 1; $i++) {
    securityCheck($auth->attemptLogin('alice', 'wrong-password', '127.0.0.1') === 'invalid', 'attempt ' . $i);
}
securityCheck($auth->attemptLogin('alice', 'wrong-password', '127.0.0.1') === 'throttled', 'tenth+ is throttled');
securityCheck($auth->attemptLogin('alice', 'correct-password', '127.0.0.1') === 'throttled', 'throttle blocks correct password');
securityCheck($auth->attemptLogin('alice', 'correct-password', '192.0.2.10') === 'ok', 'other address not throttled');
securityCheck($auth->login('bob', 'x', '192.0.2.11') === false, 'login bool wrapper for invalid');

$_SESSION = ['csrf' => 'fixture-token'];
securityCheck(Csrf::valid('fixture-token'), 'csrf accepts session token');
securityCheck(!Csrf::valid('other'), 'csrf rejects mismatch');
$rotated = Csrf::rotate();
securityCheck($rotated !== 'fixture-token' && Csrf::valid($rotated) && !Csrf::valid('fixture-token'), 'csrf rotate');

$authBanner = new Auth($users, $state);
$_SESSION = ['user' => 'alice', 'credential' => Auth::credential($users['alice']), 'last_seen' => time()];
putenv('SMF_WEBUI_READ_ONLY=1');
$_POST = [];
securityCheck(ActionPolicy::showBanner($authBanner), 'banner when read-only');
putenv('SMF_WEBUI_READ_ONLY=0');
securityCheck(!ActionPolicy::showBanner($authBanner), 'no banner when writable');
try {
    ActionPolicy::write($authBanner);
    throw new RuntimeException('write should require confirm');
} catch (RuntimeException $e) {
    securityCheck($e->getMessage() === 'confirmation_required', 'writable needs confirm');
}
putenv('SMF_WEBUI_READ_ONLY=1');
$_POST = ['confirm' => '1'];
try {
    ActionPolicy::write($authBanner);
    throw new RuntimeException('read-only must block');
} catch (RuntimeException $e) {
    securityCheck($e->getMessage() === 'read_only_notice', 'read-only write block');
}
putenv('SMF_WEBUI_READ_ONLY');
$_POST = [];

$_SESSION = ['csrf' => 'pre-login-token'];
$auth->establishSession('alice', $users['alice'], 'password');
securityCheck(!Csrf::valid('pre-login-token'), 'login rotates csrf');
securityCheck(isset($_SESSION['csrf']) && is_string($_SESSION['csrf']) && strlen($_SESSION['csrf']) === 64, 'csrf after login');

$sessionSource = (string) file_get_contents(dirname(__DIR__) . '/src/Core/Session.php');
securityCheck(str_contains($sessionSource, "session.cookie_lifetime"), 'session cookie lifetime hardening');
securityCheck(str_contains($sessionSource, 'use_strict_mode'), 'session strict mode');

$fc = (string) file_get_contents(dirname(__DIR__) . '/src/Core/FrontController.php');
securityCheck(str_contains($fc, 'SecurityHeaders::apply'), 'SecurityHeaders applied');
$authFlow = (string) file_get_contents(dirname(__DIR__) . '/src/Core/AuthHttpFlow.php');
securityCheck(str_contains($fc, 'AuthHttpFlow::handle'), 'auth flow wired');
securityCheck(str_contains($authFlow, "'login_throttled'"), 'login throttle audited');
securityCheck(str_contains($authFlow, 'totp_throttled'), '2fa throttle audited');

$headers = (string) file_get_contents(dirname(__DIR__) . '/src/Core/SecurityHeaders.php');
securityCheck(str_contains($headers, 'Permissions-Policy'), 'permissions-policy header');
securityCheck(str_contains($headers, 'Content-Security-Policy'), 'csp header');
securityCheck(str_contains($headers, 'interest-cohort=()'), 'permissions-policy interest-cohort');

securityCheck(is_file(dirname(__DIR__) . '/src/Core/JsonApi.php'), 'JsonApi helper');
securityCheck(is_file(dirname(__DIR__) . '/src/Core/Session.php'), 'Session hardening module');
securityCheck(str_contains((string) file_get_contents(dirname(__DIR__) . '/src/Core/ApiTokenStore.php'), 'bound_ip'), 'token IP bind');
securityCheck(Auth::TOTP_MAX_ATTEMPTS === 10, '2fa max attempts');

$project = dirname(__DIR__, 2);
securityCheck(is_file($project . '/docs/de/security.html') && is_file($project . '/docs/en/security.html'), 'security docs');
securityCheck(str_contains((string) file_get_contents($project . '/docs/de/security.html'), 'bound_ip'), 'security docs DE bound_ip');
securityCheck(str_contains((string) file_get_contents($project . '/.github/workflows/security.yml'), 'security_pass'), 'ci security_pass job');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['login_throttled', 'totp_throttled', 'api_token_last_used', 'api_token_bound_ip', 'read_only_banner_title', 'read_only_why', 'read_only_why_body', 'read_only_still_allowed', 'csrf_failed', 'login_required'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        securityCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}

echo "Security CSRF, read-only, login/2FA throttle and DE/EN contracts passed.\n";
