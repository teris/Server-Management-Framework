<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
$h = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, $providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $h('module_title') ?></p><h1><?= $h('hc_create_' . $kind) ?></h1><p class="muted"><?= $h('hc_wizard_description') ?></p></div></div>
<ol class="steps" aria-label="<?= $t('resource_wizard') ?>"><?php foreach (['edit'=>'resource_basics','review'=>'resource_review'] as $name=>$label): ?><li class="<?= $step === $name ? 'current' : '' ?>" <?= $step === $name ? 'aria-current="step"' : '' ?>><?= $t($label) ?></li><?php endforeach ?></ol>
<?php if ($errorKey): ?><p role="alert" class="alert error"><?= $h($errorKey) ?></p><?php endif ?>
<?php if (!empty($draftResumed)): ?><p class="alert" role="status"><?= $t('wizard_draft_resumed') ?></p><?php endif ?>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $h('read_only_notice') ?></p><?php endif ?>
<?php if ($fields): ?>
<section class="panel wizard-panel">
<?php if ($step === 'review' && $draft): ?>
<?php require __DIR__.'/wizard-review-heading.php'; ?>
<dl class="review-list">
<?php foreach ($fields as $key => $field): ?><dt><?= $h($field['label']) ?></dt><dd><?php if ($field['type'] === 'password'): ?><?= $h('hc_secret_hidden') ?><?php else: ?><?= $escape($field['options'][$draft['values'][$key]] ?? ($draft['values'][$key] === '' ? '—' : $draft['values'][$key])) ?><?php endif ?></dd><?php endforeach ?>
</dl>
<p class="muted"><?= $h($kind === 'website' ? 'hc_website_notice' : ($kind === 'dns_zone' ? 'hc_dns_notice' : 'hc_permission_notice')) ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="commit"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>">
<?php if (!$draftUsable): ?><p class="alert"><?= $t('wizard_draft_spent') ?></p><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, ['view' => 'wizard', 'kind' => $kind])) ?>"><?= $t('back') ?></a><button <?= ActionPolicy::readOnly() || !$draftUsable ? 'disabled' : '' ?>><?= $t($kind==='membership'?'wizard_apply':'create_resource') ?></button></div>
</form>
<?php else: ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="review">
<div class="form-grid">
<?php foreach ($fields as $key => $field): ?>
<label><?= $h($field['label']) ?>
<?php if ($field['type'] === 'select'): ?>
<select name="<?= $key ?>" <?= $field['required'] ? 'required' : '' ?>><option value=""><?= $h('select_option') ?></option><?php foreach ($field['options'] as $id => $label): ?><option value="<?= $escape($id) ?>" <?= ($values[$key] ?? '') === (string) $id ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach ?></select>
<?php else: ?>
<input type="<?= $field['type'] ?>" name="<?= $key ?>" <?= $field['type'] === 'password' ? 'autocomplete="new-password"' : 'value="' . $escape($values[$key] ?? '') . '"' ?> <?= $field['required'] && !($field['type'] === 'password' && !empty($values[$key])) ? 'required' : '' ?> <?= $field['type'] === 'number' ? 'min="1" max="1048576"' : '' ?>>
<?php endif ?><?php if(!empty($field['help'])): ?><small class="muted"><?= $h($field['help']) ?></small><?php endif ?></label>
<?php endforeach ?>
</div>
<p class="muted"><?= $h('hc_permission_notice') ?></p>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId)) ?>"><?= $t('cancel') ?></a><button><?= $t('prepare_draft') ?> →</button></div>
</form>
<?php endif ?>
</section>
<?php else: ?><a class="button secondary" href="<?= $escape(View::url($providerId)) ?>"><?= $h('back') ?></a><?php endif ?>
