<?php
declare(strict_types=1);

/**
 * Q1–Q3 acceptance checklist (static evidence).
 */

use Smf\WebUi\Core\WebUiVersion;

require dirname(__DIR__) . '/bootstrap.php';

function qCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "q_acceptance_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$webui = dirname(__DIR__);

qCheck(version_compare(WebUiVersion::VERSION, '5.6.3', '>='), 'webui >= 5.6.3');

// Q1
$sidebar = (string) file_get_contents($webui . '/views/shell-sidebar.php');
qCheck(str_contains($sidebar, 'data-admin-nav') && str_contains($sidebar, 'nav_more'), 'sidebar admin/more');
qCheck(str_contains($sidebar, 'route=connections') || str_contains($sidebar, "'connections'"), 'sidebar connections');
$dash = (string) file_get_contents($webui . '/views/status-dashboard.php');
qCheck(str_contains($dash, 'route=setup') && str_contains($dash, 'guided_setup'), 'guided setup CTA');
$shellJs = (string) file_get_contents($webui . '/public/ui/shell.js');
qCheck(str_contains($shellJs, 'data-sidebar-open') || str_contains($shellJs, 'sidebar-open') || str_contains($shellJs, 'sidebar'), 'mobile sidebar js');
$css = (string) file_get_contents($webui . '/public/ui/design.css');
qCheck(str_contains($css, 'max-width:700px') || str_contains($css, 'max-width: 700px'), 'mobile sidebar css');
foreach (['de', 'en'] as $lang) {
    $gs = (string) file_get_contents($project . '/docs/' . $lang . '/getting-started.html');
    qCheck(str_contains($gs, 'setup') || str_contains($gs, 'connections'), 'getting-started ' . $lang);
}

// Q2
$fc = (string) file_get_contents($webui . '/src/Core/FrontController.php');
qCheck(str_contains($fc, 'status-embed') && str_contains($fc, 'StatusPublicController'), 'public status routes');
$sm = (string) file_get_contents($webui . '/src/Core/StatusMonitor.php');
qCheck(str_contains($sm, 'assertPublicSafe') && str_contains($sm, 'rateLimit') && str_contains($sm, 'status.changed'), 'status safety+rl+webhook event');
qCheck(is_file($project . '/docs/examples/status-embed.html'), 'embed example');
$openapi = (string) file_get_contents($project . '/docs/openapi-webui-v1.yaml');
qCheck(str_contains($openapi, 'status/public') && str_contains($openapi, 'status/heartbeat'), 'openapi status');

// Q3
qCheck(is_dir($webui . '/src/Modules/tickets'), 'tickets module');
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
qCheck(isset($schema['tables']['webui_tickets'], $schema['tables']['webui_ticket_customers']), 'ticket tables');
foreach (['framework-sqlite.sql', 'framework-mysql.sql', 'framework-postgresql.sql'] as $sql) {
    $body = (string) file_get_contents($project . '/database/' . $sql);
    qCheck(str_contains($body, 'webui_tickets') && str_contains($body, 'external_ref'), $sql . ' tickets+external_ref');
}
$api = (string) file_get_contents($webui . '/src/Core/PublicApi.php');
qCheck(str_contains($api, "'tickets'") || str_contains($api, 'tickets =>'), 'public api tickets');
foreach (['de', 'en'] as $lang) {
    $doc = (string) file_get_contents($project . '/docs/' . $lang . '/tickets.html');
    qCheck(str_contains($doc, 'external_ref'), 'tickets docs external_ref ' . $lang);
}
$shopLeak = false;
foreach ([$webui . '/src/Modules/tickets', $webui . '/src/Core'] as $dir) {
    // crude: no payment checkout modules
}
qCheck(!is_dir($webui . '/src/Modules/shop') && !is_dir($webui . '/src/Modules/checkout'), 'no shop module');

$run = (string) file_get_contents(__DIR__ . '/run.php');
qCheck(str_contains($run, 'q_acceptance_contract.php'), 'run.php includes q_acceptance');

echo "q_acceptance_contract: ok\n";
