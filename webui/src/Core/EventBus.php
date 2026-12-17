<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Append-only internal events + outbox rows for optional webhook delivery.
 * Payloads are always redacted; secrets never enter the event stream.
 */
final class EventBus
{
    public const MAX_ATTEMPTS = 8;

    /**
     * @param array<string,mixed> $payload
     */
    public static function emit(
        DatabaseManager $database,
        string $type,
        string $actor = '',
        string $provider = '',
        string $target = '',
        array $payload = []
    ): string {
        $type = substr(trim($type), 0, 96);
        if ($type === '' || !preg_match('/^[a-z][a-z0-9._-]{1,95}$/D', $type)) {
            throw new \RuntimeException('validation_failed');
        }
        $id = bin2hex(random_bytes(16));
        $safe = RequestHistory::redact($payload);
        $json = json_encode($safe, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $now = time();
        $database->getConnection()->prepare(
            'INSERT INTO webui_events (id, type, provider, actor, target, payload_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $type,
            substr($provider, 0, 32),
            substr($actor, 0, 128),
            substr($target, 0, 255),
            substr($json, 0, 65000),
            $now,
        ]);

        $queued = 0;
        foreach (WebhookStore::enabledMatching($database, $type) as $endpoint) {
            $outboxId = bin2hex(random_bytes(16));
            $database->getConnection()->prepare(
                'INSERT INTO webui_outbox (id, event_id, endpoint_id, state, attempts, next_attempt_at, last_error, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 0, ?, NULL, ?, ?)'
            )->execute([$outboxId, $id, $endpoint['id'], 'pending', $now, $now, $now]);
            $queued++;
        }

        // Queue a delivery tick so workers/timers can pick up without blocking the request.
        if ($queued > 0) {
            AsyncJobs::enqueue($database, 'system', 'webhooks', 'outbox.deliver', $id, ['event_id' => $id]);
        }

        // N10: fan-out selected events into the in-app notification inbox.
        try {
            NotificationCenter::ingestFromEvent($database, $id, $type, $actor, $provider, $target, $safe);
        } catch (\Throwable) {
            // Notification tables may be missing mid-migration.
        }

        // N12: local extension webhook_consumer hooks (path-based require only).
        try {
            $modulesDir = dirname(__DIR__, 2) . '/src/Modules';
            ExtensionRegistry::dispatchConsumers($modulesDir, $database, $type, $safe + [
                'provider' => $provider,
                'actor' => $actor,
                'target' => $target,
            ]);
        } catch (\Throwable) {
            // Extensions must not break emit.
        }

        return $id;
    }

    /** @return list<array<string,mixed>> */
    public static function list(DatabaseManager $database, int $limit = 50, ?string $type = null): array
    {
        $limit = max(1, min(200, $limit));
        if ($type !== null && $type !== '') {
            $statement = $database->getConnection()->prepare(
                'SELECT id, type, provider, actor, target, payload_json, created_at FROM webui_events WHERE type = ? ORDER BY created_at DESC, id DESC LIMIT ?'
            );
            $statement->execute([$type, $limit]);
        } else {
            $statement = $database->getConnection()->prepare(
                'SELECT id, type, provider, actor, target, payload_json, created_at FROM webui_events ORDER BY created_at DESC, id DESC LIMIT ?'
            );
            $statement->execute([$limit]);
        }
        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $payload = [];
            try {
                $decoded = json_decode((string) $row['payload_json'], true, 16, JSON_THROW_ON_ERROR);
                $payload = is_array($decoded) ? RequestHistory::redact($decoded) : [];
            } catch (\Throwable) {
                $payload = [];
            }
            $rows[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                'provider' => $row['provider'],
                'actor' => $row['actor'],
                'target' => $row['target'],
                'payload' => $payload,
                'created_at' => (int) $row['created_at'],
            ];
        }
        return $rows;
    }

    /** @return array{pending:int,failed:int,delivered:int,dead:int} */
    public static function outboxSummary(DatabaseManager $database): array
    {
        $summary = ['pending' => 0, 'failed' => 0, 'delivered' => 0, 'dead' => 0];
        try {
            $statement = $database->getConnection()->query(
                "SELECT state, COUNT(*) AS c FROM webui_outbox GROUP BY state"
            );
            foreach ($statement->fetchAll() as $row) {
                $state = (string) ($row['state'] ?? '');
                if (isset($summary[$state])) {
                    $summary[$state] = (int) $row['c'];
                } elseif ($state === 'pending' || $state === 'delivering') {
                    $summary['pending'] += (int) $row['c'];
                }
            }
        } catch (\Throwable) {
            // Mid-migration.
        }
        return $summary;
    }
}
