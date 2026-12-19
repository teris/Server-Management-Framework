<?php
declare(strict_types=1);

/**
 * F1–F8 server-management features contract.
 */

use Smf\WebUi\Core\{
    ActionPolicy,
    CertificateWatch,
    DatabaseManager,
    DualApproval,
    InventoryExport,
    ProviderSla,
    RunbookHints,
    ScheduledReports,
    StatusMonitor,
    WebUiVersion
};

require dirname(__DIR__) . '/bootstrap.php';

function fCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "section_f_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$webui = dirname(__DIR__);

fCheck(version_compare(WebUiVersion::VERSION, '5.6.2', '>='), 'webui >= 5.6.2');
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
fCheck((int) ($schema['version'] ?? 0) === 18, 'schema 18');
fCheck(isset($schema['tables']['webui_approvals']), 'webui_approvals in schema');

foreach (['CertificateWatch.php', 'RunbookHints.php', 'ProviderSla.php', 'InventoryExport.php', 'ScheduledReports.php', 'DualApproval.php'] as $file) {
    fCheck(is_file($webui . '/src/Core/' . $file), $file);
}

foreach (['framework-sqlite.sql', 'framework-mysql.sql', 'framework-postgresql.sql'] as $sqlFile) {
    $sql = (string) file_get_contents($project . '/database/' . $sqlFile);
    fCheck(str_contains($sql, 'webui_approvals'), $sqlFile . ' approvals');
}

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);

ActionPolicy::bind($database);
fCheck(ActionPolicy::writeLockSetting() === false, 'write lock default off');
ActionPolicy::setWriteLock($database, true);
fCheck(ActionPolicy::writeLockSetting() === true, 'write lock on');
ActionPolicy::setWriteLock($database, false);

$hint = RunbookHints::forIssue('overview_environment_offline', 'portainer');
fCheck($hint !== null && $hint['hint_key'] === 'runbook_env_offline', 'runbook hint');
fCheck(is_string($hint['url'] ?? null) && str_contains((string) $hint['url'], 'playbooks'), 'runbook playbook url');

$rows = InventoryExport::rows([], [], $database);
fCheck($rows === [], 'empty inventory export');
$csv = InventoryExport::toCsv([['runtime_key' => 'proxmox:default', 'provider_type' => 'proxmox', 'display_name' => 'PVE', 'health' => 'ok', 'issue_count' => 0, 'open_tickets' => null, 'metrics_json' => null]]);
fCheck(str_contains($csv, 'runtime_key') && str_contains($csv, 'proxmox:default'), 'csv export');

$sla = ProviderSla::forRuntimeKey($database, 'proxmox:default');
fCheck($sla['enough_24h'] === false && $sla['uptime_24h'] === null, 'sla insufficient honest');
ProviderSla::recordProbe($database, 'proxmox:default', true, 12.5);
ProviderSla::recordProbe($database, 'proxmox:default', true, 10.0);
ProviderSla::recordProbe($database, 'proxmox:default', false, 40.0);

$settings = StatusMonitor::settings($database);
fCheck(array_key_exists('operator_note', $settings), 'operator_note setting');
$settings['operator_note'] = '<b>Maintenance</b> Sunday';
StatusMonitor::saveSettings($database, $settings);
$saved = StatusMonitor::settings($database);
fCheck($saved['operator_note'] === 'Maintenance Sunday', 'operator note sanitized');
$public = StatusMonitor::publicSnapshot($database, true);
StatusMonitor::assertPublicSafe($public);
fCheck(($public['operator_note'] ?? '') === 'Maintenance Sunday', 'public operator note');

fCheck(DualApproval::enabled($database) === false, 'dual approval default off');
DualApproval::setEnabled($database, true);
fCheck(DualApproval::enabled($database) === true, 'dual approval on');

$rep = ScheduledReports::settings($database);
fCheck($rep['enabled'] === false, 'reports default off');
ScheduledReports::save($database, ['enabled' => '1', 'weekday' => '1', 'hour' => '8', 'mail' => '1']);
$rep2 = ScheduledReports::settings($database);
fCheck($rep2['enabled'] === true && $rep2['mail'] === true, 'reports saved');

$level = CertificateWatch::levelFromDays(5);
fCheck($level === 'critical', 'cert critical days');

$de = (string) file_get_contents($webui . '/lang/de.xml');
$en = (string) file_get_contents($webui . '/lang/en.xml');
foreach (['cert_widget_title', 'write_lock_title', 'runbook_open_playbook', 'scheduled_reports_title', 'inventory_export_title', 'provider_sla_24h', 'fleet_dual_title', 'status_operator_note'] as $key) {
    fCheck(str_contains($de, '<' . $key . '>') && str_contains($en, '<' . $key . '>'), 'i18n ' . $key);
}

foreach (['de', 'en'] as $lang) {
    fCheck(is_file($project . '/docs/' . $lang . '/operations.html'), 'ops docs ' . $lang);
    $doc = (string) file_get_contents($project . '/docs/' . $lang . '/operations.html');
    fCheck(str_contains($doc, 'section-f') || str_contains($doc, 'F1') || str_contains($doc, 'Schreibsperre') || str_contains($doc, 'write lock') || str_contains($doc, 'Scheduled'), 'ops docs mention F features ' . $lang);
}

$run = (string) file_get_contents(__DIR__ . '/run.php');
fCheck(str_contains($run, 'section_f_contract.php'), 'run.php includes section_f');

echo "section_f_contract: ok\n";
