<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
$leProtocol = $id === 'letsencrypt' ? (string) ($entry['protocol'] ?? 'certbot') : '';
$sshFingerprint = $sshFingerprint ?? null;
$sshAuthMethod = $sshAuthMethod ?? 'password';
$probedFingerprint = is_string($entry['auth']['fingerprint'] ?? null) ? $entry['auth']['fingerprint'] : '';
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('connections') ?></p><h1><?= $t('new_connection') ?></h1><p class="muted"><?= $t('wizard_description') ?></p></div></div>
<ol class="steps" aria-label="<?= $t('connections') ?>">
<?php foreach (['choose' => 'wizard_choose', 'connect' => 'wizard_connect', 'check' => 'wizard_check'] as $key => $label): ?>
<li class="<?= $step === $key ? 'current' : '' ?>" <?= $step === $key ? 'aria-current="step"' : '' ?>><span><?= $t($label) ?></span></li>
<?php endforeach ?>
</ol>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($duplicate): ?><p role="status" class="alert"><?= $t('connection_duplicate_help') ?></p><?php endif ?>
<?php if ($step === 'choose'): ?>
<div class="connection-grid">
<?php foreach ($catalog as $key => $record): ?>
<a class="connection-card panel" href="<?= $escape(View::url('setup', ['provider' => $key])) ?>"><span class="provider-symbol"><?= $escape(strtoupper(substr($key, 0, 2))) ?></span><h2><?= $escape(ConnectionWizard::label($key)) ?></h2><p class="muted"><?= View::t('module_description', module: $key) ?></p><span class="text-link"><?= $t('continue') ?> →</span></a>
<?php endforeach ?>
</div>
<?php elseif ($step === 'check' && $draft): ?>
<section class="panel wizard-panel">
<h2><?= $t('connection_review') ?></h2>
<p class="success"><?= $t('connection_checked') ?></p>
<dl class="review-list"><dt><?= $t('provider') ?></dt><dd><?= $escape(ConnectionWizard::label($id)) ?></dd>
<dt><?= $t('display_name') ?></dt><dd><?= $escape($draft['entry']['display_name'] ?? '') ?></dd>
<dt><?= $t('instance_id') ?></dt><dd><code><?= $escape($draft['instance'] ?? ($instanceId ?? 'default')) ?></code></dd>
<?php if (($draft['entry']['protocol'] ?? '') === 'ssh'): ?>
<dt><?= $t('protocol') ?></dt><dd>ssh</dd>
<dt><?= $t('auth_host') ?></dt><dd><?= $escape($draft['entry']['auth']['host'] ?? '') ?></dd>
<dt><?= $t('auth_username') ?></dt><dd><?= $escape($draft['entry']['auth']['username'] ?? '') ?></dd>
<dt><?= $t('config_dir') ?></dt><dd><code><?= $escape($draft['entry']['config_dir'] ?? '') ?></code></dd>
<?php elseif (($draft['entry']['protocol'] ?? '') === 'certbot'): ?>
<dt><?= $t('protocol') ?></dt><dd>certbot</dd>
<dt><?= $t('config_dir') ?></dt><dd><code><?= $escape($publicDraft['config_dir'] ?? '') ?></code></dd>
<?php else: ?>
<dt><?= $t('api_url') ?></dt><dd><?= $escape($publicDraft['endpoint'] ?? '') ?></dd>
<?php endif ?>
<dt><?= $t('verify_certificate') ?></dt><dd><?= $t(($draft['entry']['tls']['verify_ssl'] ?? true) ? 'enabled' : 'disabled') ?></dd></dl>
<?php if (isset($draft['check'])): ?><p><?= $t('connection_check_metrics',['status'=>$draft['check']['status'],'latency'=>number_format($draft['check']['duration_ms'],1)]) ?></p><?php endif ?>
<p class="muted"><?= $t('secrets_hidden') ?></p>
<form method="post">
<?= Csrf::field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>">
<label class="checkbox"><input type="checkbox" name="enabled" value="1" checked><?= $t('activate_connection') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url('setup', ['provider' => $id, 'instance' => $draft['instance'] ?? ($instanceId ?? 'default')] + ((!empty($draft['create']) || !empty($creating)) ? ['create' => '1'] : []))) ?>"><?= $t('back') ?></a><button><?= $t('save_connection') ?></button></div>
</form>
</section>
<?php else: ?>
<section class="panel wizard-panel"><h2><?= $escape(ConnectionWizard::label($id)) ?></h2>
<?php
$wizardQuery = ['provider' => $id, 'instance' => $instanceId ?? 'default'];
if (!empty($creating)) { $wizardQuery['create'] = '1'; }
?>
<form method="post" id="connection-wizard-form">
<?= Csrf::field() ?><input type="hidden" name="action" id="connection-wizard-action" value="test"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('display_name') ?><input name="display_name" type="text" maxlength="64" required value="<?= $escape($publicEntry['display_name'] ?? ($entry['display_name'] ?? '')) ?>" placeholder="<?= $escape(ConnectionWizard::label($id)) ?>"></label>
<?php if (!empty($creating)): ?>
<label><?= $t('instance_id') ?><input name="instance_id" type="text" pattern="[a-z][a-z0-9-]{0,31}" maxlength="32" required value="<?= $escape($instanceId ?? '') ?>" autocomplete="off" aria-describedby="instance-id-help"></label>
<p id="instance-id-help" class="muted"><?= $t('instance_id_help') ?></p>
<?php else: ?>
<p class="muted"><?= $t('instance_id') ?>: <code><?= $escape($instanceId ?? 'default') ?></code></p>
<?php endif ?>
<?php if (in_array($id, ['ispconfig', 'letsencrypt'], true)): ?>
<?php $protocolOptions = $id === 'ispconfig' ? ['json', 'soap'] : ['certbot', 'ssh', 'sentry']; ?>
<label><?= $t('protocol') ?><select name="protocol" id="connection-protocol">
<?php foreach ($protocolOptions as $protocolOption): ?>
<option value="<?= $escape($protocolOption) ?>" <?= ($entry['protocol'] ?? ($id === 'letsencrypt' ? 'certbot' : '')) === $protocolOption ? 'selected' : '' ?>><?= $escape($protocolOption) ?></option>
<?php endforeach ?>
</select></label>
<p class="muted protocol-switch-fallback"><?= $t('wizard_protocol_switch_hint') ?>
<?php foreach ($protocolOptions as $protocolOption): ?>
 <a href="<?= $escape(View::url('setup', $wizardQuery + ['protocol' => $protocolOption])) ?>"><?= $escape($protocolOption) ?></a><?= $protocolOption === $protocolOptions[array_key_last($protocolOptions)] ? '' : ' ·' ?>
