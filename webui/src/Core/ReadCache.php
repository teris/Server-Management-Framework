<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Private, revision-scoped cache of SDK read results. Never caches mutations or UI preferences. */
final class ReadCache
{
    private static ?string $directory = null;
    private static int $ttl = 5;
    /** @var array{hit:bool,age_seconds:int,ttl:int}|null */
    private static ?array $lastAccess = null;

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

    public static function ttl(): int
    {
        return self::$ttl;
    }

    /** Metadata from the most recent remember()/peek() call in this request. */
    public static function lastAccess(): ?array
    {
        return self::$lastAccess;
    }

    private static function noteAccess(bool $hit, int $ageSeconds): void
    {
        self::$lastAccess = [
            'hit' => $hit,
            'age_seconds' => max(0, $ageSeconds),
            'ttl' => self::$ttl,
        ];
    }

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
        if ((($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && !$readOnlyOperation) || self::$directory === null) {
            return $load();
        }
        $refresh = $refresh || ($_GET['refresh'] ?? '') === '1';
        $entry = self::entry($key);
        $lifetime = ($entry['value']['ok'] ?? true) ? self::$ttl : min(5, self::$ttl);
        if (!$refresh && $entry && time() - $entry['created'] < $lifetime) {
            self::bumpCounter('hits');
            self::noteAccess(true, time() - (int) $entry['created']);
            return $entry['value'];
        }
        $lock = @fopen(self::path($key) . '.lock', 'c');
        if ($lock === false) {
            self::bumpCounter('misses');
            self::noteAccess(false, 0);
            return $load();
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                // An in-flight refresh must not stall navigation in another tab.
                if ($entry && time() - $entry['created'] <= 300) {
                    self::bumpCounter('hits');
                    self::noteAccess(true, time() - (int) $entry['created']);
                    return $entry['value'];
                }
                self::bumpCounter('misses');
                self::noteAccess(false, 0);
                return $load();
            }
            $generation = @file_get_contents(self::$directory . '/generation') ?: '';
            self::bumpCounter('misses');
            self::noteAccess(false, $entry ? time() - (int) $entry['created'] : 0);
            $value = $load();
            if ($generation !== (@file_get_contents(self::$directory . '/generation') ?: '')) {
                return $value;
            }
            $json = json_encode(['created' => time(), 'key' => $key, 'value' => $value], JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json !== false && strlen($json) <= 2097152) {
                $temporary = tempnam(self::$directory, '.cache-');
                if ($temporary !== false) {
                    @chmod($temporary, 0600);
                    if (file_put_contents($temporary, $json) !== false) {
                        @rename($temporary, self::path($key));
                    }
                    if (is_file($temporary)) {
                        @unlink($temporary);
                    }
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

    /** Whether a logical cache key belongs to a provider's read-cache namespace. */
    public static function belongsToProvider(string $key, string $provider): bool
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider)) {
            return false;
        }
        if ($key === 'snapshot:' . $provider || $key === 'overview-v1:' . $provider
            || str_starts_with($key, 'snapshot:' . $provider . ':')
            || str_starts_with($key, 'overview-v1:' . $provider . ':')) {
            return true;
        }
        if (str_starts_with($key, $provider . ':')
            || str_starts_with($key, 'metadata:' . $provider . ':')
            || str_starts_with($key, 'hosting:' . $provider . ':')
            || str_starts_with($key, 'metric-collection:' . $provider . ':')
            || $key === 'dns:available:' . $provider
            || str_starts_with($key, 'dns:zones:' . $provider)) {
            return true;
        }
        if ($provider === 'portainer' && (str_starts_with($key, 'containers:') || str_starts_with($key, 'stacks:')) && $key !== 'containers:docker') {
            return true;
        }
        if ($provider === 'docker' && $key === 'containers:docker') {
            return true;
        }
        if ($provider === 'proxmox' && str_starts_with($key, 'pve:')) {
            return true;
        }
        if ($provider === 'opensearch' && str_starts_with($key, 'analytics:')) {
            return true;
        }
        return false;
    }

