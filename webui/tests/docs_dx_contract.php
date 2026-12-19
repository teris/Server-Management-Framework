<?php
declare(strict_types=1);

/**
 * N14 Docs DX: DE/EN HTML parity, version drift vs VERSIONS.json, portal pages.
 */

use Smf\WebUi\Core\WebUiVersion;

require dirname(__DIR__) . '/bootstrap.php';

function dxCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "docs_dx_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$versions = json_decode((string) file_get_contents($project . '/VERSIONS.json'), true, flags: JSON_THROW_ON_ERROR);
$webui = (string) ($versions['webui'] ?? '');
$sdk = (string) ($versions['sdk'] ?? '');
dxCheck($webui !== '' && $sdk !== '', 'VERSIONS.json sdk/webui');
dxCheck(WebUiVersion::VERSION === $webui, 'WebUiVersion matches VERSIONS.json');
dxCheck($webui === '5.7.0', 'webui 5.7.0');
dxCheck(is_file($project . '/docs/de/tickets.html') && is_file($project . '/docs/en/tickets.html'), 'tickets docs pair');
dxCheck(is_file($project . '/docs/de/tickets-shop-prep.html') && is_file($project . '/docs/en/tickets-shop-prep.html'), 'tickets-shop-prep docs pair');
dxCheck(is_file($project . '/docs/de/status-monitor.html') && is_file($project . '/docs/en/status-monitor.html'), 'status-monitor docs pair');
dxCheck(is_file($project . '/docs/de/push-sse.html') && is_file($project . '/docs/en/push-sse.html'), 'push-sse docs pair');
dxCheck(is_file($project . '/docs/de/connection-sync.html') && is_file($project . '/docs/en/connection-sync.html'), 'connection-sync DE/EN');
dxCheck(is_file($project . '/docs/contracts/connections-sync-v1.json'), 'CS1 contract JSON');
dxCheck($sdk === '5.0.1', 'sdk 5.0.1');

$readme = (string) file_get_contents($project . '/README.md');
dxCheck(str_contains($readme, 'WebUI ' . $webui) || str_contains($readme, '**WebUI ' . $webui . '**'), 'README webui version');
dxCheck(str_contains($readme, 'SDK ' . $sdk) || str_contains($readme, '**SDK ' . $sdk . '**'), 'README sdk version');
dxCheck(str_contains($readme, 'getting-started.html'), 'README links getting-started');
dxCheck(str_contains($readme, 'swagger-sdk.html'), 'README links swagger-sdk');

foreach (['de', 'en'] as $lang) {
    $index = (string) file_get_contents($project . '/docs/' . $lang . '/index.html');
    dxCheck(str_contains($index, $webui), 'index.html ' . $lang . ' webui');
    dxCheck(str_contains($index, $sdk), 'index.html ' . $lang . ' sdk');
    dxCheck(!str_contains($index, 'SDK 5.0.0 · WebUI 5.0.0'), 'index.html ' . $lang . ' no stale header pair');
    dxCheck(str_contains($index, 'getting-started.html'), 'index.html ' . $lang . ' portal getting-started');
    dxCheck(str_contains($index, 'architecture.html'), 'index.html ' . $lang . ' portal architecture');
    dxCheck(str_contains($index, 'clients.html'), 'index.html ' . $lang . ' portal clients');
    dxCheck(str_contains($index, 'swagger-sdk.html'), 'index.html ' . $lang . ' swagger-sdk');
    dxCheck(str_contains($index, 'swagger-webui.html'), 'index.html ' . $lang . ' swagger-webui');
}

$deDir = $project . '/docs/de';
$enDir = $project . '/docs/en';
$deFiles = [];
$enFiles = [];
foreach (glob($deDir . '/*.html') ?: [] as $file) {
    $deFiles[basename($file)] = true;
}
foreach (glob($enDir . '/*.html') ?: [] as $file) {
    $enFiles[basename($file)] = true;
}
$missingEn = array_diff_key($deFiles, $enFiles);
$missingDe = array_diff_key($enFiles, $deFiles);
dxCheck($missingEn === [], 'EN missing: ' . implode(',', array_keys($missingEn)));
dxCheck($missingDe === [], 'DE missing: ' . implode(',', array_keys($missingDe)));
dxCheck(count($deFiles) >= 32, 'at least 32 HTML docs per language');
dxCheck(str_contains((string) file_get_contents($project . '/docs/de/index.html'), 'ha.html'), 'index DE links ha');
dxCheck(str_contains((string) file_get_contents($project . '/docs/en/index.html'), 'ha.html'), 'index EN links ha');

