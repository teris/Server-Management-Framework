<?php
declare(strict_types=1);

use Smf\WebUi\Core\{DatabaseManager, FleetOverview, InstanceContext, WebUiVersion};
use Smf\Sdk\Registry\ProviderRegistry;

require dirname(__DIR__) . '/bootstrap.php';

function fleetCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "fleet_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
fleetCheck(version_compare(WebUiVersion::VERSION, '5.1.1', '>='), 'webui >= 5.1.1');
fleetCheck(is_file($project . '/webui/src/Core/FleetOverview.php'), 'FleetOverview');
fleetCheck(is_file($project . '/webui/views/fleet.php'), 'fleet view');
fleetCheck(is_file($project . '/docs/de/fleet.html') && is_file($project . '/docs/en/fleet.html'), 'docs');

$temp = sys_get_temp_dir() . '/smf-fleet-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);

$document = [
    'providers' => [
        'docker' => [
            'instances' => [
                'default' => [
                    'enabled' => true,
                    'display_name' => 'Docker Default',
                    'endpoint' => 'http://127.0.0.1:2375',
                    'tags' => ['lab'],
                ],
                'edge' => [
                    'enabled' => true,
                    'display_name' => 'Docker Edge',
                    'endpoint' => 'http://127.0.0.1:2376',
                ],
            ],
        ],
    ],
];

$registry = new ProviderRegistry($document);
$rows = FleetOverview::rows($document, $database, $registry);
fleetCheck(count($rows) === 2, 'two instance rows');
fleetCheck($rows[0]['runtime_key'] === 'docker:default' || $rows[1]['runtime_key'] === 'docker:default', 'runtime keys');
$lab = array_values(array_filter($rows, static fn ($r) => $r['instance'] === 'default'))[0];
fleetCheck(in_array('lab', $lab['tags'], true), 'config tags merged');

FleetOverview::saveTags($database, 'docker:edge', ['prod', 'staging']);
$rows = FleetOverview::rows($document, $database, $registry, 'docker', 'prod');
fleetCheck(count($rows) === 1 && $rows[0]['instance'] === 'edge', 'tag filter');

$cardKeys = InstanceContext::cardKeysByRuntime($registry);
fleetCheck(($cardKeys['docker:default'] ?? '') === 'docker:default', 'multi-instance card key is runtime');
fleetCheck(($cardKeys['docker:edge'] ?? '') === 'docker:edge', 'edge card key');

$singleDoc = [
    'providers' => [
        'docker' => [
            'instances' => [
                'default' => [
                    'enabled' => true,
                    'display_name' => 'Only',
                    'endpoint' => 'http://127.0.0.1:2375',
                ],
            ],
        ],
    ],
];
$singleReg = new ProviderRegistry($singleDoc);
$singleKeys = InstanceContext::cardKeysByRuntime($singleReg);
fleetCheck(($singleKeys['docker:default'] ?? '') === 'docker', 'single-instance keeps type card key');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['fleet_title', 'fleet_description', 'fleet_bulk_probe', 'fleet_tags_help'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        fleetCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}

// D2 bulk operate: eligibility, projection, double-confirm draft, probe-first review.
use Smf\WebUi\Core\{Auth, FleetBulkOperate, Inventory};

fleetCheck(version_compare(WebUiVersion::VERSION, '5.3.3', '>='), 'webui >= 5.3.3 for bulk operate');
fleetCheck(is_file($project . '/webui/src/Core/FleetBulkOperate.php'), 'FleetBulkOperate');
$okRow = ['type' => 'docker', 'enabled' => true, 'live' => true, 'probe' => ['ok' => true]];
fleetCheck(FleetBulkOperate::eligible($okRow), 'probe-ok docker eligible');
fleetCheck(!FleetBulkOperate::eligible(['probe' => ['ok' => false]] + $okRow), 'failed probe not eligible');
fleetCheck(!FleetBulkOperate::eligible(['probe' => null] + $okRow), 'unprobed not eligible');
fleetCheck(!FleetBulkOperate::eligible(['type' => 'ovh'] + $okRow), 'other providers not eligible');
fleetCheck(!FleetBulkOperate::eligible(['enabled' => false] + $okRow), 'disabled not eligible');

