<?php
declare(strict_types=1);

use Smf\WebUi\Core\InstanceLabel;

require dirname(__DIR__) . '/bootstrap.php';

function labelCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

labelCheck(InstanceLabel::resolve([], 'letsencrypt:default-2', 'default-2') === 'default-2', 'fallback to instance id');
labelCheck(
    InstanceLabel::resolve(
        ['instance_labels' => ['letsencrypt:default-2' => 'Mein Certbot']],
        'letsencrypt:default-2',
        'default-2'
    ) === 'Mein Certbot',
    'personal alias wins'
);
$map = InstanceLabel::normalizeMap([
    'proxmox:default' => ' Lab ',
    'letsencrypt:default-2' => '',
]);
labelCheck($map === ['proxmox:default' => 'Lab'], 'normalize trims and drops empty');
try {
    InstanceLabel::normalizeMap(['Bad Key' => 'x']);
    labelCheck(false, 'invalid key must throw');
} catch (RuntimeException $e) {
    labelCheck($e->getMessage() === 'ui_state_invalid', 'invalid key error');
}

$put = (string) file_get_contents(dirname(__DIR__) . '/src/Core/ProviderInstances.php');
labelCheck(str_contains($put, "\$entry['display_name'] = \$instance;"), 'put syncs display_name to instance id');
$sidebar = (string) file_get_contents(dirname(__DIR__) . '/views/shell-sidebar.php');
labelCheck(str_contains($sidebar, 'nav-provider-instances') && str_contains($sidebar, 'data-nav-fold'), 'sidebar lists foldable instances');
$view = (string) file_get_contents(dirname(__DIR__) . '/src/Core/View.php');
labelCheck(str_contains($view, 'json_decode($text, true'), 'View::object uses associative JSON decode');
$connectionsJs = (string) file_get_contents(dirname(__DIR__) . '/public/ui/connections.js');
labelCheck(str_contains($connectionsJs, 'data-instance-label-save'), 'connections.js has explicit save');
foreach (['de', 'en'] as $lang) {
    $xml = (string) file_get_contents(dirname(__DIR__) . '/lang/' . $lang . '.xml');
    foreach (['instance_label_is_id_help', 'instance_label_personal', 'instance_label_personal_help', 'instance_label_save', 'instance_label_saved', 'shell_nav_collapse', 'shell_nav_expand'] as $key) {
        labelCheck(str_contains($xml, '<' . $key . '>'), $lang . ' has ' . $key);
    }
}

echo "Instance label and nav contracts passed.\n";
