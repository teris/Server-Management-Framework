<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use DateTimeZone;
use RuntimeException;

/** Atomic local WebUI account storage, compatible with the original user file. */
final class UserStore
{
    public const ROLES = ['admin', 'operator', 'viewer', 'analytics'];

    public function __construct(private readonly string $path) {}

    private function source(): string
    {
        $text = @file_get_contents($this->path);
        if ($text === false) throw new RuntimeException('users_unavailable');
        return $text;
    }

    private static function decode(string $text): array
    {
        $object = json_decode($text, false);
        if (!is_object($object)) throw new RuntimeException('users_unavailable');
        return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    }

    public function revision(): string { return hash('sha256', $this->source()); }

    public function all(): array
    {
        $rows = [];
        foreach (self::decode($this->source()) as $username => $record) {
            if (is_array($record)) $rows[$username] = self::publicRecord((string) $username, $record);
        }
        ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);
        return $rows;
    }

    public function get(string $username): array
    {
        return $this->all()[$username] ?? throw new RuntimeException('user_missing');
    }

    private static function publicRecord(string $username, array $record): array
    {
        return [
            'username' => $username, 'role' => $record['role'] ?? 'viewer', 'enabled' => ($record['enabled'] ?? true) === true,
            'display_name' => $record['display_name'] ?? '', 'email' => $record['email'] ?? '',
            'timezone' => $record['timezone'] ?? 'Europe/Berlin',
            'totp_enabled' => Totp::userEnabled($record),
            'oidc_linked' => is_string($record['oidc_sub'] ?? null) && $record['oidc_sub'] !== '',
        ];
    }

    /** Raw account row including secrets – callers must not expose to HTML/JSON APIs. */
    public function rawRecord(string $username): array
    {
        $users = self::decode($this->source());
        if (!isset($users[$username]) || !is_array($users[$username])) {
            throw new RuntimeException('user_missing');
        }
        return $users[$username];
    }

    /** Find username by OIDC subject. */
    public function findByOidcSub(string $sub): ?string
    {
        if ($sub === '') {
            return null;
        }
        foreach (self::decode($this->source()) as $username => $record) {
            if (is_array($record) && ($record['oidc_sub'] ?? null) === $sub) {
                return (string) $username;
            }
        }
        return null;
    }

    /**
     * Enable TOTP after the user confirmed a valid code for the pending secret.
     * @return array{secret:string,uri:string,recovery:list<string>}
     */
    public function enableTotp(string $secret, string $code, string $revision, Auth $auth): array
    {
        if (!Totp::verify($secret, $code)) {
            throw new RuntimeException('totp_invalid');
        }
        $recovery = Totp::generateRecoveryCodes();
        $hashes = Totp::hashRecoveryCodes($recovery);
        $this->mutate($revision, $auth, false, static function (&$users, $actor) use ($secret, $hashes): array {
            $users[$actor]['totp_secret'] = $secret;
            $users[$actor]['totp_enabled'] = true;
            $users[$actor]['totp_recovery_hashes'] = $hashes;
            return [];
        });
        return [
            'secret' => $secret,
            'uri' => Totp::provisioningUri($secret, $auth->username()),
            'recovery' => $recovery,
        ];
    }

    public function disableTotp(string $password, string $revision, Auth $auth): void
    {
        $this->mutate($revision, $auth, false, static function (&$users, $actor) use ($password): array {
            if (!password_verify($password, $users[$actor]['password_hash'] ?? '')) {
                throw new RuntimeException('current_password_wrong');
            }
            unset($users[$actor]['totp_secret'], $users[$actor]['totp_recovery_hashes']);
            $users[$actor]['totp_enabled'] = false;
            return [];
        });
    }

    /**
     * Rotate recovery codes without disabling TOTP. Returns plaintext codes once.
     * @return list<string>
     */
    public function regenerateTotpRecovery(string $password, string $revision, Auth $auth): array
    {
        $recovery = Totp::generateRecoveryCodes();
        $hashes = Totp::hashRecoveryCodes($recovery);
        $this->mutate($revision, $auth, false, static function (&$users, $actor) use ($password, $hashes): array {
            if (!password_verify($password, $users[$actor]['password_hash'] ?? '')) {
                throw new RuntimeException('current_password_wrong');
            }
            if (($users[$actor]['totp_enabled'] ?? false) !== true) {
                throw new RuntimeException('totp_not_enabled');
            }
            $users[$actor]['totp_recovery_hashes'] = $hashes;
            return [];
        });
        return $recovery;
    }

    /** @param list<string> $hashes */
    public function replaceTotpRecovery(string $username, array $hashes): void
    {
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('users_unavailable');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('users_unavailable');
            }
            $users = self::decode($this->source());
            if (!isset($users[$username]) || !is_array($users[$username])) {
                throw new RuntimeException('user_missing');
            }
            $users[$username]['totp_recovery_hashes'] = array_values($hashes);
            $temporary = tempnam(dirname($this->path), '.users-');
            if ($temporary === false) {
                throw new RuntimeException('users_unavailable');
            }
            try {
                $json = json_encode((object) $users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->path)) {
                    throw new RuntimeException('users_unavailable');
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    public function linkOidc(string $username, string $sub, ?string $role = null): array
    {
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('users_unavailable');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('users_unavailable');
            }
            $users = self::decode($this->source());
            if (!isset($users[$username]) || !is_array($users[$username])) {
                throw new RuntimeException('user_missing');
            }
            if (($users[$username]['enabled'] ?? true) !== true) {
                throw new RuntimeException('oidc_user_disabled');
            }
            $users[$username]['oidc_sub'] = substr($sub, 0, 255);
            if ($role !== null && in_array($role, self::ROLES, true) && $role !== ($users[$username]['role'] ?? '')) {
                $users[$username]['role'] = $role;
                $users[$username]['session_version'] = bin2hex(random_bytes(16));
            }
            $temporary = tempnam(dirname($this->path), '.users-');
            if ($temporary === false) {
                throw new RuntimeException('users_unavailable');
            }
            try {
                $json = json_encode((object) $users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->path)) {
                    throw new RuntimeException('users_unavailable');
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
            return $users[$username];
        } finally {
            fclose($lock);
        }
    }

    public static function password(string $password): string
    {
        return PasswordPolicy::hash($password);
    }

    private static function profile(array $input): array
    {
        $name = trim($input['display_name'] ?? '');
        $email = trim($input['email'] ?? '');
        $zone = $input['timezone'] ?? 'Europe/Berlin';
        if (!is_string($name) || !preg_match('/^[^\x00-\x1f\x7f]{0,120}$/uD', $name)
            || !is_string($email) || strlen($email) > 254 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))
            || !is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(), true)) {
            throw new RuntimeException('profile_invalid');
        }
        return ['display_name' => $name, 'email' => $email, 'timezone' => $zone];
    }

    private function mutate(string $revision, Auth $auth, bool $admin, callable $update): array
    {
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) throw new RuntimeException('users_unavailable');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('users_unavailable');
            $source = $this->source();
            if (!hash_equals(hash('sha256', $source), $revision)) throw new RuntimeException('users_changed');
            $users = self::decode($source);
            $actor = $auth->username();
            $freshAuth = new Auth($users, '');
            if ($actor === '' || $freshAuth->username() !== $actor || ($admin && !$freshAuth->allows('users'))) {
                throw new RuntimeException('action_forbidden');
            }
            $result = $update($users, $actor);
            $admins = array_filter($users, static fn ($user) => ($user['role'] ?? '') === 'admin' && ($user['enabled'] ?? true) === true);
            if (!$admins) throw new RuntimeException('last_admin_required');
            $temporary = tempnam(dirname($this->path), '.users-');
            if ($temporary === false) throw new RuntimeException('users_unavailable');
            try {
                $json = json_encode((object) $users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->path)) {
                    throw new RuntimeException('users_unavailable');
                }
            } finally {
                if (is_file($temporary)) @unlink($temporary);
            }
            return $result;
        } finally {
            fclose($lock);
        }
    }

    public function save(string $username, array $input, string $revision, Auth $auth, bool $create): string
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $username) || !in_array($input['role'] ?? '', self::ROLES, true)) {
            throw new RuntimeException('user_invalid');
        }
        $profile = self::profile($input);
        $password = $input['password'] ?? '';
        $hash = ($password !== '' || $create) ? self::password($password) : null;
        $result = $this->mutate($revision, $auth, true, static function (&$users, $actor) use ($username, $input, $profile, $hash, $create): array {
            if ($create && isset($users[$username])) throw new RuntimeException('user_exists');
            if (!$create && !isset($users[$username])) throw new RuntimeException('user_missing');
            $old = $users[$username] ?? [];
            $enabled = ($input['enabled'] ?? false) === true;
            if ($username === $actor && (!$enabled || $input['role'] !== $old['role'] || $hash !== null)) throw new RuntimeException('user_self_protection');
            $record = array_replace($old, $profile, ['role' => $input['role'], 'enabled' => $enabled]);
            if ($hash !== null) $record['password_hash'] = $hash;
            if ($create || $hash !== null || $record['role'] !== ($old['role'] ?? '') || $enabled !== ($old['enabled'] ?? true)) {
                $record['session_version'] = bin2hex(random_bytes(16));
            }
            $users[$username] = $record;
            $event = $create ? 'user_create' : 'user_update';
            if (!$create && $enabled !== ($old['enabled'] ?? true)) $event = $enabled ? 'user_enable' : 'user_disable';
            return ['event' => $event];
        });
        return $result['event'];
    }

    public function delete(string $username, string $revision, Auth $auth): void
    {
        $this->mutate($revision, $auth, true, static function (&$users, $actor) use ($username): array {
            if (!isset($users[$username])) throw new RuntimeException('user_missing');
            if ($username === $actor) throw new RuntimeException('user_self_protection');
            unset($users[$username]);
            return [];
        });
    }

    public function saveProfile(array $input, string $revision, Auth $auth): void
    {
        $profile = self::profile($input);
        $this->mutate($revision, $auth, false, static function (&$users, $actor) use ($profile): array {
            $users[$actor] = array_replace($users[$actor], $profile);
            return [];
        });
    }

    public function changePassword(string $current, string $password, string $revision, Auth $auth): array
    {
        $hash = self::password($password);
        return $this->mutate($revision, $auth, false, static function (&$users, $actor) use ($current, $hash): array {
            if (!password_verify($current, $users[$actor]['password_hash'])) throw new RuntimeException('current_password_wrong');
            $users[$actor]['password_hash'] = $hash;
            $users[$actor]['session_version'] = bin2hex(random_bytes(16));
            return $users[$actor];
        });
    }

    public function revokeOtherSessions(string $revision, Auth $auth): array
    {
        return $this->mutate($revision, $auth, false, static function (&$users, $actor): array {
            $users[$actor]['session_version'] = bin2hex(random_bytes(16));
            return $users[$actor];
        });
    }

    /**
     * Sets a password after PasswordInvite validated the one-time token.
     * Bumps session_version so existing sessions become invalid.
     */
    public function applyInvitePassword(string $username, string $password): array
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $username)) {
            throw new RuntimeException('user_invalid');
        }
        $hash = self::password($password);
        $lock = @fopen($this->path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('users_unavailable');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('users_unavailable');
            }
            $source = $this->source();
            $users = self::decode($source);
            if (!isset($users[$username]) || !is_array($users[$username])) {
                throw new RuntimeException('user_missing');
            }
            if (($users[$username]['enabled'] ?? true) !== true) {
                throw new RuntimeException('invite_invalid');
            }
            $users[$username]['password_hash'] = $hash;
            $users[$username]['session_version'] = bin2hex(random_bytes(16));
            $temporary = tempnam(dirname($this->path), '.users-');
            if ($temporary === false) {
                throw new RuntimeException('users_unavailable');
            }
            try {
                $json = json_encode((object) $users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
                if (!chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $this->path)) {
                    throw new RuntimeException('users_unavailable');
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
            return $users[$username];
        } finally {
            fclose($lock);
        }
    }
}
