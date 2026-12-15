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
    setupCheck($entry['variants'] !== [], 'variants ' . $id);
    foreach ($entry['variants'] as $variant) {
        setupCheck($variant['steps'] !== [], 'steps in ' . $id . '/' . $variant['id']);
        setupCheck(is_array($variant['software']) && is_array($variant['commands']), 'software/commands arrays ' . $variant['id']);
        setupCheck($variant['purpose_key'] !== '' && $variant['label_key'] !== '', 'labels ' . $variant['id']);
    }
}

$open = ProviderSetupCatalog::get('opensearch');
setupCheck($open['automation']['supported'] === true, 'opensearch automation supported');
setupCheck(ProviderSetupCatalog::automationAvailable($open, ['proxmox' => true]) === true, 'auto with proxmox');
setupCheck(ProviderSetupCatalog::automationAvailable($open, []) === false, 'auto without proxmox');

$ovh = ProviderSetupCatalog::get('ovh');
setupCheck($ovh['os_install'] === false, 'ovh no os install');
setupCheck(ProviderSetupCatalog::automationAvailable($ovh, ['proxmox' => true]) === false, 'ovh never auto');

$le = ProviderSetupCatalog::get('letsencrypt');
setupCheck(count($le['variants']) >= 3, 'letsencrypt usage modes');
setupCheck(ProviderSetupCatalog::variant($le, 'certbot_local') !== null, 'certbot variant');
setupCheck(ProviderSetupCatalog::variant($le, 'certbot_ssh') !== null, 'ssh certbot variant');
setupCheck(ProviderSetupCatalog::variant($le, 'sentry_remote') !== null, 'sentry variant');
$certbot = ProviderSetupCatalog::variant($le, 'certbot_local');
setupCheck($certbot !== null && $certbot['commands'] !== [], 'certbot install commands');
$ssh = ProviderSetupCatalog::variant($le, 'certbot_ssh');
setupCheck($ssh !== null && in_array('host', $ssh['smf_auth_fields'], true), 'ssh auth fields');
setupCheck($le['automation']['supported'] === false, 'letsencrypt no guest auto');

$docker = ProviderSetupCatalog::get('docker');
setupCheck(count($docker['variants']) >= 2, 'docker socket and tls modes');
setupCheck(in_array('note_docker_multi', $docker['notes'], true), 'docker multi-host note');

$lang = LanguageManager::getInstance();
foreach (['de', 'en'] as $language) {
    $lang->setLanguage($language);
    setupCheck($lang->hasLanguageFile('providersetup', $language), 'lang file ' . $language);
    setupCheck($lang->translate('providersetup', 'module_title') !== 'module_title', 'translated title ' . $language);
    setupCheck($lang->translate('providersetup', 'choose_usage') !== 'choose_usage', 'usage picker ' . $language);
    setupCheck($lang->translate('providersetup', 'auto_blocked_no_proxmox') !== 'auto_blocked_no_proxmox', 'auto blocked text ' . $language);
    foreach (ProviderSetupCatalog::all() as $entry) {
        foreach (ProviderSetupCatalog::translationKeys($entry) as $key) {
            $text = $lang->translate('providersetup', $key);
            setupCheck(trim($text) !== '' && $text !== $key, $language . ' missing ' . $key);
        }
    }
}

foreach (['module.json', 'routes.php', 'controller.php', 'lang/de.xml', 'lang/en.xml', 'views/variants.php', 'views/manual.php'] as $relative) {
    setupCheck(is_file(dirname(__DIR__) . '/src/Modules/providersetup/' . $relative), 'module file ' . $relative);
}
setupCheck(is_file(dirname(__DIR__, 2) . '/docs/de/setup-guide.html') && is_file(dirname(__DIR__, 2) . '/docs/en/setup-guide.html'), 'docs de+en');

echo "Provider setup catalog, automation gates and DE/EN contracts passed.\n";
