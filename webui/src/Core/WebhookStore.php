<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/**
 * Outbound webhook endpoint CRUD. Secret shown once at create; never written into events.
 */
final class WebhookStore
{
    /**
     * @param list<string> $eventFilter empty = all events
     * @return array{id:string,name:string,url:string,secret:string,secret_prefix:string,event_filter:list<string>,enabled:bool,created_at:int}
     */
    public static function create(
        DatabaseManager $database,
        string $name,
        string $url,
        array $eventFilter = [],
        bool $enabled = true
    ): array {
        $name = trim($name);
        $url = trim($url);
        if ($name === '' || strlen($name) > 160) {
            throw new RuntimeException('validation_failed');
        }
        if (!preg_match('#^https://[^\s]{1,500}$#Di', $url)) {
            throw new RuntimeException('webhook_url_https_required');
        }
        $filter = [];
        foreach ($eventFilter as $item) {
            if (is_string($item) && preg_match('/^[a-z][a-z0-9._*-]{0,95}$/D', $item)) {
                $filter[] = $item;
            }
        }
        $secret = 'smfwh_' . bin2hex(random_bytes(24));
        $id = bin2hex(random_bytes(16));
        $now = time();
        $database->getConnection()->prepare(
            'INSERT INTO webui_webhook_endpoints
             (id, name, url, secret_value, secret_prefix, event_filter_json, enabled, created_at, updated_at, last_delivery_at, last_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL)'
        )->execute([
            $id,
            $name,
            substr($url, 0, 512),
            SecretAtRest::seal($secret),
            substr($secret, 0, 12),
            json_encode(array_values($filter), JSON_THROW_ON_ERROR),
            $enabled ? 1 : 0,
            $now,
            $now,
        ]);
        return [
            'id' => $id,
            'name' => $name,
            'url' => $url,
            'secret' => $secret,
            'secret_prefix' => substr($secret, 0, 12),
            'event_filter' => $filter,
            'enabled' => $enabled,
            'created_at' => $now,
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function list(DatabaseManager $database): array
    {
        $statement = $database->getConnection()->query(
            'SELECT id, name, url, secret_prefix, event_filter_json, enabled, created_at, updated_at, last_delivery_at, last_status
             FROM webui_webhook_endpoints ORDER BY created_at DESC'
        );
        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[] = self::publicRow($row);
        }
        return $rows;
    }

    public static function setEnabled(DatabaseManager $database, string $id, bool $enabled): bool
    {
        $statement = $database->getConnection()->prepare(
            'UPDATE webui_webhook_endpoints SET enabled = ?, updated_at = ? WHERE id = ?'
        );
        $statement->execute([$enabled ? 1 : 0, time(), $id]);
        return $statement->rowCount() > 0;
    }

    public static function delete(DatabaseManager $database, string $id): bool
    {
        $statement = $database->getConnection()->prepare('DELETE FROM webui_webhook_endpoints WHERE id = ?');
        $statement->execute([$id]);
        return $statement->rowCount() > 0;
    }

    /** @return list<array{id:string,url:string,secret:string,event_filter:list<string>}> */
    public static function enabledMatching(DatabaseManager $database, string $type): array
    {
        try {
            $statement = $database->getConnection()->query(
                'SELECT id, url, secret_value, event_filter_json FROM webui_webhook_endpoints WHERE enabled = 1'
            );
        } catch (\Throwable) {
            return [];
        }
        $matches = [];
        foreach ($statement->fetchAll() as $row) {
            $filter = json_decode((string) $row['event_filter_json'], true);
            if (!is_array($filter)) {
                $filter = [];
            }
            if ($filter !== [] && !self::matchesFilter($type, $filter)) {
                continue;
            }
            $matches[] = [
                'id' => (string) $row['id'],
                'url' => (string) $row['url'],
                'secret' => SecretAtRest::open((string) $row['secret_value']),
                'event_filter' => array_values(array_filter($filter, 'is_string')),
            ];
        }
        return $matches;
    }

    /** @param list<mixed> $filter */
    private static function matchesFilter(string $type, array $filter): bool
    {
        foreach ($filter as $pattern) {
            if (!is_string($pattern)) {
                continue;
            }
            if ($pattern === $type || $pattern === '*') {
                return true;
            }
            if (str_ends_with($pattern, '*') && str_starts_with($type, substr($pattern, 0, -1))) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,mixed> $row */
    private static function publicRow(array $row): array
    {
        $filter = json_decode((string) ($row['event_filter_json'] ?? '[]'), true);
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'url' => $row['url'],
            'secret_prefix' => $row['secret_prefix'],
            'event_filter' => is_array($filter) ? array_values(array_filter($filter, 'is_string')) : [],
            'enabled' => ((int) $row['enabled']) === 1,
            'created_at' => (int) $row['created_at'],
            'updated_at' => (int) $row['updated_at'],
            'last_delivery_at' => $row['last_delivery_at'] !== null ? (int) $row['last_delivery_at'] : null,
            'last_status' => is_string($row['last_status'] ?? null) ? $row['last_status'] : null,
        ];
    }

    /**
     * Deliver one outbox row. Returns true on HTTP 2xx.
     * @param array<string,mixed> $event
     */
    public static function deliver(
        DatabaseManager $database,
        string $outboxId,
        string $endpointId,
        array $event,
        string $secret,
        string $url
    ): bool {
        $body = json_encode([
            'id' => $event['id'],
            'type' => $event['type'],
            'provider' => $event['provider'],
            'actor' => $event['actor'],
            'target' => $event['target'],
            'payload' => $event['payload'],
            'created_at' => $event['created_at'],
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", [
                    'Content-Type: application/json',
                    'User-Agent: SMF-WebUI-Webhook/1',
                    'X-SMF-Timestamp: ' . $timestamp,
                    'X-SMF-Signature: sha256=' . $signature,
                    'X-SMF-Event-Id: ' . $event['id'],
                    'X-SMF-Event-Type: ' . $event['type'],
                ]),
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $response = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        $ok = $status >= 200 && $status < 300;
        $now = time();
        $database->getConnection()->prepare(
            'UPDATE webui_webhook_endpoints SET last_delivery_at = ?, last_status = ?, updated_at = ? WHERE id = ?'
        )->execute([$now, $ok ? 'delivered' : 'failed', $now, $endpointId]);
        unset($response);
        return $ok;
    }
}
