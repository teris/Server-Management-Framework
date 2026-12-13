<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;

/** Owned session metadata. IDs are independent of PHP cookies and cannot authenticate. */
final class SessionStore
{
    private const IDLE_SECONDS = 1800;
    public function __construct(private readonly DatabaseManager $database) {}

    private static function digest(): string { return hash('sha256', $_SESSION['credential'] ?? ''); }

    public function register(Auth $auth): void
    {
        $owner = $auth->username();
        if ($owner === '') throw new RuntimeException('action_forbidden');
        $now = time();
        $this->database->getConnection()->prepare('DELETE FROM webui_sessions WHERE last_seen < ?')->execute([$now - self::IDLE_SECONDS]);
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 1024);
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'edge', str_contains($agent, 'Firefox/') => 'firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'chrome',
            str_contains($agent, 'Safari/') => 'safari', default => 'other',
        };
        $platform = match (true) {
            str_contains($agent, 'Android') => 'android', preg_match('/iPhone|iPad|iPod/', $agent) === 1 => 'ios',
            str_contains($agent, 'Windows') => 'windows', str_contains($agent, 'Macintosh') => 'macos',
            str_contains($agent, 'Linux') => 'linux', default => 'other',
        };
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        $address = filter_var($address, FILTER_VALIDATE_IP) ? $address : '';
        $id = bin2hex(random_bytes(16));
        $this->database->getConnection()->prepare('INSERT INTO webui_sessions (id, username, credential_digest, browser, platform, address, created_at, last_seen, revoked_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)')
            ->execute([$id, $owner, self::digest(), $browser, $platform, $address, $now, $now]);
        $_SESSION['session_key'] = $id;
    }

    public function resume(Auth $auth): bool
    {
        if (!isset($_SESSION['session_key'])) { $this->register($auth); return true; }
        $statement = $this->database->getConnection()->prepare('SELECT last_seen FROM webui_sessions WHERE id=? AND username=? AND credential_digest=? AND revoked_at IS NULL AND last_seen > ?');
        $statement->execute([$_SESSION['session_key'], $auth->username(), self::digest(), time() - self::IDLE_SECONDS]);
        $seen = $statement->fetchColumn();
        if ($seen === false) return false;
        // Check every request; write at most once per 30 seconds, including polling.
        if (time() - (int) $seen >= 30) {
            $this->database->getConnection()->prepare('UPDATE webui_sessions SET last_seen=? WHERE id=? AND username=? AND revoked_at IS NULL')
                ->execute([time(), $_SESSION['session_key'], $auth->username()]);
        }
        return true;
    }

    public function all(Auth $auth): array
    {
        $statement = $this->database->getConnection()->prepare('SELECT id, browser, platform, address, created_at, last_seen FROM webui_sessions WHERE username=? AND credential_digest=? AND revoked_at IS NULL AND last_seen > ? ORDER BY last_seen DESC, id');
        $statement->execute([$auth->username(), self::digest(), time() - self::IDLE_SECONDS]);
        return $statement->fetchAll();
    }

    public function revoke(Auth $auth, string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new RuntimeException('session_missing');
        if (hash_equals($_SESSION['session_key'] ?? '', $id)) throw new RuntimeException('session_current_protected');
        $statement = $this->database->getConnection()->prepare('UPDATE webui_sessions SET revoked_at=? WHERE id=? AND username=? AND credential_digest=? AND revoked_at IS NULL AND last_seen > ?');
        $statement->execute([time(), $id, $auth->username(), self::digest(), time() - self::IDLE_SECONDS]);
        if ($statement->rowCount() !== 1) throw new RuntimeException('session_missing');
    }

    public function renewCurrent(string $owner): void
    {
        $this->database->getConnection()->prepare('UPDATE webui_sessions SET credential_digest=?, last_seen=? WHERE id=? AND username=? AND revoked_at IS NULL')
            ->execute([self::digest(), time(), $_SESSION['session_key'] ?? '', $owner]);
    }

    public function closeCurrent(Auth $auth): void
    {
        $this->database->getConnection()->prepare('DELETE FROM webui_sessions WHERE id=? AND username=?')
            ->execute([$_SESSION['session_key'] ?? '', $auth->username()]);
    }
}
