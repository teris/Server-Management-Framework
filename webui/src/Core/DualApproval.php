<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Four-eyes approvals for destructive fleet bulk actions (feature-flagged). */
final class DualApproval
{
    public const FLAG_KEY = 'fleet_dual_approval';
    public const KIND_FLEET_BULK = 'fleet_bulk';
    public const TTL_SECONDS = 86400;

    public static function enabled(DatabaseManager $database): bool
    {
        return (string) ($database->setting(self::FLAG_KEY, '0') ?? '0') === '1';
    }

    public static function setEnabled(DatabaseManager $database, bool $on): void
    {
        $database->saveSetting(self::FLAG_KEY, $on ? '1' : '0');
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{id:string,status:string}
     */
    public static function create(
        DatabaseManager $database,
        Auth $auth,
        string $kind,
        array $payload,
        string $summary
    ): array {
        $id = bin2hex(random_bytes(16));
        $now = time();
        $database->getConnection()->prepare(
            'INSERT INTO webui_approvals
             (id, kind, requester, approver, payload_json, status, summary, created_at, decided_at, expires_at)
             VALUES (?, ?, ?, NULL, ?, ?, ?, ?, NULL, ?)'
        )->execute([
            $id,
            $kind,
            $auth->username(),
            json_encode($payload, JSON_THROW_ON_ERROR),
            'pending',
            mb_substr(trim($summary), 0, 280),
            $now,
            $now + self::TTL_SECONDS,
        ]);
        $database->record($auth->username(), '', 'approval_created', $id, true);
        return ['id' => $id, 'status' => 'pending'];
    }

    /** @return list<array<string,mixed>> */
    public static function listPending(DatabaseManager $database, string $kind = self::KIND_FLEET_BULK): array
    {
        self::expireStale($database);
        $stmt = $database->getConnection()->prepare(
            "SELECT id, kind, requester, summary, created_at, expires_at, status
             FROM webui_approvals WHERE status = 'pending' AND kind = ? ORDER BY created_at ASC"
        );
        $stmt->execute([$kind]);
        $rows = [];
        while ($row = $stmt->fetch()) {
            $rows[] = [
                'id' => (string) $row['id'],
                'kind' => (string) $row['kind'],
                'requester' => (string) $row['requester'],
                'summary' => (string) $row['summary'],
                'created_at' => (int) $row['created_at'],
                'expires_at' => (int) $row['expires_at'],
                'status' => (string) $row['status'],
            ];
        }
        return $rows;
    }

    /** @return array{id:string,payload:array<string,mixed>,requester:string}|null */
    public static function approve(DatabaseManager $database, Auth $auth, string $id): ?array
    {
        self::expireStale($database);
        $stmt = $database->getConnection()->prepare(
            "SELECT id, requester, payload_json, status FROM webui_approvals WHERE id = ?"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || ($row['status'] ?? '') !== 'pending') {
            throw new RuntimeException('validation_failed');
        }
        if ((string) $row['requester'] === $auth->username()) {
            throw new RuntimeException('approval_same_admin');
        }
        if ($auth->role() !== 'admin') {
            throw new RuntimeException('action_forbidden');
        }
        $payload = json_decode((string) $row['payload_json'], true);
        if (!is_array($payload)) {
            throw new RuntimeException('validation_failed');
        }
        $database->getConnection()->prepare(
            "UPDATE webui_approvals SET status = 'approved', approver = ?, decided_at = ? WHERE id = ? AND status = 'pending'"
        )->execute([$auth->username(), time(), $id]);
        $database->record($auth->username(), '', 'approval_approved', $id, true);
        return [
            'id' => $id,
            'payload' => $payload,
            'requester' => (string) $row['requester'],
        ];
    }

    public static function reject(DatabaseManager $database, Auth $auth, string $id): void
    {
        $stmt = $database->getConnection()->prepare(
            "SELECT requester, status FROM webui_approvals WHERE id = ?"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || ($row['status'] ?? '') !== 'pending') {
            throw new RuntimeException('validation_failed');
        }
        if ($auth->role() !== 'admin') {
            throw new RuntimeException('action_forbidden');
        }
        $database->getConnection()->prepare(
            "UPDATE webui_approvals SET status = 'rejected', approver = ?, decided_at = ? WHERE id = ? AND status = 'pending'"
        )->execute([$auth->username(), time(), $id]);
        $database->record($auth->username(), '', 'approval_rejected', $id, true);
    }

    public static function markExecuted(DatabaseManager $database, string $id): void
    {
        $database->getConnection()->prepare(
            "UPDATE webui_approvals SET status = 'executed', decided_at = COALESCE(decided_at, ?) WHERE id = ?"
        )->execute([time(), $id]);
    }

    private static function expireStale(DatabaseManager $database): void
    {
        $database->getConnection()->prepare(
            "UPDATE webui_approvals SET status = 'expired' WHERE status = 'pending' AND expires_at < ?"
        )->execute([time()]);
    }
}