<?php endforeach ?>
</p>
<?php if ($id === 'letsencrypt'): ?><p class="muted"><?= $t('wizard_letsencrypt_protocol_help') ?></p><?php endif ?>
<?php endif ?>
<?php if ($id !== 'letsencrypt' || $leProtocol === 'sentry'): ?>
<label><?= $t('api_url') ?><input name="endpoint" type="text" <?= $id === 'letsencrypt' && $leProtocol !== 'sentry' ? '' : 'required' ?> value="<?= $escape($publicEntry['endpoint'] ?? '') ?>" placeholder="<?= $escape($defaults['endpoint'] ?? '') ?>"></label>
<?php else: ?>
<input type="hidden" name="endpoint" value="<?= $escape($publicEntry['endpoint'] ?? ($defaults['endpoint'] ?? 'https://unused.invalid')) ?>">
<?php endif ?>
<label><?= $t('connection_timeout') ?><input name="timeout" type="number" min="1" max="300" required value="<?= $escape($publicEntry['timeout'] ?? 30) ?>"></label>
<?php if ($id === 'opengamepanel'): ?>
<p class="muted"><?= $t('wizard_ogp_auth_help') ?></p>
<?php foreach (['rpc_path','bridge_path'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry[$field] ?? '') ?>"></label><?php endforeach ?>
<p class="muted"><?= $t('wizard_ogp_bridge_optional_help') ?></p>
<?php endif ?>
<?php if ($id === 'ispconfig'): ?><label><?= $t('connection_soap_uri') ?><input name="soap_uri" value="<?= $escape($publicEntry['soap_uri'] ?? 'urn:ISPConfig') ?>"></label><?php endif ?>
<?php if ($id === 'docker'): ?>
<label><?= $t('socket') ?><input name="socket" value="<?= $escape($publicEntry['socket'] ?? '') ?>" placeholder="/var/run/docker.sock" aria-describedby="docker-socket-help"></label>
<p id="docker-socket-help" class="muted"><?= $t('wizard_docker_socket_help') ?></p>
<?php endif ?>
<?php if ($id === 'letsencrypt' && in_array($leProtocol, ['certbot', 'ssh'], true)): ?>
<div class="columns"><?php foreach (['config_dir','archive_dir'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" required value="<?= $escape($publicEntry[$field] ?? ($defaults[$field] ?? '')) ?>" aria-describedby="letsencrypt-path-help"></label><?php endforeach ?></div>
<p id="letsencrypt-path-help" class="muted"><?= $t($leProtocol === 'ssh' ? 'wizard_letsencrypt_ssh_paths_help' : 'wizard_letsencrypt_paths_help') ?></p>
<?php elseif ($id === 'letsencrypt'): ?>
<div class="columns"><?php foreach (['config_dir','archive_dir'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry[$field] ?? '') ?>"></label><?php endforeach ?></div>
<?php endif ?>
<?php if ($id === 'letsencrypt' && $leProtocol === 'certbot'): ?>
<p class="muted"><?= $t('wizard_letsencrypt_certbot_no_tokens') ?></p>
<p class="muted"><?= $t('wizard_letsencrypt_certbot_check_help') ?></p>
<?php elseif ($fields): ?>
<fieldset><legend><?= $t('credentials') ?></legend>
<?php if ($id === 'letsencrypt' && $leProtocol === 'ssh'): ?>
<p class="muted"><?= $t('wizard_letsencrypt_ssh_help') ?></p>
<label><?= $t('wizard_letsencrypt_ssh_auth_method') ?><select name="ssh_auth_method" id="ssh-auth-method">
<option value="password" <?= $sshAuthMethod === 'password' ? 'selected' : '' ?>><?= $t('wizard_letsencrypt_ssh_auth_password') ?></option>
<option value="key" <?= $sshAuthMethod === 'key' ? 'selected' : '' ?>><?= $t('wizard_letsencrypt_ssh_auth_key') ?></option>
</select></label>
<?php else: ?>
<p class="muted"><?= $t('credentials_hint') ?></p>
<?php endif ?>
<?php foreach ($fields as $field): $current=$entry['auth'][$field] ?? '';
$fieldLabel = ($id === 'letsencrypt' && $leProtocol === 'ssh' && in_array($field, ['username', 'password'], true))
    ? 'wizard_letsencrypt_ssh_' . $field
    : 'auth_' . $field;
?>
<?php if ($field === 'private_key'): ?>
<label><?= $t('auth_' . $field) ?><textarea name="auth_<?= $escape($field) ?>" rows="6" autocomplete="off" spellcheck="false" placeholder="<?= $current !== '' ? $t('stored') : '-----BEGIN OPENSSH PRIVATE KEY-----' ?>"></textarea></label>
<?php elseif ($field === 'fingerprint'): ?>
<label><?= $t('auth_fingerprint') ?><input type="text" name="auth_fingerprint" value="<?= $escape($current) ?>" autocomplete="off" placeholder="SHA256:…"></label>
<?php else: ?>
<label><?= $t($fieldLabel) ?><input type="<?= in_array($field, ['password', 'passphrase', 'inventory_token', 'control_token'], true) ? 'password' : 'text' ?>" name="auth_<?= $escape($field) ?>" value="<?= in_array($field, ['password', 'passphrase', 'inventory_token', 'control_token'], true) ? '' : $escape($current) ?>" autocomplete="<?= in_array($field, ['password', 'passphrase', 'inventory_token', 'control_token'], true) ? 'new-password' : 'off' ?>" placeholder="<?= $current !== '' && in_array($field, ['password', 'passphrase', 'inventory_token', 'control_token'], true) ? $t('stored') : ($field === 'port' ? '22' : '') ?>" <?= in_array($field, ['host', 'username'], true) ? 'required' : '' ?>></label>
<?php endif ?>
<?php if ($current !== '' && !in_array($field, ['fingerprint', 'host', 'port', 'username'], true)): ?><label class="checkbox small"><input type="checkbox" name="clear_<?= $escape($field) ?>"><?= $t('remove_stored') ?></label><?php endif ?>
<?php endforeach ?>
<?php if ($id === 'letsencrypt' && $leProtocol === 'ssh'): ?>
<div class="form-actions" style="justify-content:flex-start">
<button type="submit" class="secondary" id="probe-ssh-button" formnovalidate><?= $t('wizard_letsencrypt_probe_ssh') ?></button>
</div>
<?php if ($sshFingerprint || $probedFingerprint !== ''): ?>
<p role="status" class="alert"><?= $t('wizard_letsencrypt_fingerprint_result', ['fingerprint' => $sshFingerprint ?: $probedFingerprint]) ?></p>
<?php endif ?>
<label class="checkbox"><input type="checkbox" name="fingerprint_confirmed" value="1" required><?= $t('wizard_letsencrypt_fingerprint_confirm') ?></label>
<p class="muted"><?= $t('wizard_letsencrypt_ssh_certbot_check_help') ?></p>
<?php endif ?>
</fieldset><?php endif ?>
<details class="advanced-fields"><summary><?= $t('tls') ?></summary><div class="field-stack">
<label class="checkbox"><input type="checkbox" name="verify_ssl" <?= ($entry['tls']['verify_ssl'] ?? true) ? 'checked' : '' ?>><?= $t('verify_certificate') ?></label>
<?php foreach (['ca_bundle','client_cert','client_key'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry['tls'][$field] ?? '') ?>"></label><?php endforeach ?>
</div></details>
<div class="form-actions"><a class="button secondary" href="?route=setup"><?= $t('back') ?></a><button type="submit"><?= $t('test_connection') ?> →</button></div>
</form></section>
<?php endif ?>
