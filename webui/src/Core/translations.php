<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

function t(string $key, array $parameters = [], string $module = 'core'): string
{
    $text = LanguageManager::getInstance()->translate($module, $key);
    if ($text === $key && $module !== 'core') {
        $text = LanguageManager::getInstance()->translateCore($key);
    }
    foreach ($parameters as $name => $value) {
        $text = str_replace('{' . $name . '}', (string) $value, $text);
    }
    return $text;
}

function tMultiple(array $keys, string $module = 'core'): array
{
    $result = [];
    foreach ($keys as $key) {
        $result[$key] = t($key, module: $module);
    }
    return $result;
}
