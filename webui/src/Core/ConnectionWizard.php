<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
use Smf\Sdk\Host\HostExecution;
use Smf\Sdk\Registry\ProviderRegistry;

final class ConnectionWizard
{
    public static function label(string $id): string
    {
        return t('module_title', module: $id);
    }

    public static function show(ConfigManager $config, array $catalog, array $examples, bool $submitted, Auth $auth, DatabaseManager $database): void
    {
        $id = $_GET['provider'] ?? '';
        if (!is_string($id) || ($id !== '' && !isset($catalog[$id]))) {
            http_response_code(404);
            throw new RuntimeException('provider_not_found');
        }
        $source = $config->contents();
        $document = ProviderInstances::normalizeDocument(json_decode($source, true, flags: JSON_THROW_ON_ERROR));
        $revision = hash('sha256', $source);
        $step = 'choose';
        $error = null;
        $draft = null;
        $duplicate = false;
        $creating = ($_GET['create'] ?? '') === '1';
        $instanceId = is_string($_GET['instance'] ?? null) ? $_GET['instance'] : '';
        if ($instanceId === '' && $id !== '') {
            $instanceId = 'default';
        }
        $sshFingerprint = null;
        $sshAuthMethod = 'password';
        if ($id !== '') {
            $step = 'connect';
            $defaults = ProviderInstances::exampleEntry($id, $examples);
            if (!is_array($defaults) || $defaults === []) {
                $defaults = is_array($examples[$id] ?? null) ? $examples[$id] : [];
            }
            $existing = ProviderInstances::get($document, $id, $instanceId);
            $entry = $existing ?? array_replace($defaults, [
                'auth' => [],
                'display_name' => ConfigLoader::defaultDisplayName($id),
                'enabled' => false,
            ]);
            $previous = $_SESSION['connection_draft'] ?? null;
            if ($previous && $previous['provider'] === $id && time() - $previous['created'] < 600
                && hash_equals($previous['revision'], $revision)
                && (($previous['instance'] ?? 'default') === $instanceId || ($previous['create'] ?? false) === true)) {
                $entry = $previous['entry'];
                $duplicate = ($previous['duplicate'] ?? false) === true;
                $creating = $creating || (($previous['create'] ?? false) === true);
                if (is_string($previous['instance'] ?? null) && $previous['instance'] !== '') {
                    $instanceId = $previous['instance'];
                }
                $sshAuthMethod = (string) ($previous['ssh_auth_method'] ?? $sshAuthMethod);
                if (($_GET['step'] ?? '') === 'review' && $previous['checked']) {
                    $draft = $previous;
                    $step = 'check';
                }
            }
            if ($creating && !ConfigLoader::isInstanceId($instanceId)) {
                $instanceId = ProviderInstances::suggestSlug($document, $id, $id);
            }
            // GET protocol/ssh_auth switches fields without POST (CSP blocks inline onchange).
            $getProtocol = is_string($_GET['protocol'] ?? null) ? $_GET['protocol'] : null;
            $getSshAuth = is_string($_GET['ssh_auth'] ?? null) ? $_GET['ssh_auth'] : null;
            $switchedViaGet = false;
            if (!$submitted) {
                if (is_string($getProtocol) && in_array($getProtocol, ['sentry', 'certbot', 'ssh', 'json', 'soap', 'socket', 'tcp'], true)) {
                    $entry['protocol'] = $getProtocol;
                    $switchedViaGet = true;
                    if ($id === 'letsencrypt') {
                        $entry['auth'] = is_array($entry['auth'] ?? null) ? $entry['auth'] : [];
                        if ($getProtocol === 'certbot') {
                            $entry['auth'] = [];
                        } elseif ($getProtocol === 'ssh') {
                            unset($entry['auth']['inventory_token'], $entry['auth']['control_token']);
                        } else {
                            foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                                unset($entry['auth'][$sshField]);
                            }
                        }
                    } elseif ($id === 'docker') {
                        $entry['auth'] = is_array($entry['auth'] ?? null) ? $entry['auth'] : [];
                        if ($getProtocol === 'socket') {
                            foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                                unset($entry['auth'][$sshField]);
                            }
                            $entry['socket'] = is_string($entry['socket'] ?? null) && $entry['socket'] !== ''
                                ? $entry['socket'] : '/var/run/docker.sock';
                            $entry['endpoint'] = 'http://localhost';
                        } elseif ($getProtocol === 'tcp') {
                            foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                                unset($entry['auth'][$sshField]);
                            }
                            unset($entry['socket']);
                            if (($entry['endpoint'] ?? '') === 'http://localhost' || ($entry['endpoint'] ?? '') === 'https://unused.invalid') {
                                $entry['endpoint'] = 'https://';
                            }
                        } else {
                            $entry['socket'] = is_string($entry['socket'] ?? null) && $entry['socket'] !== ''
                                ? $entry['socket'] : '/var/run/docker.sock';
                            $entry['endpoint'] = 'https://unused.invalid';
                        }
                    }
                }
                if (is_string($getSshAuth) && in_array($getSshAuth, ['password', 'key'], true)) {
                    $sshAuthMethod = $getSshAuth;
                    $switchedViaGet = true;
                }
            }
            if (is_string($_POST['protocol'] ?? null) && in_array($_POST['protocol'], ['sentry', 'certbot', 'ssh', 'json', 'soap', 'socket', 'tcp'], true)) {
                $entry['protocol'] = $_POST['protocol'];
            }
            if (is_string($_POST['ssh_auth_method'] ?? null) && in_array($_POST['ssh_auth_method'], ['password', 'key'], true)) {
                $sshAuthMethod = $_POST['ssh_auth_method'];
            } elseif (($entry['auth']['private_key'] ?? '') !== '') {
                $sshAuthMethod = 'key';
            }
            $protocol = (string) ($entry['protocol'] ?? ($defaults['protocol'] ?? ''));
            $fields = self::fieldsFor($id, $protocol, $defaults, $sshAuthMethod);
            if (!$submitted && $switchedViaGet) {
                if ($previous && ($previous['provider'] ?? null) === $id) {
                    $_SESSION['connection_draft']['entry'] = $entry;
                    $_SESSION['connection_draft']['instance'] = $instanceId;
                    $_SESSION['connection_draft']['create'] = $creating;
                    $_SESSION['connection_draft']['ssh_auth_method'] = $sshAuthMethod;
                    $_SESSION['connection_draft']['checked'] = false;
                } else {
                    $_SESSION['connection_draft'] = [
                        'provider' => $id,
                        'instance' => $instanceId,
                        'create' => $creating,
                        'entry' => $entry,
                        'created' => time(),
                        'checked' => false,
                        'revision' => $revision,
                        'token' => bin2hex(random_bytes(24)),
                        'duplicate' => $duplicate,
                        'ssh_auth_method' => $sshAuthMethod,
                    ];
                }
            }
            if ($submitted) {
                $action = '';
                try {
                    $action = View::text('action');
                    if ($action === 'save') {
                        ActionPolicy::confirmation();
                        $draft = $_SESSION['connection_draft'] ?? null;
                        if (!$draft || !$draft['checked'] || $draft['provider'] !== $id || time() - $draft['created'] > 600
                            || !hash_equals($draft['token'], View::text('draft_token'))) {
                            throw new RuntimeException('draft_expired');
                        }
                        $saveInstance = is_string($draft['instance'] ?? null) && ConfigLoader::isInstanceId($draft['instance'])
                            ? $draft['instance'] : $instanceId;
                        if (!ConfigLoader::isInstanceId($saveInstance)) {
                            throw new RuntimeException('validation_failed');
                        }
                        $draft['entry']['enabled'] = ($_POST['enabled'] ?? '') === '1';
                        if (!empty($draft['create'])) {
                            $postedSlug = trim(View::text('instance_id'));
                            if ($postedSlug !== '') {
                                if (!ConfigLoader::isInstanceId($postedSlug)) {
                                    throw new RuntimeException('instance_id_invalid');
                                }
                                if ($postedSlug !== $saveInstance && ProviderInstances::get($document, $id, $postedSlug) !== null) {
                                    throw new RuntimeException('instance_id_taken');
                                }
                                $saveInstance = $postedSlug;
                            }
                        }
                        $draft['entry']['display_name'] = $saveInstance;
                        $document = ProviderInstances::put($document, $id, $saveInstance, $draft['entry']);
                        foreach ($document['providers'][$id]['instances'] as &$inst) {
                            $inst['auth'] = (object) ($inst['auth'] ?? []);
                        }
                        unset($inst);
                        $config->save(json_encode($document, JSON_THROW_ON_ERROR), $draft['revision']);
                        $runtimeKey = ConfigLoader::runtimeKey($id, $saveInstance);
                        Connections::rememberCheck($database, $runtimeKey, $draft['check'] ?? [], hash('sha256', $config->contents()));
                        ReadCache::clear();
                        $database->record($auth->username(), $runtimeKey, 'provider_saved', $runtimeKey, true);
                        unset($_SESSION['connection_draft'], $_SESSION['inventory']);
                        $_SESSION['notice'] = 'connection_saved';
                        header('Location: ?route=connections', true, 303);
                        return;
                    }
                    if (!hash_equals($revision, View::text('revision'))) {
                        throw new RuntimeException('configuration_changed');
                    }
                    $protocol = is_string($_POST['protocol'] ?? null) ? $_POST['protocol'] : $protocol;
                    if (is_string($_POST['ssh_auth_method'] ?? null) && in_array($_POST['ssh_auth_method'], ['password', 'key'], true)) {
                        $sshAuthMethod = $_POST['ssh_auth_method'];
                    }
                    $fields = self::fieldsFor($id, $protocol, $defaults, $sshAuthMethod);
                    $entry = self::applyForm($entry, $id, $fields, $sshAuthMethod);
                    $protocol = (string) ($entry['protocol'] ?? $protocol);
                    $fields = self::fieldsFor($id, $protocol, $defaults, $sshAuthMethod);
                    if ($action === 'reload') {
                        $_SESSION['connection_draft'] = [
                            'provider' => $id, 'instance' => $instanceId, 'create' => $creating,
                            'entry' => $entry, 'created' => time(), 'checked' => false,
                            'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                            'duplicate' => $duplicate, 'ssh_auth_method' => $sshAuthMethod,
                        ];
                        $step = 'connect';
                    } elseif ($action === 'probe_ssh') {
                        if (!in_array($id, ['letsencrypt', 'docker'], true) || $protocol !== 'ssh') {
                            throw new RuntimeException('validation_failed');
                        }
                        $sshFingerprint = self::probeFingerprint($entry);
                        $entry['auth']['fingerprint'] = $sshFingerprint;
                        $_SESSION['connection_draft'] = [
                            'provider' => $id, 'instance' => $instanceId, 'create' => $creating,
                            'entry' => $entry, 'created' => time(), 'checked' => false,
                            'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                            'duplicate' => $duplicate, 'ssh_auth_method' => $sshAuthMethod,
                            'fingerprint_probed' => $sshFingerprint,
                        ];
                        $step = 'connect';
                    } else {
                        if (in_array($id, ['letsencrypt', 'docker'], true) && $protocol === 'ssh') {
                            // Prefer session-probed fingerprint: form-urlencoded turns '+' into spaces.
                            $probedFp = $previous['fingerprint_probed'] ?? null;
                            if (is_string($probedFp) && preg_match('~^SHA256:[A-Za-z0-9+/]{43}$~D', $probedFp)
                                && ($_POST['fingerprint_confirmed'] ?? '') === '1') {
                                $entry['auth']['fingerprint'] = $probedFp;
                            }
                            $fingerprint = $entry['auth']['fingerprint'] ?? '';
                            if (!is_string($fingerprint) || !preg_match('~^SHA256:[A-Za-z0-9+/]{43}$~D', $fingerprint)) {
                                $sshFingerprint = self::probeFingerprint($entry);
                                $entry['auth']['fingerprint'] = $sshFingerprint;
                                $_SESSION['connection_draft'] = [
                                    'provider' => $id, 'instance' => $instanceId, 'create' => $creating,
                                    'entry' => $entry, 'created' => time(), 'checked' => false,
                                    'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                                    'duplicate' => $duplicate, 'ssh_auth_method' => $sshAuthMethod,
                                    'fingerprint_probed' => $sshFingerprint,
                                ];
                                throw new RuntimeException('wizard_letsencrypt_fingerprint_confirm_required');
                            }
                            self::assertSshReady($entry, is_string($probedFp) ? $probedFp : ($entry['auth']['fingerprint'] ?? null));
                            if ($id === 'letsencrypt') {
                                self::assertRemoteCertbot($entry);
                            }
                        }
                        if ($creating) {
                            $postedSlug = trim(View::text('instance_id'));
                            if ($postedSlug !== '') {
                                if (!ConfigLoader::isInstanceId($postedSlug)) {
                                    throw new RuntimeException('instance_id_invalid');
                                }
                                if (ProviderInstances::get($document, $id, $postedSlug) !== null) {
                                    throw new RuntimeException('instance_id_taken');
                                }
                                $instanceId = $postedSlug;
                            }
                        }
                        $entry['display_name'] = $instanceId;
                        $draft = [
                            'provider' => $id, 'instance' => $instanceId, 'create' => $creating,
                            'entry' => $entry, 'created' => time(), 'checked' => false,
                            'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                            'duplicate' => $duplicate, 'ssh_auth_method' => $sshAuthMethod,
                        ];
                        $_SESSION['connection_draft'] = $draft;
                        $runtimeKey = ConfigLoader::runtimeKey($id, $instanceId);
                        ConfigLoader::enabled(['providers' => [$id => ['instances' => [$instanceId => $entry]]]]);
                        $check = ProviderHealth::check($runtimeKey, new ProviderRegistry(['providers' => [$id => [
                            'instances' => [$instanceId => $entry],
                        ]]]));
                        $_SESSION['connection_draft']['check'] = $check;
                        if (!$check['ok']) {
                            throw new RuntimeException($check['error'] ?? 'check_failed');
                        }
                        $_SESSION['connection_draft']['checked'] = true;
                        $review = ['provider' => $id, 'instance' => $instanceId, 'step' => 'review'];
                        if ($creating) {
                            $review['create'] = '1';
                        }
                        header('Location: ' . View::url('setup', $review), true, 303);
                        return;
                    }
                } catch (\Throwable $exception) {
                    $error = View::error($exception);
                    if (!empty($_SESSION['le_ssh_diag']) && is_string($_SESSION['le_ssh_diag'])) {
                        $error .= ' — ' . $_SESSION['le_ssh_diag'];
                        unset($_SESSION['le_ssh_diag']);
                    }
                    if ($exception->getMessage() === 'configuration_changed') {
                        unset($_SESSION['connection_draft']);
                        $draft = null;
                        $step = 'connect';
                    } elseif ($action === 'save') {
                        $step = 'check';
                    } else {
                        $step = 'connect';
                        $_SESSION['connection_draft'] = [
                            'provider' => $id, 'instance' => $instanceId, 'create' => $creating,
                            'entry' => $entry, 'created' => time(), 'checked' => false,
                            'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                            'duplicate' => $duplicate, 'ssh_auth_method' => $sshAuthMethod,
                            'fingerprint_probed' => $entry['auth']['fingerprint'] ?? ($previous['fingerprint_probed'] ?? null),
                        ];
                    }
                }
            }
            $protocol = (string) ($entry['protocol'] ?? ($defaults['protocol'] ?? ''));
            $fields = self::fieldsFor($id, $protocol, $defaults, $sshAuthMethod);
        }
        $publicEntry = isset($entry) ? ConfigManager::publicEntry($entry) : [];
        $publicDraft = $draft ? ConfigManager::publicEntry($draft['entry']) : [];
        require dirname(__DIR__, 2) . '/setup/view.php';
    }

    /** @param array<string, mixed> $defaults @return list<string> */
    private static function fieldsFor(string $id, string $protocol, array $defaults, string $sshAuthMethod = 'password'): array
    {
        return array_values(array_unique(array_merge(
            $id === 'letsencrypt' ? [] : array_keys($defaults['auth'] ?? []),
            match ($id) {
                'opengamepanel' => ['username', 'password', 'token', 'bridge_key'],
                'opensearch' => ['token'],
                'letsencrypt' => match ($protocol) {
                    'certbot' => [],
                    'ssh' => $sshAuthMethod === 'key'
                        ? ['host', 'port', 'username', 'private_key', 'passphrase', 'fingerprint']
                        : ['host', 'port', 'username', 'password', 'fingerprint'],
                    default => ['inventory_token', 'control_token'],
                },
                'docker' => $protocol === 'ssh'
                    ? ($sshAuthMethod === 'key'
                        ? ['host', 'port', 'username', 'private_key', 'passphrase', 'fingerprint']
                        : ['host', 'port', 'username', 'password', 'fingerprint'])
                    : [],
                default => [],
            }
        )));
    }

    /** @param array<string, mixed> $entry @param list<string> $fields @return array<string, mixed> */
    private static function applyForm(array $entry, string $id, array $fields, string $sshAuthMethod): array
    {
        $entry['enabled'] = true;
        $entry['tls'] ??= [];
        $entry['tls']['verify_ssl'] = isset($_POST['verify_ssl']);
        // Config display_name always mirrors the instance id (set by caller / put()).
        unset($entry['display_name']);
        foreach (['endpoint', 'protocol', 'config_dir', 'archive_dir', 'socket', 'ca_bundle', 'client_cert', 'client_key'] as $field) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }
            $value = trim(View::text($field));
            if (in_array($field, ['ca_bundle', 'client_cert', 'client_key'], true)) {
                if ($value === '') {
                    unset($entry['tls'][$field]);
                } else {
                    $entry['tls'][$field] = $value;
                }
            } elseif ($value === '') {
                unset($entry[$field]);
            } else {
                $entry[$field] = $value;
            }
        }
        $protocol = (string) ($entry['protocol'] ?? '');
        $entry['auth'] = is_array($entry['auth'] ?? null) ? $entry['auth'] : [];
        if ($id === 'letsencrypt') {
            if ($protocol === 'certbot') {
                $entry['auth'] = [];
            } elseif ($protocol === 'ssh') {
                foreach (['inventory_token', 'control_token'] as $token) {
                    unset($entry['auth'][$token]);
                }
                if ($sshAuthMethod === 'password') {
                    unset($entry['auth']['private_key'], $entry['auth']['passphrase']);
                } else {
                    unset($entry['auth']['password']);
                }
            } else {
                foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                    unset($entry['auth'][$sshField]);
                }
            }
        } elseif ($id === 'docker') {
            if ($protocol === 'tcp') {
                unset($entry['socket']);
                foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                    unset($entry['auth'][$sshField]);
                }
            } elseif ($protocol === 'socket') {
                foreach (['host', 'port', 'username', 'password', 'private_key', 'passphrase', 'fingerprint'] as $sshField) {
                    unset($entry['auth'][$sshField]);
                }
                $entry['endpoint'] = 'http://localhost';
                if (!isset($entry['socket']) || $entry['socket'] === '') {
                    $entry['socket'] = '/var/run/docker.sock';
                }
            } elseif ($protocol === 'ssh') {
                $entry['endpoint'] = 'https://unused.invalid';
                if (!isset($entry['socket']) || $entry['socket'] === '') {
                    $entry['socket'] = '/var/run/docker.sock';
                }
                if ($sshAuthMethod === 'password') {
                    unset($entry['auth']['private_key'], $entry['auth']['passphrase']);
                } else {
                    unset($entry['auth']['password']);
                }
            }
        }
        foreach ($fields as $field) {
            $value = View::text('auth_' . $field);
            if ($value !== '') {
                $entry['auth'][$field] = $field === 'port' ? trim($value) : $value;
            } elseif (isset($_POST['clear_' . $field])) {
                unset($entry['auth'][$field]);
            }
        }
        foreach (['rpc_path', 'bridge_path', 'soap_uri'] as $field) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }
            $value = trim(View::text($field));
            if ($value === '') {
                unset($entry[$field]);
            } else {
                $entry[$field] = $value;
            }
        }
        if (isset($_POST['timeout'])) {
            $timeout = filter_var(View::text('timeout'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
            if ($timeout === false) {
                throw new RuntimeException('connection_timeout_invalid');
            }
            $entry['timeout'] = $timeout;
        }
        return $entry;
    }

    /** @param array<string, mixed> $entry */
    private static function probeFingerprint(array $entry): string
    {
        $auth = $entry['auth'] ?? [];
        $port = filter_var($auth['port'] ?? '22', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false || !is_string($auth['host'] ?? null) || trim($auth['host']) === ''
            || !is_string($auth['username'] ?? null) || trim($auth['username']) === '') {
            throw new RuntimeException('wizard_letsencrypt_ssh_host_required');
        }
        $reply = HostExecution::request('probe', [
            'host' => trim($auth['host']),
            'port' => $port,
            'username' => trim($auth['username']),
        ])->jsonSerialize();
        if (!($reply['success'] ?? false) || !is_string($reply['data']['fingerprint'] ?? null)) {
            $code = is_string($reply['error'] ?? null) ? $reply['error'] : 'ssh_protocol_error';
            throw new RuntimeException(match ($code) {
                'ssh_invalid' => 'pve_ssh_invalid',
                'ssh_runtime_missing', 'ssh_runtime_failed', 'ssh_protocol_error' => 'pve_ssh_probe_failed',
                default => str_starts_with($code, 'pve_') ? $code : 'pve_ssh_probe_failed',
            });
        }
        return $reply['data']['fingerprint'];
    }

    /** @param array<string, mixed> $entry */
    private static function assertSshReady(array $entry, mixed $probed): void
    {
        $fingerprint = $entry['auth']['fingerprint'] ?? '';
        if (!is_string($fingerprint) || !preg_match('~^SHA256:[A-Za-z0-9+/]{43}$~D', $fingerprint)) {
            throw new RuntimeException('wizard_letsencrypt_fingerprint_required');
        }
        if (($_POST['fingerprint_confirmed'] ?? '') !== '1') {
            throw new RuntimeException('wizard_letsencrypt_fingerprint_confirm_required');
        }
        if (is_string($probed) && $probed !== '' && !hash_equals($probed, $fingerprint)) {
            throw new RuntimeException('pve_ssh_host_key_mismatch');
        }
    }

    /** SSH login + remote `certbot --version` before inventory health check. */
    private static function assertRemoteCertbot(array $entry): void
    {
        $auth = $entry['auth'] ?? [];
        $port = filter_var($auth['port'] ?? '22', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false || !isset($auth['host'], $auth['username'], $auth['fingerprint'])) {
            throw new RuntimeException('wizard_letsencrypt_ssh_host_required');
        }
        if (($auth['password'] ?? '') === '' && ($auth['private_key'] ?? '') === '') {
            throw new RuntimeException('validation_failed');
        }
        $fingerprint = is_string($auth['fingerprint'] ?? null)
            ? str_replace(' ', '+', $auth['fingerprint'])
            : '';
        $options = [
            'host' => trim((string) $auth['host']),
            'port' => $port,
            'username' => trim((string) $auth['username']),
            'fingerprint' => $fingerprint,
            'config_dir' => $entry['config_dir'] ?? '/etc/letsencrypt',
            'args' => ['--version'],
            'timeout' => min(120, max(30, (int) ($entry['timeout'] ?? 60))),
        ];
        if (($auth['private_key'] ?? '') !== '') {
            $options['private_key'] = $auth['private_key'];
            if (($auth['passphrase'] ?? '') !== '') {
                $options['passphrase'] = $auth['passphrase'];
            }
        } else {
            $options['password'] = $auth['password'];
        }
        $reply = HostExecution::request('certbot', $options)->jsonSerialize();
        $output = is_array($reply['data'] ?? null) ? (string) ($reply['data']['output'] ?? '') : '';
        $detail = is_array($reply['data'] ?? null) ? (string) ($reply['data']['detail'] ?? '') : '';
        $exit = is_array($reply['data'] ?? null) ? (int) ($reply['data']['exit_code'] ?? -1) : -1;
        $code = is_string($reply['error'] ?? null) ? $reply['error'] : '';
        self::rememberCertbotDiag($output, $code !== '' ? $code : null, $exit, $detail);
        if (!($reply['success'] ?? false)) {
            $missing = $exit === 127
                || str_contains($output, 'SMF_CERTBOT_NOT_FOUND')
                || str_contains(strtolower($output), 'command not found');
            // exit 124 = GNU timeout; treat as hang, not missing SSH runtime
            throw new RuntimeException(match ($code) {
                'ssh_auth_failed' => 'pve_ssh_auth_failed',
                'ssh_host_key_mismatch' => 'pve_ssh_host_key_mismatch',
                'ssh_key_invalid' => 'pve_ssh_key_invalid',
                'ssh_invalid' => 'pve_ssh_invalid',
                'ssh_runtime_missing' => 'pve_ssh_probe_failed',
                'ssh_dependency_missing' => 'pve_ssh_dependency_missing',
                'ssh_timeout' => 'pve_ssh_timeout',
                'ssh_unreachable' => 'pve_ssh_probe_failed',
                'ssh_runtime_failed', 'ssh_protocol_error', 'ssh_failed' => 'pve_ssh_failed',
                'ssh_certbot_missing' => 'wizard_letsencrypt_certbot_missing',
                'ssh_script_failed' => $exit === 124
                    ? 'pve_ssh_timeout'
                    : ($missing ? 'wizard_letsencrypt_certbot_missing' : 'wizard_letsencrypt_certbot_failed'),
                default => 'pve_ssh_failed',
            });
        }
        // Exit 0 is enough; version text may be on stderr (already merged).
        if ($output !== '' && !preg_match('/certbot|\d+\.\d+/i', $output)) {
            throw new RuntimeException('wizard_letsencrypt_certbot_failed');
        }
    }

    private static function rememberCertbotDiag(string $output, ?string $errorCode = null, int $exit = -1, string $detail = ''): void
    {
        $lines = [];
        if (is_string($errorCode) && $errorCode !== '') {
            $lines[] = 'error=' . $errorCode;
        }
        if ($exit >= 0) {
            $lines[] = 'exit=' . $exit;
        }
        $detail = trim($detail);
        if ($detail !== '' && !str_contains(strtolower($detail), 'password')) {
            $lines[] = 'detail=' . $detail;
        }
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'SMF_') || str_starts_with($line, 'PATH=')
                || str_contains($line, 'certbot') || str_starts_with($line, 'ls:')) {
                $lines[] = $line;
            }
            if (count($lines) >= 8) {
                break;
            }
        }
        if ($lines !== []) {
            $_SESSION['le_ssh_diag'] = implode(' · ', $lines);
        } else {
            unset($_SESSION['le_ssh_diag']);
        }
    }
}
