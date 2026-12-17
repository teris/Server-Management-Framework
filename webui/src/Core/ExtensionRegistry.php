<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Discovers toggleable modules/extensions and aggregates N12 hooks.
 * Path-based only — no remote download.
 */
final class ExtensionRegistry
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function discover(string $modulesDirectory): array
    {
        $items = [];
        foreach (glob(rtrim($modulesDirectory, '/\\') . '/*/module.json') ?: [] as $file) {
            $dir = dirname($file);
            if (str_starts_with(basename($dir), '_')) {
                continue;
            }
            try {
                $manifest = ExtensionManifest::load($dir);
            } catch (\Throwable) {
                continue;
            }
            if (!isset($manifest['activation_key'])) {
                continue;
            }
            $items[] = $manifest + ['directory' => $dir];
        }
        usort($items, static fn (array $a, array $b): int => strcasecmp((string) $a['label'], (string) $b['label']));
        return $items;
    }

    public static function isEnabled(DatabaseManager $database, array $manifest): bool
    {
        $key = $manifest['activation_key'] ?? null;
        if (!is_string($key) || $key === '') {
            return true;
        }
        $stored = $database->setting($key, null);
        if ($stored === null) {
            return ($manifest['default_enabled'] ?? false) === true;
        }
        return $stored === true;
    }

    /** @return list<string> */
    public static function toggleableIds(string $modulesDirectory): array
    {
        $ids = [];
        foreach (self::discover($modulesDirectory) as $manifest) {
            $ids[] = (string) $manifest['id'];
        }
        return $ids;
    }

    /** @return list<string> */
    public static function enabledWidgetIds(string $modulesDirectory, DatabaseManager $database): array
    {
        $ids = [];
        foreach (self::discover($modulesDirectory) as $manifest) {
            if (!self::isEnabled($database, $manifest)) {
                continue;
            }
            if (!in_array('dashboard_widget', $manifest['capabilities'] ?? [], true)) {
                continue;
            }
            $widgetId = $manifest['hooks']['dashboard_widget']['widget_id'] ?? null;
            if (is_string($widgetId)) {
                $ids[] = $widgetId;
            }
        }
        return $ids;
    }

    /**
     * @return list<array{id:string,label:string,url:string,icon:string}>
     */
    public static function enabledNavItems(string $modulesDirectory, DatabaseManager $database, Auth $auth): array
    {
        $items = [];
        foreach (self::discover($modulesDirectory) as $manifest) {
            if (!self::isEnabled($database, $manifest)) {
                continue;
            }
            if (!in_array('nav', $manifest['capabilities'] ?? [], true)) {
                continue;
            }
            if (!$auth->allows((string) $manifest['permission'])) {
                continue;
            }
            $icon = $manifest['hooks']['nav']['icon'] ?? 'grid';
            if (!is_string($icon) || $icon === '') {
                $icon = 'grid';
            }
            $items[] = [
                'id' => (string) $manifest['id'],
                'label' => (string) $manifest['label'],
                'url' => '?route=' . rawurlencode((string) $manifest['id']),
                'icon' => $icon,
            ];
        }
        return $items;
    }

    /**
     * Fan-out to enabled webhook_consumer entrypoints (local require only).
     * @param array<string,mixed> $payload already redacted
     */
    public static function dispatchConsumers(
        string $modulesDirectory,
        DatabaseManager $database,
        string $type,
        array $payload
    ): void {
        foreach (self::discover($modulesDirectory) as $manifest) {
            if (!self::isEnabled($database, $manifest)) {
                continue;
            }
            if (!in_array('webhook_consumer', $manifest['capabilities'] ?? [], true)) {
                continue;
            }
            $events = $manifest['hooks']['webhook_consumer']['events'] ?? [];
            if (!is_array($events) || !self::matchesEvent($type, $events)) {
                continue;
            }
            $entry = $manifest['entrypoint'] ?? 'extension.php';
            if (!is_string($entry)) {
                continue;
            }
            $path = ($manifest['directory'] ?? '') . '/' . $entry;
            if (!is_file($path) || !ExtensionManifest::contained((string) $manifest['directory'], $path)) {
                continue;
            }
            $handler = require $path;
            if (is_callable($handler)) {
                try {
                    $handler($database, $type, $payload, $manifest);
                } catch (\Throwable) {
                    // Consumers must not break the request path.
                }
            }
        }
    }

    /** @param list<mixed> $patterns */
    private static function matchesEvent(string $type, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (!is_string($pattern)) {
                continue;
            }
            if ($pattern === $type) {
                return true;
            }
            if (str_ends_with($pattern, '*')) {
                $prefix = substr($pattern, 0, -1);
                if ($prefix !== '' && str_starts_with($type, $prefix)) {
                    return true;
                }
            }
        }
        return false;
    }
}
