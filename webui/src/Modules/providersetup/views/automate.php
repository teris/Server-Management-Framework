<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, ConnectionWizard, Csrf, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $escape($label) ?> · <?= $tm('path_automate') ?></h1><p class="muted"><?= $tm('automate_description') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId])) ?>"><?= $t('back') ?></a></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php foreach ($warnings as $warning): ?><p class="muted" role="status"><?= $t(is_string($warning) ? $warning : 'request_failed_title') ?></p><?php endforeach ?>
<ol class="steps" aria-label="<?= $tm('path_automate') ?>">
<li class="<?= $step === 'target' ? 'current' : '' ?>"><?= $tm('step_choose_node') ?></li>
<li class="<?= $step === 'basics' ? 'current' : '' ?>"><?= $tm('step_resources') ?></li>
<li class="<?= $step === 'review' ? 'current' : '' ?>"><?= $t('wizard_check') ?></li>
</ol>
<?php if ($step === 'target'): ?>
<section class="panel" data-setup-auto="1"><h2><?= $tm('step_choose_node') ?></h2>
<?php if (!$nodes): ?><p class="muted"><?= $tm('no_proxmox_nodes') ?></p><?php else: ?>
<form method="get"><input type="hidden" name="route" value="providersetup"><input type="hidden" name="provider" value="<?= $escape($providerId) ?>"><input type="hidden" name="path" value="automate">
<label><?= $tm('guest_mode') ?><select name="mode"><?php foreach ($modes as $option): ?><option value="<?= $escape($option) ?>" <?= $option === $mode ? 'selected' : '' ?>><?= $tm('mode_' . $option) ?></option><?php endforeach ?></select></label>
<label><?= $t('node') ?><select name="target" required><?php foreach ($nodes as $id => $name): ?><option value="<?= $escape($id) ?>"><?= $escape($name) ?></option><?php endforeach ?></select></label>
<button><?= $t('continue') ?> →</button></form><?php endif ?></section>
<?php elseif ($step === 'basics'): ?>
<section class="panel" data-setup-auto="1"><h2><?= $tm('step_resources') ?></h2>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="review">
<?php foreach ($fields as $key => $field): ?>
<label><?= $t($field['label'] ?? $key) ?><?php if (($field['type'] ?? '') === 'select'): ?><select name="<?= $escape($key) ?>" <?= ($field['required'] ?? false) ? 'required' : '' ?>><?php foreach ($field['options'] ?? [] as $opt => $optLabel): ?><option value="<?= $escape((string) $opt) ?>" <?= ((string) $opt === (string) ($values[$key] ?? '')) ? 'selected' : '' ?>><?= $escape((string) $optLabel) ?></option><?php endforeach ?></select>
<?php elseif (($field['type'] ?? '') === 'checkbox'): ?><input type="checkbox" name="<?= $escape($key) ?>" value="1" <?= ($values[$key] ?? '') === '1' ? 'checked' : '' ?>>
<?php else: ?><input name="<?= $escape($key) ?>" value="<?= $escape((string) ($values[$key] ?? '')) ?>" <?= ($field['required'] ?? false) ? 'required' : '' ?>><?php endif ?></label>
<?php endforeach ?>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'automate', 'mode' => $mode])) ?>"><?= $t('back') ?></a>
<button <?= $canPrepare ? '' : 'disabled' ?>><?= $t('continue') ?> →</button></div></form></section>
<?php elseif ($step === 'review' && $draft): ?>
<section class="panel" data-setup-auto="1"><h2><?= $t('wizard_check') ?></h2><p class="muted"><?= $tm('automate_review_help') ?></p>
<dl class="review-list"><dt><?= $t('provider') ?></dt><dd><?= $escape($label) ?></dd><dt><?= $t('node') ?></dt><dd><?= $escape($target) ?></dd><dt><?= $tm('guest_mode') ?></dt><dd><?= $tm('mode_' . $mode) ?></dd>
<?php foreach ($draft['values'] as $key => $value): if (in_array($key, ['ssh_public_key', 'password'], true)) continue; ?><dt><?= $t($fields[$key]['label'] ?? $key) ?></dt><dd><?= $escape((string) $value) ?></dd><?php endforeach ?></dl>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>">
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required> <?= $t('confirmed_change') ?></label>
<button <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $tm('provision_confirm') ?></button>
<?php if (ActionPolicy::readOnly()): ?><p class="muted"><?= $t('read_only_notice') ?></p><?php endif ?>
</form>
<a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'automate', 'mode' => $mode, 'target' => $target])) ?>"><?= $t('back') ?></a>
</section>
<?php endif ?>
