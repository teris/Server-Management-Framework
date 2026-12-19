<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Visible instance name: config display_name is always the instance id;
 * optional per-user override lives in UiState preferences.instance_labels.
 */
final class InstanceLabel
{
    /** @var array<string, mixed> */
    private static array $preferences = [];

    /** @param array<string, mixed> $preferences */
    public static function bindPreferences(array $preferences): void
    {
        self::$preferences = $preferences;
    }

    /**
     * @param array<string, mixed>|null $preferences UiState::preferences() row; null uses bindPreferences()
     */
    public static function resolve(?array $preferences, string $runtimeKey, string $instanceId): string
    {
        $preferences ??= self::$preferences;
        $labels = $preferences['instance_labels'] ?? [];
        if (is_array($labels)) {
            $personal = $labels[$runtimeKey] ?? null;
            if (is_string($personal)) {
                $personal = trim($personal);
                if ($personal !== '' && mb_strlen($personal) <= 64) {
                    return $personal;
                }
            }
        }
        return $instanceId !== '' ? $instanceId : 'default';
    }

    /**
     * @param mixed $labels
     * @return array<string, string>
     */
    public static function normalizeMap(mixed $labels): array
    {
        if (!is_array($labels)) {
            return [];
        }
        $out = [];
        foreach ($labels as $key => $label) {
            if (!is_string($key) || !is_string($label)) {
                continue;
            }
            $key = trim($key);
            $label = trim($label);
            if ($key === '' || !preg_match('/^[a-z][a-z0-9_]{0,31}(?::[a-z][a-z0-9-]{0,31})?$/D', $key)) {
                throw new \RuntimeException('ui_state_invalid');
            }
            if ($label === '') {
                continue;
            }
            if (mb_strlen($label) > 64) {
                throw new \RuntimeException('display_name_invalid');
            }
            $out[$key] = $label;
        }
        if (count($out) > 64) {
            throw new \RuntimeException('ui_state_invalid');
        }
        return $out;
    }
}
