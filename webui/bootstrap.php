<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/sdk/php/autoload.php';
spl_autoload_register(static function (string $class): void {
    if ($class === 'splitbrain\\phpQRCode\\QRCode') {
        $file = __DIR__ . '/src/Core/Vendor/SplitbrainQrCode.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
});
spl_autoload_register(static function (string $class): void {
    $prefix = 'Smf\\WebUi\\Core\\';
    if (str_starts_with($class, $prefix)) {
        $relative = substr($class, strlen($prefix));
        // Vendor/ subfolder is not part of the Smf\WebUi\Core namespace map.
        if (str_contains($relative, '\\') || str_contains($relative, '/')) {
            return;
        }
        $file = __DIR__ . '/src/Core/' . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require_once __DIR__ . '/src/Core/translations.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Smf\\WebUi\\Modules\\OpenSearch\\Analytics\\';
    if (str_starts_with($class, $prefix)) {
        $relative = substr($class, strlen($prefix));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $relative)) return;
        $file = __DIR__ . '/src/Modules/opensearch/Analytics/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) require $file;
    }
});
spl_autoload_register(static function (string $class): void {
    $prefix = 'Smf\\WebUi\\Modules\\Ovh\\';
    if (str_starts_with($class, $prefix)) {
        $relative = substr($class, strlen($prefix));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $relative)) {
            return;
        }
        $file = __DIR__ . '/src/Modules/ovh/' . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
// N4 compatibility: Core\OvhWorkspace remains resolvable via class_alias in its shim file.

