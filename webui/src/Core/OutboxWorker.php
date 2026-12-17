<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Processes pending webhook outbox rows with exponential backoff. */
final class OutboxWorker
{
    public static function tick(DatabaseManager $database, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $now = time();
        $statement = $database->getConnection()->prepare(
            "SELECT id, event_id, endpoint_id, attempts FROM webui_outbox
             WHERE state IN ('pending', 'failed') AND next_attempt_at <= ?
             ORDER BY next_attempt_at ASC, id ASC LIMIT ?"
        );
        $statement->execute([$now, $limit]);
        $processed = 0;
        $delivered = 0;
        $failed = 0;
        $dead = 0;
        foreach ($statement->fetchAll() as $row) {
            $processed++;
            $claimed = $database->getConnection()->prepare(
                "UPDATE webui_outbox SET state = 'delivering', updated_at = ? WHERE id = ? AND state IN ('pending', 'failed')"
            );
            $claimed->execute([$now, $row['id']]);
            if ($claimed->rowCount() !== 1) {
                continue;
            }
            $event = self::loadEvent($database, (string) $row['event_id']);
            $endpoint = self::loadEndpoint($database, (string) $row['endpoint_id']);
            if ($event === null || $endpoint === null || !$endpoint['enabled']) {
                self::mark($database, (string) $row['id'], 'dead', (int) $row['attempts'], 'endpoint_or_event_missing', $now);
                $dead++;
                continue;
            }
            $ok = WebhookStore::deliver(
                $database,
                (string) $row['id'],
                $endpoint['id'],
                $event,
                $endpoint['secret'],
                $endpoint['url']
            );
            $attempts = (int) $row['attempts'] + 1;
            if ($ok) {
                self::mark($database, (string) $row['id'], 'delivered', $attempts, null, $now);
                $delivered++;
                continue;
            }
            if ($attempts >= EventBus::MAX_ATTEMPTS) {
                self::mark($database, (string) $row['id'], 'dead', $attempts, 'max_attempts', $now);
                $dead++;
                continue;
            }
            $backoff = min(3600, (int) (2 ** min(8, $attempts)));
            $database->getConnection()->prepare(
                "UPDATE webui_outbox SET state = 'failed', attempts = ?, next_attempt_at = ?, last_error = ?, updated_at = ? WHERE id = ?"
            )->execute([$attempts, $now + $backoff, 'http_delivery_failed', $now, $row['id']]);
            $failed++;
        }
        return [
            'processed' => $processed,
            'delivered' => $delivered,
            'failed' => $failed,
            'dead' => $dead,
        ];
    }

    /** @return array<string,mixed>|null */
    private static function loadEvent(DatabaseManager $database, string $id): ?array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT id, type, provider, actor, target, payload_json, created_at FROM webui_events WHERE id = ?'
        );
        $statement->execute([$id]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        $payload = [];
        try {
            $decoded = json_decode((string) $row['payload_json'], true, 16, JSON_THROW_ON_ERROR);
            $payload = is_array($decoded) ? RequestHistory::redact($decoded) : [];
        } catch (\Throwable) {
            $payload = [];
        }
        return [
            'id' => $row['id'],
            'type' => $row['type'],
            'provider' => $row['provider'],
            'actor' => $row['actor'],
            'target' => $row['target'],
            'payload' => $payload,
            'created_at' => (int) $row['created_at'],
        ];
    }

    /** @return array{id:string,url:string,secret:string,enabled:bool}|null */
    private static function loadEndpoint(DatabaseManager $database, string $id): ?array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT id, url, secret_value, enabled FROM webui_webhook_endpoints WHERE id = ?'
        );
        $statement->execute([$id]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        return [
            'id' => (string) $row['id'],
            'url' => (string) $row['url'],
            'secret' => (string) $row['secret_value'],
            'enabled' => ((int) $row['enabled']) === 1,
        ];
    }

    private static function mark(
        DatabaseManager $database,
        string $id,
        string $state,
        int $attempts,
        ?string $error,
        int $now
    ): void {
        $database->getConnection()->prepare(
            'UPDATE webui_outbox SET state = ?, attempts = ?, last_error = ?, updated_at = ?, next_attempt_at = ? WHERE id = ?'
        )->execute([$state, $attempts, $error, $now, $now, $id]);
    }
}
