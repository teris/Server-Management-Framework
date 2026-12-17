<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Providers\Provider;

/** Shared Docker/Portainer container projection, logs and lifecycle helpers via public SDK APIs. */
final class ContainerWorkspace
{
    public static function project(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ports = [];
            foreach ($row['Ports'] ?? [] as $port) {
                if (!is_array($port)) {
                    continue;
                }
                $ports[] = (isset($port['PublicPort']) ? $port['PublicPort'] . ' → ' : '') . ($port['PrivatePort'] ?? '') . '/' . ($port['Type'] ?? 'tcp');
            }
            $state = strtolower((string) ($row['State'] ?? ''));
            $status = match ($state) {
                'running' => 'running',
                'paused' => 'paused',
                default => 'stopped',
            };
            $result[] = [
                'id' => (string) ($row['Id'] ?? ''),
                'name' => ltrim((string) ($row['Names'][0] ?? $row['Id'] ?? ''), '/'),
                'image' => (string) ($row['Image'] ?? ''),
                'status' => $status,
                'ports' => implode(', ', $ports),
            ];
        }
        return $result;
    }

    public static function logs(Provider $provider, string $id, string $environment = ''): string
    {
        $query = ['stdout' => 'true', 'stderr' => 'true', 'timestamps' => 'true', 'tail' => '200'];
        $response = $environment === ''
            ? $provider->containerLogs($id, $query)
            : $provider->containerLogs($environment, $id, $query);
        $wire = $response->jsonSerialize();
        if (!$wire['success']) {
            throw new RuntimeException('provider_error');
        }
        $raw = is_string($wire['raw'] ?? null) ? $wire['raw'] : '';
        if ($raw === '' && is_string($wire['data'] ?? null)) {
            $raw = $wire['data'];
        }
        return self::decodeLogs($raw);
    }

    public static function decodeLogs(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        if (strlen($raw) < 8 || ord($raw[0]) > 2) {
            return $raw;
        }
        $out = '';
        $offset = 0;
        $length = strlen($raw);
        while ($offset + 8 <= $length) {
            $size = unpack('N', substr($raw, $offset + 4, 4))[1];
            if ($size < 0 || $offset + 8 + $size > $length) {
                return $raw;
            }
            $out .= substr($raw, $offset + 8, $size);
            $offset += 8 + $size;
        }
        return $out !== '' ? $out : $raw;
    }
}
