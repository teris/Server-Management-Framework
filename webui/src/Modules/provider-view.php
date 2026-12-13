<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...); $t = View::t(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('developer_tools') ?></p><h1><?= View::t('module_title', module: $route['language_module']) ?></h1><p class="muted"><?= $t('advanced_hint') ?></p></div></div>
<?php if (in_array($route['provider'], ['proxmox','portainer','opensearch'], true)): ?><a class="text-link back-link" href="<?= $escape(View::url($route['provider'])) ?>">← <?= $t('overview') ?></a><?php endif ?>
<?php if ($error !== null): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel"><form method="post"><?= Csrf::field() ?>
<label><?= $t('operation') ?><select name="operation" id="operation" required>
<?php foreach ($operations as $id => $operation): $read = $operation['method'] === 'GET' || ($operation['read_only'] ?? false); ?>
<option value="<?= $escape($id) ?>" data-body="<?= isset($operation['body']) ? '1' : '0' ?>" data-path="<?= $escape($operation['path']) ?>" data-method="<?= $escape($operation['method']) ?>" data-readonly="<?= $read ? '1' : '0' ?>" <?= $selected === $id ? 'selected' : '' ?>><?= View::t('operation_' . $id, module: $route['language_module']) ?></option>
<?php endforeach ?></select></label>
<p id="operation-path" class="endpoint"></p>
<label id="path-parameters"><?= $t('path_parameters') ?><textarea name="path_parameters" rows="2" placeholder='{"id":"…"}'></textarea></label>
<?php if ($auth->allows('operate')): ?><label id="query-parameters"><?= $t('query_parameters') ?><textarea name="query" rows="2" placeholder="{}"></textarea></label><?php endif ?>
<label id="operation-body"><?= $t('payload_parameters') ?><textarea name="payload" rows="5" placeholder="{}"></textarea></label>
<div data-write-confirmation hidden><p class="alert"><?= $t(ActionPolicy::readOnly() ? 'read_only_notice' : 'confirm_action_description') ?></p><label class="checkbox"><input type="checkbox" name="confirm" value="1"><?= $t('confirmed_change') ?></label></div>
<button data-operation-submit data-readonly-mode="<?= ActionPolicy::readOnly() ? '1' : '0' ?>"><?= $t('execute') ?></button>
</form></section>
<?php View::result($response); ?>