fleetCheck(FleetBulkOperate::normalizeKeys(['docker:default', 'docker:default', 'docker:edge'], $document) === ['docker:default', 'docker:edge'], 'keys deduplicated');
foreach ([[], 'docker:default', ['ovh:default'], ['docker:missing'], [42], ['nocolon']] as $bad) {
    $rejected = false;
    try {
        FleetBulkOperate::normalizeKeys($bad, $document);
    } catch (RuntimeException) {
        $rejected = true;
    }
    fleetCheck($rejected, 'invalid key set rejected');
}

$guests = [
    ['id' => '100', 'name' => 'a', 'node' => 'n1', 'type' => 'qemu', 'status' => 'running', 'template' => false],
    ['id' => '101', 'name' => 'b', 'node' => 'n1', 'type' => 'lxc', 'status' => 'stopped', 'template' => false],
    ['id' => '102', 'name' => 'tpl', 'node' => 'n1', 'type' => 'qemu', 'status' => 'stopped', 'template' => true],
    ['id' => 'x', 'name' => 'bad', 'node' => 'n1', 'type' => 'qemu', 'status' => 'stopped', 'template' => false],
];
$start = FleetBulkOperate::project('proxmox:default', $guests, 'start');
fleetCheck(count($start) === 1 && $start[0]['id'] === '101' && $start[0]['kind'] === 'lxc', 'proxmox start targets stopped non-template guests');
$stop = FleetBulkOperate::project('proxmox:default', $guests, 'stop');
fleetCheck(count($stop) === 1 && $stop[0]['id'] === '100', 'proxmox stop targets running guests');
$containers = [
    ['id' => 'aaaa1111', 'name' => 'up', 'status' => 'running'],
    ['id' => 'bbbb2222', 'name' => 'paused', 'status' => 'paused'],
    ['id' => 'cccc3333', 'name' => 'down', 'status' => 'stopped'],
];
fleetCheck(array_column(FleetBulkOperate::project('docker:default', $containers, 'start'), 'id') === ['cccc3333'], 'docker start targets stopped only');
fleetCheck(array_column(FleetBulkOperate::project('docker:default', $containers, 'stop'), 'id') === ['aaaa1111', 'bbbb2222'], 'docker stop targets running and paused');
$rejected = false;
try {
    FleetBulkOperate::project('docker:default', $containers, 'delete');
} catch (RuntimeException) {
    $rejected = true;
}
fleetCheck($rejected, 'only start/stop operations');

