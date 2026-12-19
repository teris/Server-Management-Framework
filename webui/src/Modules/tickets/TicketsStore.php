<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\Tickets;

use Smf\WebUi\Core\{DatabaseManager, EventBus, MailDelivery};

/**
 * Ticket persistence (schema 17). Attachments deferred; files would live under state/, never public listing.
 */
final class TicketsStore
{
    public const STATUSES = ['open', 'pending', 'waiting_customer', 'resolved', 'closed'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const OPEN_STATUSES = ['open', 'pending', 'waiting_customer'];
    public const RATE_PREFIX = 'ticket_public_rl:';
    public const RATE_LIMIT = 5;
    public const RATE_WINDOW = 3600;

    public static function openCount(DatabaseManager $database): int
    {
        $placeholders = implode(',', array_fill(0, count(self::OPEN_STATUSES), '?'));
        $stmt = $database->getConnection()->prepare(
            "SELECT COUNT(*) FROM webui_tickets WHERE status IN ($placeholders)"
        );
        $stmt->execute(self::OPEN_STATUSES);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{status?:string,priority?:string,assignee?:string,q?:string} $filters
     * @return list<array<string,mixed>>
     */
    public static function list(DatabaseManager $database, array $filters = [], int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $where = ['1=1'];
        $params = [];
        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '' && in_array($filters['status'], self::STATUSES, true)) {
            $where[] = 't.status = ?';
            $params[] = $filters['status'];
        }
        if (isset($filters['priority']) && is_string($filters['priority']) && $filters['priority'] !== '' && in_array($filters['priority'], self::PRIORITIES, true)) {
            $where[] = 't.priority = ?';
            $params[] = $filters['priority'];
        }
        if (isset($filters['assignee']) && is_string($filters['assignee']) && $filters['assignee'] !== '') {
            $where[] = 't.assignee = ?';
            $params[] = mb_substr($filters['assignee'], 0, 128);
        }
        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $q = '%' . mb_substr(trim($filters['q']), 0, 80) . '%';
            $where[] = '(t.subject LIKE ? OR t.number LIKE ? OR t.requester_user LIKE ?)';
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }
        $sql = 'SELECT t.*, c.email AS customer_email, c.display_name AS customer_name, c.external_ref AS customer_external_ref
                FROM webui_tickets t
                LEFT JOIN webui_ticket_customers c ON c.id = t.customer_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY t.updated_at DESC LIMIT ' . $limit;
        $stmt = $database->getConnection()->prepare($sql);
        $stmt->execute($params);
        return array_map(self::publicTicket(...), $stmt->fetchAll() ?: []);
    }

