<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Validate path-based extension/module manifests (N12). No remote install. */
final class ExtensionManifest
{
    public const CAPABILITIES = ['nav', 'dashboard_widget', 'webhook_consumer', 'settings_panel', 'api_route'];
    public const API_VERSION = 1;

    /**
     * @return array<string, mixed>
     */
    public static function load(string $moduleDirectory): array
    {
        $file = $moduleDirectory . '/module.json';
        if (!is_file($file)) {
            throw new RuntimeException('extension_manifest_missing');
        }
        $raw = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($raw)) {
            throw new RuntimeException('extension_manifest_invalid');
        }
        return self::validate($raw, $moduleDirectory);
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array<string, mixed>
     */
    public static function validate(array $manifest, string $moduleDirectory): array
    {
        $folder = basename($moduleDirectory);
        if (str_starts_with($folder, '_')) {
            throw new RuntimeException('extension_manifest_invalid');
        }
        $id = $manifest['id'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{1,31}$/D', $id)) {
            throw new RuntimeException('extension_id_invalid');
        }
        // Path-based extensions must live in a folder matching id; legacy modules (e.g. RawApiExplorer→raw) may differ.
        $hasActivation = isset($manifest['activation_key']);
        if ($hasActivation && $id !== $folder) {
            throw new RuntimeException('extension_id_mismatch');
        }
        if (!is_string($manifest['label'] ?? null) || trim((string) $manifest['label']) === '') {
            throw new RuntimeException('extension_manifest_invalid');
        }
        if (!is_string($manifest['permission'] ?? null) || $manifest['permission'] === '') {
            throw new RuntimeException('extension_manifest_invalid');
        }
        $kind = $manifest['kind'] ?? (isset($manifest['provider']) ? 'provider' : 'module');
        if (!in_array($kind, ['provider', 'module', 'extension'], true)) {
            throw new RuntimeException('extension_manifest_invalid');
        }
        $manifest['kind'] = $kind;
        $capabilities = $manifest['capabilities'] ?? [];
        if (!is_array($capabilities)) {
            throw new RuntimeException('extension_manifest_invalid');
        }
        $normalizedCaps = [];
        foreach ($capabilities as $cap) {
            if (!is_string($cap) || !in_array($cap, self::CAPABILITIES, true)) {
                throw new RuntimeException('extension_capability_unknown');
            }
            $normalizedCaps[$cap] = $cap;
        }
        $manifest['capabilities'] = array_values($normalizedCaps);

        if (isset($manifest['activation_key'])) {
            $key = $manifest['activation_key'];
            if (!is_string($key) || $key !== 'module:' . $id) {
                throw new RuntimeException('extension_activation_key_invalid');
            }
        }
        if (isset($manifest['api_version']) && (int) $manifest['api_version'] !== self::API_VERSION) {
            throw new RuntimeException('extension_api_version');
        }
        if (isset($manifest['entrypoint'])) {
            $entry = $manifest['entrypoint'];
            if (!is_string($entry) || !preg_match('/^[a-z][a-z0-9_-]{0,31}\\.php$/D', $entry)) {
                throw new RuntimeException('extension_entrypoint_invalid');
            }
            $entryPath = $moduleDirectory . '/' . $entry;
            if (!is_file($entryPath) || !self::contained($moduleDirectory, $entryPath)) {
                throw new RuntimeException('extension_entrypoint_missing');
            }
        }
        $hooks = $manifest['hooks'] ?? [];
        if ($hooks !== [] && !is_array($hooks)) {
            throw new RuntimeException('extension_manifest_invalid');
        }
        if (is_array($hooks)) {
            if (isset($hooks['dashboard_widget'])) {
                $widget = $hooks['dashboard_widget'];
                if (!is_array($widget) || !is_string($widget['widget_id'] ?? null)
                    || !preg_match('/^ext_[a-z][a-z0-9_]{1,31}$/D', (string) $widget['widget_id'])) {
                    throw new RuntimeException('extension_widget_invalid');
                }
            }
            if (isset($hooks['webhook_consumer']['events']) && is_array($hooks['webhook_consumer']['events'])) {
                foreach ($hooks['webhook_consumer']['events'] as $event) {
                    if (!is_string($event) || !preg_match('/^[a-z][a-z0-9._*-]{0,95}$/D', $event)) {
                        throw new RuntimeException('extension_event_invalid');
                    }
                }
            }
            if (isset($hooks['settings_panel'])) {
                $panel = $hooks['settings_panel'];
                if (!is_array($panel) || !is_string($panel['view'] ?? null)
                    || !preg_match('/^[a-z][a-z0-9_-]{0,47}\\.php$/D', (string) $panel['view'])) {
                    throw new RuntimeException('extension_settings_panel_invalid');
                }
                $panelPath = $moduleDirectory . '/' . $panel['view'];
                if (!is_file($panelPath) || !self::contained($moduleDirectory, $panelPath)) {
                    throw new RuntimeException('extension_settings_panel_missing');
                }
            }
            if (isset($hooks['api_route'])) {
                $api = $hooks['api_route'];
                if (!is_array($api) || !is_array($api['paths'] ?? null) || $api['paths'] === []) {
                    throw new RuntimeException('extension_api_route_invalid');
                }
                $paths = [];
                foreach ($api['paths'] as $segment) {
                    if (!is_string($segment) || !preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $segment)) {
                        throw new RuntimeException('extension_api_route_invalid');
                    }
                    $paths[$segment] = $segment;
                }
                $hooks['api_route']['paths'] = array_values($paths);
                $methods = $api['methods'] ?? ['GET'];
                if (!is_array($methods) || $methods === []) {
                    throw new RuntimeException('extension_api_route_invalid');
                }
                $normalizedMethods = [];
                foreach ($methods as $method) {
                    if (!is_string($method) || !in_array(strtoupper($method), ['GET', 'POST'], true)) {
                        throw new RuntimeException('extension_api_route_invalid');
                    }
                    $normalizedMethods[strtoupper($method)] = strtoupper($method);
                }
                $hooks['api_route']['methods'] = array_values($normalizedMethods);
                $handler = $api['handler'] ?? 'api.php';
                if (!is_string($handler) || !preg_match('/^[a-z][a-z0-9_-]{0,31}\\.php$/D', $handler)) {
                    throw new RuntimeException('extension_api_route_invalid');
                }
                $handlerPath = $moduleDirectory . '/' . $handler;
                if (!is_file($handlerPath) || !self::contained($moduleDirectory, $handlerPath)) {
                    throw new RuntimeException('extension_api_route_missing');
                }
                $hooks['api_route']['handler'] = $handler;
            }
        }
        $manifest['hooks'] = is_array($hooks) ? $hooks : [];
        return $manifest;
    }

    public static function contained(string $root, string $path): bool
    {
        $rootReal = realpath($root);
        $pathReal = realpath($path);
        if ($rootReal === false || $pathReal === false) {
            return false;
        }
        $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
        $pathReal = str_replace('\\', '/', $pathReal);
        return str_starts_with($pathReal, $rootReal) || $pathReal === rtrim($rootReal, '/');
    }
}
