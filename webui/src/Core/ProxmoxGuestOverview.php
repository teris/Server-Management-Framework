<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

/** Guest-scoped read endpoint. All remote access stays in the existing SDK/cache. */
final class ProxmoxGuestOverview
{
    public const FIELDS = ['status', 'cpu', 'mem', 'maxmem', 'disk', 'maxdisk', 'netin', 'netout', 'uptime', 'qmpstatus', 'cpus', 'diskread', 'diskwrite', 'swap', 'maxswap', 'pid', 'ha'];

    public static function interval(mixed $value): int
    {
        if (is_int($value)) return max(5, min(300, $value));
        if (is_float($value) && floor($value) === $value) return max(5, min(300, (int) $value));
        if (is_string($value) && ctype_digit($value)) return max(5, min(300, (int) $value));
        return 5;
    }

    public static function present(array $guest, array $status): array
    {
        $runtime = ProxmoxGuestDetails::model($guest, [], $status)['runtime'];
        $fields = [];
        foreach (self::FIELDS as $key) {
            $row = $runtime[$key] ?? ['value' => null];
            $value = $row['value'];
            if (!is_scalar($value) || (isset($row['format']) && in_array($row['format'], ['bytes', 'duration', 'percent'], true) && (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0))) $value = null;
            $fields[$key] = ['value' => $value, 'text' => ProxmoxGuestDetails::value($row), 'label' => t('pve_detail_live_' . $key, module: 'proxmox')];
        }
        // MetricStore currently has a provider dimension, not a guest dimension.
        return ['fields' => $fields, 'fetched_at' => ($status !== [] && !array_is_list($status)) ? gmdate('c') : null, 'history' => ['available' => false]];
    }

    public static function load(ProviderRegistry $registry, Inventory $inventory, array $parameters): array
    {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $guest = ResourceActions::find('proxmox', $parameters, $inventory);
        $provider = $registry->get('proxmox') ?? throw new RuntimeException('provider_not_found');
        try {
            // Refresh only this guest status key; do not clear the shared ReadCache.
            $status = ProxmoxManagement::read($provider, ProxmoxManagement::path($guest) . '/status/current', [], true);
            if ($status === [] || array_is_list($status)) throw new RuntimeException('pve_guest_refresh_failed');
        } catch (\Throwable) {
            throw new RuntimeException('pve_guest_refresh_failed');
        }
        return self::present($guest, $status);
    }

    public static function dispatch(Auth $auth, ProviderRegistry $registry, Inventory $inventory): never
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); header('Allow: GET'); throw new RuntimeException('method_unavailable'); }
            if (!$auth->allows('view')) { http_response_code(403); throw new RuntimeException('action_forbidden'); }
            $parameters = [];
            foreach (['node', 'kind', 'id'] as $name) {
                $value = $_GET[$name] ?? null;
                if (!is_string($value) || $value === '' || strlen($value) > 255) throw new RuntimeException('resource_target_invalid');
                $parameters[$name] = $value;
            }
            if (!in_array($parameters['kind'], ['qemu', 'lxc'], true) || !ctype_digit($parameters['id'])) throw new RuntimeException('resource_target_invalid');
            $data = self::load($registry, $inventory, $parameters);
            echo json_encode(['success' => true, 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            $key = in_array($error->getMessage(), ['resource_target_invalid', 'method_unavailable', 'action_forbidden'], true) ? $error->getMessage() : 'pve_guest_refresh_failed';
            if (http_response_code() < 400) http_response_code($key === 'pve_guest_refresh_failed' ? 503 : 400);
            echo json_encode(['success' => false, 'error' => t($key, module: 'proxmox')], JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
}
