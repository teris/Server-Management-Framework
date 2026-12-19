<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Registry\ProviderRegistry;

/** Resolve active provider instance for module routes and render the switcher. */
final class InstanceContext
{
    /**
     * @return array{instance:string,runtime_key:string,display_name:string,options:list<array{id:string,label:string}>}
     */
    public static function resolve(string $type, ProviderRegistry $registry): array
    {
        $requested = is_string($_GET['instance'] ?? null) ? $_GET['instance'] : null;
        $active = ProviderInstances::resolveActive($type, $registry, $requested);
        $options = [];
        foreach ($registry->byType($type) as $runtimeKey => $_) {
            $meta = $registry->meta($runtimeKey) ?? [
                'instance' => ConfigLoader::instanceId($runtimeKey),
            ];
            $instanceId = (string) ($meta['instance'] ?? ConfigLoader::instanceId($runtimeKey));
            $options[] = [
                'id' => $instanceId,
                'label' => InstanceLabel::resolve(null, $runtimeKey, $instanceId),
            ];
        }
        usort($options, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
        if ($active === null) {
            return [
                'instance' => '',
                'runtime_key' => '',
                'display_name' => ConfigLoader::defaultDisplayName($type),
                'options' => $options,
            ];
        }
        $runtimeKey = ConfigLoader::runtimeKey($type, $active);
        $meta = $registry->meta($runtimeKey);
        $instanceId = (string) ($meta['instance'] ?? $active);
        return [
            'instance' => $active,
            'runtime_key' => $runtimeKey,
            'display_name' => InstanceLabel::resolve(null, $runtimeKey, $instanceId),
            'options' => $options,
        ];
    }

    /** HTML fragment: instance switcher (external JS). */
    public static function switcherHtml(string $type, array $context): string
    {
        if (count($context['options']) <= 1) {
            $label = View::escape($context['display_name'] ?: ConfigLoader::defaultDisplayName($type));
            return '<p class="muted instance-switcher-single">' . View::t('instance') . ': <strong>' . $label . '</strong></p>';
        }
        $escape = View::escape(...);
        $html = '<label class="instance-switcher">' . View::t('instance')
            . '<select id="smf-instance-switcher" data-provider-type="' . $escape($type) . '">';
        foreach ($context['options'] as $option) {
            $selected = $option['id'] === ($context['instance'] ?? '') ? ' selected' : '';
            $html .= '<option value="' . $escape($option['id']) . '"' . $selected . '>'
                . $escape($option['label']) . '</option>';
        }
        $html .= '</select></label>';
        return $html;
    }

    /**
     * Runtime key → dashboard/DOM card id. Single-instance types keep the type id.
     * @return array<string, string>
     */
    public static function cardKeysByRuntime(ProviderRegistry $registry): array
    {
        $byType = [];
        foreach ($registry->all() as $runtimeKey => $_) {
            $byType[ConfigLoader::providerType($runtimeKey)][] = $runtimeKey;
        }
        $map = [];
        foreach ($registry->all() as $runtimeKey => $_) {
            $type = ConfigLoader::providerType($runtimeKey);
            $map[$runtimeKey] = count($byType[$type] ?? []) === 1 ? $type : $runtimeKey;
        }
        return $map;
    }

    /** Map a stored metric/activity provider id onto the dashboard card id. */
    public static function cardKeyFor(string $providerId, ProviderRegistry $registry): string
    {
        $map = self::cardKeysByRuntime($registry);
        if (isset($map[$providerId])) {
            return $map[$providerId];
        }
        $type = ConfigLoader::providerType($providerId);
        foreach ($map as $cardKey) {
            if ($cardKey === $providerId || $cardKey === $type) {
                return $cardKey;
            }
        }
        return $type !== '' ? $type : $providerId;
    }

    /**
     * Expand type-keyed modules into dashboard cards (one per enabled instance).
     * Single-instance types keep the stable type id as card key (inventory/DOM);
     * multi-instance types use the runtime key.
     * @param array<string, array<string, mixed>> $modules
     * @return array<string, array<string, mixed>>
     */
    public static function dashboardCards(array $modules, ProviderRegistry $registry): array
    {
        $cardKeys = self::cardKeysByRuntime($registry);
        $cards = [];
        foreach ($registry->all() as $runtimeKey => $_) {
            $type = ConfigLoader::providerType($runtimeKey);
            if (!isset($modules[$type])) {
                continue;
            }
            $meta = $registry->meta($runtimeKey) ?? [
                'instance' => ConfigLoader::instanceId($runtimeKey),
            ];
            $instanceId = (string) ($meta['instance'] ?? ConfigLoader::instanceId($runtimeKey));
            $cardKey = $cardKeys[$runtimeKey];
            $cards[$cardKey] = $modules[$type] + [
                'runtime_key' => $runtimeKey,
                'provider_type' => $type,
                'instance_id' => $instanceId,
                'display_name' => InstanceLabel::resolve(null, $runtimeKey, $instanceId),
                'language_module' => $modules[$type]['language_module'] ?? $type,
            ];
        }
        return $cards;
    }
}
