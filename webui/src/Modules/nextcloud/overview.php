<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
?>
<div class="metric-grid"><?php foreach(['account','status'] as $area): $read=$state[$area]; ?><section class="metric-card"><h2><?= $h('nc_area_'.$area) ?></h2><?php if(!$read['ok']): ?><p class="alert" role="alert"><?= $h($read['error']) ?></p><?php elseif($area==='account'): ?><strong><?= $h('connected') ?></strong><p><?= $escape($read['data']['id']) ?></p><?php else: ?><strong><?= $escape($read['data']['version']) ?></strong><p><?= $h($read['data']['maintenance']===null?'nc_state_unknown':($read['data']['maintenance']?'nc_maintenance_on':'nc_maintenance_off')) ?></p><?php if($read['data']['upgrade']===true): ?><p class="alert"><?= $h('nc_upgrade_needed') ?></p><?php endif ?><?php endif ?></section><?php endforeach ?></div>
<p class="muted"><?= $h('nc_overview_scope') ?></p>
<div class="settings-grid"><?php foreach(['users','groups'] as $kind): $read=$state[$kind]; ?><section class="panel resource-panel"><div class="section-heading"><h2><?= $h('nc_tab_'.$kind) ?></h2><a class="text-link" href="<?= $escape(View::url('nextcloud',['view'=>$kind])) ?>"><?= $h('nc_open_'.$kind) ?> →</a></div>
<?php if(!$read['ok']): ?><p class="alert error" role="alert"><?= $h($read['error']) ?></p>
<?php else: $items=array_slice($read['data']['ids'],0,5); ?><p class="muted"><?= $h('nc_preview_notice') ?></p><?php require __DIR__.'/identifiers.php'; ?><?php if(!$items): ?><p class="empty-note" data-nextcloud-empty><?= $h('nc_'.$kind.'_empty') ?></p><?php endif ?><?php endif ?></section><?php endforeach ?></div>
