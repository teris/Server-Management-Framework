<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...); $t = View::t(...);
$needsWrite = !($readOnlyAction ?? false);
?>
<div class="page-heading"><div><p class="eyebrow"><?= View::t('module_title', module: $providerId) ?></p><h1><?= $t('confirm_action') ?></h1><p class="muted"><?= View::t('home_confirm_help', module: $providerId) ?></p></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel wizard-panel">
<?php require __DIR__.'/wizard-review-heading.php'; ?>
<dl class="review-list">
<dt><?= $t('target') ?></dt><dd><?= $escape($target['name']) ?></dd>
<dt><?= $t('identifier') ?></dt><dd><code><?= $escape($target['id']) ?></code></dd>
<dt><?= $t('operation') ?></dt><dd><?= View::t('home_action_'.$action, module: $providerId) ?></dd>
</dl>
<?php if ($deleteLike): ?><p class="alert error"><?= $t('delete_warning') ?></p><?php endif ?>
<?php if ($needsWrite && ActionPolicy::readOnly()): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="intent_token" value="<?= $escape($intent['token']) ?>">
<?php foreach ($fields as $name => $value): if ($value === '') continue; ?><input type="hidden" name="<?= $escape($name) ?>" value="<?= $escape($value) ?>"><?php endforeach ?>
<?php if ($deleteLike): ?><label><?= $t('confirm_target_name') ?><input name="target_name" required autocomplete="off"></label><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= ($needsWrite && ActionPolicy::readOnly()) ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId)) ?>"><?= $t('cancel') ?></a>
<button class="<?= $deleteLike ? 'danger' : '' ?>" <?= ($needsWrite && ActionPolicy::readOnly()) ? 'disabled' : '' ?>><?= View::t('home_action_'.$action, module: $providerId) ?></button></div>
</form></section>
