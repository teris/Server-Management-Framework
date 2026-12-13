<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Private, revision-scoped cache of SDK read results. Never caches mutations. */
final class ReadCache
{
    private static ?string $directory = null;
    private static int $ttl = 5;

    public static function configure(string $state, string $revision): void
    {
        self::$directory = $state . '/read-cache/' . hash('sha256', $revision);
        $configured = getenv('SMF_WEBUI_CACHE_TTL');
        self::$ttl = max(1, min(300, (int) ($configured === false || $configured === '' ? 5 : $configured)));
        if (!is_dir(self::$directory) && !@mkdir(self::$directory, 0700, true) && !is_dir(self::$directory)) {
            self::$directory = null;
        }
    }

    private static function path(string $key): ?string
    {
        return self::$directory === null ? null : self::$directory . '/' . hash('sha256', $key) . '.json';
    }

    public static function ttl(): int { return self::$ttl; }

    private static function entry(string $key): ?array
    {
        $path = self::path($key);
        $text = $path === null ? false : @file_get_contents($path);
        $entry = $text === false ? null : json_decode($text, true);
        return is_array($entry) && isset($entry['created'], $entry['value']) && is_array($entry['value']) ? $entry : null;
    }

    public static function peek(string $key): ?array
    {
        $entry = self::entry($key);
        return $entry && time() - $entry['created'] <= 300 ? $entry['value'] : null;
    }

    public static function remember(string $key, callable $load, bool $refresh = false, bool $readOnlyOperation = false): array
    {
        // Confirmations and final target validation always use current provider data.
        if ((($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && !$readOnlyOperation) || self::$directory === null) return $load();
        $refresh = $refresh || ($_GET['refresh'] ?? '') === '1';
        $entry = self::entry($key);
        $lifetime = ($entry['value']['ok'] ?? true) ? self::$ttl : min(5, self::$ttl);
        if (!$refresh && $entry && time() - $entry['created'] < $lifetime) return $entry['value'];
        $lock = @fopen(self::path($key) . '.lock', 'c');
        if ($lock === false) return $load();
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                // An in-flight refresh must not stall navigation in another tab.
                if ($entry && time() - $entry['created'] <= 300) return $entry['value'];
                return $load();
            }
            $generation = @file_get_contents(self::$directory . '/generation') ?: '';
            $value = $load();
            if ($generation !== (@file_get_contents(self::$directory . '/generation') ?: '')) return $value;
            $json = json_encode(['created' => time(), 'value' => $value], JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json !== false && strlen($json) <= 2097152) {
                $temporary = tempnam(self::$directory, '.cache-');
                if ($temporary !== false) {
                    @chmod($temporary, 0600);
                    if (file_put_contents($temporary, $json) !== false) @rename($temporary, self::path($key));
                    if (is_file($temporary)) @unlink($temporary);
                }
            }
            // Bound files created by pagination/search; all files here are cache-owned.
            $files = glob(self::$directory . '/*.json') ?: [];
            if (count($files) > 200) {
                usort($files, static fn ($a, $b) => filemtime($a) <=> filemtime($b));
                foreach (array_slice($files, 0, count($files) - 200) as $file) {
                    @unlink($file);
                    @unlink($file . '.lock');
                }
            }
            return $value;
        } finally {
            fclose($lock);
        }
    }

    public static function clear(): void
    {
        if (self::$directory === null) return;
        file_put_contents(self::$directory . '/generation', bin2hex(random_bytes(16)), LOCK_EX);
        foreach (glob(self::$directory . '/*.json') ?: [] as $file) @unlink($file);
    }
}
