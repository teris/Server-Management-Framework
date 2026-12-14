<?php
declare(strict_types=1);

use Smf\WebUi\Core\{LanguageManager, ProxmoxGuestDetails, ProxmoxManagement};
use function Smf\WebUi\Core\t;

require dirname(__DIR__).'/bootstrap.php';
function detailCheck(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); }
$guest = ['id'=>'9011', 'node'=>'node-a', 'type'=>'lxc'];
$config = ['memory'=>512, 'swap'=>0, 'unprivileged'=>0, 'mp10'=>'local:data,mp=/srv', 'mp2'=>'local:other,mp=/other', 'ssh_keys'=>'never-show-keys', 'private_key'=>'never-show-private', 'passwd'=>'never-show-password'];
$model = ProxmoxGuestDetails::model($guest, $config, ['mem'=>0, 'maxmem'=>-1]);
detailCheck(array_column($model['groups']['disks'], 'key') === ['mp2', 'mp10'], 'natural device order');
detailCheck(!str_contains(json_encode($model), 'never-show'), 'projection contains no secrets');
detailCheck(!isset($model['runtime']['maxdisk']), 'no inferred runtime capacity from config');
$pending = ProxmoxManagement::safe(['key'=>'private_key', 'value'=>'never-show', 'pending'=>'never-show']);
detailCheck($pending['value']==='[redacted]' && $pending['pending']==='[redacted]', 'pending credentials redacted');
detailCheck(ProxmoxManagement::applyClass('cores', 'qemu') === ProxmoxManagement::APPLY_SHUTDOWN, 'qemu cores shutdown without hotplug');
detailCheck(ProxmoxManagement::applyClass('cores', 'qemu', ['hotplug' => 'cpu,network,disk']) === ProxmoxManagement::APPLY_REBOOT, 'qemu cores reboot when cpu hotplug');
detailCheck(ProxmoxManagement::applyClass('cores', 'lxc') === ProxmoxManagement::APPLY_HOTPLUG, 'lxc cores hotplug');
detailCheck(ProxmoxManagement::applyClass('cpu', 'qemu') === ProxmoxManagement::APPLY_COLD, 'cpu type cold');
detailCheck(ProxmoxManagement::applyClass('cipassword', 'qemu') === ProxmoxManagement::APPLY_REBOOT, 'cloudinit reboot');
detailCheck(ProxmoxManagement::applyClass('name', 'qemu') === ProxmoxManagement::APPLY_HOTPLUG, 'name online');
detailCheck(ProxmoxManagement::applyWorst(['hotplug', 'shutdown_required', 'reboot_ok']) === ProxmoxManagement::APPLY_SHUTDOWN, 'worst shutdown');
detailCheck(ProxmoxManagement::applyNotice(ProxmoxManagement::APPLY_SHUTDOWN) === 'pve_apply_notice_shutdown', 'shutdown notice key');
$marked = ProxmoxManagement::applyChanges(
    ['cores' => ['default' => '2', 'apply' => ProxmoxManagement::APPLY_SHUTDOWN], 'name' => ['default' => 'web', 'apply' => ProxmoxManagement::APPLY_HOTPLUG]],
    ['cores' => '4', 'name' => 'web']
);
detailCheck($marked === ['cores' => ProxmoxManagement::APPLY_SHUTDOWN], 'only changed apply fields');
detailCheck(ProxmoxManagement::applyChanges(['domain' => ['default' => 'a']], ['domain' => 'b']) === [], 'non-proxmox fields ignored');
foreach (['de', 'en'] as $lang) {
    LanguageManager::getInstance()->setLanguage($lang);
    foreach (['pve_apply_hotplug', 'pve_apply_reboot_ok', 'pve_apply_shutdown_required', 'pve_apply_cold_only', 'pve_apply_after', 'pve_apply_summary_shutdown_required', 'pve_apply_notice_shutdown', 'pve_pending_shutdown_hint', 'pve_hotplug_notice'] as $key) {
        detailCheck(t($key) !== $key, $lang.' '.$key);
    }
}
foreach (['de','en'] as $lang) {
    LanguageManager::getInstance()->setLanguage($lang);
    foreach ($model['groups'] as $rows) foreach ($rows as $row) detailCheck(t($row['label'], module:'proxmox') !== $row['label'], 'translated config label');
    foreach ($model['runtime'] as $row) detailCheck(t($row['label'], module:'proxmox') !== $row['label'], 'translated runtime label');
    foreach ([null,-1,'bad',INF,NAN,PHP_INT_MAX] as $value) detailCheck(ProxmoxGuestDetails::value(['value'=>$value,'format'=>'duration'])===t('pve_detail_unknown',module:'proxmox'), 'invalid uptime unknown');
    detailCheck(ProxmoxGuestDetails::value(['value'=>0,'format'=>'bytes'])==='0 B', 'reported zero preserved');
    detailCheck(ProxmoxGuestDetails::value(['value'=>512,'format'=>'mib'])===($lang==='de'?'512,0 MiB':'512.0 MiB'), 'configured MiB converted to bytes');
    detailCheck(ProxmoxGuestDetails::value(['value'=>0,'format'=>'boolean'])===t('disabled'), 'false remains disabled');
    detailCheck(ProxmoxGuestDetails::display($config)['passwd']===t('pve_detail_redacted',module:'proxmox'), 'raw redaction translated');
}
$html = '<div align="center"><a href="https://example.test"><img src="x"></a><h2>MediaMTX</h2><script>alert(1)</script></div>';
detailCheck(ProxmoxGuestDetails::descriptionText($html) === 'MediaMTX', 'heading preferred over badge html');
detailCheck(ProxmoxGuestDetails::value(['value' => $html, 'format' => 'description']) === 'MediaMTX', 'description format strips markup');
detailCheck(!str_contains(ProxmoxGuestDetails::descriptionText('<script>alert("x")</script>'), '<'), 'script tags removed');
$plain = ProxmoxGuestDetails::model($guest, ['description' => $html], []);
$formats = [];
foreach ($plain['groups']['identity'] as $row) {
    $formats[$row['key']] = $row['format'];
}
detailCheck(($formats['description'] ?? null) === 'description', 'description uses dedicated format');
echo "Proxmox guest detail contracts passed.\n";
