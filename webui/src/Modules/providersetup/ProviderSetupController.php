<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\ProviderSetup;

use RuntimeException;
use Smf\WebUi\Core\{ActionPolicy, Auth, DatabaseManager, Inventory, ReadCache, ResourceWizard, View};
use Smf\Sdk\Registry\ProviderRegistry;
use function Smf\WebUi\Core\t;

final class ProviderSetupController
{
    public static function show(
        array $route,
        Auth $auth,
        array $catalog,
        bool $submitted,
        array $providers,
        ProviderRegistry $registry,
        Inventory $inventory,
        DatabaseManager $database
    ): void {
        if (!$auth->allows('configure')) {
            throw new RuntimeException('action_forbidden');
        }
        $providerId = $_GET['provider'] ?? '';
        if (!is_string($providerId)) {
            throw new RuntimeException('provider_not_found');
        }
        $path = $_GET['path'] ?? '';
        if (!is_string($path) || !in_array($path, ['', 'bind', 'manual', 'automate'], true)) {
            throw new RuntimeException('validation_failed');
        }
        $variantId = $_GET['variant'] ?? '';
        if (!is_string($variantId) || ($variantId !== '' && !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $variantId))) {
            throw new RuntimeException('validation_failed');
        }
        $t = View::t(...);
        $escape = View::escape(...);
        $module = 'providersetup';
        $tm = static fn (string $key, array $replace = []) => t($key, $replace, module: $module);
        $entries = ProviderSetupCatalog::all();
        $error = null;
        $provision = $_SESSION['provider_setup_provision'] ?? null;
        if (is_array($provision) && (time() - (int) ($provision['created'] ?? 0) > 1800 || ($provision['actor'] ?? '') !== $auth->username())) {
            unset($_SESSION['provider_setup_provision'], $provision);
            $provision = null;
        }

        if ($providerId === '') {
            require __DIR__ . '/views/catalog.php';
            return;
        }
        if (!isset($catalog[$providerId])) {
            throw new RuntimeException('provider_not_found');
        }
        $entry = ProviderSetupCatalog::get($providerId);
        $autoReady = ProviderSetupCatalog::automationAvailable($entry, $providers);
        $proxmoxMissing = ($entry['automation']['supported'] ?? false) === true && !$autoReady;

        if ($path === 'bind') {
            header('Location: ' . View::url('setup', ['provider' => $providerId]), true, 303);
            return;
        }

        if ($path === '' || $path === 'manual') {
            if ($submitted && View::text('action') === 'start_bind') {
                ActionPolicy::confirmation();
                header('Location: ' . View::url('setup', ['provider' => $providerId]), true, 303);
                return;
            }
            if ($path === 'manual') {
                $variants = $entry['variants'];
                $variant = null;
                if (count($variants) === 1) {
                    $variant = $variants[0];
                } elseif ($variantId !== '') {
                    $variant = ProviderSetupCatalog::variant($entry, $variantId);
                    if ($variant === null) {
                        throw new RuntimeException('validation_failed');
                    }
                }
                if ($variant === null) {
                    require __DIR__ . '/views/variants.php';
                    return;
                }
                require __DIR__ . '/views/manual.php';
                return;
            }
            require __DIR__ . '/views/provider.php';
            return;
        }

        // automate
        if (!$autoReady) {
            require __DIR__ . '/views/automate-unavailable.php';
            return;
        }
        if (!isset($providers['proxmox'])) {
            require __DIR__ . '/views/automate-unavailable.php';
            return;
        }

