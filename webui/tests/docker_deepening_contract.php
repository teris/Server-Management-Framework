<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ContainerWorkspace, DockerResources, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function ddCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "docker_deepening_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
ddCheck(version_compare(WebUiVersion::VERSION, '5.1.2', '>='), 'webui >= 5.1.2');
ddCheck(is_file($project . '/webui/src/Core/DockerResources.php'), 'DockerResources');
ddCheck(is_file($project . '/webui/src/Core/DockerAssetActions.php'), 'DockerAssetActions');
ddCheck(is_file($project . '/docs/de/docker-deepening.html') && is_file($project . '/docs/en/docker-deepening.html'), 'docs');

$projected = ContainerWorkspace::project([
    ['Id' => 'abc123', 'Names' => ['/web'], 'Image' => 'nginx', 'State' => 'running', 'Ports' => []],
    ['Id' => 'def456', 'Names' => ['/db'], 'Image' => 'postgres', 'State' => 'paused', 'Ports' => []],
    ['Id' => 'ghi789', 'Names' => ['/old'], 'Image' => 'busybox', 'State' => 'exited', 'Ports' => []],
]);
ddCheck($projected[0]['status'] === 'running', 'running status');
ddCheck($projected[1]['status'] === 'paused', 'paused status');
ddCheck($projected[2]['status'] === 'stopped', 'stopped status');

$wc = (string) file_get_contents($project . '/webui/src/Core/WorkspaceController.php');
ddCheck(str_contains($wc, 'DockerAssetActions::show'), 'workspace wires asset actions');
ddCheck(str_contains($wc, 'DockerResources::inventory'), 'workspace loads assets');
ddCheck(str_contains($wc, 'DockerResources::portainerInventory'), 'portainer asset inventory');
ddCheck(str_contains($wc, 'crossLinkPeer'), 'cross-link peer detection');

$ra = (string) file_get_contents($project . '/webui/src/Core/ResourceActions.php');
ddCheck(str_contains($ra, "'pause'") && str_contains($ra, 'pauseContainer'), 'pause wired');
ddCheck(str_contains($ra, "'unpause'") && str_contains($ra, 'unpauseContainer'), 'unpause wired');

$view = (string) file_get_contents($project . '/webui/src/Modules/workspace-view.php');
ddCheck(str_contains($view, "view' => 'images'") || str_contains($view, "['view' => 'images']"), 'images tab');
ddCheck(str_contains($view, 'pull_image_action'), 'pull action label');
ddCheck(str_contains($view, 'container_cross_link_help'), 'cross-link help');
ddCheck(str_contains($view, 'portainer_assets_read_help'), 'portainer read-only assets');
$dr = (string) file_get_contents($project . '/webui/src/Core/DockerResources.php');
ddCheck(str_contains($dr, 'function portainerInventory'), 'portainerInventory method');

$ops = json_decode((string) file_get_contents($project . '/sdk/spec/operations.json'), true, flags: JSON_THROW_ON_ERROR);
$dockerOps = $ops['docker']['operations'] ?? [];
ddCheck(isset($dockerOps['list_images'], $dockerOps['pull_image'], $dockerOps['pause_container']), 'ops already present');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['images', 'volumes', 'networks', 'pause', 'unpause', 'pull_image_action', 'create_volume', 'create_network', 'container_cross_link_help', 'container_cross_link_docker', 'container_cross_link_portainer', 'portainer_assets_read_help'] as $key) {
        $text = \Smf\WebUi\Core\t($key);
        ddCheck(trim($text) !== '' && $text !== $key, $language . ':' . $key);
    }
}

echo "docker_deepening_contract: ok\n";
