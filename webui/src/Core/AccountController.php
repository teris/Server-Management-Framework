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
}
