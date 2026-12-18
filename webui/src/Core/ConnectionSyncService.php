<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;

/**
 * CS1 Connection Sync: build smf.connections.sync.v1 envelopes from providers.json.
 * Secrets default to per-device X25519 sealed boxes; plaintext only with explicit allow-flag.
 */
final class ConnectionSyncService
{
    public const ENVELOPE = 'smf.connections.sync.v1';
    public const VERSION = 'v1';

    public function __construct(
        private readonly ConfigManager $config,
        private readonly DatabaseManager $database,
    ) {}

    /** @return array{connections.sync:string,envelope:string,secret_modes:list<string>,include:list<string>,algorithms:list<string>} */
    public static function capabilities(): array
    {
        return [
            'connections.sync' => self::VERSION,
            'envelope' => self::ENVELOPE,
            'secret_modes' => ['encrypted', 'omitted', 'plaintext_once'],
            'include' => ['enabled_only', 'auth_omitted'],
            'algorithms' => [SyncDeviceStore::ALG],
            'plaintext_env' => 'SMF_WEBUI_SYNC_ALLOW_PLAINTEXT',
        ];
    }

    public static function plaintextAllowed(): bool
    {
        $flag = getenv('SMF_WEBUI_SYNC_ALLOW_PLAINTEXT');
        return is_string($flag) && ($flag === '1' || strcasecmp($flag, 'true') === 0);
    }

    /**
     * Canonical revision over the plaintext providers document (stable across devices).
     */
    public function revision(): string
    {
        return hash('sha256', $this->canonicalJson($this->providersDocument()));
    }

    /**
     * @return array<string,mixed>
     */
    public function buildBundle(
        string $actor,
        ?string $deviceId,
        ?string $sinceRevision,
        bool $enabledOnly,
        bool $omitAuth,
        bool $wantPlaintext
    ): array {
        $document = $this->providersDocument();
        $revision = hash('sha256', $this->canonicalJson($document));
        if (is_string($sinceRevision) && $sinceRevision !== '' && hash_equals($revision, $sinceRevision)) {
            return [
                'unchanged' => true,
                'code' => 'sync_revision_unchanged',
                'revision' => $revision,
                'envelope' => self::ENVELOPE,
            ];
        }

        $secretMode = 'encrypted';
        $devicePk = null;
        if ($omitAuth) {
            $secretMode = 'omitted';
        } elseif ($wantPlaintext) {
            if (!self::plaintextAllowed()) {
                throw new RuntimeException('sync_plaintext_forbidden');
            }
            $secretMode = 'plaintext_once';
        } else {
            if ($deviceId === null || $deviceId === '') {
                throw new RuntimeException('sync_device_required');
            }
            $devicePk = (new SyncDeviceStore($this->database))->publicKeyBytes($deviceId);
            if ($devicePk === null) {
                throw new RuntimeException('sync_device_required');
            }
        }

        $providers = [];
        $filteredDisabled = 0;
        foreach ($document['providers'] as $type => $wrapper) {
            if (!is_string($type) || !is_array($wrapper)) {
                continue;
            }
            $instances = is_array($wrapper['instances'] ?? null) ? $wrapper['instances'] : [];
            $outInstances = [];
            foreach ($instances as $slug => $entry) {
                if (!is_string($slug) || !is_array($entry)) {
                    continue;
                }
                $enabled = ($entry['enabled'] ?? false) === true;
                if ($enabledOnly && !$enabled) {
                    $filteredDisabled++;
                    continue;
                }
                $outInstances[$slug] = $this->transformInstance($entry, $secretMode, $devicePk);
            }
            if ($outInstances === []) {
                continue;
            }
            $providers[$type] = ['instances' => $outInstances];
        }

        $envelope = [
            'envelope' => self::ENVELOPE,
            'revision' => $revision,
            'generated_at' => gmdate('c'),
            'secret_mode' => $secretMode,
            'providers' => $providers,
            'client_hints' => [
                'enabled_only' => $enabledOnly,
                'filtered_disabled' => $filteredDisabled,
                'device_id' => $deviceId,
            ],
        ];

        EventBus::emit($this->database, 'connections.sync.pull', $actor, 'webui', $deviceId ?? '', [
            'revision' => $revision,
            'secret_mode' => $secretMode,
            'enabled_only' => $enabledOnly,
            'provider_types' => array_keys($providers),
        ]);
        $this->database->record($actor, 'webui', 'connections.sync.pull', $deviceId ?? 'bundle', true, [
            'revision' => $revision,
            'secret_mode' => $secretMode,
        ]);

        return $envelope;
    }

