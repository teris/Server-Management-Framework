<?php
declare(strict_types=1);

use Smf\WebUi\Core\{UiAssets, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function assetsCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "ui_assets_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$public = $project . '/webui/public';
assetsCheck(UiAssets::version() === WebUiVersion::VERSION, 'version matches WebUiVersion');
assetsCheck(str_contains(UiAssets::url('/ui/shell.js'), 'v=' . rawurlencode(WebUiVersion::VERSION)), 'url bust');
$escape = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tag = UiAssets::css('/ui/design.css', ' nonce="x"', $escape);
assetsCheck(str_contains($tag, 'design.css?v=') && str_contains($tag, 'nonce="x"'), 'css tag');

putenv('SMF_WEBUI_SHELL_BUNDLE=1');
$bundle = UiAssets::shellCritical(' nonce="n"', $escape);
assetsCheck(str_contains($bundle, 'route=ui-shell-css') && str_contains($bundle, 'route=ui-shell-js'), 'bundle head tags');

putenv('SMF_WEBUI_SHELL_BUNDLE=0');
$split = UiAssets::shellCritical(' nonce="n"', $escape);
assetsCheck(str_contains($split, '/ui/design.css?v=') && str_contains($split, '/ui/ui.js?v=') && str_contains($split, '/ui/shell.js?v='), 'split head tags');
putenv('SMF_WEBUI_SHELL_BUNDLE');

foreach (['/ui/design.css', '/ui/ui.js', '/ui/shell.js'] as $path) {
    assetsCheck(is_file($public . str_replace('/', DIRECTORY_SEPARATOR, $path)), 'file ' . $path);
}

$fc = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
assetsCheck(str_contains($fc, 'UiAssets::dispatchBundle') && str_contains($fc, 'UiAssets::shellCritical'), 'FrontController wired');
assetsCheck(str_contains((string) file_get_contents($project . '/docs/de/operations.html'), 'g2-assets'), 'ops DE');
assetsCheck(str_contains((string) file_get_contents($project . '/docs/en/operations.html'), 'g2-assets'), 'ops EN');

echo "ui_assets_contract: ok\n";