    /** @return array<string,mixed>|null */
    public static function get(DatabaseManager $database, string $idOrNumber, bool $includeInternal = true): ?array
    {
        $stmt = $database->getConnection()->prepare(
            'SELECT t.*, c.email AS customer_email, c.display_name AS customer_name, c.external_ref AS customer_external_ref
             FROM webui_tickets t
             LEFT JOIN webui_ticket_customers c ON c.id = t.customer_id
             WHERE t.id = ? OR t.number = ? LIMIT 1'
        );
        $stmt->execute([$idOrNumber, $idOrNumber]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $ticket = self::publicTicket($row);
        $ticket['messages'] = self::messages($database, (string) $row['id'], $includeInternal);
        return $ticket;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function messages(DatabaseManager $database, string $ticketId, bool $includeInternal): array
    {
        $sql = 'SELECT id, ticket_id, author_type, author_id, body, is_internal, created_at
                FROM webui_ticket_messages WHERE ticket_id = ?';
        if (!$includeInternal) {
            $sql .= ' AND is_internal = 0';
        }
        $sql .= ' ORDER BY created_at ASC';
        $stmt = $database->getConnection()->prepare($sql);
        $stmt->execute([$ticketId]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $out[] = [
                'id' => (string) $row['id'],
                'ticket_id' => (string) $row['ticket_id'],
                'author_type' => (string) $row['author_type'],
                'author_id' => (string) $row['author_id'],
                'body' => (string) $row['body'],
                'is_internal' => (int) $row['is_internal'] === 1,
                'created_at' => (int) $row['created_at'],
            ];
        }
        return $out;
    }

    /**
     * @param array{email?:string,display_name?:string,external_ref?:?string,requester_user?:string,subject:string,body:string,priority?:string,category?:string,assignee?:string,provider_runtime_key?:?string,author_type?:string,author_id?:string} $input
     * @return array{ticket:array<string,mixed>,access_token:?string}
     */
    public static function create(DatabaseManager $database, array $input, string $actor): array
    {
        $subject = self::cleanSubject((string) ($input['subject'] ?? ''));
        $body = self::cleanBody((string) ($input['body'] ?? ''));
        if ($subject === '' || $body === '') {
            throw new \RuntimeException('ticket_validation_failed');
        }
        $priority = (string) ($input['priority'] ?? 'normal');
        if (!in_array($priority, self::PRIORITIES, true)) {
            $priority = 'normal';
        }
        $customerId = null;
        $email = isset($input['email']) ? trim((string) $input['email']) : '';
        if ($email !== '') {
            if (!MailDelivery::validAddress($email)) {
                throw new \RuntimeException('ticket_email_invalid');
            }
            $customerId = self::upsertCustomer(
                $database,
                $email,
                (string) ($input['display_name'] ?? ''),
                isset($input['external_ref']) ? (string) $input['external_ref'] : null
            );
        }
        $now = time();
        $id = bin2hex(random_bytes(16));
        $number = self::nextNumber($database, $now);
        $token = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $token);
        $runtime = isset($input['provider_runtime_key']) ? self::cleanRuntimeKey((string) $input['provider_runtime_key']) : null;
        $pdo = $database->getConnection();
        $pdo->prepare(
            'INSERT INTO webui_tickets (id, number, customer_id, requester_user, subject, status, priority, category, assignee, provider_runtime_key, access_token_hash, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $number,
            $customerId,
            mb_substr((string) ($input['requester_user'] ?? $actor), 0, 128),
            $subject,
            'open',
            $priority,
            mb_substr((string) ($input['category'] ?? ''), 0, 64),
            mb_substr((string) ($input['assignee'] ?? ''), 0, 128),
            $runtime,
            $tokenHash,
            $now,
            $now,
        ]);
        $authorType = (string) ($input['author_type'] ?? 'staff');
        if (!in_array($authorType, ['staff', 'customer', 'system'], true)) {
            $authorType = 'staff';
        }
        self::insertMessage($database, $id, $authorType, (string) ($input['author_id'] ?? $actor), $body, false, $now);
        $ticket = self::get($database, $id, true);
        if ($ticket === null) {
            throw new \RuntimeException('ticket_missing');
        }
        try {
            EventBus::emit($database, 'ticket.created', $actor, '', $number, [
                'ticket_id' => $id,
                'number' => $number,
                'status' => 'open',
                'priority' => $priority,
            ]);
        } catch (\Throwable) {
        }
        $database->record($actor, 'tickets', 'ticket_created', $number, true);
        return ['ticket' => $ticket, 'access_token' => $token];
    }

    public static function reply(
        DatabaseManager $database,
        string $ticketId,
        string $authorType,
        string $authorId,
        string $body,
        bool $internal,
        string $actor
    ): array {
        $ticket = self::get($database, $ticketId, true);
        if ($ticket === null) {
            throw new \RuntimeException('ticket_missing');
        }
        $clean = self::cleanBody($body);
        if ($clean === '') {
            throw new \RuntimeException('ticket_validation_failed');
        }
        if (!in_array($authorType, ['staff', 'customer', 'system'], true)) {
            throw new \RuntimeException('validation_failed');
        }
        if ($authorType === 'customer' && $internal) {
            throw new \RuntimeException('action_forbidden');
        }
        $now = time();
        self::insertMessage($database, (string) $ticket['id'], $authorType, $authorId, $clean, $internal, $now);
        $pdo = $database->getConnection();
        $newStatus = (string) $ticket['status'];
        if ($authorType === 'staff' && !$internal && in_array($newStatus, ['open', 'waiting_customer'], true)) {
            $newStatus = 'pending';
        } elseif ($authorType === 'customer' && in_array($newStatus, ['pending', 'waiting_customer', 'resolved'], true)) {
            $newStatus = 'open';
        }
        $pdo->prepare('UPDATE webui_tickets SET status = ?, updated_at = ? WHERE id = ?')->execute([$newStatus, $now, $ticket['id']]);
        try {
            EventBus::emit($database, 'ticket.replied', $actor, '', (string) $ticket['number'], [
                'ticket_id' => $ticket['id'],
                'internal' => $internal,
                'author_type' => $authorType,
            ]);
        } catch (\Throwable) {
        }
        $database->record($actor, 'tickets', $internal ? 'ticket_note' : 'ticket_replied', (string) $ticket['number'], true);
        $fresh = self::get($database, (string) $ticket['id'], true);
        if ($fresh === null) {
            throw new \RuntimeException('ticket_missing');
        }
        return $fresh;
    }

