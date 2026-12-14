<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Read-only projection of the two independent SDK responses; never invent capacities. */
final class ProxmoxGuestDetails
{
    public static function model(array $guest, array $config, array $status): array
    {
        $config = ProxmoxManagement::safe($config);
        $status = ProxmoxManagement::safe($status);
        $groups = array_fill_keys(['identity', 'compute', 'disks', 'network', 'features', 'options'], []);
        $add = static function (string $group, string $key, mixed $value, string $format = 'text', ?string $label = null) use (&$groups): void {
            if ($value === null || (!is_scalar($value) && !is_array($value))) return;
            $groups[$group][] = ['key' => $key, 'label' => $label ?? 'pve_detail_' . $key, 'value' => $value, 'format' => $format];
        };
        foreach (['id', 'node', 'type'] as $key) $add('identity', $key, $guest[$key] ?? null, $key === 'type' ? 'kind' : 'text');
        $maps = [
            'identity' => ['name', 'hostname', 'description', 'tags', 'ostype', 'arch', 'template'],
            'compute' => ['sockets', 'cores', 'vcpus', 'cpu', 'cpulimit', 'cpuunits', 'numa', 'memory', 'balloon', 'shares', 'swap'],
            'features' => ['features', 'unprivileged', 'agent', 'bios', 'machine', 'scsihw', 'boot', 'bootdisk', 'ciuser', 'citype', 'ciupgrade', 'nameserver', 'searchdomain'],
            'options' => ['onboot', 'startup', 'protection', 'hotplug', 'acpi', 'kvm', 'ostype', 'lock', 'pool', 'reboot', 'freeze', 'autostart', 'hookscript', 'rng0', 'watchdog', 'keyboard', 'vga', 'vmstatestorage', 'smbios1', 'vmgenid', 'bwlimit', 'timezone', 'cmode', 'console', 'tty', 'dev', 'lxc'],
        ];
        $booleans = ['template', 'numa', 'unprivileged', 'ciupgrade', 'onboot', 'protection', 'acpi', 'kvm', 'reboot', 'freeze', 'autostart', 'console'];
        $compounds = ['cpu', 'features', 'agent', 'startup', 'memory', 'rng0', 'watchdog', 'vga', 'smbios1'];
        $used = [];
        foreach ($maps as $group => $keys) {
            foreach ($keys as $key) {
                if (!array_key_exists($key, $config) || isset($used[$key])) continue;
                $used[$key] = true;
                $format = $key === 'description' ? 'description' : (in_array($key, $booleans, true) ? 'boolean' : (in_array($key, ['memory', 'balloon', 'swap'], true) && is_numeric($config[$key]) ? 'mib' : (in_array($key, $compounds, true) ? 'compound' : 'text')));
                $add($group, $key, $config[$key], $format);
            }
        }
        $keys = array_keys($config);
        natsort($keys);
        foreach ($keys as $key) {
            if (preg_match('/^(?:scsi|ide|sata|virtio|efidisk|tpmstate|unused)\d+$|^rootfs$|^mp\d+$/D', $key)) {
                $add('disks', $key, $config[$key], 'compound', 'pve_detail_device');
            } elseif (preg_match('/^net\d+$/D', $key)) {
                $add('network', $key, $config[$key], 'compound', 'pve_detail_interface');
            } elseif (preg_match('/^ipconfig\d+$/D', $key)) {
                $add('features', $key, $config[$key], 'compound', 'pve_detail_ipconfig');
            } elseif (preg_match('/^(?:numa|affinity|hugepages|hostpci|usb|serial|audio|virtiofs|dev)\d*$/D', $key)) {
                $add('options', $key, $config[$key], 'compound', 'pve_detail_device');
            }
        }
        $runtime = [];
        foreach (['status', 'qmpstatus', 'uptime', 'cpu', 'cpus', 'mem', 'maxmem', 'disk', 'maxdisk', 'diskread', 'diskwrite', 'netin', 'netout', 'swap', 'maxswap', 'pid', 'ha'] as $key) {
            if (!array_key_exists($key, $status)) continue;
            $format = match ($key) {
                'status', 'qmpstatus' => 'state', 'uptime' => 'duration', 'cpu' => 'percent',
                'mem', 'maxmem', 'disk', 'maxdisk', 'diskread', 'diskwrite', 'netin', 'netout', 'swap', 'maxswap' => 'bytes',
                default => 'text',
            };
            $runtime[$key] = ['key' => $key, 'label' => 'pve_detail_live_' . $key, 'value' => $status[$key], 'format' => $format];
        }
        return ['groups' => $groups, 'runtime' => $runtime, 'config' => $config, 'status' => $status];
    }

