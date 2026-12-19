<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\Playbooks;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy,Auth,Csrf,DatabaseManager,HostingCloudWorkspace,Inventory,ManagementForm,ResourceWizard,View};

final class PlaybooksController
{
    public static function show(array $route, Auth $auth, array $catalog, bool $submitted, array $providers, ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database): void
    {
        if ($database->setting('module:playbooks', false) !== true) {
            http_response_code(404);
            throw new RuntimeException('not_found');
        }
        $engine = new PlaybookEngine($registry, $inventory, $database);
        $error = null;
        $checks = [];
        $draft = null;
        $run = null;
        $fields = [];
        $zones = [];
        $nodes = [];
        $values = [];
        $timeline = [];
        $guests = [];
        $suggestions = [];
        $guestHint = null;
        $guest = is_string($_GET['guest'] ?? null) ? $_GET['guest'] : '';
        $node = is_string($_GET['node'] ?? null) ? $_GET['node'] : '';
        $dns = is_string($_GET['dns'] ?? null) ? $_GET['dns'] : '';
        $id = is_string($_GET['run'] ?? null) ? $_GET['run'] : '';
        $template = is_string($_GET['template'] ?? null) ? $_GET['template'] : '';
        if ($template !== '' && PlaybookCatalog::definition($template) === null) {
            $template = '';
        }
        try {
            if ($id !== '') {
                $run = $engine->get($auth, $id);
                $timeline = $engine->stepTimeline($run);
            } else {
                if ($template === '') {
                    // Landing: catalog only.
                } else {
                    $definition = PlaybookCatalog::definition($template);
                    if ($definition['needs_node'] && $registry->get('proxmox')) {
                        $nodes = $inventory->snapshot('proxmox')['nodes'] ?? [];
                    }
                    if ($template === 'lxc-dns' && $definition['needs_node'] && $node !== '' && in_array($node, array_column($nodes, 'node'), true)) {
                        $fields = ResourceWizard::fields('lxc', $inventory->metadata('proxmox', $node, 'lxc'));
                        $fields['ip4']['default'] = '';
                        $fields['ip4']['required'] = true;
                        foreach ($fields as $key => $field) {
                            $values[$key] = (string) ($field['default'] ?? ($field['type'] === 'select' ? (array_key_first($field['options']) ?? '') : ''));
                        }
                    }
                    if (!empty($definition['needs_guest']) && $node !== '' && in_array($node, array_column($nodes, 'node'), true)) {
                        foreach ($inventory->snapshot('proxmox')['guests'] ?? [] as $row) {
                            if ((string) $row['node'] === $node && empty($row['template'])) {
                                $guests[(string) $row['id']] = $row;
                            }
                        }
                        if (!isset($guests[$guest])) {
                            $guest = '';
                        }
                        if ($guest !== '') {
                            $fields = ['dns_ip' => ['label' => 'pb_dns_ip', 'type' => 'text', 'required' => true, 'default' => '']];
                            $guestHint = $engine->guestIpHint($node, $guest, (string) $guests[$guest]['type']);
                            $values = ['guest' => $guest, 'dns_ip' => (string) $guestHint];
                        }
                    }
                    if ($template === 'website-dns' && $registry->get('ispconfig')) {
                        $provider = $registry->get('ispconfig');
                        $choices = HostingCloudWorkspace::choices('ispconfig', $provider);
                        $fields = HostingCloudWorkspace::fields('ispconfig', 'website', $choices);
                        $fields['dns_ip'] = ['label' => 'pb_dns_ip', 'type' => 'text', 'required' => true, 'default' => ''];
                        foreach ($fields as $key => $field) {
                            $values[$key] = (string) ($field['default'] ?? ($field['type'] === 'select' ? (array_key_first($field['options'] ?? []) ?? '') : ''));
                        }
                    }
                    if ($template === 'dns-cert') {
                        $fields = ['dns_ip' => ['label' => 'pb_dns_ip', 'type' => 'text', 'required' => true, 'default' => '']];
                        $values = ['dns_ip' => ''];
                    }
                    if ($template === 'container-redeploy' && $registry->get('docker')) {
                        $options = [];
                        foreach ($engine->containerChoices() as $row) {
                            $options[$row['id']] = $row['name'] . ' · ' . $row['image'] . ' (' . $row['status'] . ')';
                        }
                        if ($options !== []) {
                            $fields = [
                                'container' => ['label' => 'pb_container', 'type' => 'select', 'required' => true, 'options' => $options],
                                'stop_timeout' => ['label' => 'pb_stop_timeout', 'type' => 'number', 'required' => true, 'default' => '10', 'min' => 1, 'max' => 300],
                            ];
                            $values = ['container' => (string) array_key_first($options), 'stop_timeout' => '10'];
                        }
                    }
                    if ($template === 'le-renew-reload' && $registry->get('letsencrypt')) {
                        $options = [];
                        foreach ($engine->certificateChoices() as $name) {
                            $options[$name] = $name;
                        }
                        if ($options !== []) {
                            $fields = [
                                'certificate' => ['label' => 'pb_certificate_name', 'type' => 'select', 'required' => true, 'options' => $options],
                                'dry_run' => ['label' => 'pb_le_dry_run', 'type' => 'checkbox', 'default' => '1'],
                                'reload_hint' => ['label' => 'pb_le_reload_hint', 'type' => 'checkbox', 'default' => '0'],
                            ];
                            $values = ['certificate' => (string) array_key_first($options), 'dry_run' => '1', 'reload_hint' => '0'];
                        }
                    }
                    if (in_array($dns, $engine->dnsChoices(), true)) {
                        $zones = $engine->zones($dns);
                        if ($guest !== '' && isset($guests[$guest])) {
                            $suggestions = PlaybookEngine::dnsSuggestions($zones, (string) $guests[$guest]['name']);
                            if ($suggestions !== []) {
                                $values['domain'] = $suggestions[0]['domain'];
                            }
                        }
                    }
                }
            }
            if ($submitted) {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    throw new RuntimeException('csrf_failed');
                }
                $action = View::text('action');
                if ($action === 'prepare') {
                    if (!$auth->allows('operate')) {
                        throw new RuntimeException('action_forbidden');
                    }
                    if ($template === '') {
                        throw new RuntimeException('pb_invalid');
                    }
                    $cert = $template === 'dns-cert' ? true : View::text('check_certificate') === '1';
                    $checks = $engine->preflight($dns, $cert, $template);
                    foreach ($checks as $check) {
                        if (!$check['ok']) {
                            throw new RuntimeException('pb_dependencies_failed');
                        }
                    }
                    $values = $template === 'lxc-dns'
                        ? ManagementForm::values($fields, $_POST)
                        : array_replace($values, array_intersect_key($_POST, $fields));
                    foreach ($values as $key => $value) {
                        $values[$key] = is_string($value) ? trim($value) : $value;
                    }
                    if ($template === 'le-renew-reload') {
                        // Unchecked boxes are absent from POST; never fall back to the checked default.
                        foreach (['dry_run', 'reload_hint'] as $key) {
                            $values[$key] = ($_POST[$key] ?? '') === '1' ? '1' : '0';
                        }
                    }
                    $domain = View::text('domain');
                    $plan = $engine->prepare($template, $node, $dns, View::text('zone'), $domain, $cert, $values);
                    $draft = [
                        'plan' => $plan,
                        'actor' => $auth->username(),
                        'created' => time(),
                        'revision' => $inventory->configurationRevision(),
                        'token' => bin2hex(random_bytes(24)),
                        'credential' => (string) ($_SESSION['credential'] ?? ''),
                    ];
                    $_SESSION['playbook_draft'] = $draft;
                } elseif ($action === 'start') {
                    ActionPolicy::write($auth);
                    $draft = $_SESSION['playbook_draft'] ?? null;
                    if (
                        !$draft || $draft['actor'] !== $auth->username()
                        || !hash_equals($draft['credential'] ?? '', (string) ($_SESSION['credential'] ?? ''))
                        || time() - $draft['created'] > 600
                        || $draft['revision'] !== $inventory->configurationRevision()
                        || !hash_equals($draft['token'], View::text('draft_token'))
                    ) {
                        throw new RuntimeException('draft_expired');
                    }
                    unset($_SESSION['playbook_draft']);
                    $id = $engine->start($auth, $draft['plan']);
                    header('Location: ' . View::url('playbooks', ['run' => $id]), true, 303);
                    return;
                } elseif ($action === 'step') {
                    $revision = filter_var(View::text('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($revision === false) {
                        throw new RuntimeException('pb_conflict');
                    }
                    $engine->execute($auth, $id, $revision);
                    header('Location: ' . View::url('playbooks', ['run' => $id]), true, 303);
                    return;
                } elseif ($action === 'poll') {
                    $engine->poll($auth, $id);
                    header('Location: ' . View::url('playbooks', ['run' => $id]), true, 303);
                    return;
                } else {
                    throw new RuntimeException('pb_invalid');
                }
            }
        } catch (\Throwable $exception) {
            $error = \Smf\WebUi\Core\t($exception->getMessage(), module: 'playbooks');
            if ($error === $exception->getMessage()) {
                $error = View::error($exception);
            }
            http_response_code($exception->getMessage() === 'pb_not_found' ? 404 : (in_array($exception->getMessage(), ['action_forbidden', 'csrf_failed'], true) ? 403 : 400));
            $draft = null;
            if ($id !== '') {
                try {
                    $run = $engine->get($auth, $id);
                    $timeline = $engine->stepTimeline($run);
                } catch (\Throwable) {
                    $run = null;
                    $timeline = [];
                }
            }
        }
        $runs = $engine->list($auth);
        $dnsChoices = $engine->dnsChoices();
        $templates = $engine->catalog();
        require __DIR__ . '/view.php';
    }
}
