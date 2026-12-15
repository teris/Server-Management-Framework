<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Local async job / task history with redacted detail payloads. */
final class AsyncJobs
{
    public static function start(
        DatabaseManager $database,
        string $owner,
        string $provider,
        string $action,
        string $target,
        mixed $detail = null
    ): string {
        $id = bin2hex(random_bytes(16));
        $json = json_encode(RequestHistory::redact($detail ?? []), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $now = time();
        $database->getConnection()->prepare(
            'INSERT INTO webui_async_jobs (id, owner, provider, action, target, state, detail_json, created_at, updated_at, finished_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)'
        )->execute([
            $id,
            substr($owner, 0, 128),
            substr($provider, 0, 32),
            substr($action, 0, 64),
            substr($target, 0, 255),
            'running',
            substr($json, 0, 65000),
            $now,
            $now,
        ]);
        return $id;
    }

    public static function finish(DatabaseManager $database, string $id, string $state, mixed $detail = null): void
    {
        if (!in_array($state, ['success', 'error', 'cancelled'], true)) {
            $state = 'error';
        }
        $json = json_encode(RequestHistory::redact($detail ?? []), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $now = time();
        $database->getConnection()->prepare(
            'UPDATE webui_async_jobs SET state = ?, detail_json = ?, updated_at = ?, finished_at = ? WHERE id = ?'
        )->execute([$state, substr($json, 0, 65000), $now, $now, $id]);
    }

    /** @return list<array<string,mixed>> */
    public static function list(DatabaseManager $database, ?string $owner = null, int $limit = 50): array
    {
        if ($owner !== null) {
            $statement = $database->getConnection()->prepare(
                'SELECT id, owner, provider, action, target, state, detail_json, created_at, updated_at, finished_at FROM webui_async_jobs WHERE owner = ? ORDER BY created_at DESC, id DESC LIMIT ?'
            );
            $statement->execute([$owner, max(1, min(200, $limit))]);
        } else {
            $statement = $database->getConnection()->prepare(
                'SELECT id, owner, provider, action, target, state, detail_json, created_at, updated_at, finished_at FROM webui_async_jobs ORDER BY created_at DESC, id DESC LIMIT ?'
            );
            $statement->execute([max(1, min(200, $limit))]);
        }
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
                'owner' => $row['owner'],
                'provider' => $row['provider'],
                'action' => $row['action'],
                'target' => $row['target'],
                'state' => $row['state'],
                'detail' => $detail,
                'created_at' => (int) $row['created_at'],
                'updated_at' => (int) $row['updated_at'],
                'finished_at' => $row['finished_at'] !== null ? (int) $row['finished_at'] : null,
            ];
        }
        return $rows;
    }
}
