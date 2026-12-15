<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, LanguageManager, PasswordInvite, PasswordPolicy, UserStore};
use function Smf\WebUi\Core\t;

require dirname(__DIR__) . '/bootstrap.php';

function accountCheck(bool $ok, string $reason): void
{
    if (!$ok) throw new RuntimeException($reason);
}
function accountReject(callable $operation, string $key): void
{
    try { $operation(); }
    catch (RuntimeException $error) {
        accountCheck($error->getMessage() === $key, 'Unexpected failure: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $key);
}

$environment = getenv('SMF_WEBUI_PASSWORD_MIN_LENGTH');
$path = tempnam(sys_get_temp_dir(), 'smf-accounts-');
try {
    putenv('SMF_WEBUI_PASSWORD_MIN_LENGTH');
    accountCheck(PasswordPolicy::minimumLength() === 12, 'Secure default');
    $unicode = str_repeat('ä', 6);
    accountCheck(password_verify($unicode, PasswordPolicy::hash($unicode)), 'UTF-8 byte length');
    accountReject(fn () => PasswordPolicy::hash(str_repeat('x', 11)), 'password_policy');
    accountReject(fn () => PasswordPolicy::hash(str_repeat('x', 73)), 'password_policy');
    accountReject(fn () => PasswordPolicy::hash(str_repeat('x', 12) . "\0"), 'password_policy');
    foreach (['0', '11', '73', '-1', '12.5', 'not-an-integer'] as $invalid) {
        putenv('SMF_WEBUI_PASSWORD_MIN_LENGTH=' . $invalid);
        accountReject(fn () => PasswordPolicy::hash(str_repeat('x', 72)), 'password_policy_configuration');
    }
    putenv('SMF_WEBUI_PASSWORD_MIN_LENGTH=72');
    accountCheck(password_verify(str_repeat('x', 72), PasswordPolicy::hash(str_repeat('x', 72))), 'Maximum minimum');
    accountReject(fn () => PasswordPolicy::hash(str_repeat('x', 71)), 'password_policy');
    putenv('SMF_WEBUI_PASSWORD_MIN_LENGTH=12');

    $record = ['role' => 'admin', 'password_hash' => PasswordPolicy::hash('fixture-account-password')];
    accountCheck(Auth::credential($record) === hash('sha256', $record['password_hash']), 'Legacy account credential');
    file_put_contents($path, json_encode(['admin' => $record], JSON_THROW_ON_ERROR));
    $auth = new Auth(['admin' => $record], sys_get_temp_dir());
    $_SESSION = ['user' => 'admin', 'credential' => Auth::credential($record)];
    $store = new UserStore($path);
    $input = ['role' => 'viewer', 'enabled' => true, 'password' => ''];
    $before = file_get_contents($path);
    accountReject(fn () => $store->save('admin', $input, $store->revision(), $auth, false), 'user_self_protection');
    accountReject(fn () => $store->save('admin', ['role' => 'admin', 'enabled' => false, 'password' => ''], $store->revision(), $auth, false), 'user_self_protection');
    accountReject(fn () => $store->delete('admin', $store->revision(), $auth), 'user_self_protection');
    accountCheck(file_get_contents($path) === $before, 'Last admin unchanged');

    $inviteState = sys_get_temp_dir() . '/smf-invite-' . bin2hex(random_bytes(4));
    @mkdir($inviteState, 0700, true);
    $store->save('invitee', [
        'role' => 'viewer', 'enabled' => true, 'password' => 'fixture-invitee-password',
        'display_name' => '', 'email' => '', 'timezone' => 'Europe/Berlin',
    ], $store->revision(), $auth, true);
    $issued = PasswordInvite::issue($inviteState, 'invitee', 'admin');
    accountCheck(isset($issued['token'], $issued['url'], $issued['id']) && preg_match('/^[a-f0-9]{64}$/D', $issued['token']) === 1, 'Invite token issued');
    $inviteFile = PasswordInvite::directory($inviteState) . DIRECTORY_SEPARATOR . $issued['id'] . '.json';
    accountCheck(is_file($inviteFile) && ((fileperms($inviteFile) & 0777) === 0600 || (PHP_OS_FAMILY === 'Windows')), 'Invite file mode 0600');
    accountCheck(!str_contains((string) file_get_contents($inviteFile), $issued['token']), 'Invite plaintext absent from disk');
    $peek = PasswordInvite::inspect($inviteState, $issued['token']);
    accountCheck($peek !== null && $peek['username'] === 'invitee', 'Invite inspect');
    PasswordInvite::consume($inviteState, $issued['token'], 'fixture-invite-new-password', $store);
    accountReject(fn () => PasswordInvite::consume($inviteState, $issued['token'], 'fixture-invite-new-password', $store), 'invite_invalid');
    $usersAfterInvite = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    accountCheck(password_verify('fixture-invite-new-password', $usersAfterInvite['invitee']['password_hash']), 'Invite password applied');
    accountCheck(PasswordInvite::inspect($inviteState, $issued['token']) === null, 'Used invite gone');
    // Re-bind session after invite password rotated invitee only; admin record unchanged.
    $adminRecord = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)['admin'];
    $_SESSION = ['user' => 'admin', 'credential' => Auth::credential($adminRecord)];
    $auth = new Auth(['admin' => $adminRecord] + array_diff_key($usersAfterInvite, ['admin' => true]), $inviteState);

    $stale = $store->revision();
    $fresh = $store->revokeOtherSessions($stale, $auth);
    accountCheck($fresh['password_hash'] === $record['password_hash'] && preg_match('/^[a-f0-9]{32}$/D', $fresh['session_version']) === 1, 'Revoke version only');
    $freshAuth = new Auth(['admin' => $fresh], sys_get_temp_dir());
    accountCheck($freshAuth->role() === null, 'Old session rejected');
    accountReject(fn () => $store->revokeOtherSessions($stale, $auth), 'users_changed');
    accountReject(fn () => $store->revokeOtherSessions($store->revision(), $auth), 'action_forbidden');
    accountCheck(!isset($store->get('admin')['password_hash']) && !isset($store->get('admin')['session_version']), 'No secrets in public records');

    foreach (['de', 'en'] as $language) {
        LanguageManager::getInstance()->setLanguage($language);
        foreach (array_merge(['permissions_matrix', 'sessions_revoked', 'user_create', 'user_update', 'user_disable', 'user_enable', 'user_delete', 'password_policy_configuration'], array_map(static fn ($permission) => 'permission_' . $permission, Auth::permissions()['admin'])) as $key) {
            accountCheck(t($key) !== $key, 'Missing account translation ' . $key);
        }
        accountCheck(!str_contains(t('password_policy', ['min' => 20, 'max' => 72]), '{'), 'Interpolated policy');
    }
    foreach (Auth::permissions() as $role => $permissions) {
        $_SESSION = ['user' => 'test', 'credential' => Auth::credential($record)];
        $roleAuth = new Auth(['test' => array_replace($record, ['role' => $role])], '');
        foreach (Auth::permissions()['admin'] as $permission) {
            accountCheck($roleAuth->allows($permission) === in_array($permission, $permissions, true), 'Permissions matrix drift');
        }
    }

    foreach (['de', 'en'] as $language) {
        LanguageManager::getInstance()->setLanguage($language);
        foreach (['invite_created', 'invite_invalid', 'permissions_analytics_help', 'sessions_own_only', 'create_with_invite'] as $key) {
            accountCheck(t($key) !== $key, 'Missing invite/session translation ' . $language . ':' . $key);
        }
    }

    echo "Account policy, role matrix, legacy sessions and administrator contracts passed.\n";
} finally {
    if (isset($inviteState) && is_dir($inviteState)) {
        foreach (glob($inviteState . '/password-invites/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($inviteState . '/password-invites');
        @rmdir($inviteState);
    }
    putenv($environment === false ? 'SMF_WEBUI_PASSWORD_MIN_LENGTH' : 'SMF_WEBUI_PASSWORD_MIN_LENGTH=' . $environment);
    @unlink($path);
    @unlink($path . '.lock');
}
