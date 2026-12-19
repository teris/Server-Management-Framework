<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Contracts\ResponseInterface;

final class View
{
    public static function t(string $key, array $parameters = [], string $module = 'core'): string
    {
        return self::escape(t($key, $parameters, $module));
    }

    public static function url(string $route = '', array $parameters = []): string
    {
        return '?' . http_build_query(['route' => $route] + $parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public static function bytes(int|float|null $bytes): string
    {
        if ($bytes === null || $bytes < 0) {
            return '—';
        }
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $unit = 0;
        while ($bytes >= 1024 && $unit < 4) {
            $bytes /= 1024;
            $unit++;
        }
        return number_format($bytes, $unit > 0 ? 1 : 0, LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? ',' : '.', '') . ' ' . $units[$unit];
    }

    public static function error(\Throwable $error): string
    {
        if ($error instanceof JsonConfigError) return t('configuration_json_line', ['line' => $error->lineNumber]);
        $key = $error->getMessage();
        if (LanguageManager::getInstance()->translateCore($key) !== $key) {
            return t($key);
        }
        if (str_starts_with($key, 'Configuration changed')) {
            return t('configuration_changed');
        }
        if (str_contains($key, 'HTTP endpoint')) {
            return t('endpoint_invalid');
        }
        if ($key === 'OGP bridge is not configured') {
            return t('ogp_bridge_not_configured');
        }
        if (str_contains($key, 'MYSQL_ATTR_CONNECT_TIMEOUT') || str_contains($key, 'could not find driver')) {
            return t('database_unavailable');
        }
        if (str_starts_with($key, 'SQLSTATE[') || str_contains($key, 'Access denied')) {
            return t('database_unavailable');
        }
        return t('validation_failed');
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function providerCard(string $id, array $module, array $snapshot): string
    {
        $escape = self::escape(...); $t = self::t(...);
        $pending = $snapshot['pending'] ?? false;
        $limited = $snapshot['permission_limited'] ?? ($snapshot['limited_access'] ?? false);
        $health = $snapshot['health'] ?? ($pending ? 'pending' : (($snapshot['ok'] ?? false) ? 'healthy' : 'danger'));
        $status = $pending ? 'loading_data' : ($health === 'danger' ? 'overview_critical' : ($limited ? 'limited_access' : ($health === 'warning' ? 'overview_attention' : (($snapshot['ok'] ?? false) ? 'connected' : 'unavailable'))));
        $badge = $pending ? '' : ($health === 'danger' ? 'danger' : ($limited ? 'unknown' : ($health === 'warning' ? 'warning' : 'online')));
        $cardType = $module['provider_type'] ?? \Smf\Sdk\Config\ConfigLoader::providerType($id);
        $cardInstance = $module['instance_id'] ?? \Smf\Sdk\Config\ConfigLoader::instanceId($id);
        $runtimeForLabel = is_string($module['runtime_key'] ?? null) ? $module['runtime_key'] : $id;
        $cardTitle = InstanceLabel::resolve(null, $runtimeForLabel, is_string($cardInstance) ? $cardInstance : 'default');
        ob_start();
        require dirname(__DIR__, 2) . '/views/provider-card.php';
        return ob_get_clean();
    }

    public static function result(?ResponseInterface $response): void
    {
        if ($response === null) {
            return;
        }
        $result = $response->jsonSerialize();
        $encode = static fn ($value) => json_encode($value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        ?>
        <section class="panel result">
            <h2><?= self::t('response') ?></h2>
            <p class="<?= $result['success'] ? 'success' : 'error' ?>">
                <?= self::t($result['success'] ? 'successful' : 'failed') ?>
                <?= $result['status_code'] ? ' · ' . self::escape($result['status_code']) : '' ?>
                <?= $result['error'] ? ' · ' . self::t('provider_error') : '' ?>
            </p>
            <pre><?= self::escape($encode($result['data'])) ?></pre>
            <details><summary><?= self::t('raw_data') ?></summary><pre><?= self::escape($result['raw']) ?></pre></details>
        </section>
        <?php
    }

    public static function object(string $field): array
    {
        $text = $_POST[$field] ?? '';
        if (!is_string($text)) {
            throw new \InvalidArgumentException("Ungültiges Feld $field");
        }
        if (trim($text) === '') {
            return [];
        }
        // Associative decode so nested maps (e.g. preferences.instance_labels) stay arrays.
        $value = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($value) || array_is_list($value)) {
            throw new \InvalidArgumentException("$field erwartet ein JSON-Objekt.");
        }
        return $value;
    }

    public static function text(string $field): string
    {
        $value = $_POST[$field] ?? '';
        if (!is_string($value)) {
            throw new \InvalidArgumentException("Ungültiges Feld $field");
        }
        return $value;
    }
}
