<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class UiState
{
    public const WIDGETS = ['summary', 'providers', 'health', 'cpu', 'memory', 'storage', 'io', 'network', 'latency', 'issues', 'capacity', 'activity', 'actions', 'favorites'];
    /** D3 per-user notification channel flags (inbox is always on). */
    public const CHANNEL_FLAGS = ['notifications_push', 'notifications_email', 'notifications_webhook', 'notifications_digest'];
    public const DEFAULT_LAYOUT = [
        ['id'=>'summary','x'=>0,'y'=>0,'w'=>12,'h'=>3], ['id'=>'cpu','x'=>0,'y'=>3,'w'=>6,'h'=>4],
        ['id'=>'memory','x'=>6,'y'=>3,'w'=>6,'h'=>4], ['id'=>'health','x'=>0,'y'=>7,'w'=>8,'h'=>4],
        ['id'=>'issues','x'=>8,'y'=>7,'w'=>4,'h'=>4], ['id'=>'providers','x'=>0,'y'=>11,'w'=>12,'h'=>7],
        ['id'=>'network','x'=>0,'y'=>18,'w'=>6,'h'=>4], ['id'=>'io','x'=>6,'y'=>18,'w'=>6,'h'=>4],
        ['id'=>'favorites','x'=>0,'y'=>22,'w'=>4,'h'=>4], ['id'=>'activity','x'=>4,'y'=>22,'w'=>5,'h'=>4], ['id'=>'actions','x'=>9,'y'=>22,'w'=>3,'h'=>4],
    ];

    public static function preferences(DatabaseManager $database, string $username): array
    {
        $stored = $database->setting('preferences:' . $username, []);
        if (!is_array($stored)) {
            $stored = [];
        }
        $merged = array_replace([
            'theme' => 'dark',
            'poll_interval' => 5,
            'timeframe' => '1h',
            'cpu_alert' => 90,
            'memory_alert' => 90,
            'storage_alert' => 90,
            'sidebar_collapsed' => false,
            'auto_refresh' => true,
            'portainer_environment' => '',
            'nav_order' => [],
            'nav_collapsed' => [],
            'instance_labels' => [],
            'threshold_activity' => false,
            'compare_previous' => false,
            'problems_only' => false,
            'classic_dashboard' => false,
            'admin_nav_open' => false,
            'infrastructure_nav_open' => true,
            'operations_nav_open' => true,
            'notifications_toasts' => true,
            'notifications_muted' => [],
            'quiet_hours_start' => '',
            'quiet_hours_end' => '',
            'quiet_hours_tz' => 'UTC',
            'notifications_push' => true,
            'notifications_email' => false,
            'notifications_webhook' => false,
            'notifications_digest' => false,
            'notifications_digest_time' => '08:00',
        ], $stored);
        try {
            $merged['nav_order'] = self::normalizeNavOrder($merged['nav_order'] ?? []);
        } catch (RuntimeException) {
            $merged['nav_order'] = [];
        }
        try {
            $merged['nav_collapsed'] = self::normalizeNavOrder($merged['nav_collapsed'] ?? []);
        } catch (RuntimeException) {
            $merged['nav_collapsed'] = [];
        }
        try {
            $merged['instance_labels'] = InstanceLabel::normalizeMap($merged['instance_labels'] ?? []);
        } catch (RuntimeException) {
            $merged['instance_labels'] = [];
        }
        foreach (['threshold_activity', 'compare_previous', 'problems_only', 'classic_dashboard', 'admin_nav_open', 'notifications_toasts', ...self::CHANNEL_FLAGS] as $flag) {
            $merged[$flag] = ($merged[$flag] ?? false) === true;
        }
        foreach (['infrastructure_nav_open', 'operations_nav_open'] as $flag) {
            $merged[$flag] = ($merged[$flag] ?? true) === true;
        }
        $digestTime = $merged['notifications_digest_time'] ?? '';
        $merged['notifications_digest_time'] = is_string($digestTime) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $digestTime)
            ? $digestTime : '08:00';
        $merged['notifications_muted'] = NotificationCenter::mutedTypes(['notifications_muted' => $merged['notifications_muted'] ?? []]);
        foreach (['quiet_hours_start', 'quiet_hours_end', 'quiet_hours_tz'] as $field) {
            $merged[$field] = is_string($merged[$field] ?? null) ? $merged[$field] : '';
        }
        return $merged;
    }

    public static function savePreferences(DatabaseManager $database, string $username, array $values): array
    {
        $allowed = ['theme','poll_interval','timeframe','cpu_alert','memory_alert','storage_alert','sidebar_collapsed','auto_refresh','portainer_environment','nav_order','nav_collapsed','instance_labels','threshold_activity','compare_previous','problems_only','classic_dashboard','admin_nav_open','infrastructure_nav_open','operations_nav_open','notifications_toasts','notifications_muted','quiet_hours_start','quiet_hours_end','quiet_hours_tz','notifications_push','notifications_email','notifications_webhook','notifications_digest','notifications_digest_time'];
        if (array_diff(array_keys($values), $allowed)) throw new RuntimeException('ui_state_invalid');
        if (array_key_exists('nav_order', $values)) {
            $values['nav_order'] = self::normalizeNavOrder($values['nav_order']);
        }
        if (array_key_exists('nav_collapsed', $values)) {
            $values['nav_collapsed'] = self::normalizeNavOrder($values['nav_collapsed']);
        }
        if (array_key_exists('instance_labels', $values)) {
            // Patch merge: empty string clears a personal alias for that runtime key.
            $mergedLabels = InstanceLabel::normalizeMap(self::preferences($database, $username)['instance_labels'] ?? []);
            $patch = $values['instance_labels'];
            if (is_object($patch)) {
                $patch = (array) $patch;
            }
            if (!is_array($patch)) {
                $patch = [];
            }
            foreach ($patch as $runtimeKey => $label) {
                if (!is_string($runtimeKey)) {
                    continue;
                }
                if (!is_string($label) || trim($label) === '') {
                    unset($mergedLabels[$runtimeKey]);
                    continue;
                }
                $mergedLabels[$runtimeKey] = trim($label);
            }
            $values['instance_labels'] = InstanceLabel::normalizeMap($mergedLabels);
        }
        foreach (['poll_interval', 'cpu_alert', 'memory_alert', 'storage_alert'] as $intField) {
            if (isset($values[$intField]) && is_float($values[$intField]) && $values[$intField] == (int) $values[$intField]) {
                $values[$intField] = (int) $values[$intField];
            }
        }
        if (array_key_exists('notifications_digest_time', $values)) {
            $time = is_string($values['notifications_digest_time']) ? $values['notifications_digest_time'] : '';
            if ($time === '') {
                $time = '08:00';
            }
            $values['notifications_digest_time'] = self::normalizeClockTime($time, false);
        }
        foreach (['threshold_activity', 'compare_previous', 'problems_only', 'classic_dashboard', 'admin_nav_open', 'infrastructure_nav_open', 'operations_nav_open', 'notifications_toasts', 'sidebar_collapsed', 'auto_refresh', ...self::CHANNEL_FLAGS] as $boolField) {
            if (array_key_exists($boolField, $values)) {
                $values[$boolField] = $values[$boolField] === true || $values[$boolField] === 1 || $values[$boolField] === '1';
            }
        }
        if (array_key_exists('notifications_muted', $values)) {
            $values['notifications_muted'] = NotificationCenter::mutedTypes(['notifications_muted' => $values['notifications_muted']]);
        }
        foreach (['quiet_hours_start', 'quiet_hours_end'] as $field) {
            if (array_key_exists($field, $values)) {
                $v = is_string($values[$field]) ? trim($values[$field]) : '';
                $values[$field] = $v === '' ? '' : self::normalizeClockTime($v, true);
            }
        }
        if (array_key_exists('quiet_hours_tz', $values)) {
            $tz = is_string($values['quiet_hours_tz']) ? trim($values['quiet_hours_tz']) : 'UTC';
            if ($tz === '') {
                $tz = 'UTC';
            }
            try {
                new \DateTimeZone($tz);
            } catch (\Throwable) {
                throw new RuntimeException('ui_state_invalid');
            }
            $values['quiet_hours_tz'] = substr($tz, 0, 64);
        }
        $current = array_replace(self::preferences($database, $username), $values);
        if (!in_array($current['theme'], ['dark','light'], true) || !in_array($current['timeframe'], ['15m','1h','24h','7d'], true)
            || !is_int($current['poll_interval']) || $current['poll_interval'] < 5 || $current['poll_interval'] > 300 || !is_bool($current['sidebar_collapsed']) || !is_bool($current['auto_refresh'])
            || !is_bool($current['threshold_activity']) || !is_bool($current['compare_previous']) || !is_bool($current['problems_only'] ?? false)
            || !is_bool($current['classic_dashboard'] ?? false) || !is_bool($current['admin_nav_open'] ?? false)
            || !is_bool($current['infrastructure_nav_open'] ?? true) || !is_bool($current['operations_nav_open'] ?? true)
            || !is_bool($current['notifications_toasts'])) throw new RuntimeException('ui_state_invalid');
        foreach (self::CHANNEL_FLAGS as $flag) if (!is_bool($current[$flag])) throw new RuntimeException('ui_state_invalid');
        foreach (['cpu_alert','memory_alert','storage_alert'] as $field) if (!is_int($current[$field]) || $current[$field] < 1 || $current[$field] > 100) throw new RuntimeException('ui_state_invalid');
        if (!is_string($current['portainer_environment']) || strlen($current['portainer_environment']) > 64
            || ($current['portainer_environment'] !== '' && !preg_match('/^[A-Za-z0-9._-]+$/', $current['portainer_environment']))) {
            throw new RuntimeException('ui_state_invalid');
        }
        $current['nav_order'] = self::normalizeNavOrder($current['nav_order'] ?? []);
        $current['nav_collapsed'] = self::normalizeNavOrder($current['nav_collapsed'] ?? []);
        $current['instance_labels'] = InstanceLabel::normalizeMap($current['instance_labels'] ?? []);
        $current['notifications_muted'] = NotificationCenter::mutedTypes(['notifications_muted' => $current['notifications_muted'] ?? []]);
        $database->saveSetting('preferences:' . $username, $current);
        return $current;
    }

    /**
     * HTML time inputs often submit HH:MM:SS — accept and normalize to HH:MM.
     * @throws RuntimeException
     */
    public static function normalizeClockTime(string $value, bool $allowEmpty): string
    {
        $value = trim($value);
        if ($value === '') {
            if ($allowEmpty) {
                return '';
            }
            throw new RuntimeException('ui_state_invalid');
        }
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/D', $value, $match) !== 1) {
            throw new RuntimeException('ui_state_invalid');
        }
        return $match[1] . ':' . $match[2];
    }

    /** Apply saved provider order; unknown ids dropped, missing ids appended. */
    public static function orderedProviders(array $providerIds, array $navOrder): array
    {
        $available = [];
        foreach ($providerIds as $id) {
            if (is_string($id) && $id !== '') {
                $available[$id] = true;
            }
        }
        $ordered = [];
        foreach (self::normalizeNavOrder($navOrder) as $id) {
            if (isset($available[$id])) {
                $ordered[] = $id;
                unset($available[$id]);
            }
        }
        return array_merge($ordered, array_keys($available));
    }

    private static function normalizeNavOrder(mixed $order): array
    {
        if (!is_array($order)) {
            return [];
        }
        if (!array_is_list($order)) {
            $order = array_values($order);
        }
        if (count($order) > 32) {
            throw new RuntimeException('ui_state_invalid');
        }
        $result = [];
        $seen = [];
        foreach ($order as $id) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $id) || isset($seen[$id])) {
                throw new RuntimeException('ui_state_invalid');
            }
            $seen[$id] = true;
            $result[] = $id;
        }
        return $result;
    }

    /** @return list<string> */
    public static function allowedWidgets(DatabaseManager $database): array
    {
        $modulesDir = dirname(__DIR__, 2) . '/src/Modules';
        return array_values(array_unique([
            ...self::WIDGETS,
            ...ExtensionRegistry::enabledWidgetIds($modulesDir, $database),
        ]));
    }

    public static function layout(DatabaseManager $database, string $username): array
    {
        $stored=$database->setting('dashboard:' . $username, self::DEFAULT_LAYOUT);
        if(!is_array($stored)||!array_is_list($stored))return self::DEFAULT_LAYOUT;
        $allowed = self::allowedWidgets($database);
        $result=[];$seen=[];
        foreach($stored as $widget){
            try{self::validateLayout([$widget], $allowed);}catch(RuntimeException){continue;}
            if(isset($seen[$widget['id']]))continue;
            $seen[$widget['id']]=true;$result[]=self::normalizeWidget($widget);
        }
        return $stored!==[]&&$result===[]?self::DEFAULT_LAYOUT:$result;
    }

    public static function layoutRevision(DatabaseManager $database, string $username): int
    {
        $value = $database->setting('dashboard_revision:' . $username, 0);
        return is_int($value) ? max(0, $value) : 0;
    }

    public static function saveLayout(DatabaseManager $database, string $username, array $layout, ?int $expectedRevision = null): int
    {
        self::validateLayout($layout, self::allowedWidgets($database));
        if ($expectedRevision !== null && $expectedRevision !== self::layoutRevision($database, $username)) {
            throw new RuntimeException('layout_revision_conflict');
        }
        $database->saveSetting('dashboard:' . $username, array_map(self::normalizeWidget(...), $layout));
        $revision = self::layoutRevision($database, $username) + 1;
        $database->saveSetting('dashboard_revision:' . $username, $revision);
        return $revision;
    }

    /** Shared admin templates: widget geometry only, never secrets. */
    public static function templates(DatabaseManager $database): array
    {
        $stored = $database->setting('dashboard_layout_templates', []);
        if (!is_array($stored) || !array_is_list($stored)) {
            return [];
        }
        $result = [];
        foreach ($stored as $row) {
            if (!is_array($row) || !is_string($row['id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $row['id'])) {
                continue;
            }
            $name = is_string($row['name'] ?? null) ? trim($row['name']) : '';
            $layout = $row['layout'] ?? null;
            if ($name === '' || strlen($name) > 80 || !is_array($layout)) {
                continue;
            }
            try {
                self::validateLayout($layout, self::allowedWidgets($database));
            } catch (RuntimeException) {
                continue;
            }
            $result[] = [
                'id' => $row['id'],
                'name' => $name,
                'layout' => array_map(self::normalizeWidget(...), $layout),
                'updated_at' => is_int($row['updated_at'] ?? null) ? $row['updated_at'] : 0,
                'updated_by' => is_string($row['updated_by'] ?? null) ? substr($row['updated_by'], 0, 128) : '',
            ];
        }
        return $result;
    }

    public static function saveTemplate(DatabaseManager $database, Auth $auth, string $name, array $layout): array
    {
        if ($auth->role() !== 'admin') {
            throw new RuntimeException('action_forbidden');
        }
        ActionPolicy::confirmation();
        $name = trim($name);
        if ($name === '' || strlen($name) > 80 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new RuntimeException('ui_state_invalid');
        }
        self::validateLayout($layout, self::allowedWidgets($database));
        $templates = self::templates($database);
        if (count($templates) >= 12) {
            throw new RuntimeException('layout_template_limit');
        }
        $entry = [
            'id' => bin2hex(random_bytes(16)),
            'name' => $name,
            'layout' => array_map(self::normalizeWidget(...), $layout),
            'updated_at' => time(),
            'updated_by' => $auth->username(),
        ];
        $templates[] = $entry;
        $database->saveSetting('dashboard_layout_templates', $templates);
        $database->record($auth->username(), 'webui', 'layout_template_saved', $entry['id'], true);
        return $entry;
    }

    public static function deleteTemplate(DatabaseManager $database, Auth $auth, string $id): void
    {
        if ($auth->role() !== 'admin') {
            throw new RuntimeException('action_forbidden');
        }
        ActionPolicy::confirmation();
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('ui_state_invalid');
        }
        $templates = array_values(array_filter(self::templates($database), static fn (array $row): bool => $row['id'] !== $id));
        $database->saveSetting('dashboard_layout_templates', $templates);
        $database->record($auth->username(), 'webui', 'layout_template_deleted', $id, true);
    }

    public static function applyTemplate(DatabaseManager $database, Auth $auth, string $id, int $expectedRevision): array
    {
        if (!$auth->allows('view')) {
            throw new RuntimeException('action_forbidden');
        }
        ActionPolicy::confirmation();
        $match = null;
        foreach (self::templates($database) as $row) {
            if ($row['id'] === $id) {
                $match = $row;
                break;
            }
        }
        if ($match === null) {
            throw new RuntimeException('layout_template_missing');
        }
        $revision = self::saveLayout($database, $auth->username(), $match['layout'], $expectedRevision);
        $database->record($auth->username(), 'webui', 'layout_template_applied', $id, true);
        return ['layout' => $match['layout'], 'layout_revision' => $revision];
    }

    private static function normalizeWidget(array $widget): array
    {
        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (isset($widget[$key]) && is_float($widget[$key]) && $widget[$key] == (int) $widget[$key]) {
                $widget[$key] = (int) $widget[$key];
            }
        }
        return $widget;
    }

    /** @param list<string>|null $allowed */
    private static function validateLayout(array $layout, ?array $allowed = null): void
    {
        $allowed ??= self::WIDGETS;
        if (!array_is_list($layout) || count($layout) > max(count($allowed), count(self::WIDGETS) + 8)) {
            throw new RuntimeException('ui_state_invalid');
        }
        $ids = [];
        foreach ($layout as $widget) {
            if (!is_array($widget)) throw new RuntimeException('ui_state_invalid');
            $widget = self::normalizeWidget($widget);
            if (array_diff(array_keys($widget), ['id','x','y','w','h']) || !in_array($widget['id'] ?? '', $allowed, true) || isset($ids[$widget['id']])) throw new RuntimeException('ui_state_invalid');
            foreach (['x','y','w','h'] as $key) if (!isset($widget[$key]) || !is_int($widget[$key])) throw new RuntimeException('ui_state_invalid');
            if ($widget['x'] < 0 || $widget['y'] < 0 || $widget['y'] > 200 || $widget['w'] < 2 || $widget['w'] > 12 || $widget['x'] + $widget['w'] > 12 || $widget['h'] < 2 || $widget['h'] > 16) throw new RuntimeException('ui_state_invalid');
            $ids[$widget['id']] = true;
        }
    }
}
