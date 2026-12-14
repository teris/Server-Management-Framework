<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, View};
$escape = View::escape(...);
$t = static fn (string $key): string => View::t($key, module: $module);
$core = View::t(...);
$canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
$canOperate = $auth->allows('operate');
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p><h1><?= $t('module_title') ?></h1><p class="muted"><?= $t('workspace_description') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url($module, ['refresh' => '1'])) ?>">↻ <?= $core('refresh') ?></a>
<?php if ($auth->allows('configure')): ?><a class="button secondary" href="<?= $escape(View::url($module, ['view' => 'api'])) ?>"><?= $core('api_tools') ?></a><?php endif ?>
</div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error === 'provider_error' ? $core('provider_error') : $error) ?></p><?php endif ?>
<?php if (!$snapshot['ok']): ?><section class="panel empty-state"><h2><?= $core('unavailable') ?></h2><p><?= $core('provider_error') ?></p></section>
<?php else: ?>
<div class="metric-grid">
<?php foreach ($snapshot['metrics'] as $metric): ?>
<section class="metric-card"><span><?= $t($metric['label']) === $metric['label'] ? $core($metric['label']) : $t($metric['label']) ?></span><strong><?= (int) $metric['value'] ?></strong></section>
<?php endforeach ?>
</div>
<section class="panel"><div class="section-heading"><h2><?= $t('home_quick_actions') ?></h2></div>
<?php if ($module === 'opengamepanel'): ?>
<p class="muted"><?= $t('home_ogp_help') ?></p>
<?php if ($snapshot['agents']): ?><ul><?php foreach ($snapshot['agents'] as $agent): ?><li><code><?= $escape($agent) ?></code></li><?php endforeach ?></ul><?php endif ?>
<div class="form-grid">
<?php foreach (['start_game_server' => false, 'stop_game_server' => false, 'restart_game_server' => false, 'game_server_status' => true] as $action => $readAction): ?>
<form method="get" action="?"><input type="hidden" name="route" value="<?= $escape($module) ?>"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="<?= $escape($action) ?>">
<label><?= $t('home_home_id') ?><input name="home_id" maxlength="64" <?= $canOperate ? 'required' : 'disabled' ?>></label>
<label><?= $t('home_ip_id') ?><input name="ip_id" maxlength="64" <?= $canOperate ? '' : 'disabled' ?>></label>
<label><?= $t('home_server_id') ?><input name="server_id" maxlength="64" <?= $canOperate ? '' : 'disabled' ?>></label>
<button class="<?= str_contains($action, 'stop') ? 'danger' : '' ?>" <?= (!$canOperate || (!$readAction && !$canWrite)) ? 'disabled' : '' ?>><?= $t('home_action_'.$action) ?></button>
</form>
<?php endforeach ?>
</div>
<?php else: ?>
<p class="muted"><?= $t('home_le_help') ?></p>
<?php if ($snapshot['certificates']): ?><ul><?php foreach (array_slice($snapshot['certificates'], 0, 25) as $name): ?><li><code><?= $escape($name) ?></code></li><?php endforeach ?></ul><?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
<div class="form-grid">
<form method="get" action="?"><input type="hidden" name="route" value="<?= $escape($module) ?>"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="renew_certificate">
<label><?= $t('home_certificate_id') ?><input name="certificateId" maxlength="253" <?= $canWrite ? 'required' : 'disabled' ?>></label>
<label class="checkbox"><input type="checkbox" name="dryRun" value="1" <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_dry_run') ?></label>
<button <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_action_renew_certificate') ?></button></form>
<form method="get" action="?"><input type="hidden" name="route" value="<?= $escape($module) ?>"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="archive_certificate">
<label><?= $t('home_certificate_name') ?><input name="name" maxlength="253" <?= $canWrite ? 'required' : 'disabled' ?>></label>
<button <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_action_archive_certificate') ?></button></form>
<form method="get" action="?"><input type="hidden" name="route" value="<?= $escape($module) ?>"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="delete_certificate">
<label><?= $t('home_certificate_name') ?><input name="name" maxlength="253" <?= $canWrite ? 'required' : 'disabled' ?>></label>
<button class="danger" <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_action_delete_certificate') ?></button></form>
</div>
<?php endif ?>
</section>
<section class="panel"><a class="text-link" href="<?= $escape(View::url($module, ['view' => 'api'])) ?>"><?= $core('api_tools') ?> →</a></section>
<?php endif ?>
