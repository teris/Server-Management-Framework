<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Admin audit log and async job history with filtered export. */
final class AuditController
{
    public static function show(Auth $auth, DatabaseManager $database, bool $submitted): void
    {
        if ($auth->role() !== 'admin') {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $actor = is_string($_GET['actor'] ?? null) ? mb_substr(trim($_GET['actor']), 0, 128) : '';
        $provider = is_string($_GET['provider'] ?? null) ? mb_substr(trim($_GET['provider']), 0, 32) : '';
        $action = is_string($_GET['action'] ?? null) ? mb_substr(trim($_GET['action']), 0, 64) : '';
        if ($action !== '' && !preg_match('/^[a-z0-9_]{1,64}$/D', $action)) {
            throw new RuntimeException('validation_failed');
        }
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        if ($status !== '' && !in_array($status, ['success', 'error'], true)) {
            throw new RuntimeException('validation_failed');
        }
        $from = self::timestamp($_GET['from'] ?? null);
        $to = self::timestamp($_GET['to'] ?? null);
        $tab = $_GET['tab'] ?? 'audit';
        if (!is_string($tab) || !in_array($tab, ['audit', 'jobs'], true)) {
            $tab = 'audit';
        }
        $export = $_GET['export'] ?? '';
        if (is_string($export) && in_array($export, ['json', 'csv'], true) && $tab === 'audit') {
            $rows = AuditTrail::query(
                $database,
                $actor !== '' ? $actor : null,
                $provider !== '' ? $provider : null,
                $status !== '' ? $status : null,
                $from,
                $to,
                500,
                0,
                $action !== '' ? $action : null
            );
            if ($export === 'csv') {
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="smf-audit.csv"');
                echo AuditTrail::exportCsv($rows);
            } else {
                header('Content-Type: application/json; charset=UTF-8');
                header('Content-Disposition: attachment; filename="smf-audit.json"');
                echo AuditTrail::exportJson($rows);
            }
            exit;
        }
        if ($submitted) {
            http_response_code(405);
            throw new RuntimeException('method_unavailable');
        }
        $audit = AuditTrail::query(
            $database,
            $actor !== '' ? $actor : null,
            $provider !== '' ? $provider : null,
            $status !== '' ? $status : null,
            $from,
            $to,
            100,
            0,
            $action !== '' ? $action : null
        );
        $jobs = AsyncJobs::list($database, null, 100);
        $detailId = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
        $detail = null;
        if ($detailId !== '' && preg_match('/^[a-f0-9]{32}$/D', $detailId)) {
            foreach ($audit as $row) {
                if ($row['id'] === $detailId) {
                    $detail = $row;
                    break;
                }
            }
        }
        require dirname(__DIR__, 2) . '/views/audit.php';
    }

    private static function timestamp(mixed $value): ?int
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            throw new RuntimeException('validation_failed');
        }
        $time = strtotime($value . ' UTC');
        return $time === false ? null : $time;
    }
}
