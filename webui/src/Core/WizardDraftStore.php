<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Server-side wizard drafts for resume after re-login.
 * Bound to actor, configuration revision and credential scope; never stores secrets.
 */
final class WizardDraftStore
{
    public const TTL = 600;

    public static function scope(Auth $auth): string
    {
        return hash('sha256', $_SESSION['credential'] ?? '');
    }

    public static function settingKey(string $channel, string $username, string $provider): string
    {
        return 'wizard-draft:' . $channel . ':' . $username . ':' . $provider;
    }

    /** @param array<string,mixed> $values */
    public static function scrubValues(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (preg_match('/password|secret|token|api[_-]?key|private|credential/i', $key)) {
                $clean[$key] = '';
                continue;
            }
            if (is_string($value) || is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $clean[$key] = is_string($value) && strlen($value) > 65536 ? substr($value, 0, 65536) : $value;
            }
        }
        return $clean;
    }

    /**
     * Persist a non-executable form snapshot (no token/payload/secrets).
     * @param array<string,mixed> $draft
     */
    public static function remember(DatabaseManager $database, Auth $auth, string $channel, array $draft, string $revision): void
    {
        if ($auth->username() === '' || !is_string($draft['provider'] ?? null) || $draft['provider'] === '') {
            return;
        }
        $provider = $draft['provider'];
        $row = [
            'actor' => $auth->username(),
            'provider' => $provider,
            'kind' => is_string($draft['kind'] ?? null) ? $draft['kind'] : '',
            'target' => is_string($draft['target'] ?? null) ? $draft['target'] : '',
            'values' => self::scrubValues(is_array($draft['values'] ?? null) ? $draft['values'] : []),
            'created' => (int) ($draft['created'] ?? time()),
            'revision' => $revision,
            'scope' => self::scope($auth),
        ];
        $database->saveSetting(self::settingKey($channel, $auth->username(), $provider), $row);
    }

    /**
     * Load form defaults after session loss. Never returns an executable draft token.
     * @return array{values:array<string,mixed>,kind:string,target:string,secrets_cleared:bool}|null
     */
    public static function resumeValues(
        DatabaseManager $database,
        Auth $auth,
        string $channel,
        string $provider,
        string $revision,
        ?string $kind = null,
        ?string $target = null,
    ): ?array {
        $key = self::settingKey($channel, $auth->username(), $provider);
        $row = $database->setting($key, null);
        if (!is_array($row)) {
            return null;
        }
        if (($row['actor'] ?? '') !== $auth->username()
            || ($row['provider'] ?? '') !== $provider
            || ($row['revision'] ?? '') !== $revision
            || ($row['scope'] ?? '') !== self::scope($auth)
            || time() - (int) ($row['created'] ?? 0) > self::TTL) {
            $database->deleteSetting($key);
            return null;
        }
        if ($kind !== null && ($row['kind'] ?? '') !== $kind) {
            return null;
        }
        if ($target !== null && $target !== '' && ($row['target'] ?? '') !== $target) {
            return null;
        }
        $values = self::scrubValues(is_array($row['values'] ?? null) ? $row['values'] : []);
        $secretsCleared = false;
        foreach (array_keys(is_array($row['values'] ?? null) ? $row['values'] : []) as $field) {
            if (is_string($field) && preg_match('/password|secret|token|api[_-]?key|private|credential/i', $field)) {
                $secretsCleared = true;
                break;
            }
        }
        // Also detect empty password slots left by scrubbing.
        foreach ($values as $field => $value) {
            if (preg_match('/password|secret|token|api[_-]?key|private|credential/i', (string) $field) && $value === '') {
                $secretsCleared = true;
                break;
            }
        }
        return [
            'values' => $values,
            'kind' => is_string($row['kind'] ?? null) ? $row['kind'] : '',
            'target' => is_string($row['target'] ?? null) ? $row['target'] : '',
            'secrets_cleared' => $secretsCleared,
        ];
    }

    public static function forget(DatabaseManager $database, Auth $auth, string $channel, string $provider): void
    {
        if ($auth->username() === '' || $provider === '') {
            return;
        }
        $database->deleteSetting(self::settingKey($channel, $auth->username(), $provider));
    }
}
