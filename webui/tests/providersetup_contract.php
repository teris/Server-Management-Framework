<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/src/Modules/providersetup/ProviderSetupCatalog.php';

use Smf\WebUi\Core\LanguageManager;
use Smf\WebUi\Modules\ProviderSetup\ProviderSetupCatalog;

function setupCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

$ids = ProviderSetupCatalog::ids();
setupCheck(count($ids) === 9, 'nine provider guides');
foreach (['proxmox', 'ispconfig', 'opensearch', 'docker', 'portainer', 'nextcloud', 'ovh', 'opengamepanel', 'letsencrypt'] as $id) {
    setupCheck(in_array($id, $ids, true), 'catalog has ' . $id);
    $entry = ProviderSetupCatalog::get($id);
    setupCheck($entry['id'] === $id, 'id match ' . $id);
    setupCheck(is_array($entry['automation']), 'automation ' . $id);
    setupCheck(is_array($entry['prerequisites']) && $entry['prerequisites'] !== [], 'prereqs ' . $id);
    setupCheck(is_array($entry['config_steps']) && $entry['config_steps'] !== [], 'steps ' . $id);
}

$open = ProviderSetupCatalog::get('opensearch');
setupCheck($open['automation']['supported'] === true, 'opensearch automation supported');
setupCheck(ProviderSetupCatalog::automationAvailable($open, ['proxmox' => true]) === true, 'auto with proxmox');
setupCheck(ProviderSetupCatalog::automationAvailable($open, []) === false, 'auto without proxmox');

$ovh = ProviderSetupCatalog::get('ovh');
setupCheck($ovh['os_install'] === false, 'ovh no os install');
setupCheck(ProviderSetupCatalog::automationAvailable($ovh, ['proxmox' => true]) === false, 'ovh never auto');

$le = ProviderSetupCatalog::get('letsencrypt');
setupCheck(in_array('note_le_sentry_vs_certbot', $le['notes'], true), 'letsencrypt protocol note');
setupCheck($le['automation']['supported'] === false, 'letsencrypt no guest auto');

$docker = ProviderSetupCatalog::get('docker');
setupCheck(in_array('note_docker_multi', $docker['notes'], true), 'docker multi-host note');

$lang = LanguageManager::getInstance();
foreach (['de', 'en'] as $language) {
    $lang->setLanguage($language);
    setupCheck($lang->hasLanguageFile('providersetup', $language), 'lang file ' . $language);
    setupCheck($lang->translate('providersetup', 'module_title') !== 'module_title', 'translated title ' . $language);
    setupCheck($lang->translate('providersetup', 'auto_blocked_no_proxmox') !== 'auto_blocked_no_proxmox', 'auto blocked text ' . $language);
}

foreach (['module.json', 'routes.php', 'controller.php', 'lang/de.xml', 'lang/en.xml'] as $relative) {
    setupCheck(is_file(dirname(__DIR__) . '/src/Modules/providersetup/' . $relative), 'module file ' . $relative);
}
setupCheck(is_file(dirname(__DIR__, 2) . '/docs/de/setup-guide.html') && is_file(dirname(__DIR__, 2) . '/docs/en/setup-guide.html'), 'docs de+en');

echo "Provider setup catalog, automation gates and DE/EN contracts passed.\n";
