<?php
declare(strict_types=1);

use Smf\WebUi\Core\{LanguageManager, ProxmoxProtection, WebUiVersion};

require_once dirname(__DIR__) . '/bootstrap.php';

if (!function_exists('ppCheck')) {
    function ppCheck(bool $ok, string $why): void
    {
        if (!$ok) {
            fwrite(STDERR, "proxmox_protection_contract failed: {$why}\n");
            exit(1);
        }
    }
}

$project = dirname(__DIR__, 2);
ppCheck(version_compare(WebUiVersion::VERSION, '5.3.1', '>='), 'webui >= 5.3.1');
$now = 2_000_000_000;

// Age buckets
ppCheck(ProxmoxProtection::age(30) === ['unit' => 'minutes', 'count' => 0], 'age seconds');
ppCheck(ProxmoxProtection::age(7200) === ['unit' => 'hours', 'count' => 2], 'age hours');
ppCheck(ProxmoxProtection::age(3 * 86400 + 5) === ['unit' => 'days', 'count' => 3], 'age days');
ppCheck(ProxmoxProtection::age(-50)['count'] === 0, 'negative age clamped');

// Snapshots: skip "current", newest first, stale flag, secrets never projected
$snapshots = ProxmoxProtection::snapshots([
    ['name' => 'current', 'description' => 'You are here!'],
    ['name' => 'old', 'description' => 'before upgrade', 'snaptime' => $now - 45 * 86400, 'parent' => ''],
    ['name' => 'fresh', 'description' => '', 'snaptime' => $now - 3600, 'parent' => 'old', 'vmstate' => 1, 'password' => 'never-show-secret'],
    'garbage',
    ['name' => 5],
], $now);
ppCheck(count($snapshots) === 2 && $snapshots[0]['name'] === 'fresh' && $snapshots[0]['latest'] && !$snapshots[1]['latest'], 'snapshot order/latest');
ppCheck($snapshots[0]['vmstate'] && $snapshots[0]['parent'] === 'old' && $snapshots[1]['stale'] && !$snapshots[0]['stale'], 'snapshot flags');
ppCheck(!str_contains(json_encode($snapshots), 'secret'), 'snapshot projection allowlist');
$summary = ProxmoxProtection::summary($snapshots, 'snapshots');
ppCheck($summary['count'] === 2 && $summary['hint'] === 'stale' && $summary['newest']['age']['unit'] === 'hours' && $summary['oldest']['age'] === ['unit' => 'days', 'count' => 45], 'snapshot summary stale');
ppCheck(ProxmoxProtection::summary([], 'snapshots')['hint'] === 'none', 'snapshot summary none');

// Backups: age, storage location, size and stale hint
$backups = ProxmoxProtection::backups([
    ['volid' => 'local:backup/vzdump-lxc-100-a.tar.zst', 'storage' => 'local', 'ctime' => $now - 10 * 86400, 'size' => 1000, 'format' => 'tar.zst'],
    ['volid' => 'nas:backup/vzdump-lxc-100-b.tar.zst', 'storage' => 'nas', 'ctime' => $now - 12 * 86400, 'size' => 3000, 'protected' => 1, 'notes' => 'keep'],
    ['name' => 'no-volid'],
], $now);
ppCheck(count($backups) === 2 && $backups[0]['storage'] === 'local' && $backups[0]['latest'] && $backups[0]['stale'] && $backups[1]['protected'], 'backup rows');
$bsum = ProxmoxProtection::summary($backups, 'backups');
ppCheck($bsum['hint'] === 'stale' && $bsum['total_size'] === 4000 && $bsum['storages'] === ['local', 'nas'], 'backup summary');
$fresh = ProxmoxProtection::backups([['volid' => 'local:backup/x', 'ctime' => $now - 60]], $now);
ppCheck($fresh[0]['storage'] === 'local' && ProxmoxProtection::summary($fresh, 'backups')['hint'] === 'ok', 'backup storage fallback from volid + ok hint');
ppCheck(ProxmoxProtection::summary([], 'backups')['hint'] === 'none', 'backup summary none');

// Wiring: typed listBackups, Confirm path (ManagementForm review/commit + CSRF), snapshot ops intact
$mgmt = (string) file_get_contents($project . '/webui/src/Core/ProxmoxManagement.php');
ppCheck(str_contains($mgmt, '->listBackups('), 'typed listBackups used');
ppCheck(str_contains($mgmt, "'snapshot_add','snapshot_rollback','snapshot_delete'") && str_contains($mgmt, 'ManagementForm::show('), 'snapshot ops via ManagementForm');
$form = (string) file_get_contents($project . '/webui/src/Core/ManagementForm.php');
ppCheck(str_contains($form, 'Csrf::valid') && str_contains($form, "'draft_expired'") && str_contains($form, 'ActionPolicy::write'), 'review/commit with CSRF + confirmation');
$view = (string) file_get_contents($project . '/webui/src/Modules/proxmox/management-detail.php');
ppCheck(str_contains($view, 'data-pve-protection="snapshots"') && str_contains($view, 'data-pve-protection="backups"') && str_contains($view, 'ProxmoxProtection::'), 'overview panels');

foreach (['de', 'en'] as $language) {
    LanguageManager::getInstance()->setLanguage($language);
    $strings = LanguageManager::getInstance()->loadModuleTranslations('proxmox');
    foreach (['pve_newest', 'pve_oldest', 'pve_created', 'pve_age', 'pve_parent', 'pve_latest', 'pve_stale', 'pve_protected', 'pve_format', 'pve_backup_total_size', 'pve_backups_empty', 'pve_backup_none_hint', 'pve_backup_stale_hint', 'pve_backup_storage_unavailable', 'pve_snapshot_stale_hint', 'pve_snapshot_not_backup', 'pve_confirm_review_hint', 'pve_age_minutes', 'pve_age_hours', 'pve_age_days'] as $key) {
        ppCheck(isset($strings[$key]) && trim($strings[$key]) !== '', $language . ':' . $key);
    }
    ppCheck(str_contains(ProxmoxProtection::ageText(['unit' => 'days', 'count' => 4]), '4'), $language . ' age text');
}

echo "proxmox_protection_contract: ok\n";
