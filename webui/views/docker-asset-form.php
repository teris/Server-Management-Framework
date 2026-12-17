<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Csrf, View};

$escape = View::escape(...);
$t = View::t(...);
$instanceId = $instanceId ?? 'default';
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $t('resources') ?></p><h1><?= $t($action) ?></h1>
<p class="muted"><?= $t('docker_asset_form_help') ?></p></div>
</div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel">
<form method="post">
<?= Csrf::field() ?>
<input type="hidden" name="prepare" value="1">
<?php if ($action === 'pull_image'): ?>
<label><?= $t('docker_image_ref') ?>
<input name="image" required maxlength="200" value="<?= $escape($fields['image'] ?? '') ?>" placeholder="nginx" pattern="[A-Za-z0-9][A-Za-z0-9._/:\\-]{0,200}">
</label>
<label><?= $t('docker_image_tag') ?>
<input name="tag" maxlength="64" value="<?= $escape($fields['tag'] ?? '') ?>" placeholder="latest">
</label>
<?php elseif ($action === 'create_volume'): ?>
<label><?= $t('name') ?>
<input name="name" required maxlength="128" value="<?= $escape($fields['name'] ?? '') ?>" pattern="[A-Za-z0-9][A-Za-z0-9_.\\-]{0,127}">
</label>
<?php elseif ($action === 'create_network'): ?>
<label><?= $t('name') ?>
<input name="name" required maxlength="128" value="<?= $escape($fields['name'] ?? '') ?>" pattern="[A-Za-z0-9][A-Za-z0-9_.\\-]{0,127}">
</label>
<label><?= $t('docker_network_driver') ?>
<input name="driver" maxlength="32" value="<?= $escape(($fields['driver'] ?? '') !== '' ? $fields['driver'] : 'bridge') ?>" placeholder="bridge">
</label>
<?php endif ?>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<div class="form-actions">
<a class="button secondary" href="<?= $escape(View::url('docker', ['instance' => $instanceId])) ?>"><?= $t('cancel') ?></a>
<button <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('continue') ?></button>
</div>
</form>
</section>
