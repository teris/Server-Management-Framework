<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

final class AgentRelease
{
    private const LIMIT = 512000;

    public static function version(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/^(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}$/D', $value);
    }

    public static function agent(mixed $report): array
    {
        if (!is_array($report) || !self::version($report['version'] ?? null)) return [];
        $key = $report['release_key'] ?? null;
        return ['version' => $report['version'], 'release_key' =>
            is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key) ? $key : null];
    }

    public static function load(): ?array
    {
        $path = dirname(__DIR__, 2) . '/deploy/agent-release.json';
        if (!is_file($path) || is_link($path)) return null;
        $raw = file_get_contents($path, false, null, 0, self::LIMIT + 1);
        if (!is_string($raw) || strlen($raw) > self::LIMIT) return null;
        $document = json_decode($raw, true);
        $public = $document['public_key'] ?? null;
        if (!is_string($public) || strlen($public) > 4000) return null;
        $key = openssl_pkey_get_public($public);
        if (!$key) return null;
        $info = openssl_pkey_get_details($key);
        if (($info['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($info['bits'] ?? 0) < 2048) return null;
        $payload = is_string($document['payload'] ?? null) ? base64_decode($document['payload'], true) : false;
        $signature = is_string($document['signature'] ?? null) ? base64_decode($document['signature'], true) : false;
        if ($payload === false || $signature === false || openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) return null;
        $release = json_decode($payload, true);
        if (($release['component'] ?? null) !== 'framework-monitor-agent' || !self::version($release['version'] ?? null)) return null;

        return ['version' => $release['version'], 'digest' => hash('sha256', $payload),
            'release_key' => hash('sha256', $public), 'public_key' => $public, 'document' => $raw];
    }

    public static function canUpgrade(array $agent, array $release): bool
    {
        return ($agent['release_key'] ?? null) === $release['release_key'] &&
            isset($agent['version']) && version_compare($agent['version'], $release['version'], '<');
    }
}
