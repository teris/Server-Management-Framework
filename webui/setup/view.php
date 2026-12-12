<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Csrf, View};

$escape = View::escape(...);
?>
<h1>Provider einrichten</h1>
<form method="get" class="provider-picker">
    <input type="hidden" name="route" value="setup">
    <label>Provider<select name="provider">
        <?php foreach ($catalog as $key => $record): ?>
            <option value="<?= $escape($key) ?>" <?= $key === $id ? 'selected' : '' ?>><?= $escape($record['label']) ?></option>
        <?php endforeach ?>
    </select></label>
    <button>Öffnen</button>
</form>
<?php if ($error !== null): ?><p role="alert" class="error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel">
    <h2><?= $escape($catalog[$id]['label']) ?></h2>
    <form method="post">
        <?= Csrf::field() ?>
        <input type="hidden" name="revision" value="<?= $escape($revision) ?>">
        <label class="checkbox"><input type="checkbox" name="enabled" <?= ($entry->enabled ?? false) ? 'checked' : '' ?>>Aktiviert</label>
        <?php if ($id === 'ispconfig' || $id === 'letsencrypt'): ?>
            <label>Protokoll<select name="protocol">
                <?php foreach ($id === 'ispconfig' ? ['json', 'soap'] : ['sentry', 'certbot'] as $protocol): ?>
                    <option <?= ($entry->protocol ?? '') === $protocol ? 'selected' : '' ?>><?= $escape($protocol) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endif ?>
        <label>API-Basis-URL<input name="endpoint" type="url" value="<?= $escape($entry->endpoint ?? '') ?>" placeholder="<?= $escape($defaults['endpoint']) ?>"></label>
        <?php if ($id === 'docker'): ?>
            <label>Unix-Socket (optional)<input name="socket" value="<?= $escape($entry->socket ?? '') ?>" placeholder="/var/run/docker.sock"></label>
        <?php endif ?>
        <?php if ($id === 'letsencrypt'): ?>
            <div class="columns">
                <label>Certbot-Konfigurationsordner<input name="config_dir" value="<?= $escape($entry->config_dir ?? '') ?>" placeholder="/etc/letsencrypt"></label>
                <label>Ordner für öffentliche Archivkopien<input name="archive_dir" value="<?= $escape($entry->archive_dir ?? '') ?>"></label>
            </div>
        <?php endif ?>
        <?php if ($fields): ?>
            <fieldset>
                <legend>Zugangsdaten</legend>
                <p>Werte oder Referenzen wie <code>${SMF_PROVIDER_TOKEN}</code> eintragen. Leere Felder behalten den gespeicherten Wert.</p>
                <?php foreach ($fields as $field):
                    $current = $entry->auth->{$field} ?? '';
                    $placeholder = preg_match('/^\$\{[A-Z_][A-Z_0-9]*\}$/D', $current) ? $current : ($current === '' ? '' : 'Gespeichert');
                    ?>
                    <label><?= $escape($field) ?><input type="password" name="auth_<?= $escape($field) ?>" autocomplete="new-password" placeholder="<?= $escape($placeholder) ?>"></label>
                    <?php if ($current !== ''): ?>
                        <label class="checkbox"><input type="checkbox" name="clear_<?= $escape($field) ?>">Gespeicherten Wert entfernen</label>
                    <?php endif ?>
                <?php endforeach ?>
            </fieldset>
        <?php endif ?>
        <fieldset>
            <legend>TLS</legend>
            <label class="checkbox"><input type="checkbox" name="verify_ssl" <?= ($entry->tls->verify_ssl ?? true) ? 'checked' : '' ?>>Serverzertifikat prüfen</label>
            <label>CA-Bundle<input name="ca_bundle" value="<?= $escape($entry->tls->ca_bundle ?? '') ?>"></label>
            <div class="columns">
                <label>Clientzertifikat<input name="client_cert" value="<?= $escape($entry->tls->client_cert ?? '') ?>"></label>
                <label>Clientschlüssel<input name="client_key" value="<?= $escape($entry->tls->client_key ?? '') ?>"></label>
            </div>
        </fieldset>
        <button>Provider speichern</button>
    </form>
</section>
