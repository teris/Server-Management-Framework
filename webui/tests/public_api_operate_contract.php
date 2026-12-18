<?php
declare(strict_types=1);

/**
 * Public API v1.1 operate actions + problems contract (source + capabilities).
 */

use Smf\WebUi\Core\{ApiTokenStore, PublicApi, PublicApiOperate, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function operateCheck(bool $ok, string $msg): void
{
    if (!$ok) {
        throw new RuntimeException('public_api_operate_contract: ' . $msg);
    }
}

operateCheck(version_compare(WebUiVersion::VERSION, '5.2.4', '>='), 'webui >= 5.2.4');
operateCheck(PublicApi::isApiRoute('api/v1/actions/proxmox/101/start'), 'route actions proxmox');
operateCheck(PublicApi::isApiRoute('api/v1/actions/docker/abc/restart'), 'route actions docker');
operateCheck(PublicApi::isApiRoute('api/v1/problems'), 'route problems');
operateCheck(PublicApi::path('api/v1/actions/proxmox/pve:101/start') === 'v1/actions/proxmox/pve:101/start', 'path actions');
operateCheck(PublicApi::path('api/v1/problems') === 'v1/problems', 'path problems');

$src = (string) file_get_contents(dirname(__DIR__) . '/src/Core/PublicApi.php');
operateCheck(str_contains($src, "'actions'"), 'PublicApi actions dispatch');
operateCheck(str_contains($src, "'problems'"), 'PublicApi problems dispatch');
operateCheck(str_contains($src, 'PublicApiOperate'), 'PublicApiOperate wired');

$ops = (string) file_get_contents(dirname(__DIR__) . '/src/Core/PublicApiOperate.php');
operateCheck(str_contains($ops, 'Idempotency-Key') || str_contains($ops, 'IDEMPOTENCY'), 'idempotency support');
operateCheck(str_contains($ops, 'RATE_LIMIT_PER_MINUTE'), 'rate limit');
operateCheck(str_contains($ops, 'runProxmox') && str_contains($ops, 'runDocker'), 'proxmox+docker runners');
operateCheck(in_array('operate', ApiTokenStore::SCOPES, true), 'operate scope exists');

$caps = PublicApiOperate::capabilities();
operateCheck(($caps['actions.proxmox'] ?? []) === ['start', 'stop', 'reboot'], 'proxmox actions');
operateCheck(($caps['actions.docker'] ?? []) === ['start', 'stop', 'restart', 'pause', 'unpause'], 'docker actions');
operateCheck(($caps['problems'] ?? false) === true, 'problems capability');

$openapi = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/openapi-webui-v1.yaml');
operateCheck(str_contains($openapi, 'actions/proxmox'), 'openapi proxmox actions');
operateCheck(str_contains($openapi, 'actions/docker'), 'openapi docker actions');
operateCheck(str_contains($openapi, 'api/v1/problems'), 'openapi problems');
operateCheck(str_contains($openapi, 'Idempotency-Key'), 'openapi idempotency');

foreach (['de', 'en'] as $lang) {
    $doc = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/' . $lang . '/public-api.html');
    operateCheck(str_contains($doc, 'v1/problems'), 'docs ' . $lang . ' problems');
    operateCheck(str_contains($doc, 'Idempotency-Key') || str_contains($doc, 'idempotency'), 'docs ' . $lang . ' idempotency');
    operateCheck(str_contains($doc, 'actions/proxmox') || str_contains($doc, 'operate'), 'docs ' . $lang . ' operate');
}

$run = (string) file_get_contents(__DIR__ . '/run.php');
operateCheck(str_contains($run, 'public_api_operate_contract.php'), 'run.php includes operate contract');

echo "public_api_operate_contract: ok\n";
