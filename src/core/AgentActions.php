<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

/** Contract shared by module UIs and the agent job broker. */
final class AgentActions
{
    public const OPERATIONS = [
        'agent' => ['upgrade'],
        'certificates' => ['dry-run', 'renew', 'check', 'archive', 'delete'],
        'docker' => ['start', 'stop', 'restart'],
        'proxmox' => ['start', 'shutdown', 'reboot'],
        'services' => ['start', 'stop', 'restart'],
        'updates' => ['simulate', 'upgrade'],
    ];

    public static function module(string $kind): string
    {
        return $kind === 'certificates' ? 'certificates' : 'monitor';
    }

    public static function certificateCleanup(string $kind, string $action): bool
    {
        return $kind === 'certificates' && in_array($action, ['check', 'archive', 'delete'], true);
    }

    public static function advertisedTargets(string $kind, string $action, array $checks): array
    {
        $capability = self::certificateCleanup($kind, $action) ? $action . '_candidates' : 'manageable';
        $targets = $checks[$kind]['metrics'][$capability] ?? [];
        return is_array($targets) ? $targets : [];
    }
}
