<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Config\ConfigLoader;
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
        $document = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
        $revision = hash('sha256', $source);
        $step = 'choose';
        $error = null;
        $draft = null;
        $duplicate = false;
        if ($id !== '') {
            $step = 'connect';
            $defaults = $examples[$id];
            $entry = $document['providers'][$id] ?? array_replace($defaults, ['auth' => []]);
            $fields = array_values(array_unique(array_merge(array_keys($defaults['auth']), match ($id) {
                'opengamepanel' => ['bridge_key'], 'opensearch' => ['token'],
                'letsencrypt' => ['control_token'], default => [],
            })));
            $previous = $_SESSION['connection_draft'] ?? null;
            if ($previous && $previous['provider'] === $id && time() - $previous['created'] < 600
                && hash_equals($previous['revision'], $revision)) {
                $entry = $previous['entry'];
                $duplicate = ($previous['duplicate'] ?? false) === true;
                if (($_GET['step'] ?? '') === 'review' && $previous['checked']) {
                    $draft = $previous;
                    $step = 'check';
                }
            }
            if ($submitted) {
                try {
                    if (View::text('action') === 'save') {
                        ActionPolicy::confirmation();
                        $draft = $_SESSION['connection_draft'] ?? null;
                        if (!$draft || !$draft['checked'] || $draft['provider'] !== $id || time() - $draft['created'] > 600
                            || !hash_equals($draft['token'], View::text('draft_token'))) {
                            throw new RuntimeException('draft_expired');
                        }
                        $draft['entry']['enabled'] = ($_POST['enabled'] ?? '') === '1';
                        $document['providers'][$id] = $draft['entry'];
                        $document['providers'][$id]['auth'] = (object) ($document['providers'][$id]['auth'] ?? []);
                        $config->save(json_encode($document, JSON_THROW_ON_ERROR), $draft['revision']);
                        Connections::rememberCheck($database, $id, $draft['check'] ?? [], hash('sha256', $config->contents()));
                        ReadCache::clear();
                        $database->record($auth->username(), $id, 'provider_saved', $id, true);
                        unset($_SESSION['connection_draft'], $_SESSION['inventory']);
                        $_SESSION['notice'] = 'connection_saved';
                        header('Location: ?route=connections', true, 303);
                        return;
                    }
                    if (!hash_equals($revision, View::text('revision'))) {
                        throw new RuntimeException('configuration_changed');
                    }
                    $entry['enabled'] = true;
                    $entry['tls']['verify_ssl'] = isset($_POST['verify_ssl']);
                    foreach (['endpoint', 'protocol', 'config_dir', 'archive_dir', 'socket', 'ca_bundle', 'client_cert', 'client_key'] as $field) {
                        if (!array_key_exists($field, $_POST)) {
                            continue;
                        }
                        $value = trim(View::text($field));
                        if (in_array($field, ['ca_bundle', 'client_cert', 'client_key'], true)) {
                            if ($value === '') { unset($entry['tls'][$field]); }
                            else { $entry['tls'][$field] = $value; }
                        } elseif ($value === '') {
                            unset($entry[$field]);
                        } else {
                            $entry[$field] = $value;
                        }
                    }
                    foreach ($fields as $field) {
                        $value = View::text('auth_' . $field);
                        if ($value !== '') {
                            $entry['auth'][$field] = $value;
                        } elseif (isset($_POST['clear_' . $field])) {
                            unset($entry['auth'][$field]);
                        }
                    }
                    foreach (['rpc_path','bridge_path','soap_uri'] as $field) {
                        if (!array_key_exists($field, $_POST)) continue;
                        $value = trim(View::text($field));
                        if ($value === '') unset($entry[$field]); else $entry[$field] = $value;
                    }
                    if (isset($_POST['timeout'])) {
                        $timeout = filter_var(View::text('timeout'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>300]]);
                        if ($timeout === false) throw new RuntimeException('connection_timeout_invalid');
                        $entry['timeout'] = $timeout;
                    }
                    $draft = [
                        'provider' => $id, 'entry' => $entry, 'created' => time(), 'checked' => false,
                        'revision' => $revision, 'token' => bin2hex(random_bytes(24)),
                        'duplicate' => $duplicate,
                    ];
                    $_SESSION['connection_draft'] = $draft;
                    ConfigLoader::enabled(['providers' => [$id => $entry]]);
                    $check=ProviderHealth::check($id,new ProviderRegistry(['providers'=>[$id=>$entry]]));
                    $_SESSION['connection_draft']['check']=$check;
                    if (!$check['ok']) throw new RuntimeException('check_failed');
                    $_SESSION['connection_draft']['checked'] = true;
                    header('Location: ?route=setup&provider=' . rawurlencode($id) . '&step=review', true, 303);
                    return;
                } catch (\Throwable $exception) {
                    $error = View::error($exception);
                    if ($exception->getMessage()==='configuration_changed') {
                        unset($_SESSION['connection_draft']); $draft=null; $step='connect';
                    } elseif (View::text('action') === 'save') {
                        $step = 'check';
                    }
                }
            }
        }
        $publicEntry = isset($entry) ? ConfigManager::publicEntry($entry) : [];
        $publicDraft = $draft ? ConfigManager::publicEntry($draft['entry']) : [];
        require dirname(__DIR__, 2) . '/setup/view.php';
    }

}