$hash = password_hash('fixture-password', PASSWORD_DEFAULT);
$fleetUsers = [
    'op' => ['role' => 'operator', 'password_hash' => $hash],
    'viewer' => ['role' => 'viewer', 'password_hash' => $hash],
];
$fleetAuth = new Auth($fleetUsers, sys_get_temp_dir());
$session = ['user' => 'op', 'credential' => Auth::credential($fleetUsers['op'])];
$_SESSION = $session;
$draft = FleetBulkOperate::createDraft($session, $fleetAuth, 'start', ['targets' => $start], 'rev-1');
fleetCheck(strlen($draft['token']) === 48 && isset($session['fleet_operate_draft']), 'draft stored with token');
$wrong = false;
try {
    FleetBulkOperate::consumeDraft($session, 'op', str_repeat('0', 48), 'rev-1');
} catch (RuntimeException) {
    $wrong = true;
}
fleetCheck($wrong && isset($session['fleet_operate_draft']), 'wrong token keeps draft but is rejected');
foreach ([['other', $draft['token'], 'rev-1'], ['op', $draft['token'], 'rev-2']] as [$actor, $token, $rev]) {
    $copy = $session;
    $mismatch = false;
    try {
        FleetBulkOperate::consumeDraft($copy, $actor, $token, $rev);
    } catch (RuntimeException) {
        $mismatch = true;
    }
    fleetCheck($mismatch, 'actor/revision bound draft');
}
$expired = $session;
$expired['fleet_operate_draft']['created'] = time() - FleetBulkOperate::DRAFT_TTL - 5;
$late = false;
try {
    FleetBulkOperate::consumeDraft($expired, 'op', $draft['token'], 'rev-1');
} catch (RuntimeException) {
    $late = true;
}
fleetCheck($late, 'draft expires');
$consumed = FleetBulkOperate::consumeDraft($session, 'op', $draft['token'], 'rev-1');
fleetCheck($consumed['operation'] === 'start' && !isset($session['fleet_operate_draft']), 'draft consumed once');
$replay = false;
try {
    FleetBulkOperate::consumeDraft($session, 'op', $draft['token'], 'rev-1');
} catch (RuntimeException) {
    $replay = true;
}
fleetCheck($replay, 'draft replay rejected');

$viewerSession = ['user' => 'viewer', 'credential' => Auth::credential($fleetUsers['viewer'])];
$_SESSION = $viewerSession;
$forbidden = false;
try {
    FleetBulkOperate::review($document, $database, new Inventory($registry, 'rev'), $fleetAuth, ['docker:default'], 'start', 'rev');
} catch (RuntimeException $e) {
    $forbidden = $e->getMessage() === 'action_forbidden';
}
fleetCheck($forbidden, 'review requires operate');

// Probe-first: an unreachable instance contributes no targets and is reported as skipped.
$_SESSION = $session;
$review = FleetBulkOperate::review($document, $database, new Inventory($registry, 'rev'), $fleetAuth, ['docker:default'], 'stop', 'rev');
fleetCheck($review['targets'] === [] && $review['skipped'] === ['docker:default'], 'failed probe yields no targets');
fleetCheck(($database->setting('connection-check:docker:default')['ok'] ?? true) === false, 'review stored fresh probe result');

$ctl = (string) file_get_contents($project . '/webui/src/Core/FleetController.php');
fleetCheck(str_contains($ctl, 'fleet_operate_review') && str_contains($ctl, 'fleet_operate_commit') && str_contains($ctl, 'ActionPolicy::write'), 'controller double-confirm flow');
$fleetView = (string) file_get_contents($project . '/webui/views/fleet.php');
fleetCheck(str_contains($fleetView, 'name="draft_token"') && str_contains($fleetView, 'name="confirm"'), 'view commit form with token + confirm');
foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['fleet_operate_title', 'fleet_operate_help', 'fleet_operate_start', 'fleet_operate_stop', 'fleet_operate_execute', 'fleet_operate_accepted', 'fleet_operate_failed', 'fleet_operate_skipped', 'fleet_operate_invalid', 'fleet_operate_limit'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        fleetCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}
foreach (['de', 'en'] as $language) {
    $doc = (string) file_get_contents($project . '/docs/' . $language . '/fleet.html');
    fleetCheck(str_contains($doc, 'fleet_operate_review') && str_contains($doc, 'FleetBulkOperate'), 'fleet docs ' . $language . ' bulk operate');
}

$fc = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
fleetCheck(str_contains($fc, "routeId === 'fleet'"), 'fleet route wired');
$ovh = (string) file_get_contents($project . '/webui/src/Modules/ovh/OvhWorkspace.php');
fleetCheck(str_contains($ovh, 'activeInstance'), 'ovh instance aware');
$isp = (string) file_get_contents($project . '/webui/src/Core/IspconfigWorkspace.php');
fleetCheck(str_contains($isp, "get('ispconfig', self::\$activeInstance)"), 'ispconfig instance aware');

echo "fleet_contract: ok\n";
