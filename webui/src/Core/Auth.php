<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class Auth
{
    private const PERMISSIONS = [
        'viewer' => ['view'],
        'operator' => ['view', 'operate'],
        'admin' => ['view', 'operate', 'raw', 'configure'],
    ];

    public function __construct(private readonly array $users, private readonly string $stateDirectory) {}

    public static function fromFile(string $file, string $stateDirectory): self
    {
        $contents = @file_get_contents($file);
        $users = $contents === false ? [] : json_decode($contents, true);
        return new self(is_array($users) ? $users : [], $stateDirectory);
    }

    public function role(): ?string
    {
        $user = $_SESSION['user'] ?? '';
        $record = $this->users[$user] ?? [];
        $role = $record['role'] ?? '';
        $hash = $record['password_hash'] ?? '';
        return isset(self::PERMISSIONS[$role]) && is_string($hash)
            && hash_equals($_SESSION['credential'] ?? '', hash('sha256', $hash))
            ? $role : null;
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, self::PERMISSIONS[$this->role()] ?? [], true);
    }

    public function login(mixed $username, mixed $password, string $address): bool
    {
        if (!is_string($username) || !is_string($password) || strlen($username) > 128 || strlen($password) > 72 || str_contains($password, "\0")) {
            return false;
        }
        if (!is_dir($this->stateDirectory) && !@mkdir($this->stateDirectory, 0700, true) && !is_dir($this->stateDirectory)) {
            return false;
        }
        $file = @fopen($this->stateDirectory . '/login-' . hash('sha256', $address), 'c+');
        if ($file === false) {
            return false;
        }
        try {
            if (!flock($file, LOCK_EX)) {
                return false;
            }
            $window = json_decode(stream_get_contents($file), true) ?? [];
            if (time() - ($window['start'] ?? 0) >= 300) {
                $window = ['start' => time(), 'count' => 0];
            }
            if ($window['count'] >= 10) {
                return false;
            }
            $window['count']++;
            rewind($file);
            if (!ftruncate($file, 0) || fwrite($file, json_encode($window, JSON_THROW_ON_ERROR)) === false || !fflush($file)) {
                return false;
            }
            $record = $this->users[$username] ?? [];
            $hash = $record['password_hash'] ?? null;
            $fallback = '$2y$10$VYieESruTmq5bQzCyzGrtOxKqWNjPs1JHQrj86EyQbgUW3M7kCxvi';
            $matches = password_verify($password, is_string($hash) ? $hash : $fallback);
            if (!$matches || !is_string($hash) || !isset(self::PERMISSIONS[$record['role'] ?? ''])) {
                return false;
            }
            session_regenerate_id(true);
            $_SESSION = [
                'user' => $username,
                'credential' => hash('sha256', $hash),
                'last_seen' => time(),
            ];
            return true;
        } finally {
            fclose($file);
        }
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
