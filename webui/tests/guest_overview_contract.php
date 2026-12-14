<?php
declare(strict_types=1);

use Smf\WebUi\Core\{LanguageManager, ProxmoxGuestOverview};
use function Smf\WebUi\Core\t;

require dirname(__DIR__).'/bootstrap.php';

function guestCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

guestCheck(ProxmoxGuestOverview::interval(4) === 5, 'interval floor');
guestCheck(ProxmoxGuestOverview::interval(301) === 300, 'interval ceiling');
guestCheck(ProxmoxGuestOverview::interval(15) === 15, 'interval passthrough');
guestCheck(ProxmoxGuestOverview::interval('20') === 20, 'interval digit string');
guestCheck(ProxmoxGuestOverview::interval(12.0) === 12, 'interval whole float');
guestCheck(ProxmoxGuestOverview::interval('nope') === 5, 'interval invalid default');

$guest = ['id' => '9010', 'node' => 'node-a', 'type' => 'qemu', 'name' => 'fixture-vm'];
$status = [
    'status' => 'running',
    'cpu' => 0.25,
    'cpus' => 4,
    'mem' => 1024 ** 3,
    'maxmem' => 2 * 1024 ** 3,
    'disk' => 3 * 1024 ** 3,
    'maxdisk' => 16 * 1024 ** 3,
    'netin' => 1024 ** 2,
    'netout' => 2 * 1024 ** 2,
    'uptime' => 61,
    'passwd' => 'never-show-password',
    'private_key' => 'never-show-private',
];

foreach (['de', 'en'] as $lang) {
    LanguageManager::getInstance()->setLanguage($lang);
    $payload = ProxmoxGuestOverview::present($guest, $status);
    guestCheck(isset($payload['fields'], $payload['fetched_at'], $payload['history']), 'payload shape');
    guestCheck($payload['history'] === ['available' => false], 'honest history empty state');
    guestCheck(is_string($payload['fetched_at']) && strtotime($payload['fetched_at']) !== false, 'fetched_at iso');
    foreach (ProxmoxGuestOverview::FIELDS as $key) {
        guestCheck(array_key_exists($key, $payload['fields']), 'field '.$key);
        guestCheck(array_key_exists('value', $payload['fields'][$key]) && array_key_exists('text', $payload['fields'][$key]) && array_key_exists('label', $payload['fields'][$key]), 'field shape '.$key);
        guestCheck($payload['fields'][$key]['label'] !== 'pve_detail_live_'.$key, 'translated label '.$key);
    }
    guestCheck($payload['fields']['cpu']['value'] === 0.25, 'cpu raw');
    guestCheck(str_contains($payload['fields']['cpu']['text'], '25'), 'cpu text');
    guestCheck(!str_contains(json_encode($payload, JSON_THROW_ON_ERROR), 'never-show'), 'no secrets in projection');
}

$empty = ProxmoxGuestOverview::present($guest, []);
guestCheck($empty['fetched_at'] === null, 'empty status has no fetch time');
guestCheck($empty['fields']['status']['value'] === null, 'missing status unknown');

$keys = [
    'pve_guest_title', 'pve_guest_auto_on', 'pve_guest_auto_off', 'pve_guest_enable', 'pve_guest_disable',
    'pve_guest_polling', 'pve_guest_paused', 'pve_guest_off', 'pve_guest_loading', 'pve_guest_retry',
    'pve_guest_refresh_failed', 'pve_guest_session_expired', 'pve_guest_never', 'pve_guest_refresh',
    'pve_guest_waiting', 'pve_guest_last_fetch', 'pve_guest_card_state', 'pve_guest_card_cpu',
    'pve_guest_card_memory', 'pve_guest_card_disk', 'pve_guest_card_network', 'pve_guest_card_uptime',
    'pve_guest_more_runtime', 'pve_guest_history_empty', 'pve_guest_refresh_help',
];
foreach (['de', 'en'] as $lang) {
    LanguageManager::getInstance()->setLanguage($lang);
    foreach ($keys as $key) {
        guestCheck(t($key, module: 'proxmox') !== $key, $lang.' '.$key);
    }
}

echo "Proxmox guest overview contracts passed.\n";