        $snapshot = $inventory->snapshot('proxmox');
        $nodes = [];
        foreach ($snapshot['nodes'] ?? [] as $node) {
            if (isset($node['node'])) {
                $nodes[(string) $node['node']] = (string) $node['node'];
            }
        }
        $defaults = $entry['automation']['defaults'];
        $modes = $entry['automation']['modes'];
        $mode = $_GET['mode'] ?? ($modes[0] ?? 'lxc');
        if (!is_string($mode) || !in_array($mode, $modes, true)) {
            throw new RuntimeException('resource_kind_invalid');
        }
        $kind = $mode === 'vm' ? 'vm' : 'lxc';
        $target = $_GET['target'] ?? '';
        if (!is_string($target)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $step = 'target';
        $fields = [];
        $values = [];
        $draft = null;
        $canPrepare = true;
        $warnings = $snapshot['warnings'] ?? [];

        try {
            if ($submitted) {
                $action = View::text('action');
                if ($action === 'create') {
                    ActionPolicy::write($auth);
                    $draft = $_SESSION['provider_setup_draft'] ?? null;
                    if (!$draft || ($draft['actor'] ?? '') !== $auth->username() || ($draft['provider'] ?? '') !== $providerId
                        || ($draft['kind'] ?? '') !== $kind || ($draft['target'] ?? '') !== $target
                        || time() - (int) $draft['created'] > 600
                        || !hash_equals((string) $draft['token'], View::text('draft_token'))) {
                        throw new RuntimeException('draft_expired');
                    }
                    unset($_SESSION['provider_setup_draft']);
                    $result = self::execute($draft, $registry, $inventory);
                    $database->record($auth->username(), $providerId, 'provider_setup_provision', (string) ($draft['values']['name'] ?? ''), true);
                    unset($_SESSION['inventory']);
                    ReadCache::clear();
                    $_SESSION['provider_setup_provision'] = [
                        'actor' => $auth->username(),
                        'provider' => $providerId,
                        'kind' => $kind,
                        'target' => $target,
                        'vmid' => (string) ($draft['values']['vmid'] ?? ''),
                        'name' => (string) ($draft['values']['name'] ?? ''),
                        'created' => time(),
                        'upid' => $result,
                    ];
                    header('Location: ' . View::url('providersetup', ['provider' => $providerId, 'path' => 'automate', 'done' => '1']), true, 303);
                    return;
                }
            }

            if ($target === '') {
                $step = 'target';
            } elseif (!array_key_exists($target, $nodes)) {
                throw new RuntimeException('resource_target_invalid');
            } else {
                $metadata = $inventory->metadata('proxmox', $target, $kind);
                $fields = ResourceWizard::fields($kind, $metadata);
                foreach ($fields as $key => $field) {
                    $values[$key] = (string) ($field['default'] ?? '');
                    if (isset($defaults[$key])) {
                        $values[$key] = (string) $defaults[$key];
                    }
                    if ($key === 'name' && ($values[$key] ?? '') === '' && isset($defaults['hostname_prefix'])) {
                        $values[$key] = (string) $defaults['hostname_prefix'];
                    }
                    if (($field['type'] ?? '') === 'select' && ($field['required'] ?? false) && empty($field['options'])) {
                        $canPrepare = false;
                    }
                }
                if (!$canPrepare) {
                    $warnings[] = 'wizard_choices_unavailable';
                }
                $previous = $_SESSION['provider_setup_draft'] ?? null;
                if (is_array($previous) && ($previous['actor'] ?? '') === $auth->username()
                    && ($previous['provider'] ?? '') === $providerId && ($previous['kind'] ?? '') === $kind
                    && ($previous['target'] ?? '') === $target && time() - (int) $previous['created'] < 600) {
                    $values = $previous['values'];
                }
                if ($submitted && View::text('action') === 'review') {
                    foreach ($fields as $key => $field) {
                        $values[$key] = ($field['type'] ?? '') === 'checkbox'
                            ? (array_key_exists($key, $_POST) ? (View::text($key) === '1' ? '1' : '0') : (string) ($field['default'] ?? '0'))
                            : (array_key_exists($key, $_POST) ? trim(View::text($key)) : ($values[$key] ?? ''));
                    }
                    $payload = ResourceWizard::payload($kind, $values, $fields);
                    $draft = [
                        'actor' => $auth->username(),
                        'provider' => $providerId,
                        'kind' => $kind,
                        'target' => $target,
                        'values' => $values,
                        'payload' => $payload,
                        'created' => time(),
                        'token' => bin2hex(random_bytes(24)),
                    ];
                    $_SESSION['provider_setup_draft'] = $draft;
                    $step = 'review';
                } elseif (($_GET['step'] ?? '') === 'review' || ($_GET['done'] ?? '') === '1') {
                    if (($_GET['done'] ?? '') === '1' && is_array($provision) && ($provision['provider'] ?? '') === $providerId) {
                        $step = 'done';
                    } else {
                        $draft = $_SESSION['provider_setup_draft'] ?? null;
                        if (!$draft || ($draft['actor'] ?? '') !== $auth->username() || ($draft['provider'] ?? '') !== $providerId
                            || ($draft['kind'] ?? '') !== $kind || ($draft['target'] ?? '') !== $target
                            || time() - (int) $draft['created'] > 600) {
                            throw new RuntimeException('draft_expired');
                        }
                        $values = $draft['values'];
                        $step = 'review';
                    }
                } else {
                    $step = 'basics';
                }
            }
        } catch (\Throwable $exception) {
            $error = View::error($exception);
            if ($target !== '' && $step !== 'done') {
                $step = $step === 'review' ? 'review' : 'basics';
            }
        }

        if ($step === 'done') {
            require __DIR__ . '/views/result.php';
            return;
        }
        require __DIR__ . '/views/automate.php';
    }

    /** @return string UPID or empty */
    private static function execute(array $draft, ProviderRegistry $registry, Inventory $inventory): string
    {
        $provider = $registry->get('proxmox') ?? throw new RuntimeException('provider_not_found');
        $metadata = $inventory->metadata('proxmox', $draft['target'], $draft['kind']);
        ResourceWizard::payload($draft['kind'], $draft['values'], ResourceWizard::fields($draft['kind'], $metadata));
        $current = $inventory->snapshot('proxmox', true);
        if (in_array((string) $draft['payload']['vmid'], array_column($current['guests'] ?? [], 'id'), true)) {
            throw new RuntimeException('resource_validation');
        }
        $response = match ($draft['kind']) {
            'vm' => $provider->createQemu($draft['target'], $draft['payload']),
            'lxc' => $provider->createLxc($draft['target'], $draft['payload']),
            default => throw new RuntimeException('resource_kind_invalid'),
        };
        $body = $response->jsonSerialize();
        if (!$body['success']) {
            throw new RuntimeException('resource_create_failed');
        }
        $data = $body['data'] ?? null;
        if (is_array($data) && isset($data['data']) && is_string($data['data'])) {
            return $data['data'];
        }
        return is_string($data) ? $data : '';
    }
}
