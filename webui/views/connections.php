<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConfigManager, ConnectionWizard, Csrf, View};
$escape=View::escape(...);$t=View::t(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('connections') ?></h1><p class="muted"><?= $t('connection_description') ?></p></div><div class="heading-actions"><a class="button secondary" href="?route=config"><?= $t('configuration_json') ?></a><a class="button secondary" href="?route=providersetup"><?= $t('module_title', module: 'providersetup') ?></a><a class="button" href="?route=setup">＋ <?= $t('new_connection') ?></a></div></div>
<?php if($error):?><p class="alert error" role="alert"><?= $escape($error) ?></p><?php endif ?>
<?php if(is_array($bulkSummary ?? null)): ?>
<p class="alert" role="status"><?= $t('connection_bulk_summary', ['ok' => (string) $bulkSummary['ok'], 'fail' => (string) $bulkSummary['fail'], 'skipped' => (string) $bulkSummary['skipped']]) ?></p>
<?php endif ?>
<details class="panel connection-bulk-panel"><summary><?= $t('connection_bulk_actions') ?></summary>
<p class="muted"><?= $t('connection_bulk_panel_help') ?></p>
<div class="form-actions connection-bulk-toolbar">
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="bulk_test"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<button class="secondary" data-confirm="<?= $escape($t('connection_bulk_test_confirm')) ?>"><?= $t('connection_bulk_test') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="bulk_disable"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<button class="secondary" data-confirm="<?= $escape($t('connection_bulk_disable_confirm')) ?>"><?= $t('connection_bulk_disable') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="bulk_reset"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<button class="danger" data-confirm="<?= $escape($t('connection_bulk_reset_confirm')) ?>"><?= $t('connection_bulk_reset') ?></button></form>
</div>
</details>
<details class="panel"><summary><?= $t('connection_export') ?></summary><p class="muted"><?= $t('connection_export_help') ?></p><form method="post" action="?route=config&amp;download=1"><?= Csrf::field() ?><button class="secondary" data-confirm="<?= $escape($t('confirmed_change')) ?>"><?= $t('connection_export') ?></button></form></details>
<p class="muted"><?= $t('env_reference_help') ?></p>
<div class="connection-grid"><?php foreach($cards as $card):
$type=$card['type'];$instance=$card['instance'];$runtimeKey=$card['runtime_key'];$settings=$card['entry'];
$public=ConfigManager::publicEntry(is_array($settings)?$settings:[]);$enabled=($settings['enabled']??false)===true;
$health=$checks['connection-check:'.$runtimeKey]??null;$stale=$health&&($health['revision']??'')!==$revision;
$history=$histories[$runtimeKey]??[];$missing=$checklists[$runtimeKey]??[];
$display=$card['display_name'];
?>
<section class="panel connection-card" data-connection="<?= $escape($runtimeKey) ?>"><div class="section-heading"><span class="provider-symbol"><?= $escape(strtoupper(substr($type,0,2))) ?></span><span class="badge <?= $enabled?'online':'' ?>"><?= $t($enabled?'enabled':'disabled') ?></span></div>
<h2><?= $escape($display) ?></h2>
<p class="muted"><?= $escape(ConnectionWizard::label($type)) ?> · <code><?= $escape($instance) ?></code></p>
<p class="muted"><?= View::t('module_description',module:$type) ?></p>
<dl class="connection-details"><dt><?= $t('api_url') ?></dt><dd class="breakable"><?= $escape($public['endpoint']??$public['config_dir']??$public['socket']??'—') ?></dd><dt><?= $t('verify_certificate') ?></dt><dd><?= $t((($settings['tls']['verify_ssl']??true)===true)?'enabled':'disabled') ?></dd></dl>
<?php if($missing!==[]): ?><div class="connection-checklist" role="status"><p class="muted"><?= $t('connection_missing_title') ?></p><ul><?php foreach($missing as $field):
    $labelKey = $field === 'endpoint' ? 'api_url' : $field;
    $label = $t($labelKey); if ($label === $labelKey) { $label = $field; }
?><li><?= $t('connection_missing_field', ['field' => $label]) ?></li><?php endforeach ?></ul></div><?php else: ?><p class="muted"><?= $t('connection_checklist_ok') ?></p><?php endif ?>
<div data-connection-health role="status"><?php if ($health): ?><span class="badge <?= $stale?'unknown':($health['ok']?'online':'danger') ?>"><?= $t($stale?'connection_check_stale':($health['ok']?'connection_checked':($health['error']??'check_failed'))) ?></span><p><?= $t('connection_check_metrics',['status'=>$health['status'],'latency'=>number_format((float)$health['duration_ms'],1)]) ?></p><p class="muted"><?= $t('overview_checked') ?> <time datetime="<?= $escape(gmdate('c',(int)$health['checked_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s',(int)$health['checked_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s',(int)$health['checked_at'])) ?></time></p><?php else: ?><span class="muted"><?= $t('connection_unchecked') ?></span><?php endif ?></div>
<?php if($history!==[]): ?><details class="connection-history"><summary><?= $t('connection_history') ?></summary>
<ol class="connection-history-list"><?php foreach(array_reverse($history) as $row): ?>
<li><span class="badge <?= $row['ok']?'online':'danger' ?>"><?= $t($row['ok']?'connection_history_ok':'connection_history_fail') ?></span>
<?= $t('connection_check_metrics',['status'=>$row['status'],'latency'=>number_format($row['duration_ms'],1)]) ?>
· <time datetime="<?= $escape(gmdate('c',(int)$row['checked_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s',(int)$row['checked_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s',(int)$row['checked_at'])) ?></time></li>
<?php endforeach ?></ol></details><?php endif ?>
<div class="form-actions">
<a class="button secondary" href="<?= $escape(View::url('setup',['provider'=>$type,'instance'=>$instance])) ?>"><?= $t($enabled?'edit':'wizard_connect') ?></a>
<?php if($settings&&$enabled):?><form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="test"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="<?= $escape($instance) ?>"><button class="secondary"><?= $t('test_connection') ?></button></form><?php endif ?>
</div>
<?php if($settings):?>
<details class="connection-manage-panel"><summary><?= $t('connection_manage') ?></summary>
<div class="form-actions connection-manage-toolbar">
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="<?= $escape($instance) ?>"><input type="hidden" name="enabled" value="<?= $enabled?'0':'1' ?>">
<button class="secondary" data-confirm="<?= $escape($t($enabled ? 'connection_disable_confirm' : 'connection_enable_confirm')) ?>"><?= $t($enabled?'disable_connection':'enable_connection') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="<?= $escape($instance) ?>">
<button class="danger" data-confirm="<?= $escape($t('connection_reset_confirm')) ?>"><?= $t('connection_reset') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="duplicate"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="<?= $escape($instance) ?>">
<button class="secondary" data-confirm="<?= $escape($t('connection_duplicate_confirm')) ?>"><?= $t('connection_duplicate') ?></button></form>
<?php if($instance !== 'default' || count(array_filter($cards, static fn ($c) => $c['type'] === $type)) > 1): ?>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="<?= $escape($instance) ?>">
<button class="danger" data-confirm="<?= $escape($t('connection_delete_confirm')) ?>"><?= $t('connection_delete') ?></button></form>
<?php endif ?>
</div>
</details>
<?php endif ?>
</section><?php endforeach ?></div>
<details class="panel"><summary><?= $t('add_instance') ?></summary>
<p class="muted"><?= $t('add_instance_help') ?></p>
<div class="form-actions connection-bulk-toolbar"><?php foreach ($catalog as $type => $_): ?>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="add_instance"><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="provider" value="<?= $escape($type) ?>"><input type="hidden" name="instance" value="default">
<button class="secondary" data-confirm="<?= $escape($t('add_instance_confirm')) ?>"><?= $t('add_instance_for', ['provider' => ConnectionWizard::label($type)]) ?></button></form>
<?php endforeach ?></div>
</details>