    /** Plain text, escaped once by the view. Zero is a reported value; null is unknown. */
    public static function value(array $row): string
    {
        $value = $row['value'] ?? null;
        $translate = static fn(string $key, array $parameters = []): string => t($key, $parameters, 'proxmox');
        if ($value === '[redacted]') return $translate('pve_detail_redacted');
        if ($value === null || $value === '') return $translate('pve_detail_unknown');
        $format = $row['format'] ?? 'text';
        if (in_array($format, ['bytes', 'mib', 'percent', 'duration'], true)) {
            if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) return $translate('pve_detail_unknown');
            $number = (float)$value;
            if ($format === 'bytes') return View::bytes($number);
            if ($format === 'mib') return View::bytes($number * 1048576);
            if ($format === 'percent') return number_format($number * 100, 1, LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? ',' : '.', '') . '%';
            if ($number >= PHP_INT_MAX) return $translate('pve_detail_unknown');
            $seconds = (int)$number;
            return $translate('pve_detail_duration', ['days' => intdiv($seconds, 86400), 'hours' => intdiv($seconds % 86400, 3600), 'minutes' => intdiv($seconds % 3600, 60), 'seconds' => $seconds % 60]);
        }
        if ($format === 'boolean' && in_array($value, [0, 1, '0', '1', false, true], true)) return $translate($value ? 'enabled' : 'disabled');
        if ($format === 'kind') return $translate($value === 'qemu' ? 'virtual_machine' : 'lxc_container');
        if ($format === 'state' && in_array($value, ['running', 'stopped', 'paused', 'suspended'], true)) return $translate('pve_detail_state_' . $value);
        if ($format === 'description') {
            $text = self::descriptionText(is_scalar($value) ? (string)$value : '');
            return $text === '' ? $translate('pve_detail_unknown') : $text;
        }
        if (is_array($value)) return json_encode(self::display($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: $translate('pve_detail_unknown');
        if ($format !== 'compound') return (string)$value;
        $parts = [];
        foreach (explode(',', (string)$value) as $part) {
            if (!str_contains($part, '=')) { $parts[] = $part; continue; }
            [$key, $entry] = explode('=', $part, 2);
            $label = 'pve_detail_property_' . $key;
            $translated = $translate($label);
            $parts[] = ($translated === $label ? $key : $translated) . ': ' . $entry;
        }
        return implode(' · ', $parts);
    }

    /** Localized redaction markers for the expandable, sanitized raw responses. */
    public static function display(array $data): array
    {
        $data = ProxmoxManagement::safe($data);
        foreach ($data as &$value) {
            if (is_array($value)) $value = self::display($value);
            elseif ($value === '[redacted]') $value = t('pve_detail_redacted', module: 'proxmox');
        }
        unset($value);
        return $data;
    }

    /** Community-script notes often embed HTML badges; never render them as markup. */
    public static function descriptionText(string $value): string
    {
        if ($value === '') return '';
        if (preg_match('/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', $value, $match)) {
            $title = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($title !== '') return $title;
        }
        $text = html_entity_decode(
            strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>', '</tr>'], "\n", $value)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $text = preg_replace('/[ \t\x0B\f\r]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{2,}/u", "\n", $text) ?? $text;
        $text = trim($text);
        if (strlen($text) > 400) $text = rtrim(substr($text, 0, 397)) . '…';
        return $text;
    }
}
