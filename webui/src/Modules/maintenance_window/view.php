<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Csrf, View};

$escape = View::escape(...);
$t = static fn (string $key, array $params = []): string => View::t($key, $params, module: 'maintenance_window');
$core = View::t(...);
$canConfigure = $auth->allows('configure') && !ActionPolicy::readOnly();
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?></p><h1><?= $t('module_title') ?></h1>
<p class="muted"><?= $t('mw_description') ?></p></div>
</div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($notice === 'mw_saved'): ?><p role="status" class="alert"><?= $t('mw_saved') ?></p><?php endif ?>

<section class="panel">
<h2><?= $t('mw_status') ?></h2>
<p><span class="badge <?= $active ? 'warning' : 'online' ?>"><?= $t($active ? 'mw_active' : 'mw_inactive') ?></span>
<?php if ($config['label'] !== ''): ?> · <?= $escape($config['label']) ?><?php endif ?></p>
<?php if ($config['starts_at']): ?><p class="muted"><?= $t('mw_starts') ?>: <time data-timestamp="<?= (int) $config['starts_at'] ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $config['starts_at'])) ?> UTC</time></p><?php endif ?>
<?php if ($config['ends_at']): ?><p class="muted"><?= $t('mw_ends') ?>: <time data-timestamp="<?= (int) $config['ends_at'] ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $config['ends_at'])) ?> UTC</time></p><?php endif ?>
</section>

<?php if ($lastEvent): ?>
<section class="panel">
<h2><?= $t('mw_last_event') ?></h2>
<p><code><?= $escape((string) ($lastEvent['type'] ?? '')) ?></code>
· <?= !empty($lastEvent['during_window']) ? $t('mw_during_window') : $t('mw_outside_window') ?></p>
</section>
<?php endif ?>

<?php if ($canConfigure): ?>
<section class="panel">
<h2><?= $t('mw_configure') ?></h2>
<form method="post">
<?= Csrf::field() ?>
<label class="checkbox"><input type="checkbox" name="window_enabled" value="1" <?= $config['enabled'] ? 'checked' : '' ?>> <?= $t('mw_enable_window') ?></label>
<label><?= $t('mw_label') ?><input name="label" maxlength="80" value="<?= $escape($config['label']) ?>"></label>
<label><?= $t('mw_starts') ?> (UTC)
<input name="starts_at" placeholder="2026-12-18 02:00" value="<?= $config['starts_at'] ? $escape(gmdate('Y-m-d H:i', (int) $config['starts_at'])) : '' ?>">
</label>
<label><?= $t('mw_ends') ?> (UTC)
<input name="ends_at" placeholder="2026-12-18 04:00" value="<?= $config['ends_at'] ? $escape(gmdate('Y-m-d H:i', (int) $config['ends_at'])) : '' ?>">
</label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required> <?= $core('confirmed_change') ?></label>
<button><?= $core('save') ?></button>
</form>
</section>
<?php endif ?>
