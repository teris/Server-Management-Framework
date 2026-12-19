<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Throwable;
use function Smf\WebUi\Core\t;

/** Login, 2FA, OIDC and logout HTTP handling extracted from FrontController. */
final class AuthHttpFlow
{
    /**
     * Redirects and exits on success. Returns a problem payload when a flow
     * ran and failed, or null when no auth route handled the request.
     *
     * @return array{problem: ?string, oidcErrorPage: bool}|null
     */
    public static function handle(
        string $routeId,
        bool $submitted,
        Auth $auth,
        DatabaseManager $database,
        SessionStore $sessions,
        UserStore $userStore,
        LanguageManager $language,
        string $usersPath,
        string $stateDir
    ): ?array {
        if ($submitted && $routeId === 'login' && $auth->role() === null) {
            return self::login($auth, $database, $sessions, $language);
        }
        if ($submitted && $routeId === 'login-2fa' && $auth->role() === null) {
            return self::login2fa($auth, $database, $sessions, $userStore, $language, $usersPath, $stateDir);
        }
        if ($routeId === 'login-oidc' && $auth->role() === null) {
            return self::beginOidc($database);
        }
        if ($routeId === 'oidc-callback' && $auth->role() === null) {
            return self::completeOidc($auth, $database, $sessions, $userStore, $language, $usersPath, $stateDir);
        }
        if ($submitted && $routeId === 'logout' && ($auth->role() !== null || $auth->pending2faUsername() !== null)) {
            if ($auth->role() !== null) {
                $sessions->closeCurrent($auth);
            }
            $auth->logout();
            header('Location: /', true, 303);
            exit;
        }
        return null;
    }

    private static function login(Auth $auth, DatabaseManager $database, SessionStore $sessions, LanguageManager $language): array
    {
        $loginAddr = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '';
        $loginUser = is_string($_POST['username'] ?? null) ? substr($_POST['username'], 0, 128) : '';
        $login = $auth->attemptLogin(
            $_POST['username'] ?? null,
            $_POST['password'] ?? null,
            $loginAddr,
            Totp::featureEnabled($database)
        );
        if ($login === 'ok') {
            $sessions->register($auth);
            $_SESSION['language'] = $database->setting('language:' . $auth->username(), $language->getCurrentLanguage());
            header('Location: /', true, 303);
            exit;
        }
        if ($login === 'pending_2fa') {
            header('Location: ?route=login-2fa', true, 303);
            exit;
        }
        http_response_code($login === 'throttled' ? 429 : 401);
        $database->record($loginUser !== '' ? $loginUser : 'anonymous', 'webui', $login === 'throttled' ? 'login_throttled' : 'login_failed', $loginAddr !== '' ? $loginAddr : 'unknown', false, null);
        return self::result(t($login === 'throttled' ? 'login_throttled' : 'login_failed'));
    }

    private static function login2fa(
        Auth $auth,
        DatabaseManager $database,
        SessionStore $sessions,
        UserStore $userStore,
        LanguageManager $language,
        string $usersPath,
        string $stateDir
    ): array {
        if ($auth->pending2faUsername() === null) {
            header('Location: /', true, 303);
            exit;
        }
        $totpAddr = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '';
        $pendingUser = (string) $auth->pending2faUsername();
        $result = $auth->completeTotpLogin(View::text('totp_code'), $userStore, $totpAddr);
        if ($result === 'ok') {
            $auth = Auth::fromFile($usersPath, $stateDir);
            $sessions->register($auth);
            $_SESSION['language'] = $database->setting('language:' . $auth->username(), $language->getCurrentLanguage());
            header('Location: /', true, 303);
            exit;
        }
        http_response_code($result === 'throttled' ? 429 : 401);
        $database->record($pendingUser, 'webui', $result === 'throttled' ? 'totp_throttled' : ($result === 'expired' ? 'totp_expired' : 'totp_failed'), $totpAddr !== '' ? $totpAddr : 'unknown', false, null);
        return self::result(t($result === 'throttled' ? 'totp_throttled' : ($result === 'expired' ? 'totp_expired' : 'totp_invalid')));
    }

    private static function beginOidc(DatabaseManager $database): array
    {
        if (!OidcClient::available($database)) {
            http_response_code(404);
            return self::result(t('oidc_unavailable'), true);
        }
        try {
            header('Location: ' . OidcClient::beginLogin(), true, 302);
            exit;
        } catch (Throwable) {
            http_response_code(502);
            return self::result(t('oidc_unavailable'), true);
        }
    }

    private static function completeOidc(
        Auth $auth,
        DatabaseManager $database,
        SessionStore $sessions,
        UserStore $userStore,
        LanguageManager $language,
        string $usersPath,
        string $stateDir
    ): array {
        if (!OidcClient::available($database)) {
            http_response_code(404);
            return self::result(t('oidc_unavailable'), true);
        }
        try {
            $code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
            $oidcState = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
            $claims = OidcClient::completeLogin($code, $oidcState);
            $username = $userStore->findByOidcSub($claims['sub']);
            if ($username === null && $claims['username'] !== '' && isset($auth->rawUsers()[$claims['username']])) {
                $username = $claims['username'];
            }
            if ($username === null) {
                throw new RuntimeException('oidc_user_unknown');
            }
            $mapped = OidcClient::mapRole($claims['groups']);
            $record = $userStore->linkOidc($username, $claims['sub'], $mapped);
            $auth->establishSession($username, $record, 'oidc');
            $auth = Auth::fromFile($usersPath, $stateDir);
            $sessions->register($auth);
            $_SESSION['language'] = $database->setting('language:' . $auth->username(), $language->getCurrentLanguage());
            $database->record($auth->username(), '', 'oidc_login', $username, true, null);
            header('Location: /', true, 303);
            exit;
        } catch (Throwable $oidcError) {
            http_response_code(401);
            $key = $oidcError->getMessage();
            $oidcKey = in_array($key, ['oidc_state_invalid', 'oidc_user_unknown', 'oidc_user_disabled', 'oidc_unavailable'], true) ? $key : 'oidc_login_failed';
            $database->record('anonymous', 'webui', 'oidc_login_failed', $oidcKey, false, null);
            return self::result(t($oidcKey), true);
        }
    }

    /** @return array{problem: string, oidcErrorPage: bool} */
    private static function result(string $problem, bool $oidcErrorPage = false): array
    {
        return ['problem' => $problem, 'oidcErrorPage' => $oidcErrorPage];
    }
}