    /**
     * @param array{status?:string,priority?:string,assignee?:string,category?:string,provider_runtime_key?:?string} $patch
     */
    public static function update(DatabaseManager $database, string $ticketId, array $patch, string $actor): array
    {
        $ticket = self::get($database, $ticketId, true);
        if ($ticket === null) {
            throw new \RuntimeException('ticket_missing');
        }
        $status = (string) ($patch['status'] ?? $ticket['status']);
        $priority = (string) ($patch['priority'] ?? $ticket['priority']);
        if (!in_array($status, self::STATUSES, true) || !in_array($priority, self::PRIORITIES, true)) {
            throw new \RuntimeException('ticket_validation_failed');
        }
        $assignee = array_key_exists('assignee', $patch)
            ? mb_substr((string) $patch['assignee'], 0, 128)
            : (string) $ticket['assignee'];
        $category = array_key_exists('category', $patch)
            ? mb_substr((string) $patch['category'], 0, 64)
            : (string) $ticket['category'];
        $runtime = array_key_exists('provider_runtime_key', $patch)
            ? self::cleanRuntimeKey((string) ($patch['provider_runtime_key'] ?? ''))
            : ($ticket['provider_runtime_key'] ?? null);
        $now = time();
        $database->getConnection()->prepare(
            'UPDATE webui_tickets SET status = ?, priority = ?, assignee = ?, category = ?, provider_runtime_key = ?, updated_at = ? WHERE id = ?'
        )->execute([$status, $priority, $assignee, $category, $runtime === '' ? null : $runtime, $now, $ticket['id']]);
        try {
            EventBus::emit($database, 'ticket.updated', $actor, '', (string) $ticket['number'], [
                'ticket_id' => $ticket['id'],
                'status' => $status,
                'priority' => $priority,
            ]);
        } catch (\Throwable) {
        }
        $database->record($actor, 'tickets', 'ticket_updated', (string) $ticket['number'], true);
        $fresh = self::get($database, (string) $ticket['id'], true);
        if ($fresh === null) {
            throw new \RuntimeException('ticket_missing');
        }
        return $fresh;
    }

    /** @return array<string,mixed>|null */
    public static function getByAccessToken(DatabaseManager $database, string $number, string $token): ?array
    {
        if ($number === '' || $token === '' || strlen($token) > 128) {
            return null;
        }
        $stmt = $database->getConnection()->prepare(
            'SELECT id, access_token_hash FROM webui_tickets WHERE number = ? LIMIT 1'
        );
        $stmt->execute([$number]);
        $row = $stmt->fetch();
        if (!is_array($row) || !is_string($row['access_token_hash'] ?? null) || $row['access_token_hash'] === '') {
            return null;
        }
        if (!hash_equals((string) $row['access_token_hash'], hash('sha256', $token))) {
            return null;
        }
        return self::get($database, (string) $row['id'], false);
    }

    public static function rateLimited(DatabaseManager $database, string $ip): bool
    {
        $key = self::RATE_PREFIX . hash('sha256', $ip);
        $row = $database->setting($key, []);
        $row = is_array($row) ? $row : [];
        $window = (int) ($row['window'] ?? 0);
        $count = (int) ($row['count'] ?? 0);
        $now = time();
        if ($window + self::RATE_WINDOW < $now) {
            $database->saveSetting($key, ['window' => $now, 'count' => 1]);
            return false;
        }
        if ($count >= self::RATE_LIMIT) {
            return true;
        }
        $database->saveSetting($key, ['window' => $window, 'count' => $count + 1]);
        return false;
    }

