<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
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
<dl class="review-list"><dt><?= $t('provider') ?></dt><dd><?= $escape(ConnectionWizard::label($id)) ?></dd><dt><?= $t('api_url') ?></dt><dd><?= $escape($publicDraft['endpoint'] ?? '') ?></dd><dt><?= $t('verify_certificate') ?></dt><dd><?= $t(($draft['entry']['tls']['verify_ssl'] ?? true) ? 'enabled' : 'disabled') ?></dd></dl>
<?php if (isset($draft['check'])): ?><p><?= $t('connection_check_metrics',['status'=>$draft['check']['status'],'latency'=>number_format($draft['check']['duration_ms'],1)]) ?></p><?php endif ?>
<p class="muted"><?= $t('secrets_hidden') ?></p>
<form method="post">
<?= Csrf::field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>">
<label class="checkbox"><input type="checkbox" name="enabled" value="1" checked><?= $t('activate_connection') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url('setup', ['provider' => $id])) ?>"><?= $t('back') ?></a><button><?= $t('save_connection') ?></button></div>
</form>
</section>
<?php else: ?>
<section class="panel wizard-panel"><h2><?= $escape(ConnectionWizard::label($id)) ?></h2>
<form method="post">
<?= Csrf::field() ?><input type="hidden" name="action" value="test"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<?php if (in_array($id, ['ispconfig', 'letsencrypt'], true)): ?>
<label><?= $t('protocol') ?><select name="protocol"><?php foreach ($id === 'ispconfig' ? ['json','soap'] : ['sentry','certbot'] as $protocol): ?><option <?= ($entry['protocol'] ?? '') === $protocol ? 'selected' : '' ?>><?= $escape($protocol) ?></option><?php endforeach ?></select></label>
<?php endif ?>
<label><?= $t('api_url') ?><input name="endpoint" type="text" required value="<?= $escape($publicEntry['endpoint'] ?? '') ?>" placeholder="<?= $escape($defaults['endpoint']) ?>"></label>
<label><?= $t('connection_timeout') ?><input name="timeout" type="number" min="1" max="300" required value="<?= $escape($publicEntry['timeout'] ?? 30) ?>"></label>
<?php if ($id === 'opengamepanel'): ?><?php foreach (['rpc_path','bridge_path'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry[$field] ?? '') ?>"></label><?php endforeach ?><?php endif ?>
<?php if ($id === 'ispconfig'): ?><label><?= $t('connection_soap_uri') ?><input name="soap_uri" value="<?= $escape($publicEntry['soap_uri'] ?? 'urn:ISPConfig') ?>"></label><?php endif ?>
<?php if ($id === 'docker'): ?><label><?= $t('socket') ?><input name="socket" value="<?= $escape($publicEntry['socket'] ?? '') ?>" placeholder="/var/run/docker.sock"></label><?php endif ?>
<?php if ($id === 'letsencrypt'): ?>
<div class="columns"><?php foreach (['config_dir','archive_dir'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry[$field] ?? '') ?>"></label><?php endforeach ?></div>
<?php endif ?>
<?php if ($fields): ?>
<fieldset><legend><?= $t('credentials') ?></legend><p class="muted"><?= $t('credentials_hint') ?></p>
<?php foreach ($fields as $field): $current=$entry['auth'][$field] ?? ''; ?>
<label><?= $t('auth_' . $field) ?><input type="password" name="auth_<?= $escape($field) ?>" autocomplete="new-password" placeholder="<?= $current !== '' ? $t('stored') : '' ?>"></label>
<?php if ($current !== ''): ?><label class="checkbox small"><input type="checkbox" name="clear_<?= $escape($field) ?>"><?= $t('remove_stored') ?></label><?php endif ?>
<?php endforeach ?></fieldset><?php endif ?>
<details class="advanced-fields"><summary><?= $t('tls') ?></summary><div class="field-stack">
<label class="checkbox"><input type="checkbox" name="verify_ssl" <?= ($entry['tls']['verify_ssl'] ?? true) ? 'checked' : '' ?>><?= $t('verify_certificate') ?></label>
<?php foreach (['ca_bundle','client_cert','client_key'] as $field): ?><label><?= $t($field) ?><input name="<?= $field ?>" value="<?= $escape($publicEntry['tls'][$field] ?? '') ?>"></label><?php endforeach ?>
</div></details>
<div class="form-actions"><a class="button secondary" href="?route=setup"><?= $t('back') ?></a><button><?= $t('test_connection') ?> →</button></div>
</form></section>
<?php endif ?>
