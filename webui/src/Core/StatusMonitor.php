<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowStore;

/**
 * Public status page / embed / JSON — aggregated health only.
 * Never exposes hostnames, IPs, secrets, runtime keys, or credentials.
 */
final class StatusMonitor
{
    public const SETTINGS_KEY = 'status_monitor';
    public const CACHE_KEY = 'status_monitor:public_cache';
    public const RATE_PREFIX = 'status_public_rl:';
    public const HEARTBEAT_RATE_PREFIX = 'status_hb_rl:';
    public const DEFAULT_CACHE_TTL = 30;
    public const PUBLIC_RATE_PER_MINUTE = 120;
    public const HEARTBEAT_RATE_PER_MINUTE = 60;

    public const STATUSES = ['ok', 'warn', 'crit', 'maintenance', 'unknown'];

    /** @return array<string,mixed> */
    private static function loadSettingsRaw(DatabaseManager $database): array
    {
        try {
            $statement = $database->getConnection()->prepare(
                'SELECT setting_value FROM webui_status_settings WHERE setting_key = ?'
            );
            $statement->execute(['config']);
            $value = $statement->fetchColumn();
            if (is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable) {
            // Table may be mid-migration.
        }
        $legacy = $database->setting(self::SETTINGS_KEY, []);
        return is_array($legacy) ? $legacy : [];
    }

    private static function persistSettingsRaw(DatabaseManager $database, array $next): void
    {
        $json = json_encode($next, JSON_THROW_ON_ERROR);
        try {
            $pdo = $database->getConnection();
            $driver = $database->getDriverType();
            if ($driver === 'mysql') {
                $pdo->prepare(
                    'INSERT INTO webui_status_settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = ?'
                )->execute(['config', $json, $json]);
            } else {
                $pdo->prepare(
                    'INSERT INTO webui_status_settings (setting_key, setting_value) VALUES (?, ?)
                     ON CONFLICT (setting_key) DO UPDATE SET setting_value = excluded.setting_value'
                )->execute(['config', $json]);
            }
        } catch (\Throwable) {
            $database->saveSetting(self::SETTINGS_KEY, $next);
        }
    }

    /** @return array{public_enabled:bool,maintenance_mode:bool,maintenance_banner:string,operator_note:string,poll_interval_hint:int,show_incidents:bool,incident_limit:int,cache_ttl:int} */
    public static function settings(DatabaseManager $database): array
    {
        $raw = self::loadSettingsRaw($database);
        return [
            'public_enabled' => ($raw['public_enabled'] ?? true) === true,
            'maintenance_mode' => ($raw['maintenance_mode'] ?? false) === true,
            'maintenance_banner' => is_string($raw['maintenance_banner'] ?? null)
                ? mb_substr(trim($raw['maintenance_banner']), 0, 280) : '',
            'operator_note' => self::sanitizeOperatorNote(is_string($raw['operator_note'] ?? null) ? $raw['operator_note'] : ''),
            'poll_interval_hint' => max(15, min(300, (int) ($raw['poll_interval_hint'] ?? 60))),
            'show_incidents' => ($raw['show_incidents'] ?? true) === true,
            'incident_limit' => max(0, min(50, (int) ($raw['incident_limit'] ?? 10))),
            'cache_ttl' => max(5, min(120, (int) ($raw['cache_ttl'] ?? self::DEFAULT_CACHE_TTL))),
        ];
    }

    /** @param array<string,mixed> $input */
    public static function saveSettings(DatabaseManager $database, array $input): array
    {
        $current = self::settings($database);
        $next = [
            'public_enabled' => ($input['public_enabled'] ?? $current['public_enabled']) === true
                || ($input['public_enabled'] ?? '') === '1',
            'maintenance_mode' => ($input['maintenance_mode'] ?? false) === true
                || ($input['maintenance_mode'] ?? '') === '1',
            'maintenance_banner' => isset($input['maintenance_banner']) && is_string($input['maintenance_banner'])
                ? mb_substr(trim($input['maintenance_banner']), 0, 280) : $current['maintenance_banner'],
            'operator_note' => array_key_exists('operator_note', $input)
                ? self::sanitizeOperatorNote(is_string($input['operator_note']) ? $input['operator_note'] : '')
                : $current['operator_note'],
            'poll_interval_hint' => isset($input['poll_interval_hint'])
                ? max(15, min(300, (int) $input['poll_interval_hint'])) : $current['poll_interval_hint'],
            'show_incidents' => ($input['show_incidents'] ?? $current['show_incidents']) === true
                || ($input['show_incidents'] ?? '') === '1',
            'incident_limit' => isset($input['incident_limit'])
                ? max(0, min(50, (int) $input['incident_limit'])) : $current['incident_limit'],
            'cache_ttl' => isset($input['cache_ttl'])
                ? max(5, min(120, (int) $input['cache_ttl'])) : $current['cache_ttl'],
        ];
        // Normalize checkbox-style posts when keys absent mean false for toggles that were submitted.
        if (array_key_exists('public_enabled', $input) && $input['public_enabled'] !== true && $input['public_enabled'] !== '1') {
            $next['public_enabled'] = false;
        }
        if (array_key_exists('maintenance_mode', $input) && $input['maintenance_mode'] !== true && $input['maintenance_mode'] !== '1') {
            $next['maintenance_mode'] = false;
        }
        if (array_key_exists('show_incidents', $input) && $input['show_incidents'] !== true && $input['show_incidents'] !== '1') {
            $next['show_incidents'] = false;
        }
        self::persistSettingsRaw($database, $next);
        self::bustCache($database);
        return $next;
    }

    public static function bustCache(DatabaseManager $database): void
    {
        try {
            $database->saveSetting(self::CACHE_KEY, null);
        } catch (\Throwable) {
            // ignore
        }
    }

    public static function rateLimit(DatabaseManager $database, string $prefix, string $bucketKey, int $limit): void
    {
        $key = $prefix . hash('sha256', $bucketKey) . ':' . gmdate('YmdHi');
        $count = (int) ($database->setting($key, 0) ?? 0);
        if ($count >= $limit) {
            throw new \RuntimeException('rate_limited');
        }
        $database->saveSetting($key, $count + 1);
    }

    /**
     * Public snapshot (safe for HTML/JSON/embed).
     * @return array{overall:string,updated_at:int,banner:?string,poll_interval_hint:int,components:list<array{key:string,label:string,status:string}>,incidents:list<array<string,mixed>>}
     */
    public static function publicSnapshot(DatabaseManager $database, bool $force = false): array
    {
        $settings = self::settings($database);
        if (!$settings['public_enabled']) {
            return [
                'overall' => 'unknown',
                'updated_at' => time(),
                'banner' => null,
                'operator_note' => null,
                'poll_interval_hint' => $settings['poll_interval_hint'],
                'components' => [],
                'incidents' => [],
                'disabled' => true,
            ];
        }

        if (!$force) {
            $cached = $database->setting(self::CACHE_KEY, null);
            if (is_array($cached)
                && isset($cached['expires_at'], $cached['payload'])
                && is_int($cached['expires_at'])
                && $cached['expires_at'] >= time()
                && is_array($cached['payload'])
            ) {
                return $cached['payload'];
            }
        }

        $payload = self::buildPublicPayload($database, $settings);
        $database->saveSetting(self::CACHE_KEY, [
            'expires_at' => time() + $settings['cache_ttl'],
            'payload' => $payload,
        ]);
        return $payload;
    }

    /**
     * @param array{public_enabled:bool,maintenance_mode:bool,maintenance_banner:string,operator_note:string,poll_interval_hint:int,show_incidents:bool,incident_limit:int,cache_ttl:int} $settings
     * @return array{overall:string,updated_at:int,banner:?string,operator_note:?string,poll_interval_hint:int,components:list<array{key:string,label:string,status:string}>,incidents:list<array<string,mixed>>}
     */
    private static function buildPublicPayload(DatabaseManager $database, array $settings): array
    {
        $mwActive = false;
        $mwBanner = '';
        try {
            $mwActive = MaintenanceWindowStore::isActive($database);
            if ($mwActive) {
                $mw = MaintenanceWindowStore::get($database);
                $mwBanner = $mw['label'] !== '' ? $mw['label'] : '';
            }
        } catch (\Throwable) {
            $mwActive = false;
        }

        $forcedMaintenance = $settings['maintenance_mode'] || $mwActive;
        $components = [];
        foreach (self::listComponents($database, true) as $row) {
            $status = self::normalizeStatus((string) ($row['last_status'] ?? 'unknown'));
            if ($forcedMaintenance && $status !== 'crit') {
                $status = 'maintenance';
            }
            if (($row['source_type'] ?? '') === 'heartbeat') {
                $status = self::heartbeatStatus($row, $status, $forcedMaintenance);
            }
            $components[] = [
                'key' => (string) $row['component_key'],
                'label' => (string) $row['label'],
                'status' => $status,
            ];
        }

        $overall = self::aggregate($components, $forcedMaintenance);
        $banner = null;
        if ($forcedMaintenance) {
            $banner = $settings['maintenance_banner'] !== ''
                ? $settings['maintenance_banner']
                : ($mwBanner !== '' ? $mwBanner : null);
        }

        $incidents = [];
        if ($settings['show_incidents'] && $settings['incident_limit'] > 0) {
            $incidents = self::listIncidents($database, $settings['incident_limit'], true);
        }

        $note = $settings['operator_note'] !== '' ? $settings['operator_note'] : null;

        return [
            'overall' => $overall,
            'updated_at' => time(),
            'banner' => $banner,
            'operator_note' => $note,
            'poll_interval_hint' => $settings['poll_interval_hint'],
            'components' => $components,
            'incidents' => $incidents,
        ];
    }

    public static function sanitizeOperatorNote(string $note): string
    {
        $note = strip_tags($note);
        $note = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $note) ?? '';
        return mb_substr(trim($note), 0, 500);
    }

