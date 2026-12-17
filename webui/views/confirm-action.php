<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...); $t = View::t(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('resources') ?></p><h1><?= $t('confirm_action') ?></h1><p class="muted"><?= $t('confirm_action_description') ?></p></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel wizard-panel">
<?php require __DIR__.'/wizard-review-heading.php'; ?>
<dl class="review-list"><dt><?= $t('target') ?></dt><dd><?= $escape($target['name']) ?></dd><dt><?= $t('identifier') ?></dt><dd><?= $escape($target['id']) ?></dd><dt><?= $t('operation') ?></dt><dd><?= $t($action) ?></dd></dl>
<?php if ($action === 'delete'): ?><p class="alert error"><?= $t('delete_warning') ?></p><?php endif ?>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="intent_token" value="<?= $escape($intent['token']) ?>">
<?php if ($action === 'delete'): ?><label><?= $t('confirm_target_name') ?><input name="target_name" required autocomplete="off"></label><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<?php
$cancelQuery = [];
if (isset($instanceId) && is_string($instanceId) && $instanceId !== '') {
    $cancelQuery['instance'] = $instanceId;
} elseif (isset($parameters['instance']) && is_string($parameters['instance']) && $parameters['instance'] !== '') {
    $cancelQuery['instance'] = $parameters['instance'];
}
if (isset($parameters['environment']) && is_string($parameters['environment']) && $parameters['environment'] !== '') {
    $cancelQuery['environment'] = $parameters['environment'];
}
?>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, $cancelQuery)) ?>"><?= $t('cancel') ?></a><button class="<?= str_contains($action, 'delete') ? 'danger' : '' ?>" <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t($action) ?></button></div>
</form></section>
