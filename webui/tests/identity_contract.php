<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, DatabaseManager, OidcClient, Totp, UserStore, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function idCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Identity contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
idCheck(version_compare(WebUiVersion::VERSION, '5.0.6', '>='), 'webui >= 5.0.6');

$secret = Totp::generateSecret();
idCheck(strlen($secret) >= 16, 'secret length');
$code = (static function (string $secret): string {
    $ref = new ReflectionClass(Totp::class);
    $decode = $ref->getMethod('base32Decode');
    $decode->setAccessible(true);
    $hotp = $ref->getMethod('hotp');
    $hotp->setAccessible(true);
    $key = $decode->invoke(null, $secret);
    return $hotp->invoke(null, $key, intdiv(time(), Totp::PERIOD));
})($secret);
idCheck(Totp::verify($secret, $code), 'totp verify current');
idCheck(!Totp::verify($secret, '000000'), 'totp reject junk');

$recovery = Totp::generateRecoveryCodes(2);
$hashes = Totp::hashRecoveryCodes($recovery);
$consumed = Totp::consumeRecovery($hashes, $recovery[0]);
idCheck($consumed['ok'] === true && count($consumed['hashes']) === 1, 'recovery consume once');
$again = Totp::consumeRecovery($consumed['hashes'], $recovery[0]);
idCheck($again['ok'] === false, 'recovery single use');

$temp = sys_get_temp_dir() . '/smf-id-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
$usersFile = $temp . '/users.json';
file_put_contents($usersFile, json_encode([
    'admin' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));
chmod($usersFile, 0600);

putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');
$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
idCheck(Totp::featureEnabled($database) === false, 'totp flag default off');
$database->saveSetting(Totp::SETTING_KEY, true);
idCheck(Totp::featureEnabled($database) === true, 'totp flag on');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$auth = Auth::fromFile($usersFile, $temp);
idCheck($auth->attemptLogin('admin', 'TestPassw0rd!!', '127.0.0.1', false) === 'ok', 'login without totp');
$auth->logout();

$store = new UserStore($usersFile);
// Directly enable TOTP on disk for gate test.
$raw = json_decode((string) file_get_contents($usersFile), true, flags: JSON_THROW_ON_ERROR);
$enrollSecret = Totp::generateSecret();
$raw['admin']['totp_secret'] = $enrollSecret;
$raw['admin']['totp_enabled'] = true;
$raw['admin']['totp_recovery_hashes'] = Totp::hashRecoveryCodes(['AABBCCDD']);
file_put_contents($usersFile, json_encode((object) $raw, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");

$auth = Auth::fromFile($usersFile, $temp);
idCheck($auth->attemptLogin('admin', 'TestPassw0rd!!', '127.0.0.1', true) === 'pending_2fa', 'pending 2fa');
idCheck($auth->role() === null && $auth->pending2faUsername() === 'admin', 'pending not authenticated');
$good = (static function (string $secret): string {
    $ref = new ReflectionClass(Totp::class);
    $decode = $ref->getMethod('base32Decode');
    $decode->setAccessible(true);
    $hotp = $ref->getMethod('hotp');
    $hotp->setAccessible(true);
    return $hotp->invoke(null, $decode->invoke(null, $secret), intdiv(time(), Totp::PERIOD));
})($enrollSecret);
idCheck($auth->completeTotpLogin($good, $store) === 'ok', 'complete totp');
idCheck($auth->role() === 'admin', 'role after totp');

$auth->logout();
$auth = Auth::fromFile($usersFile, $temp);
idCheck($auth->attemptLogin('admin', 'TestPassw0rd!!', '127.0.0.1', true) === 'pending_2fa', 'pending again');
idCheck($auth->completeTotpLogin('AABBCCDD', $store) === 'ok', 'recovery login');

putenv('SMF_WEBUI_OIDC_ISSUER=https://idp.example.test');
putenv('SMF_WEBUI_OIDC_CLIENT_ID=smf');
putenv('SMF_WEBUI_OIDC_CLIENT_SECRET=secret');
putenv('SMF_WEBUI_OIDC_REDIRECT_URI=https://webui.example.test/?route=oidc-callback');
putenv('SMF_WEBUI_OIDC_ROLE_MAP={"admin":"smf-admins","viewer":"smf-viewers"}');
idCheck(OidcClient::isConfigured() === true, 'oidc configured');
idCheck(OidcClient::mapRole(['smf-admins']) === 'admin', 'role map admin');
idCheck(OidcClient::mapRole(['other']) === null, 'role map miss');

OidcClient::setHttpOverride(static function (string $url, array $options): array {
    if (str_contains($url, '.well-known')) {
        return [
            'authorization_endpoint' => 'https://idp.example.test/auth',
            'token_endpoint' => 'https://idp.example.test/token',
            'userinfo_endpoint' => 'https://idp.example.test/userinfo',
        ];
    }
    if (str_contains($url, '/token')) {
        return ['access_token' => 'access-token'];
    }
    if (str_contains($url, '/userinfo')) {
        return ['sub' => 'oidc-sub-1', 'preferred_username' => 'admin', 'groups' => ['smf-admins']];
    }
    throw new RuntimeException('unexpected url ' . $url);
});
$database->saveSetting(OidcClient::SETTING_KEY, true);
idCheck(OidcClient::available($database) === true, 'oidc available');
$_SESSION = [];
$url = OidcClient::beginLogin();
idCheck(str_starts_with($url, 'https://idp.example.test/auth'), 'authorize url');
$state = $_SESSION['oidc_state'] ?? '';
idCheck(is_string($state) && $state !== '', 'oidc state stored');
$claims = OidcClient::completeLogin('auth-code', $state);
idCheck($claims['sub'] === 'oidc-sub-1' && $claims['username'] === 'admin', 'oidc claims');
OidcClient::setHttpOverride(null);

$qr = Totp::provisioningQrSvg(Totp::generateSecret(), 'admin');
idCheck(str_starts_with($qr, '<svg'), 'totp qr svg');
idCheck(preg_match('/viewBox="0 0 (\d+) (\d+)"/', $qr, $qm) === 1 && (int) $qm[1] >= 53, 'totp qr quiet zone');
idCheck(is_file($project . '/webui/src/Core/Vendor/SplitbrainQrCode.php'), 'vendored qr encoder');
idCheck(is_file($project . '/docs/de/identity.html') && is_file($project . '/docs/en/identity.html'), 'identity docs');
$idDe = (string) file_get_contents($project . '/docs/de/identity.html');
$idEn = (string) file_get_contents($project . '/docs/en/identity.html');
idCheck(str_contains($idDe, 'SMF_WEBUI_OIDC_ISSUER') && str_contains($idEn, 'SMF_WEBUI_OIDC_ISSUER'), 'oidc env checklist');
idCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/FrontController.php'), 'oidc_error_title')
    || str_contains((string) file_get_contents($project . '/webui/src/Core/FrontController.php'), 'oidcErrorPage'), 'oidc error page');
idCheck(str_contains((string) file_get_contents($project . '/webui/src/Core/UserStore.php'), 'regenerateTotpRecovery'), 'totp recovery regenerate');
foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['oidc_error_title', 'oidc_back_to_login', 'totp_recovery_regenerate', 'totp_throttled'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        idCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}
echo "Identity contracts passed.\n";