    /** @param list<array{status:string}> $components */
    public static function aggregate(array $components, bool $forcedMaintenance): string
    {
        if ($forcedMaintenance) {
            $hasCrit = false;
            foreach ($components as $c) {
                if (($c['status'] ?? '') === 'crit') {
                    $hasCrit = true;
                    break;
                }
            }
            return $hasCrit ? 'crit' : 'maintenance';
        }
        $rank = ['ok' => 0, 'unknown' => 1, 'warn' => 2, 'maintenance' => 3, 'crit' => 4];
        $worst = 'ok';
        if ($components === []) {
            return 'unknown';
        }
        foreach ($components as $c) {
            $s = self::normalizeStatus((string) ($c['status'] ?? 'unknown'));
            if (($rank[$s] ?? 0) > ($rank[$worst] ?? 0)) {
                $worst = $s;
            }
        }
        return $worst;
    }

    public static function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        return in_array($status, self::STATUSES, true) ? $status : 'unknown';
    }

    /** @param array<string,mixed> $row */
    private static function heartbeatStatus(array $row, string $fallback, bool $forcedMaintenance): string
    {
        if ($forcedMaintenance && $fallback !== 'crit') {
            return 'maintenance';
        }
        $last = isset($row['last_heartbeat_at']) ? (int) $row['last_heartbeat_at'] : 0;
        if ($last <= 0) {
            return 'unknown';
        }
        $age = time() - $last;
        if ($age <= 120) {
            return 'ok';
        }
        if ($age <= 300) {
            return 'warn';
        }
        return 'crit';
    }

    /** @return list<array<string,mixed>> */
    public static function listComponents(DatabaseManager $database, bool $enabledOnly = false): array
    {
        try {
            $sql = 'SELECT id, component_key, label, source_type, source_ref, enabled, sort_order, last_status, last_heartbeat_at, created_at, updated_at
                    FROM webui_status_components';
            if ($enabledOnly) {
                $sql .= ' WHERE enabled = 1';
            }
            $sql .= ' ORDER BY sort_order ASC, label ASC';
            $statement = $database->getConnection()->query($sql);
            return $statement->fetchAll() ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Admin-facing row (still no secrets; token shown only at create).
     * @return array{id:string,component_key:string,label:string,source_type:string,source_ref:string,enabled:bool,sort_order:int,last_status:string}
     */
    public static function upsertComponent(
        DatabaseManager $database,
        string $key,
        string $label,
        string $sourceType,
        string $sourceRef = '',
        bool $enabled = true,
        int $sortOrder = 100,
        string $lastStatus = 'unknown',
        ?string $id = null
    ): array {
        $key = strtolower(trim($key));
        $label = mb_substr(trim($label), 0, 160);
        $sourceType = in_array($sourceType, ['provider', 'heartbeat', 'manual'], true) ? $sourceType : 'manual';
        $sourceRef = mb_substr(trim($sourceRef), 0, 128);
        // Never persist obvious secrets/host patterns in source_ref for public safety on misconfig.
        if (preg_match('/(password|secret|token|api[_-]?key)/i', $sourceRef) || preg_match('/\d{1,3}(?:\.\d{1,3}){3}/', $sourceRef)) {
            throw new \RuntimeException('validation_failed');
        }
        if ($key === '' || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/D', $key) || $label === '') {
            throw new \RuntimeException('validation_failed');
        }
        $lastStatus = self::normalizeStatus($lastStatus);
        $now = time();
        $pdo = $database->getConnection();
        if ($id === null || $id === '') {
            $id = bin2hex(random_bytes(16));
            $pdo->prepare(
                'INSERT INTO webui_status_components
                 (id, component_key, label, source_type, source_ref, enabled, sort_order, last_status, last_heartbeat_at, heartbeat_token_hash, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?)'
            )->execute([$id, $key, $label, $sourceType, $sourceRef, $enabled ? 1 : 0, $sortOrder, $lastStatus, $now, $now]);
        } else {
            $pdo->prepare(
                'UPDATE webui_status_components
                 SET component_key = ?, label = ?, source_type = ?, source_ref = ?, enabled = ?, sort_order = ?, last_status = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$key, $label, $sourceType, $sourceRef, $enabled ? 1 : 0, $sortOrder, $lastStatus, $now, $id]);
        }
        self::bustCache($database);
        return [
            'id' => $id,
            'component_key' => $key,
            'label' => $label,
            'source_type' => $sourceType,
            'source_ref' => $sourceRef,
            'enabled' => $enabled,
            'sort_order' => $sortOrder,
            'last_status' => $lastStatus,
        ];
    }

    public static function deleteComponent(DatabaseManager $database, string $id): bool
    {
        $statement = $database->getConnection()->prepare('DELETE FROM webui_status_components WHERE id = ?');
        $statement->execute([$id]);
        self::bustCache($database);
        return $statement->rowCount() > 0;
    }

    /** @return array{id:string,component_key:string,token:string} */
    public static function issueHeartbeatToken(DatabaseManager $database, string $componentId): array
    {
        $statement = $database->getConnection()->prepare(
            'SELECT id, component_key, source_type FROM webui_status_components WHERE id = ?'
        );
        $statement->execute([$componentId]);
        $row = $statement->fetch();
        if (!$row || ($row['source_type'] ?? '') !== 'heartbeat') {
            throw new \RuntimeException('validation_failed');
        }
        $token = 'smfstat_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $token);
        $database->getConnection()->prepare(
            'UPDATE webui_status_components SET heartbeat_token_hash = ?, updated_at = ? WHERE id = ?'
        )->execute([$hash, time(), $componentId]);
        return [
            'id' => (string) $row['id'],
            'component_key' => (string) $row['component_key'],
            'token' => $token,
        ];
    }

    /**
     * @return array{component_key:string,status:string,last_heartbeat_at:int}
     */
    public static function heartbeat(DatabaseManager $database, string $token, ?string $status = null): array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 128) {
            throw new \RuntimeException('validation_failed');
        }
        $hash = hash('sha256', $token);
        $statement = $database->getConnection()->prepare(
            'SELECT id, component_key, last_status FROM webui_status_components WHERE heartbeat_token_hash = ? AND enabled = 1 AND source_type = ?'
        );
        $statement->execute([$hash, 'heartbeat']);
        $row = $statement->fetch();
        if (!$row) {
            throw new \RuntimeException('login_required');
        }
        $newStatus = $status !== null ? self::normalizeStatus($status) : 'ok';
        if (!in_array($newStatus, ['ok', 'warn', 'crit', 'maintenance'], true)) {
            $newStatus = 'ok';
        }
        $prev = self::normalizeStatus((string) ($row['last_status'] ?? 'unknown'));
        $now = time();
        $database->getConnection()->prepare(
            'UPDATE webui_status_components SET last_status = ?, last_heartbeat_at = ?, updated_at = ? WHERE id = ?'
        )->execute([$newStatus, $now, $now, $row['id']]);
        self::bustCache($database);
        if ($prev !== $newStatus) {
            EventBus::emit($database, 'status.changed', 'heartbeat', 'status', (string) $row['component_key'], [
                'component' => (string) $row['component_key'],
                'from' => $prev,
                'to' => $newStatus,
            ]);
        }
        $database->record('heartbeat', 'status', 'heartbeat', (string) $row['component_key'], true, null);
        return [
            'component_key' => (string) $row['component_key'],
            'status' => $newStatus,
            'last_heartbeat_at' => $now,
        ];
    }

    /**
     * Refresh provider-linked component statuses from cached overview (no live fan-out).
     * @param array<string,array<string,mixed>> $snapshots keyed by runtime_key or provider id
     */
    public static function syncFromSnapshots(DatabaseManager $database, array $snapshots): void
    {
        $changed = [];
        foreach (self::listComponents($database, false) as $row) {
            if (($row['source_type'] ?? '') !== 'provider') {
                continue;
            }
            $ref = (string) ($row['source_ref'] ?? '');
            if ($ref === '' || !isset($snapshots[$ref]) || !is_array($snapshots[$ref])) {
                continue;
            }
            $snap = $snapshots[$ref];
            $ok = $snap['ok'] ?? null;
            $health = is_string($snap['health'] ?? null) ? (string) $snap['health'] : '';
            $status = 'unknown';
            if ($ok === false || in_array($health, ['danger', 'offline'], true)) {
                $status = 'crit';
            } elseif ($ok === true && ($health === 'warning' || !empty($snap['issues']))) {
                $status = 'warn';
            } elseif ($ok === true || $health === 'healthy') {
                $status = 'ok';
            }
            $prev = self::normalizeStatus((string) ($row['last_status'] ?? 'unknown'));
            if ($prev === $status) {
                continue;
            }
            $database->getConnection()->prepare(
                'UPDATE webui_status_components SET last_status = ?, updated_at = ? WHERE id = ?'
            )->execute([$status, time(), $row['id']]);
            $changed[] = ['key' => (string) $row['component_key'], 'from' => $prev, 'to' => $status];
        }
        if ($changed !== []) {
            self::bustCache($database);
            foreach ($changed as $item) {
                EventBus::emit($database, 'status.changed', 'system', 'status', $item['key'], [
                    'component' => $item['key'],
                    'from' => $item['from'],
                    'to' => $item['to'],
                ]);
            }
        }
    }

    /** @return array{id:string,title:string,severity:string,state:string,started_at:int,resolved_at:?int,component_key:?string} */
    public static function openIncident(
        DatabaseManager $database,
        string $title,
        string $message = '',
        string $severity = 'warn',
        ?string $componentId = null
    ): array {
        $title = mb_substr(trim($title), 0, 200);
        $message = mb_substr(trim($message), 0, 2000);
        $severity = in_array($severity, ['ok', 'warn', 'crit', 'maintenance'], true) ? $severity : 'warn';
        if ($title === '') {
            throw new \RuntimeException('validation_failed');
        }
        $id = bin2hex(random_bytes(16));
        $now = time();
        $database->getConnection()->prepare(
            'INSERT INTO webui_status_incidents
             (id, component_id, severity, title, message, state, started_at, resolved_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?)'
        )->execute([$id, $componentId, $severity, $title, $message, 'open', $now, $now]);
        self::bustCache($database);
        $componentKey = null;
        if ($componentId) {
            $statement = $database->getConnection()->prepare('SELECT component_key FROM webui_status_components WHERE id = ?');
            $statement->execute([$componentId]);
            $componentKey = $statement->fetchColumn() ?: null;
            $componentKey = is_string($componentKey) ? $componentKey : null;
        }
        EventBus::emit($database, 'status.incident.opened', 'system', 'status', $id, [
            'incident_id' => $id,
            'severity' => $severity,
            'component' => $componentKey,
        ]);
        return [
            'id' => $id,
            'title' => $title,
            'severity' => $severity,
            'state' => 'open',
            'started_at' => $now,
            'resolved_at' => null,
            'component_key' => $componentKey,
        ];
    }

    public static function resolveIncident(DatabaseManager $database, string $id): bool
    {
        $now = time();
        $statement = $database->getConnection()->prepare(
            "UPDATE webui_status_incidents SET state = 'resolved', resolved_at = ? WHERE id = ? AND state = 'open'"
        );
        $statement->execute([$now, $id]);
        if ($statement->rowCount() < 1) {
            return false;
        }
        self::bustCache($database);
        EventBus::emit($database, 'status.incident.resolved', 'system', 'status', $id, [
            'incident_id' => $id,
        ]);
        return true;
    }

    /** @return list<array<string,mixed>> */
    public static function listIncidents(DatabaseManager $database, int $limit = 10, bool $public = true): array
    {
        $limit = max(1, min(50, $limit));
        try {
            $statement = $database->getConnection()->prepare(
                'SELECT i.id, i.severity, i.title, i.message, i.state, i.started_at, i.resolved_at, c.component_key
                 FROM webui_status_incidents i
                 LEFT JOIN webui_status_components c ON c.id = i.component_id
                 ORDER BY i.started_at DESC, i.id DESC
                 LIMIT ?'
            );
            $statement->execute([$limit]);
            $rows = [];
            foreach ($statement->fetchAll() as $row) {
                $item = [
                    'id' => (string) $row['id'],
                    'severity' => self::normalizeStatus((string) $row['severity']),
                    'title' => (string) $row['title'],
                    'state' => (string) $row['state'],
                    'started_at' => (int) $row['started_at'],
                    'resolved_at' => $row['resolved_at'] !== null ? (int) $row['resolved_at'] : null,
                    'component_key' => $row['component_key'] !== null ? (string) $row['component_key'] : null,
                ];
                if (!$public) {
                    $item['message'] = (string) ($row['message'] ?? '');
                } else {
                    // Public: title only if message empty; never attach infra details.
                    $item['message'] = mb_substr((string) ($row['message'] ?? ''), 0, 280);
                }
                $rows[] = $item;
            }
            return $rows;
        } catch (\Throwable) {
            return [];
        }
    }

    /** Publish maintenance onto status components + event. */
    public static function applyMaintenanceWindow(DatabaseManager $database, bool $active, string $label = ''): void
    {
        $settings = self::settings($database);
        $patch = ['maintenance_mode' => $active];
        if ($active && $label !== '') {
            $patch['maintenance_banner'] = $settings['maintenance_banner'] !== '' ? $settings['maintenance_banner'] : $label;
        }
        self::saveSettings($database, $patch + $settings);
        EventBus::emit($database, 'status.changed', 'system', 'status', 'maintenance', [
            'maintenance' => $active,
            'source' => 'maintenance_window',
        ]);
    }

    /** Assert payload has no secret-like keys (contract helper). */
    public static function assertPublicSafe(array $payload): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        foreach (['password', 'secret', 'token', 'api_key', 'private_key', 'authorization'] as $needle) {
            if (stripos($json, '"' . $needle . '"') !== false) {
                throw new \RuntimeException('status_secret_leak');
            }
        }
        if (preg_match('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $json)) {
            throw new \RuntimeException('status_host_leak');
        }
    }
}