    /**
     * Optional unwrap for selected runtime_keys (plaintext_once only with allow-flag).
     *
     * @param list<string> $runtimeKeys
     * @return array<string,mixed>
     */
    public function unwrap(string $actor, array $runtimeKeys, bool $wantPlaintext, ?string $deviceId): array
    {
        if (!$wantPlaintext) {
            throw new RuntimeException('sync_plaintext_forbidden');
        }
        if (!self::plaintextAllowed()) {
            throw new RuntimeException('sync_plaintext_forbidden');
        }
        $document = $this->providersDocument();
        $out = [];
        foreach ($runtimeKeys as $key) {
            if (!is_string($key) || $key === '' || !str_contains($key, ':')) {
                continue;
            }
            [$type, $slug] = explode(':', $key, 2);
            $entry = $document['providers'][$type]['instances'][$slug] ?? null;
            if (!is_array($entry)) {
                continue;
            }
            if (($entry['enabled'] ?? false) !== true) {
                // Surface disabled filter without leaking secrets.
                $out[$key] = ['code' => 'sync_provider_disabled', 'enabled' => false];
                continue;
            }
            $auth = is_array($entry['auth'] ?? null) ? $entry['auth'] : [];
            $out[$key] = ['auth' => $auth];
        }
        EventBus::emit($this->database, 'connections.sync.unwrap', $actor, 'webui', $deviceId ?? '', [
            'keys' => array_keys($out),
            'secret_mode' => 'plaintext_once',
        ]);
        $this->database->record($actor, 'webui', 'connections.sync.unwrap', implode(',', array_keys($out)), true, [
            'keys' => array_keys($out),
        ]);
        return [
            'envelope' => self::ENVELOPE,
            'secret_mode' => 'plaintext_once',
            'generated_at' => gmdate('c'),
            'items' => $out,
        ];
    }

    /**
     * @param array<string,mixed> $entry
     * @return array<string,mixed>
     */
    private function transformInstance(array $entry, string $secretMode, ?string $devicePk): array
    {
        $copy = $entry;
        $auth = is_array($copy['auth'] ?? null) ? $copy['auth'] : [];
        if ($secretMode === 'omitted') {
            $copy['auth'] = new \stdClass();
            return $copy;
        }
        if ($secretMode === 'plaintext_once') {
            $copy['auth'] = $auth === [] ? new \stdClass() : $auth;
            return $copy;
        }
        // encrypted
        $plain = json_encode($auth === [] ? new \stdClass() : $auth, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if ($devicePk === null) {
            throw new RuntimeException('sync_device_required');
        }
        if (!function_exists('sodium_crypto_box_seal')) {
            throw new RuntimeException('sync_crypto_unavailable');
        }
        $cipher = sodium_crypto_box_seal($plain, $devicePk);
        $copy['auth'] = [
            'sealed' => [
                'alg' => SyncDeviceStore::ALG,
                'ciphertext' => base64_encode($cipher),
            ],
        ];
        return $copy;
    }

    /** @return array{providers:array<string,mixed>} */
    private function providersDocument(): array
    {
        $parsed = json_decode($this->config->contents(), true);
        if (!is_array($parsed)) {
            return ['providers' => []];
        }
        $normalized = ConfigLoader::normalize($parsed);
        return is_array($normalized) ? $normalized : ['providers' => []];
    }

    /** @param mixed $value */
    private function canonicalJson(mixed $value): string
    {
        return json_encode($this->canonicalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param mixed $value @return mixed */
    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        if ($isList) {
            return array_map([$this, 'canonicalize'], $value);
        }
        ksort($value);
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = $this->canonicalize($v);
        }
        return $out;
    }
}
