<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
$steps = $providerId === 'proxmox'
    ? ['target' => 'node', 'kind' => 'resource_kind', 'basics' => 'resource_basics', 'review' => 'resource_review']
    : ['target' => 'environment', 'basics' => 'resource_basics', 'review' => 'resource_review'];
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('resource_wizard') ?></p><h1><?= $t($title) ?></h1><p class="muted"><?= $t('resource_wizard_description') ?></p></div></div>
<p class="alert"><?= $t($kind !== '' ? 'creation_notice_'.$kind : 'creation_notice_guest') ?></p>
<ol class="steps" aria-label="<?= $t('resource_wizard') ?>"><?php foreach ($steps as $name=>$label): ?><li class="<?= $step === $name ? 'current' : '' ?>" <?= $step === $name ? 'aria-current="step"' : '' ?>><?= $t($label) ?></li><?php endforeach ?></ol>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if (!empty($draftResumed)): ?><p class="alert" role="status"><?= $t('wizard_draft_resumed') ?></p><?php endif ?>
<?php foreach ($warnings as $warning): ?><p class="alert"><?= $t($warning) ?></p><?php endforeach ?>
<section class="panel wizard-panel">
<?php if ($step === 'target'): ?>
<form method="get">
<input type="hidden" name="route" value="<?= $escape($providerId) ?>"><input type="hidden" name="view" value="create"><?php if ($kind !== ''): ?><input type="hidden" name="kind" value="<?= $escape($kind) ?>"><?php endif ?>
<label><?= $t($providerId === 'proxmox' ? 'node' : 'environment') ?><select name="target" required><option value=""><?= $t('select_option') ?></option><?php foreach ($targets as $id => $label): ?><option value="<?= $escape($id) ?>"><?= $escape($label) ?></option><?php endforeach ?></select></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId)) ?>"><?= $t('cancel') ?></a><button><?= $t('continue') ?> →</button></div>
</form>
<?php elseif ($step === 'kind'): ?>
<form method="get" class="kind-choice">
<input type="hidden" name="route" value="<?= $escape($providerId) ?>"><input type="hidden" name="view" value="create"><input type="hidden" name="target" value="<?= $escape($target) ?>">
<p class="muted"><?= $t('wizard_choose_kind_help') ?></p>
<div class="quick-grid kind-choice-grid">
<label class="quick-symbol-card"><input type="radio" name="kind" value="vm" required><span><strong><?= $t('wizard_kind_vm') ?></strong><small><?= $t('wizard_kind_vm_help') ?></small></span></label>
<label class="quick-symbol-card"><input type="radio" name="kind" value="lxc"><span><strong><?= $t('wizard_kind_lxc') ?></strong><small><?= $t('wizard_kind_lxc_help') ?></small></span></label>
</div>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, ['view' => 'create'])) ?>"><?= $t('back') ?></a><button><?= $t('continue') ?> →</button></div>
</form>
<?php elseif ($step === 'review' && $draft): ?>
<?php require __DIR__.'/wizard-review-heading.php'; ?>
<dl class="review-list"><dt><?= $t($providerId === 'proxmox' ? 'node' : 'environment') ?></dt><dd><?= $escape($targets[$target] ?? $target) ?></dd>
<?php if ($providerId === 'proxmox'): ?><dt><?= $t('resource_kind') ?></dt><dd><?= $t($kind === 'vm' ? 'wizard_kind_vm' : 'wizard_kind_lxc') ?></dd><?php endif ?>
<?php foreach ($draft['values'] as $key => $value): if (!isset($fields[$key])) continue; ?><dt><?= $t($fields[$key]['label']) ?></dt><dd><?php if ($fields[$key]['type']==='password'): ?><?= $t($value!==''?'mg_secret_supplied':'mg_secret_unchanged') ?><?php elseif ($key === 'compose'): ?><pre><?= $escape($value) ?></pre><?php elseif ($fields[$key]['type'] === 'checkbox'): ?><?= $t($value === '1' ? 'enabled' : 'disabled') ?><?php else: ?><?= $escape($fields[$key]['options'][$value] ?? ($value === '' ? '—' : $value)) ?><?php endif ?></dd><?php endforeach ?></dl>
<p class="muted"><?= $t($kind === 'stack' ? 'stack_execution_notice' : 'resource_check_notice') ?></p>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $t('resource_read_only') ?></p><?php endif ?>
<?php if (!$draftUsable): ?><p class="alert"><?= $t('wizard_draft_spent') ?></p><?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, ['view' => 'create', 'kind' => $kind, 'target' => $target])) ?>"><?= $t('back') ?></a><button <?= ActionPolicy::readOnly() || !$draftUsable ? 'disabled' : '' ?>><?= $t('create_resource') ?></button></div>
</form>
<?php else: ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="review">
<div class="form-grid">
<?php foreach ($fields as $key => $field): ?>
<label class="<?= $field['type'] === 'textarea' ? 'span-full' : '' ?> <?= $field['type'] === 'checkbox' ? 'checkbox' : '' ?>">
<?php if ($field['type'] !== 'checkbox'): ?><?= $t($field['label']) ?><?php else: ?><input type="hidden" name="<?= $key ?>" value="0"><?php endif ?>
<?php if ($field['type'] === 'select'): ?>
<select name="<?= $key ?>" <?= ($field['required'] ?? false) ? 'required' : '' ?>><option value=""><?= $t('select_option') ?></option><?php foreach ($field['options'] as $id => $label): ?><option value="<?= $escape($id) ?>" <?= ($values[$key] ?? '') === (string) $id ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach ?></select>
<?php elseif ($field['type'] === 'textarea'): ?>
<textarea name="<?= $key ?>" rows="<?= $key === 'compose' ? '12' : '3' ?>" <?= ($field['required'] ?? false) ? 'required' : '' ?>><?= $escape($values[$key] ?? '') ?></textarea>
<?php else: ?>
<input type="<?= $field['type'] ?>" name="<?= $key ?>" <?= $field['type'] === 'checkbox' ? 'value="1"'.(($values[$key]??'')==='1'?' checked':'') : 'value="' . $escape($field['type']==='password'?'':($values[$key] ?? '')) . '"' ?> <?= ($field['required'] ?? false) ? 'required' : '' ?> <?= isset($field['min']) ? 'min="' . $field['min'] . '" max="' . $field['max'] . '"' : '' ?> placeholder="<?= $escape($field['placeholder'] ?? '') ?>">
<?php if ($field['type'] === 'checkbox'): ?><?= $t($field['label']) ?><?php endif ?>
<?php endif ?><?php if(!empty($field['help'])): ?><small class="muted"><?= $t($field['help']) ?></small><?php endif ?></label>
<?php endforeach ?></div>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, $providerId === 'proxmox' ? ['view' => 'create', 'target' => $target] : ['view' => 'create', 'kind' => $kind])) ?>"><?= $t('back') ?></a><button <?= !$canPrepare ? 'disabled' : '' ?>><?= $t('prepare_draft') ?> →</button></div>
</form>
<?php endif ?>
</section>
