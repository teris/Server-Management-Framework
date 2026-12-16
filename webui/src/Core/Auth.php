<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class Auth
{
    private const PERMISSIONS = [
        'viewer' => ['view', 'analytics'],
        'operator' => ['view', 'operate', 'analytics'],
        'admin' => ['view', 'operate', 'raw', 'configure', 'users', 'analytics'],
        'analytics' => ['analytics'],
    ];

    private ?string $apiUsername = null;

    public function __construct(private readonly array $users, private readonly string $stateDirectory) {}

    public static function fromFile(string $file, string $stateDirectory): self
    {
        $contents = @file_get_contents($file);
        $users = $contents === false ? [] : json_decode($contents, true);
        return new self(is_array($users) ? $users : [], $stateDirectory);
    }

    /**
     * Bind a validated API-token user for this request (no session cookie mutation).
     */
    public function bindApiUser(string $username): bool
    {
        $record = $this->users[$username] ?? [];
        $role = $record['role'] ?? '';
        $hash = $record['password_hash'] ?? '';
        if (!isset(self::PERMISSIONS[$role]) || !is_string($hash) || ($record['enabled'] ?? true) !== true) {
            return false;
        }
        $this->apiUsername = $username;
        return true;
    }

    public function isApiTokenAuth(): bool
    {
        return $this->apiUsername !== null;
    }

    public function role(): ?string
    {
        if ($this->apiUsername !== null) {
            $record = $this->users[$this->apiUsername] ?? [];
            $role = $record['role'] ?? '';
            return isset(self::PERMISSIONS[$role]) && ($record['enabled'] ?? true) === true ? $role : null;
        }
        $user = $_SESSION['user'] ?? '';
        $record = $this->users[$user] ?? [];
        $role = $record['role'] ?? '';
        $hash = $record['password_hash'] ?? '';
        return isset(self::PERMISSIONS[$role]) && is_string($hash) && ($record['enabled'] ?? true) === true
            && hash_equals($_SESSION['credential'] ?? '', self::credential($record))
            ? $role : null;
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, self::PERMISSIONS[$this->role()] ?? [], true);
    }

    public static function permissions(): array
    {
        return self::PERMISSIONS;
    }

    public function username(): string
    {
        if ($this->role() === null) {
            return '';
        }
        return $this->apiUsername ?? (string) ($_SESSION['user'] ?? '');
    }

    public static function credential(array $record): string
    {
        $value = $record['password_hash'] ?? '';
        if (isset($record['session_version'])) $value .= "\0" . $record['session_version'];
        return hash('sha256', $value);
    }

    public function adoptCredential(array $record): void
    {
        session_regenerate_id(true);
        $_SESSION['credential'] = self::credential($record);
        unset($_SESSION['resource_draft'], $_SESSION['hosting_cloud_draft'], $_SESSION['connection_draft'], $_SESSION['resource_action'], $_SESSION['management_drafts'], $_SESSION['community_plans'], $_SESSION['query_draft']);
    }

    public const LOGIN_WINDOW_SECONDS = 300;
    public const LOGIN_MAX_ATTEMPTS = 10;

    /** @return 'ok'|'invalid'|'throttled' */
    public function attemptLogin(mixed $username, mixed $password, string $address): string
    {
        if (!is_string($username) || !is_string($password) || strlen($username) > 128 || strlen($password) > 72 || str_contains($password, "\0")) {
            return 'invalid';
        }
        if (!is_dir($this->stateDirectory) && !@mkdir($this->stateDirectory, 0700, true) && !is_dir($this->stateDirectory)) {
            return 'invalid';
        }
        $file = @fopen($this->stateDirectory . '/login-' . hash('sha256', $address), 'c+');
        if ($file === false) {
            return 'invalid';
        }
        try {
            if (!flock($file, LOCK_EX)) {
                return 'invalid';
            }
            $window = json_decode(stream_get_contents($file), true) ?? [];
            if (time() - ($window['start'] ?? 0) >= self::LOGIN_WINDOW_SECONDS) {
                $window = ['start' => time(), 'count' => 0];
            }
            if (($window['count'] ?? 0) >= self::LOGIN_MAX_ATTEMPTS) {
                return 'throttled';
            }
            $window['count'] = (int) ($window['count'] ?? 0) + 1;
            rewind($file);
            if (!ftruncate($file, 0) || fwrite($file, json_encode($window, JSON_THROW_ON_ERROR)) === false || !fflush($file)) {
                return 'invalid';
            }
            $record = $this->users[$username] ?? [];
            $hash = $record['password_hash'] ?? null;
            $fallback = '$2y$10$VYieESruTmq5bQzCyzGrtOxKqWNjPs1JHQrj86EyQbgUW3M7kCxvi';
            $matches = password_verify($password, is_string($hash) ? $hash : $fallback);
            if (!$matches || !is_string($hash) || !isset(self::PERMISSIONS[$record['role'] ?? '']) || ($record['enabled'] ?? true) !== true) {
                return 'invalid';
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION = [
                'user' => $username,
                'credential' => self::credential($record),
                'last_seen' => time(),
            ];
            return 'ok';
        } finally {
            fclose($file);
        }
    }

    public function login(mixed $username, mixed $password, string $address): bool
    {
        return $this->attemptLogin($username, $password, $address) === 'ok';
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
