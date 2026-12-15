<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Append-only audit trail with recursive secret redaction; never stores raw secrets. */
final class AuditTrail
{
    public static function record(
        DatabaseManager $database,
        string $actor,
        string $provider,
        string $action,
        string $target,
        bool $success,
        mixed $detail = null
    ): void {
        $database->record($actor, $provider, $action, $target, $success, $detail);
    }

    /** @return list<array<string,mixed>> */
    public static function query(
        DatabaseManager $database,
        ?string $actor = null,
        ?string $provider = null,
        ?string $status = null,
        ?int $from = null,
        ?int $to = null,
        int $limit = 100,
        int $offset = 0,
        ?string $action = null
    ): array {
        $where = [];
        $params = [];
        if ($actor !== null && $actor !== '') {
            $where[] = 'actor = ?';
            $params[] = $actor;
        }
        if ($provider !== null && $provider !== '') {
            $where[] = 'provider = ?';
            $params[] = $provider;
        }
        if ($action !== null && $action !== '') {
            $where[] = 'action = ?';
            $params[] = $action;
        }
        if ($status !== null && in_array($status, ['success', 'error'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($from !== null) {
            $where[] = 'created_at >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where[] = 'created_at <= ?';
            $params[] = $to;
        }
        $sql = 'SELECT id, actor, provider, action, target, status, detail_json, created_at FROM webui_audit';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?';
        $params[] = max(1, min(500, $limit));
        $params[] = max(0, min(10000, $offset));
        $statement = $database->getConnection()->prepare($sql);
        $statement->execute($params);
        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $detail = [];
            try {
                $decoded = json_decode((string) $row['detail_json'], true, 16, JSON_THROW_ON_ERROR);
                $detail = is_array($decoded) ? RequestHistory::redact($decoded) : [];
            } catch (\Throwable) {
                $detail = [];
            }
            $rows[] = [
                'id' => $row['id'],
                'actor' => $row['actor'],
                'provider' => $row['provider'],
                'action' => $row['action'],
                'target' => $row['target'],
                'status' => $row['status'],
                'detail' => $detail,
                'created_at' => (int) $row['created_at'],
            ];
        }
        return $rows;
    }

    public static function exportJson(array $rows): string
    {
        return json_encode($rows, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    public static function exportCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['id', 'actor', 'provider', 'action', 'target', 'status', 'created_at', 'detail']);
        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['id'],
                $row['actor'],
                $row['provider'],
                $row['action'],
                $row['target'],
                $row['status'],
                gmdate('c', (int) $row['created_at']),
                json_encode($row['detail'] ?? [], JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);
        return $csv;
    }
}