    /**
     * Drop only provider-scoped SDK read entries. Does not touch UI preferences,
     * layouts, snippets or other webui_settings / session state.
     *
     * @return array{provider:string,removed:int,remaining:int,ttl:int}
     */
    public static function clearProvider(string $provider): array
    {
        $removed = 0;
        if (self::$directory !== null && preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $provider)) {
            foreach (glob(self::$directory . '/*.json') ?: [] as $file) {
                $text = @file_get_contents($file);
                $entry = $text === false ? null : json_decode($text, true);
                $key = is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : null;
                if ($key === null || !self::belongsToProvider($key, $provider)) {
                    continue;
                }
                @unlink($file);
                @unlink($file . '.lock');
                $removed++;
            }
        }
        return ['provider' => $provider, 'removed' => $removed, 'remaining' => self::entryCount(), 'ttl' => self::$ttl];
    }

    public static function clear(): void
    {
        if (self::$directory === null) {
            return;
        }
        file_put_contents(self::$directory . '/generation', bin2hex(random_bytes(16)), LOCK_EX);
        foreach (glob(self::$directory . '/*.json') ?: [] as $file) {
            @unlink($file);
            @unlink($file . '.lock');
        }
        self::writeCounters(['hits' => 0, 'misses' => 0]);
    }

    private static function entryCount(): int
    {
        return self::$directory === null ? 0 : count(glob(self::$directory . '/*.json') ?: []);
    }

    private static function countersPath(): ?string
    {
        // Non-.json so entryCount/status file scans never treat counters as cache payloads.
        return self::$directory === null ? null : self::$directory . '/.counters';
    }

    /** @return array{hits:int,misses:int} */
    private static function readCounters(): array
    {
        $path = self::countersPath();
        if ($path === null || !is_file($path)) {
            return ['hits' => 0, 'misses' => 0];
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        return [
            'hits' => max(0, (int) ($decoded['hits'] ?? 0)),
            'misses' => max(0, (int) ($decoded['misses'] ?? 0)),
        ];
    }

    /** @param array{hits:int,misses:int} $counters */
    private static function writeCounters(array $counters): void
    {
        $path = self::countersPath();
        if ($path === null) {
            return;
        }
        @file_put_contents(
            $path,
            json_encode(['hits' => $counters['hits'], 'misses' => $counters['misses']], JSON_THROW_ON_ERROR),
            LOCK_EX
        );
        @chmod($path, 0600);
    }

    private static function bumpCounter(string $field): void
    {
        if ($field !== 'hits' && $field !== 'misses') {
            return;
        }
        $path = self::countersPath();
        if ($path === null) {
            return;
        }
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return;
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }
            rewind($handle);
            $raw = stream_get_contents($handle);
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $hits = max(0, (int) ($decoded['hits'] ?? 0));
            $misses = max(0, (int) ($decoded['misses'] ?? 0));
            if ($field === 'hits') {
                $hits++;
            } else {
                $misses++;
            }
            $json = json_encode(['hits' => $hits, 'misses' => $misses], JSON_THROW_ON_ERROR);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $json);
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            @chmod($path, 0600);
        }
    }

    private static function providerForKey(string $key): ?string
    {
        foreach (
            ['proxmox', 'portainer', 'ispconfig', 'nextcloud', 'opensearch', 'ovh', 'opengamepanel', 'docker', 'letsencrypt']
            as $provider
        ) {
            if (self::belongsToProvider($key, $provider)) {
                return $provider;
            }
        }
        return null;
    }

    /**
     * Metadata only: no cached payloads, paths that expose secrets, or UI-state keys.
     *
     * @return array{
     *   configured:bool,
     *   ttl:int,
     *   entries:int,
     *   oldest_age_seconds:?int,
     *   newest_age_seconds:?int,
     *   hits:int,
     *   misses:int,
     *   hit_ratio:?float,
     *   providers:array<string,int>
     * }
     */
    public static function status(): array
    {
        $entries = 0;
        $oldest = null;
        $newest = null;
        $providers = [];
        if (self::$directory !== null) {
            foreach (glob(self::$directory . '/*.json') ?: [] as $file) {
                $entries++;
                $mtime = @filemtime($file);
                if (is_int($mtime)) {
                    $oldest = $oldest === null ? $mtime : min($oldest, $mtime);
                    $newest = $newest === null ? $mtime : max($newest, $mtime);
                }
                $text = @file_get_contents($file);
                $entry = $text === false ? null : json_decode($text, true);
                $key = is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : null;
                if ($key === null) {
                    continue;
                }
                $provider = self::providerForKey($key);
                if ($provider !== null) {
                    $providers[$provider] = ($providers[$provider] ?? 0) + 1;
                }
            }
            ksort($providers);
        }
        $counters = self::readCounters();
        $total = $counters['hits'] + $counters['misses'];
        return [
            'configured' => self::$directory !== null,
            'ttl' => self::$ttl,
            'entries' => $entries,
            'oldest_age_seconds' => $oldest === null ? null : max(0, time() - $oldest),
            'newest_age_seconds' => $newest === null ? null : max(0, time() - $newest),
            'hits' => $counters['hits'],
            'misses' => $counters['misses'],
            'hit_ratio' => $total === 0 ? null : round($counters['hits'] / $total, 4),
            'providers' => $providers,
        ];
    }
}
