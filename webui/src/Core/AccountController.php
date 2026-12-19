<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use DateTimeZone;
use RuntimeException;

final class AccountController
{
    public static function show(string $route, Auth $auth, UserStore $store, DatabaseManager $database, bool $submitted, string $stateDirectory = ''): void
    {
        $actor = $auth->username();
        if ($actor === '' || ($route === 'users' && !$auth->allows('users'))) {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $view = $_GET['view'] ?? '';
        $target = $route === 'profile' ? $actor : ($_GET['user'] ?? '');
        if (!is_string($target) || !is_string($view)) throw new RuntimeException('user_invalid');
        if ($route === 'users' && !in_array($view, ['', 'create', 'edit', 'delete', 'invite'], true)) throw new RuntimeException('user_invalid');
        $error = null;
        $inviteOnce = null;
        $sessions = new SessionStore($database);
        if ($submitted) {
            try {
                $action = View::text('action');
                $revision = View::text('revision');
                if ($route === 'profile') {
                    if ($action === 'password') {
                        ActionPolicy::confirmation();
                        self::passwordsMatch();
                        $record = $store->changePassword(View::text('current_password'), View::text('password'), $revision, $auth);
                        $auth->adoptCredential($record);
                        $sessions->renewCurrent($actor);
                        $notice = 'password_saved';
                        $event = 'password_updated';
                    } elseif ($action === 'revoke_sessions') {
                        ActionPolicy::confirmation();
                        $record = $store->revokeOtherSessions($revision, $auth);
                        $auth->adoptCredential($record);
                        $sessions->renewCurrent($actor);
                        $notice = 'sessions_revoked_notice';
                        $event = 'sessions_revoked';
                    } elseif ($action === 'revoke_session') {
                        ActionPolicy::confirmation();
                        $sessions->revoke($auth, View::text('session_key'));
                        $notice = 'session_revoked_notice';
                        $event = 'session_revoked';
                    } elseif ($action === 'profile') {
                        $language = View::text('language');
                        if (!in_array($language, ['de', 'en'], true)) throw new RuntimeException('profile_invalid');
                        $store->saveProfile(self::fields(), $revision, $auth);
                        $database->saveSetting('language:' . $actor, $language);
                        $_SESSION['language'] = $language;
                        $notice = 'profile_saved';
                        $event = 'profile_updated';
                    } elseif ($action === 'totp_begin') {
                        if (!Totp::featureEnabled($database)) {
                            throw new RuntimeException('totp_disabled');
                        }
                        if (($store->get($actor)['totp_enabled'] ?? false) === true) {
                            throw new RuntimeException('totp_already_enabled');
                        }
                        $_SESSION['totp_setup_secret'] = Totp::generateSecret();
                        $_SESSION['notice'] = 'totp_setup_ready';
                        header('Location: ' . View::url('profile'), true, 303);
                        return;
                    } elseif ($action === 'totp_enable') {
                        ActionPolicy::confirmation();
                        if (!Totp::featureEnabled($database)) {
                            throw new RuntimeException('totp_disabled');
                        }
                        $secret = $_SESSION['totp_setup_secret'] ?? '';
                        if (!is_string($secret) || $secret === '') {
                            throw new RuntimeException('totp_setup_missing');
                        }
                        $enabled = $store->enableTotp($secret, View::text('totp_code'), $revision, $auth);
                        unset($_SESSION['totp_setup_secret']);
                        $_SESSION['totp_recovery_once'] = $enabled['recovery'];
                        $notice = 'totp_enabled_notice';
                        $event = 'totp_enabled';
                    } elseif ($action === 'totp_disable') {
                        ActionPolicy::confirmation();
                        $store->disableTotp(View::text('current_password'), $revision, $auth);
                        unset($_SESSION['totp_setup_secret'], $_SESSION['totp_recovery_once']);
                        $notice = 'totp_disabled_notice';
                        $event = 'totp_disabled';
                    } elseif ($action === 'totp_recovery_regenerate') {
                        ActionPolicy::confirmation();
                        $_SESSION['totp_recovery_once'] = $store->regenerateTotpRecovery(View::text('current_password'), $revision, $auth);
                        $notice = 'totp_recovery_regenerated';
                        $event = 'totp_recovery_regenerate';
                    } elseif ($action === 'api_token_create') {
                        ActionPolicy::confirmation();
                        $scopes = self::selectedTokenScopes($auth);
                        $boundIp = View::text('bound_ip');
                        $boundIp = $boundIp === '' ? null : $boundIp;
                        $created = (new ApiTokenStore($database))->create($actor, View::text('token_name'), $scopes, null, $boundIp);
                        $_SESSION['api_token_once'] = [
                            'token' => $created['token'],
                            'name' => $created['name'],
                            'prefix' => $created['token_prefix'],
                            'scopes' => $created['scopes'],
                        ];
                        $notice = 'api_token_created_once';
                        $event = 'api_token_create';
                        $target = $created['id'];
                    } elseif ($action === 'api_token_revoke') {
                        ActionPolicy::confirmation();
                        $tokenId = View::text('token_id');
                        if (!(new ApiTokenStore($database))->revoke($actor, $tokenId)) {
                            throw new RuntimeException('api_token_not_found');
                        }
                        $notice = 'api_token_revoked_notice';
                        $event = 'api_token_revoke';
                        $target = $tokenId;
                    } elseif ($action === 'device_delete') {
                        ActionPolicy::confirmation();
                        $deviceId = View::text('device_id');
                        if (!(new DeviceStore($database))->delete($actor, $deviceId)) {
                            throw new RuntimeException('device_not_found');
                        }
                        $notice = 'device_deleted_notice';
                        $event = 'device_delete';
                        $target = $deviceId;
                    } elseif ($action === 'sync_device_delete') {
                        ActionPolicy::confirmation();
                        $deviceId = View::text('device_id');
                        if (!(new SyncDeviceStore($database))->deleteForUser($actor, $deviceId)) {
                            throw new RuntimeException('sync_device_not_found');
                        }
                        $notice = 'sync_device_deleted_notice';
                        $event = 'sync_device_delete';
                        $target = $deviceId;
                    } elseif ($action === 'device_optin') {
                        ActionPolicy::confirmation();
                        $deviceId = View::text('device_id');
                        $enabled = ($_POST['push_enabled'] ?? '') === '1';
                        if (!(new DeviceStore($database))->setEnabled($actor, $deviceId, $enabled)) {
                            throw new RuntimeException('device_not_found');
                        }
                        $notice = $enabled ? 'device_push_enabled_notice' : 'device_push_disabled_notice';
                        $event = 'device_optin';
                        $target = $deviceId;
                    } else {
                        throw new RuntimeException('action_forbidden');
                    }
                } else {
                    ActionPolicy::confirmation();
                    if ($action === 'delete') {
                        if (!hash_equals($target, View::text('target_name'))) throw new RuntimeException('confirmation_required');
                        $jobs=$database->getConnection()->prepare("SELECT id FROM webui_host_jobs WHERE owner=? AND state IN ('queued','connecting','running')");$jobs->execute([$target]);
                        if($jobs->fetchColumn()!==false)throw new RuntimeException('user_active_jobs');
                        $store->delete($target, $revision, $auth);
                        $database->getConnection()->prepare('DELETE FROM webui_sessions WHERE username=?')->execute([$target]);
                        $database->getConnection()->prepare('DELETE FROM webui_host_jobs WHERE owner=?')->execute([$target]);
                        $database->getConnection()->prepare('DELETE FROM webui_analytics_memberships WHERE username=?')->execute([$target]);
                        $database->getConnection()->prepare('DELETE FROM webui_settings WHERE setting_key = ?')->execute(['language:' . $target]);
                        $notice = 'user_deleted';
                        $event = 'user_delete';
                    } elseif ($action === 'invite') {
                        if ($target === '' || $target === $actor) {
                            throw new RuntimeException('user_invalid');
                        }
                        $store->get($target);
                        $invite = PasswordInvite::issue($stateDirectory, $target, $actor);
                        $database->record($actor, '', 'password_invite_issued', $target, true, ['invite_id' => $invite['id']]);
                        $_SESSION['notice'] = 'invite_created';
                        $_SESSION['invite_once'] = [
                            'username' => $invite['username'],
                            'url' => $invite['url'],
                            'expires_at' => $invite['expires_at'],
                            'id' => $invite['id'],
                        ];
                        header('Location: ' . View::url('users', ['view' => 'edit', 'user' => $target]), true, 303);
                        return;
                    } elseif (in_array($action, ['create', 'update'], true)) {
                        if ($action === 'create') {
                            $target = View::text('username');
                        }
                        $withInvite = $action === 'create' && ($_POST['create_invite'] ?? '') === '1';
                        if ($withInvite) {
                            if (View::text('password') !== '' || View::text('password_confirm') !== '') {
                                throw new RuntimeException('invite_password_conflict');
                            }
                            $password = bin2hex(random_bytes(24));
                        } else {
                            self::passwordsMatch();
                            $password = View::text('password');
                            if ($action === 'create' && $password === '') {
                                throw new RuntimeException('password_policy');
                            }
                        }
                        $event = $store->save($target, self::fields() + [
                            'role' => View::text('role'), 'enabled' => ($_POST['enabled'] ?? '') === '1', 'password' => $password,
                        ], $revision, $auth, $action === 'create');
                        $notice = 'user_saved';
                        if ($withInvite) {
                            $invite = PasswordInvite::issue($stateDirectory, $target, $actor);
                            $database->record($actor, '', 'password_invite_issued', $target, true, ['invite_id' => $invite['id']]);
                            $_SESSION['invite_once'] = [
                                'username' => $invite['username'],
                                'url' => $invite['url'],
                                'expires_at' => $invite['expires_at'],
                                'id' => $invite['id'],
                            ];
                            $notice = 'invite_created';
                        }
                    } else {
                        throw new RuntimeException('action_forbidden');
                    }
                }
                $database->record($actor, '', $event, $target, true);
                $_SESSION['notice'] = $notice;
                header('Location: ' . View::url($route), true, 303);
                return;
            } catch (\Throwable $exception) {
                $error = $exception->getMessage() === 'password_policy'
                    ? t('password_policy', ['min' => PasswordPolicy::minimumLength(), 'max' => PasswordPolicy::MAXIMUM_BYTES])
                    : View::error($exception);
            }
        }
        $revision = $store->revision();
        $passwordPolicyError = false;
        try {
            $passwordMinimum = PasswordPolicy::minimumLength();
        } catch (RuntimeException) {
            $passwordMinimum = PasswordPolicy::DEFAULT_MINIMUM;
            $passwordPolicyError = true;
        }
        $passwordPolicyText = t('password_policy', ['min' => $passwordMinimum, 'max' => PasswordPolicy::MAXIMUM_BYTES]);
        $zones = DateTimeZone::listIdentifiers();
        if ($route === 'profile') {
            $activeSessions = $sessions->all($auth);
            $record = $store->get($actor);
            $selectedLanguage = $_SESSION['language'] ?? $database->setting('language:' . $actor, 'de');
            $totpFeature = Totp::featureEnabled($database);
            $totpSetupSecret = is_string($_SESSION['totp_setup_secret'] ?? null) ? $_SESSION['totp_setup_secret'] : '';
            $totpSetupUri = $totpSetupSecret !== '' ? Totp::provisioningUri($totpSetupSecret, $actor) : '';
            $totpSetupQr = '';
            if ($totpSetupSecret !== '') {
                try {
                    $totpSetupQr = Totp::provisioningQrSvg($totpSetupSecret, $actor);
                } catch (\Throwable) {
                    $totpSetupQr = '';
                }
            }
            $totpRecoveryOnce = null;
            if (isset($_SESSION['totp_recovery_once']) && is_array($_SESSION['totp_recovery_once'])) {
                $totpRecoveryOnce = $_SESSION['totp_recovery_once'];
                unset($_SESSION['totp_recovery_once']);
            }
            $apiTokenOnce = null;
            $apiTokenPairingQr = '';
            $apiTokenPairingUri = '';
            if (isset($_SESSION['api_token_once']) && is_array($_SESSION['api_token_once'])) {
                $apiTokenOnce = $_SESSION['api_token_once'];
                unset($_SESSION['api_token_once']);
                $onceToken = (string) ($apiTokenOnce['token'] ?? '');
                if ($onceToken !== '') {
                    try {
                        $apiTokenPairingUri = ClientPairing::uri(PublicUrl::base(), $onceToken);
                        $apiTokenPairingQr = ClientPairing::qrSvg(PublicUrl::base(), $onceToken);
                    } catch (\Throwable) {
                        $apiTokenPairingUri = '';
                        $apiTokenPairingQr = '';
                    }
                }
            }
            $apiTokens = (new ApiTokenStore($database))->listForUser($actor);
            $apiTokenScopes = self::allowedTokenScopes($auth);
            $pushDevices = (new DeviceStore($database))->listForUser($actor);
            $syncPrograms = (new SyncDeviceStore($database))->listForUser($actor);
            $pushFcmEnabled = PushOutbox::enabled();
            $sseEnabled = LiveStream::enabled();
            require dirname(__DIR__, 2) . '/views/profile.php';
        } else {
            $users = $store->all();
            $record = $view === 'create' ? ['username' => '', 'role' => 'viewer', 'enabled' => true, 'display_name' => '', 'email' => '', 'timezone' => 'Europe/Berlin']
                : ($target !== '' ? $store->get($target) : null);
            if (isset($_SESSION['invite_once']) && is_array($_SESSION['invite_once'])) {
                $inviteOnce = $_SESSION['invite_once'];
                unset($_SESSION['invite_once']);
            }
            require dirname(__DIR__, 2) . '/views/users.php';
        }
    }

    public static function passwordSetup(Auth $auth, UserStore $store, DatabaseManager $database, string $stateDirectory, bool $submitted): void
    {
        if ($auth->role() !== null) {
            header('Location: ' . View::url('profile'), true, 303);
            return;
        }
        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        if ($token === '' && is_string($_POST['token'] ?? null)) {
            $token = trim($_POST['token']);
        }
        $error = null;
        $invite = PasswordInvite::inspect($stateDirectory, $token);
        if ($submitted) {
            try {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                ActionPolicy::confirmation();
                self::passwordsMatch();
                $username = PasswordInvite::consume($stateDirectory, $token, View::text('password'), $store);
                $database->record($username, '', 'password_invite_used', $username, true);
                $_SESSION['notice'] = 'invite_password_saved';
                header('Location: ?route=login', true, 303);
                return;
            } catch (\Throwable $exception) {
                $error = $exception->getMessage() === 'password_policy'
                    ? t('password_policy', ['min' => PasswordPolicy::minimumLength(), 'max' => PasswordPolicy::MAXIMUM_BYTES])
                    : View::error($exception);
                $invite = PasswordInvite::inspect($stateDirectory, $token);
            }
        }
        $passwordPolicyError = false;
        try {
            $passwordMinimum = PasswordPolicy::minimumLength();
        } catch (RuntimeException) {
            $passwordMinimum = PasswordPolicy::DEFAULT_MINIMUM;
            $passwordPolicyError = true;
        }
        $passwordPolicyText = t('password_policy', ['min' => $passwordMinimum, 'max' => PasswordPolicy::MAXIMUM_BYTES]);
        require dirname(__DIR__, 2) . '/views/password-setup.php';
    }

    private static function fields(): array
    {
        return ['display_name' => View::text('display_name'), 'email' => View::text('email'), 'timezone' => View::text('timezone')];
    }

    private static function passwordsMatch(): void
    {
        if (!hash_equals(View::text('password'), View::text('password_confirm'))) throw new RuntimeException('password_mismatch');
    }

    /** Scopes the current session user may grant to a personal API token. */
    public static function allowedTokenScopes(Auth $auth): array
    {
        $scopes = [];
        if ($auth->allows('view') || $auth->allows('analytics')) {
            $scopes[] = 'read';
        }
        // CS1: sync requires configure (connection source of truth) — not granted by read alone.
        if ($auth->allows('configure')) {
            $scopes[] = 'sync';
        }
        if ($auth->allows('operate')) {
            $scopes[] = 'operate';
        }
        if ($auth->allows('users') || $auth->allows('configure')) {
            $scopes[] = 'admin';
        }
        return $scopes;
    }

    /** @return list<string> */
    private static function selectedTokenScopes(Auth $auth): array
    {
        $allowed = self::allowedTokenScopes($auth);
        if ($allowed === []) {
            throw new RuntimeException('action_forbidden');
        }
        $raw = $_POST['scopes'] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }
        $selected = [];
        foreach ($raw as $scope) {
            if (is_string($scope) && in_array($scope, $allowed, true)) {
                $selected[] = $scope;
            }
        }
        $selected = array_values(array_unique($selected));
        if ($selected === []) {
            // Default: narrowest available scope (usually read) for companion clients.
            $selected = [in_array('read', $allowed, true) ? 'read' : $allowed[0]];
        }
        return $selected;
    }
}