foreach (['getting-started.html', 'architecture.html', 'clients.html', 'ha.html', 'swagger-sdk.html', 'swagger-webui.html', 'sdk-reference.html'] as $page) {
    dxCheck(is_file($deDir . '/' . $page) && is_file($enDir . '/' . $page), 'portal ' . $page);
}
dxCheck(is_file($project . '/docs/assets/swagger-ui/swagger-ui-bundle.js'), 'vendored swagger-ui assets');
dxCheck(str_contains((string) file_get_contents($deDir . '/swagger-sdk.html'), '../assets/swagger-ui/'), 'swagger-sdk uses local assets');
dxCheck(str_contains((string) file_get_contents($project . '/deploy/debian13/nginx.conf.example'), 'location /docs/'), 'nginx /docs/');

$openapiSdk = $project . '/docs/openapi-sdk-v1.yaml';
dxCheck(is_file($openapiSdk), 'openapi-sdk-v1.yaml');
dxCheck(filesize($openapiSdk) > 100000, 'openapi-sdk-v1.yaml size');
dxCheck(is_file($project . '/sdk/spec/generate_openapi_sdk.py'), 'generate_openapi_sdk.py');
$sdkSwaggerDe = (string) file_get_contents($deDir . '/swagger-sdk.html');
$sdkSwaggerEn = (string) file_get_contents($enDir . '/swagger-sdk.html');
dxCheck(str_contains($sdkSwaggerDe, 'openapi-sdk-v1.yaml') && str_contains($sdkSwaggerEn, 'openapi-sdk-v1.yaml'), 'swagger-sdk loads openapi');
dxCheck(str_contains($sdkSwaggerDe, 'swagger-ui') && str_contains($sdkSwaggerEn, 'swagger-ui'), 'swagger-sdk uses swagger-ui');
$webuiSwaggerDe = (string) file_get_contents($deDir . '/swagger-webui.html');
$webuiSwaggerEn = (string) file_get_contents($enDir . '/swagger-webui.html');
dxCheck(str_contains($webuiSwaggerDe, 'openapi-webui-v1.yaml') && str_contains($webuiSwaggerEn, 'openapi-webui-v1.yaml'), 'swagger-webui loads openapi');

$dockerDe = (string) file_get_contents($deDir . '/php-webui-docker.html');
$dockerEn = (string) file_get_contents($enDir . '/php-webui-docker.html');
dxCheck(str_contains($dockerDe, 'smf-php-webui-php:' . $webui), 'docker DE build tag');
dxCheck(str_contains($dockerEn, 'smf-php-webui-php:' . $webui), 'docker EN build tag');

$compose = (string) file_get_contents($project . '/deploy/php-webui/docker/docker-compose.yml');
dxCheck(str_contains($compose, $webui), 'compose image tag');

$releaseDe = (string) file_get_contents($deDir . '/release-policy.html');
$releaseEn = (string) file_get_contents($enDir . '/release-policy.html');
dxCheck(str_contains($releaseDe, 'docs_dx_contract') || str_contains($releaseDe, 'Drift'), 'release-policy DE mentions drift CI');
dxCheck(str_contains($releaseEn, 'docs_dx_contract') || str_contains($releaseEn, 'drift'), 'release-policy EN mentions drift CI');

$help = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($project . '/webui/bin/create-module.php') . ' --help');
dxCheck(is_string($help) && str_contains($help, 'MODULE_ID'), 'create-module --help');

$run = (string) file_get_contents(__DIR__ . '/run.php');
dxCheck(str_contains($run, 'docs_dx_contract.php'), 'run.php includes docs_dx');

$clientsDe = (string) file_get_contents($deDir . '/clients.html');
$clientsEn = (string) file_get_contents($enDir . '/clients.html');
dxCheck(str_contains($clientsDe, 'api/v1') && str_contains($clientsEn, 'api/v1'), 'clients docs api/v1');
dxCheck(str_contains($clientsDe, 'capability-manifest') && str_contains($clientsEn, 'capability-manifest'), 'clients docs manifest');

$manifestRelease = $project . '/docs/contracts/capability-manifest.json';
$manifestClient = dirname($project) . '/Client-Apps/Rust Windows Monitoring/resources/capability-manifest.json';
dxCheck(is_file($manifestRelease), 'N15 capability-manifest.json (docs/contracts)');
$manifestJson = json_decode((string) file_get_contents($manifestRelease), true);
dxCheck(($manifestJson['webview'] ?? true) === false, 'manifest webview false');
dxCheck(isset($manifestJson['channels']), 'manifest channels');
$endpointPaths = [];
foreach (($manifestJson['channels'] ?? []) as $channel) {
    foreach (($channel['endpoints'] ?? []) as $ep) {
        if (isset($ep['path']) && is_string($ep['path'])) {
            $endpointPaths[] = $ep['path'];
        }
    }
}
dxCheck(in_array('devices', $endpointPaths, true), 'manifest B2 devices');
dxCheck(in_array('stream', $endpointPaths, true), 'manifest B4 stream');
if (is_file($manifestClient)) {
    $clientJson = json_decode((string) file_get_contents($manifestClient), true);
    dxCheck(($clientJson['webview'] ?? true) === false, 'client manifest webview false');
}

echo "docs_dx_contract: ok (" . count($deFiles) . " HTML pairs)\n";
