<?php
declare(strict_types=1);

/**
 * Docs portal availability + Admin UI wiring (link only when docs/ is present).
 */

use Smf\WebUi\Core\DocsPortal;

require dirname(__DIR__) . '/bootstrap.php';

function docsPortalCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "docs_portal_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
docsPortalCheck(DocsPortal::installRoot() === $project || str_ends_with(DocsPortal::installRoot(), 'Version 4.0.0') || is_dir(DocsPortal::installRoot() . '/docs'), 'install root resolves');
docsPortalCheck(DocsPortal::isAvailable(), 'docs available in workspace');
docsPortalCheck(DocsPortal::url('de') === '/docs/de/', 'de portal url');
docsPortalCheck(DocsPortal::url('en') === '/docs/en/', 'en portal url');
docsPortalCheck(DocsPortal::entryUrl('de') === '/docs/de/swagger-sdk.html', 'de entry prefers swagger');
docsPortalCheck(is_file($project . '/docs/assets/swagger-ui/swagger-ui-bundle.js'), 'vendored swagger-ui');
docsPortalCheck(is_file($project . '/docs/openapi-sdk-v1.yaml'), 'openapi sdk yaml');

$nginx = (string) file_get_contents($project . '/deploy/debian13/nginx.conf.example');
docsPortalCheck(str_contains($nginx, 'location /docs/'), 'debian nginx serves /docs/');
$dockerNginx = (string) file_get_contents($project . '/deploy/php-webui/docker/nginx.conf');
docsPortalCheck(str_contains($dockerNginx, 'location /docs/'), 'docker nginx serves /docs/');
$dockerfile = (string) file_get_contents($project . '/deploy/php-webui/docker/Dockerfile');
docsPortalCheck(str_contains($dockerfile, 'COPY --chown=www-data:www-data docs /opt/smf/docs'), 'php image copies docs');
docsPortalCheck(str_contains($dockerfile, 'COPY --chown=nginx:nginx docs /var/www/docs'), 'nginx image copies docs');

$sidebar = (string) file_get_contents($project . '/webui/views/shell-sidebar.php');
docsPortalCheck(str_contains($sidebar, 'DocsPortal::entryUrl'), 'sidebar docs link');
$raw = (string) file_get_contents($project . '/webui/src/Modules/RawApiExplorer/view.php');
docsPortalCheck(str_contains($raw, 'DocsPortal::entryUrl'), 'raw tabs docs link');
$de = (string) file_get_contents($project . '/webui/lang/de.xml');
$en = (string) file_get_contents($project . '/webui/lang/en.xml');
docsPortalCheck(str_contains($de, '<documentation>') && str_contains($en, '<documentation>'), 'i18n documentation key');

echo "docs_portal_contract: ok\n";
