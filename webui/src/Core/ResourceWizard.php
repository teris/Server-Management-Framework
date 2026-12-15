<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class ResourceWizard
{
    private const KINDS = ['vm' => 'proxmox', 'lxc' => 'proxmox', 'container' => 'portainer', 'stack' => 'portainer'];
    private const TITLES = ['vm' => 'new_vm', 'lxc' => 'new_lxc', 'container' => 'new_container', 'stack' => 'new_stack'];

    public static function show(string $providerId, ProviderRegistry $registry, Inventory $inventory, Auth $auth, DatabaseManager $database): void
    {
        if (!$auth->allows('operate')) {
            throw new RuntimeException('action_forbidden');
        }
        $kind = $_GET['kind'] ?? ($providerId === 'proxmox' ? '' : 'container');
        if (!is_string($kind)) {
            throw new RuntimeException('resource_kind_invalid');
        }
        if ($kind !== '' && (self::KINDS[$kind] ?? '') !== $providerId) {
            throw new RuntimeException('resource_kind_invalid');
        }
        if ($providerId !== 'proxmox' && $kind === '') {
            throw new RuntimeException('resource_kind_invalid');
        }
        $title = $kind !== '' ? self::TITLES[$kind] : 'new_guest';
        $target = $_GET['target'] ?? '';
        if (!is_string($target)) {
            throw new RuntimeException('resource_target_invalid');
        }
        $snapshot = $inventory->snapshot($providerId);
        $warnings = $snapshot['warnings'] ?? [];
        $canPrepare = true;
        $targets = [];
        if ($providerId === 'proxmox') {
            foreach ($snapshot['nodes'] ?? [] as $node) {
                if (isset($node['node'])) {
                    $targets[(string) $node['node']] = (string) $node['node'];
                }
            }
        } else {
            foreach ($snapshot['environments'] ?? [] as $environment) {
                if ($environment['docker'] && $environment['status'] !== 'offline') {
                    $targets[$environment['id']] = $environment['name'];
                }
            }
        }
        $error = null;
        $draft = null;
        $fields = [];
        $values = [];
        $draftResumed = false;
        $revision = $inventory->configurationRevision();
        if ($target === '') {
            $step = 'target';
        } elseif ($providerId === 'proxmox' && $kind === '') {
            $step = 'kind';
        } else {
            $step = 'basics';
        }
        try {
            if ($target !== '' && !array_key_exists($target, $targets)) {
                throw new RuntimeException('resource_target_invalid');
            }
            if ($target !== '' && $kind !== '') {
                $metadata = $inventory->metadata($providerId, $target, $kind);
                $fields = self::fields($kind, $metadata);
                foreach ($fields as $field) {
                    if ($field['type'] === 'select' && ($field['required'] ?? false) && !$field['options']) {
                        $canPrepare = false;
                    }
                }
                if (!$canPrepare) $warnings[] = 'wizard_choices_unavailable';
                $values = array_map(static fn ($field) => $field['default'] ?? '', $fields);
                $previous = $_SESSION['resource_draft'] ?? null;
                if ($previous && $previous['actor'] === $auth->username() && $previous['provider'] === $providerId
                    && $previous['kind'] === $kind && $previous['target'] === $target && time() - $previous['created'] < WizardDraftStore::TTL) {
                    $values = $previous['values'];
                } else {
                    $resumed = WizardDraftStore::resumeValues($database, $auth, 'resource', $providerId, $revision, $kind, $target);
                    if ($resumed !== null) {
                        $values = array_replace($values, $resumed['values']);
                        $draftResumed = true;
                    }
                }
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                    $action = View::text('action');
                    if ($action === 'create') {
                        $draft = $_SESSION['resource_draft'] ?? null;
                        ActionPolicy::write($auth);
                        if (!$draft || $draft['actor'] !== $auth->username() || $draft['provider'] !== $providerId
                            || $draft['kind'] !== $kind || $draft['target'] !== $target || time() - $draft['created'] > WizardDraftStore::TTL
                            || !hash_equals($draft['token'], View::text('draft_token'))) {
                            throw new RuntimeException('draft_expired');
                        }
                        // Consume before calling the provider, so retries cannot duplicate a creation.
                        unset($_SESSION['resource_draft']);
                        WizardDraftStore::forget($database, $auth, 'resource', $providerId);
                        self::execute($draft, $registry, $inventory);
                        $database->record($auth->username(), $providerId, 'resource_create', $draft['values']['name'], true);
                        unset($_SESSION['inventory']);
                        ReadCache::clear();
                        WizardExperience::complete($providerId, $kind, ['target' => $target], $auth, $inventory);
                        $redirect = $providerId === 'portainer' ? ['environment' => $target] : [];
                        header('Location: ' . View::url($providerId, $redirect), true, 303);
                        return;
                    }
                    foreach ($fields as $key => $field) {
                        $values[$key] = $field['type'] === 'checkbox' ? (array_key_exists($key,$_POST)?(View::text($key)==='1'?'1':'0'):(string)($field['default']??'0')) : (array_key_exists($key,$_POST)?($field['type']==='password'?View::text($key):trim(View::text($key))):($values[$key]??''));
                    }
                    $payload = self::payload($kind, $values, $fields);
                    $draft = [
                        'actor' => $auth->username(), 'provider' => $providerId, 'kind' => $kind, 'target' => $target,
                        'values' => $values, 'payload' => $payload, 'created' => time(), 'token' => bin2hex(random_bytes(24)),
                    ];
                    $_SESSION['resource_draft'] = $draft;
                    WizardDraftStore::remember($database, $auth, 'resource', $draft, $revision);
                    $draftResumed = false;
                    $step = 'review';
                } elseif (($_GET['step'] ?? '') === 'review') {
                    $draft = $_SESSION['resource_draft'] ?? null;
                    if (!$draft || $draft['actor'] !== $auth->username() || $draft['provider'] !== $providerId || $draft['kind'] !== $kind
                        || $draft['target'] !== $target || time() - $draft['created'] > WizardDraftStore::TTL) {
                        throw new RuntimeException('draft_expired');
                    }
                    $values = $draft['values'];
                    $step = 'review';
                }
            }
        } catch (\Throwable $exception) {
            $error = View::error($exception);
            if (isset($action) && $action === 'create' && $exception->getMessage() !== 'read_only_notice') {
                $database->record($auth->username(), $providerId, 'resource_create', $draft['values']['name'] ?? '', false);
            }
            if ($draft && isset($action) && $action === 'create') {
                $step = 'review';
            }
        }
        $draftUsable = WizardExperience::draftReady($draft, $_SESSION['resource_draft'] ?? null, $auth);
        require dirname(__DIR__, 2) . '/views/resource-wizard.php';
    }

    public static function fields(string $kind, array $metadata): array
    {
        $fields = ['name' => ['label' => $kind === 'container' ? 'container_name' : ($kind === 'stack' ? 'stack_name' : 'name'), 'type' => 'text', 'required' => true]];
        if (in_array($kind, ['vm', 'lxc'], true)) {
            $storage = [];
            foreach ($metadata['storage'] ?? [] as $row) {
                $content = explode(',', $row['content'] ?? 'images,rootdir');
                if (($row['active'] ?? 1) && in_array($kind === 'vm' ? 'images' : 'rootdir', $content, true)) {
                    $storage[(string) $row['storage']] = (string) $row['storage'];
                }
            }
            $bridges = [];
            foreach ($metadata['network'] ?? [] as $row) {
                if (in_array($row['type'] ?? '', ['bridge', 'OVSBridge'], true)) {
                    $bridges[(string) $row['iface']] = (string) $row['iface'];
                }
            }
            $bridges=ProxmoxForms::bridges($metadata);
            $fields += [
                'vmid' => ['label' => 'vmid', 'type' => 'number', 'min' => 100, 'max' => 999999999, 'default' => (string) ($metadata['next_id'] ?? ''), 'required' => true],
                'cores' => ['label' => 'cores', 'type' => 'number', 'min' => 1, 'max' => 128, 'default' => '2', 'required' => true],
                'memory' => ['label' => 'memory_mib', 'type' => 'number', 'min' => 128, 'max' => 1048576, 'default' => '2048', 'required' => true],
                'disk' => ['label' => 'disk_gib', 'type' => 'number', 'min' => 1, 'max' => 65536, 'default' => '16', 'required' => true],
                'storage' => ['label' => 'storage', 'type' => 'select', 'options' => $storage, 'required' => true],
                'bridge' => ['label' => 'bridge', 'type' => 'select', 'options' => $bridges, 'required' => true],
            ];
            if ($kind === 'vm') {
                $fields['iso'] = ['label' => 'iso', 'type' => 'select', 'options' => ['' => t('none')] + ($metadata['images'] ?? [])];
            } else {
                $fields['template'] = ['label' => 'template', 'type' => 'select', 'options' => $metadata['images'] ?? [], 'required' => true];
                $fields['ssh_public_key'] = ['label' => 'ssh_public_key', 'type' => 'textarea', 'required' => true];
            }
            $fields+=ProxmoxForms::creation($kind,$metadata);
        } elseif ($kind === 'container') {
            $fields += [
                'image' => ['label' => 'image', 'type' => 'text', 'placeholder' => 'nginx:stable', 'required' => true],
                'host_port' => ['label' => 'host_port', 'type' => 'number', 'min' => 1, 'max' => 65535],
                'container_port' => ['label' => 'container_port', 'type' => 'number', 'min' => 1, 'max' => 65535],
                'restart' => ['label' => 'restart_policy', 'type' => 'select', 'options' => ['no' => t('restart_no'), 'unless-stopped' => t('restart_unless_stopped'), 'always' => t('restart_always')], 'default' => 'no'],
                'pull_image' => ['label' => 'pull_image', 'type' => 'checkbox'],
            ];
        } else {
            $fields['compose'] = ['label' => 'compose_file', 'type' => 'textarea', 'default' => "services:\n  web:\n    image: nginx:stable\n", 'required' => true];
        }
        return $fields;
    }

    public static function payload(string $kind, array $values, array $fields): array
    {
        $values+=array_map(static fn($field)=>$field['default']??'',$fields);
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? '';
            if (($field['required'] ?? false) && $value === '') {
                throw new RuntimeException('resource_validation');
            }
            if ($field['type'] === 'number' && $value !== ''
                && (!ctype_digit($value) || (int) $value < $field['min'] || (int) $value > $field['max'])) {
                throw new RuntimeException('resource_validation');
            }
            if ($field['type'] === 'select' && !array_key_exists($value, $field['options'])) {
                throw new RuntimeException('resource_validation');
            }
        }
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,62}$/D', $values['name'])) {
            throw new RuntimeException('resource_validation');
        }
        if (in_array($kind, ['vm', 'lxc'], true)) {
            $payload = ['vmid' => (int) $values['vmid'], 'cores' => (int) $values['cores'], 'memory' => (int) $values['memory']];
            if ($kind === 'vm') {
                $payload += ['name' => $values['name'], 'scsihw' => 'virtio-scsi-single',
                    'scsi0' => $values['storage'] . ':' . $values['disk'], 'net0' => 'virtio,bridge=' . $values['bridge']];
                if ($values['iso'] !== '') {
                    if (!preg_match('~^[a-zA-Z0-9_.-]+:iso/[a-zA-Z0-9_./-]+\.iso$~D', $values['iso']) || str_contains($values['iso'], '..')) {
                        throw new RuntimeException('resource_validation');
                    }
                    $payload['ide2'] = $values['iso'] . ',media=cdrom';
                }
            } else {
                if (!preg_match('~^[a-zA-Z0-9_.-]+:vztmpl/[a-zA-Z0-9_./-]+$~D', $values['template'])
                    || str_contains($values['template'], '..')
                    || !preg_match('~^(ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(?:256|384|521)) [a-zA-Z0-9+/=]+(?: [^\r\n]*)?$~D', $values['ssh_public_key'])) {
                    throw new RuntimeException('resource_validation');
                }
                $payload += ['hostname' => $values['name'], 'ostemplate' => $values['template'],
                    'rootfs' => $values['storage'] . ':' . $values['disk'], 'unprivileged' => 1,
                    'net0' => 'name=eth0,bridge=' . $values['bridge'] . ',ip=dhcp', 'ssh-public-keys' => $values['ssh_public_key']];
            }
            return ProxmoxForms::creationPayload($kind,$values,$payload);
        }
        if ($kind === 'container') {
            if (!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/@-]{0,254}$~D', $values['image'])
                || (($values['host_port'] === '') !== ($values['container_port'] === ''))) {
                throw new RuntimeException('resource_validation');
            }
            $payload = ['Image' => $values['image'], 'HostConfig' => ['RestartPolicy' => ['Name' => $values['restart']]]];
            if ($values['host_port'] !== '') {
                $port = $values['container_port'] . '/tcp';
                $payload['ExposedPorts'] = [$port => (object) []];
                $payload['HostConfig']['PortBindings'] = [$port => [['HostPort' => $values['host_port']]]];
            }
            return $payload;
        }
        if (strlen($values['compose']) > 65536 || !preg_match('/^services:\s*$/m', $values['compose'])) {
            throw new RuntimeException('resource_validation');
        }
        return ['Name' => $values['name'], 'StackFileContent' => $values['compose'], 'Env' => []];
    }

    private static function execute(array $draft, ProviderRegistry $registry, Inventory $inventory): void
    {
        $provider = $registry->get($draft['provider']) ?? throw new RuntimeException('provider_not_found');
        $metadata = $inventory->metadata($draft['provider'], $draft['target'], $draft['kind']);
        self::payload($draft['kind'], $draft['values'], self::fields($draft['kind'], $metadata));
        if ($draft['provider'] === 'proxmox') {
            $current = $inventory->snapshot('proxmox', true);
            if (in_array((string) $draft['payload']['vmid'], array_column($current['guests'] ?? [], 'id'), true)) {
                throw new RuntimeException('resource_validation');
            }
        }
        if ($draft['kind'] === 'container' && $draft['values']['pull_image'] === '1') {
            $pull = $provider->pullImage($draft['target'], ['fromImage' => $draft['values']['image']])->jsonSerialize();
            if (!$pull['success']) {
                throw new RuntimeException('resource_create_failed');
            }
            foreach (explode("\n", $pull['raw']) as $line) {
                $event = json_decode($line, true);
                if (is_array($event) && (isset($event['error']) || isset($event['errorDetail']))) {
                    throw new RuntimeException('resource_create_failed');
                }
            }
        }
        $response = match ($draft['kind']) {
            'vm' => $provider->createQemu($draft['target'], $draft['payload']),
            'lxc' => $provider->createLxc($draft['target'], $draft['payload']),
            'container' => $provider->createContainers($draft['target'], $draft['payload'], ['name' => $draft['values']['name']]),
            'stack' => $provider->createStacks($draft['payload'], ['endpointId' => $draft['target']]),
        };
        if (!$response->jsonSerialize()['success']) {
            throw new RuntimeException('resource_create_failed');
        }
    }
}
