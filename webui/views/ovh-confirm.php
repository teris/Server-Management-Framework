<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...); $t = View::t(...);
$module = 'ovh';
?>
<div class="page-heading"><div><p class="eyebrow"><?= View::t('module_title', module: $module) ?></p><h1><?= $t('confirm_action') ?></h1><p class="muted"><?= View::t('ovh_confirm_help', module: $module) ?></p></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel wizard-panel">
<?php require __DIR__.'/wizard-review-heading.php'; ?>
<dl class="review-list">
<dt><?= $t('target') ?></dt><dd><?= $escape($target['name']) ?></dd>
<dt><?= $t('identifier') ?></dt><dd><code><?= $escape($target['id']) ?></code></dd>
<dt><?= $t('operation') ?></dt><dd><?= View::t('ovh_action_'.$action, module: $module) ?></dd>
</dl>
<?php if ($action === 'dns_refresh'): ?><p class="alert"><?= View::t('ovh_dns_refresh_impact', module: $module) ?></p><?php endif ?>
<?php if (in_array($action, ['reboot_vps', 'reboot_dedicated'], true)): ?><p class="alert error"><?= View::t('ovh_reboot_warning', module: $module) ?></p><?php endif ?>
<?php if ($action === 'dns_bulk' && !empty($bulkPreview)): ?>
<p class="muted"><?= View::t('ovh_dns_bulk_confirm_help', module: $module) ?></p>
<div class="table-wrap"><table><thead><tr>
<th><?= View::t('ovh_dns_subdomain', module: $module) ?></th>
<th><?= View::t('ovh_dns_type', module: $module) ?></th>
<th><?= View::t('ovh_dns_target', module: $module) ?></th>
<th>TTL</th>
</tr></thead><tbody>
<?php foreach ($bulkPreview as $row): ?><tr>
<td><strong><?= $escape($row['subDomain'] !== '' ? $row['subDomain'] : '@') ?></strong></td>
<td><?= $escape($row['fieldType']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td>
<td><?= (int) $row['ttl'] ?></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php if ($deleteLike): ?><p class="alert error"><?= $t('delete_warning') ?></p><?php endif ?>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="intent_token" value="<?= $escape($intent['token']) ?>">
<?php foreach ($fields as $name => $value): if ($value === '') continue; ?><input type="hidden" name="<?= $escape($name) ?>" value="<?= $escape($value) ?>"><?php endforeach ?>
<?php if ($deleteLike): ?><label><?= $t('confirm_target_name') ?><input name="target_name" required autocomplete="off"></label><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<div class="form-actions"><a class="button secondary" href="<?= $escape(View::url('ovh', $cancelView)) ?>"><?= $t('cancel') ?></a>
<button class="<?= $deleteLike ? 'danger' : '' ?>" <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= View::t('ovh_action_'.$action, module: $module) ?></button></div>
</form></section>
