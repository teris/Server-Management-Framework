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

$fc = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
fleetCheck(str_contains($fc, "routeId === 'fleet'"), 'fleet route wired');
$ovh = (string) file_get_contents($project . '/webui/src/Modules/ovh/OvhWorkspace.php');
fleetCheck(str_contains($ovh, 'activeInstance'), 'ovh instance aware');
$isp = (string) file_get_contents($project . '/webui/src/Core/IspconfigWorkspace.php');
fleetCheck(str_contains($isp, "get('ispconfig', self::\$activeInstance)"), 'ispconfig instance aware');

echo "fleet_contract: ok\n";