    public static function notifyAccessToken(DatabaseManager $database, string $email, string $number, string $token, string $url): bool
    {
        if (!MailDelivery::enabled($database) || !MailDelivery::validAddress($email)) {
            return false;
        }
        $body = "Ticket {$number}\n\n{$url}\n";
        return MailDelivery::send($email, 'Ticket ' . $number, $body, $database);
    }

    private static function nextNumber(DatabaseManager $database, int $now): string
    {
        $day = gmdate('Ymd', $now);
        $seq = (int) $database->setting('ticket_seq', 0) + 1;
        $database->saveSetting('ticket_seq', $seq);
        return sprintf('T-%s-%04d', $day, $seq % 10000);
    }

    private static function upsertCustomer(DatabaseManager $database, string $email, string $displayName, ?string $externalRef): string
    {
        $email = strtolower($email);
        $stmt = $database->getConnection()->prepare('SELECT id FROM webui_ticket_customers WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $existing = $stmt->fetchColumn();
        if (is_string($existing) && $existing !== '') {
            if ($displayName !== '' || ($externalRef !== null && $externalRef !== '')) {
                $database->getConnection()->prepare(
                    'UPDATE webui_ticket_customers SET display_name = CASE WHEN ? = \'\' THEN display_name ELSE ? END,
                     external_ref = CASE WHEN ? IS NULL OR ? = \'\' THEN external_ref ELSE ? END WHERE id = ?'
                )->execute([$displayName, mb_substr($displayName, 0, 160), $externalRef, $externalRef ?? '', $externalRef !== null ? mb_substr($externalRef, 0, 128) : null, $existing]);
            }
            return $existing;
        }
        $id = bin2hex(random_bytes(16));
        $database->getConnection()->prepare(
            'INSERT INTO webui_ticket_customers (id, email, display_name, external_ref, created_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $id,
            mb_substr($email, 0, 254),
            mb_substr($displayName, 0, 160),
            $externalRef !== null && $externalRef !== '' ? mb_substr($externalRef, 0, 128) : null,
            time(),
        ]);
        return $id;
    }

    private static function insertMessage(
        DatabaseManager $database,
        string $ticketId,
        string $authorType,
        string $authorId,
        string $body,
        bool $internal,
        int $now
    ): void {
        $database->getConnection()->prepare(
            'INSERT INTO webui_ticket_messages (id, ticket_id, author_type, author_id, body, is_internal, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            bin2hex(random_bytes(16)),
            $ticketId,
            $authorType,
            mb_substr($authorId, 0, 128),
            $body,
            $internal ? 1 : 0,
            $now,
        ]);
    }

    /** @param array<string,mixed> $row */
    private static function publicTicket(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'number' => (string) $row['number'],
            'customer_id' => $row['customer_id'] !== null ? (string) $row['customer_id'] : null,
            'customer_email' => isset($row['customer_email']) ? (string) $row['customer_email'] : null,
            'customer_name' => isset($row['customer_name']) ? (string) $row['customer_name'] : null,
            'customer_external_ref' => isset($row['customer_external_ref']) && $row['customer_external_ref'] !== null
                ? (string) $row['customer_external_ref'] : null,
            'requester_user' => (string) ($row['requester_user'] ?? ''),
            'subject' => (string) $row['subject'],
            'status' => (string) $row['status'],
            'priority' => (string) $row['priority'],
            'category' => (string) ($row['category'] ?? ''),
            'assignee' => (string) ($row['assignee'] ?? ''),
            'provider_runtime_key' => isset($row['provider_runtime_key']) && $row['provider_runtime_key'] !== null
                ? (string) $row['provider_runtime_key'] : null,
            'created_at' => (int) $row['created_at'],
            'updated_at' => (int) $row['updated_at'],
        ];
    }

    private static function cleanSubject(string $value): string
    {
        $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value) ?? '');
        return mb_substr($value, 0, 200);
    }

    private static function cleanBody(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = trim($value);
        if (strlen($value) > 20000) {
            $value = substr($value, 0, 20000);
        }
        // Strip obvious infra fingerprints from public-facing text paths are caller's duty for public forms.
        return $value;
    }

    private static function cleanRuntimeKey(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^[a-z0-9_.:-]{1,128}$/i', $value)) {
            throw new \RuntimeException('ticket_runtime_invalid');
        }
        return $value;
    }
}
