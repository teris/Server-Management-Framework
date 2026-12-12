<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ConfigManager, View};

return static function (ConfigManager $config, array $catalog, array $examples, bool $submitted): void {
    $id = $_GET['provider'] ?? array_key_first($catalog);
    if (!is_string($id) || !isset($catalog[$id])) {
        http_response_code(404);
        echo '<h1>Provider nicht gefunden</h1>';
        return;
    }
    $source = $config->contents();
    $document = json_decode($source, false, flags: JSON_THROW_ON_ERROR);
    $revision = hash('sha256', $source);
    $defaults = $examples[$id];
    $entry = $document->providers->{$id} ?? (object) $defaults;
    $fields = array_keys($defaults['auth']);
    $fields = array_merge($fields, match ($id) {
        'opengamepanel' => ['bridge_key'],
        'opensearch' => ['token'],
        default => [],
    });
    if ($id === 'docker') {
        $fields = [];
    }
    $error = null;
    if ($submitted) {
        try {
            $entry->enabled = isset($_POST['enabled']);
            $entry->tls = (object) ($entry->tls ?? []);
            $entry->tls->verify_ssl = isset($_POST['verify_ssl']);
            $entry->auth = (object) ($entry->auth ?? []);
            foreach (['endpoint', 'protocol', 'config_dir', 'archive_dir', 'socket', 'ca_bundle', 'client_cert', 'client_key'] as $field) {
                if (!array_key_exists($field, $_POST)) {
                    continue;
                }
                $value = trim(View::text($field));
                $target = in_array($field, ['ca_bundle', 'client_cert', 'client_key'], true) ? $entry->tls : $entry;
                if ($value === '') {
                    unset($target->{$field});
                } else {
                    $target->{$field} = $value;
                }
            }
            foreach ($fields as $field) {
                $value = View::text('auth_' . $field);
                if ($value !== '') {
                    $entry->auth->{$field} = $value;
                } elseif (isset($_POST['clear_' . $field])) {
                    unset($entry->auth->{$field});
                }
            }
            $document->providers->{$id} = $entry;
            $config->save(json_encode($document, JSON_THROW_ON_ERROR), View::text('revision'));
            $_SESSION['notice'] = 'Provider gespeichert.';
            header('Location: ?route=setup&provider=' . rawurlencode($id), true, 303);
            return;
        } catch (RuntimeException | InvalidArgumentException | JsonException $exception) {
            $error = $exception->getMessage();
        }
    }
    require __DIR__ . '/view.php';
};
