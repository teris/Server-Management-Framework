<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{ActionPolicy, Auth, Csrf, WebUiVersion};

function securityCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

securityCheck(WebUiVersion::VERSION === '4.7.8', 'webui version 4.7.8');
securityCheck(ActionPolicy::readOnly() === (getenv('SMF_WEBUI_READ_ONLY') !== '0'), 'readOnly mirrors env');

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

securityCheck(is_file(dirname(__DIR__) . '/src/Core/JsonApi.php'), 'JsonApi helper');
securityCheck(is_file(dirname(__DIR__) . '/src/Core/Session.php'), 'Session hardening module');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['login_throttled', 'read_only_banner_title', 'read_only_why', 'read_only_why_body', 'read_only_still_allowed', 'csrf_failed', 'login_required'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        securityCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}

echo "Security CSRF, read-only, login throttle and DE/EN contracts passed.\n";
