<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{AuditTrail, AsyncJobs, DatabaseManager, RequestHistory};

$state = sys_get_temp_dir() . '/smf-audit-' . bin2hex(random_bytes(4));
@mkdir($state, 0700, true);
$database = DatabaseManager::fromEnvironment($state);
$database->migrate(dirname(__DIR__, 2));

$secret = ['password' => 'super-secret', 'token' => 'abc', 'nested' => ['authorization' => 'Bearer xyz', 'safe' => 'ok']];
AuditTrail::record($database, 'admin', 'docker', 'start', 'ctr-1', true, $secret);
$rows = AuditTrail::query($database, 'admin', 'docker', 'success', null, null, 10, 0);
if ($rows === []) {
    fwrite(STDERR, "audit row missing\n");
    exit(1);
}
$detail = $rows[0]['detail'];
$encoded = json_encode($detail);
if (str_contains($encoded, 'super-secret') || str_contains($encoded, 'Bearer xyz') || str_contains($encoded, 'abc')) {
    fwrite(STDERR, "secret leaked into audit detail\n");
    exit(1);
}
if (($detail['nested']['safe'] ?? null) !== 'ok' || ($detail['password'] ?? null) !== '[redacted]') {
    fwrite(STDERR, "redaction projection unexpected\n");
    exit(1);
}
$csv = AuditTrail::exportCsv($rows);
if (str_contains($csv, 'super-secret')) {
    fwrite(STDERR, "secret leaked into CSV export\n");
    exit(1);
}
$byAction = AuditTrail::query($database, null, null, null, null, null, 10, 0, 'start');
if ($byAction === [] || ($byAction[0]['action'] ?? '') !== 'start') {
    fwrite(STDERR, "action filter failed\n");
    exit(1);
}
$miss = AuditTrail::query($database, null, null, null, null, null, 10, 0, 'missing_action');
if ($miss !== []) {
    fwrite(STDERR, "action filter should miss\n");
    exit(1);
}
$id = AsyncJobs::start($database, 'admin', 'proxmox', 'clone', '9010', ['ssh_key' => 'PRIVATE']);
AsyncJobs::finish($database, $id, 'success', ['token' => 'nope']);
$jobs = AsyncJobs::list($database, 'admin', 10);
if ($jobs === [] || str_contains(json_encode($jobs[0]['detail']), 'PRIVATE')) {
    fwrite(STDERR, "async job redaction failed\n");
    exit(1);
}
if (!RequestHistory::isSensitiveKey('password')) {
    fwrite(STDERR, "sensitive key helper broken\n");
    exit(1);
}
echo "Audit redaction and async job contracts passed.\n";
