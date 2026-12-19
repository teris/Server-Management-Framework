<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy,ProxmoxManagement,ProxmoxProtection,View};
$escape=View::escape(...);$t=static fn(string $key,array $parameters=[]):string=>View::t($key,$parameters,'proxmox');
$link=static fn(array $extra=[]):string=>View::url('proxmox',ProxmoxManagement::args($guest,$extra));
$manage=static function(string $op,array $extra=[])use($guest,$escape,$t,$auth):void{if(!$auth->allows('operate'))return;?><a class="button secondary" data-management-modal href="<?= $escape(View::url('proxmox',ProxmoxManagement::args($guest,['view'=>'manage','operation'=>$op]+$extra))) ?>"><?= $t('pve_action_'.$op) ?></a><?php };
?>
<div class="page-heading detail-header"><div><p class="eyebrow"><?= $t($guest['type']==='qemu'?'virtual_machine':'lxc_container') ?> · <?= $escape($guest['id'].' / '.$guest['node']) ?></p><h1><?= $escape($guest['name']) ?></h1></div><div class="heading-actions list-toolbar"><a class="button secondary" href="?route=proxmox"><?= $t('overview') ?></a><span class="badge status-badge <?= $escape($guest['status'] ?? '') ?>"><?= $t(($guest['status'] ?? '') !== '' ? $guest['status'] : 'unavailable') ?></span></div></div>
<nav class="tabs"><?php foreach(['overview','resources','network','snapshots','backups','logs','console'] as $name): ?><a href="<?= $escape($link(['tab'=>$name])) ?>" class="<?= $tab===$name?'active':'' ?>"><?= $t('pve_tab_'.$name) ?></a><?php endforeach ?></nav>
<?php foreach($warnings as $message): ?><p class="alert" role="status" data-guest-source-warning="<?= $message==='pve_detail_status_unavailable'?'status':'config' ?>"><?= $t($message) ?></p><?php endforeach ?>
<?php if($warning): ?><p class="alert"><?= $t($warning) ?></p><?php endif ?>
<?php if($tab==='overview'): ?>
<section class="panel"><h2><?= $t('actions') ?></h2><div class="form-actions"><?php if(!$guest['template']&&$auth->allows('operate')): foreach(['start','shutdown','reboot','delete'] as $action): $running=$guest['status']==='running';$blocked=ActionPolicy::readOnly()||(in_array($action,['start','delete'],true)?$running:!$running); ?><?php if($blocked): ?><button class="secondary" disabled><?= $t($action) ?></button><?php else: ?><a class="button secondary" href="<?= $escape($link(['view'=>'action','action'=>$action])) ?>"><?= $t($action) ?></a><?php endif ?><?php endforeach; if($running)$manage('stop'); endif; $manage('clone'); if(!$guest['template']&&$guest['status']==='stopped')$manage('template'); ?></div><p class="muted"><?= $t('pve_async_notice') ?></p></section>
<?php require __DIR__.'/management-summary.php'; ?>
<?php elseif($tab==='resources'): ?>
<section class="panel"><h2><?= $t('pve_configuration') ?></h2><div class="form-actions"><?php $manage('config');$manage('resize'); ?></div><p class="muted"><?= $t('pve_hotplug_notice') ?></p></section>
<?php require __DIR__.'/management-summary.php'; ?>
<section class="panel"><h2><?= $t('pve_pending') ?></h2><?php
$pendingRows=[];$pendingClasses=[];
foreach($extra as $item){
    if(!is_array($item)||!isset($item['key']))continue;
    $apply=ProxmoxManagement::applyClass((string)$item['key'],(string)$guest['type'],$config);
    $pendingRows[]=$item+['apply'=>$apply];
    $pendingClasses[]=$apply;
}
$pendingWorst=$pendingClasses?ProxmoxManagement::applyWorst($pendingClasses):'';
$needsShutdown=in_array($pendingWorst,[ProxmoxManagement::APPLY_SHUTDOWN,ProxmoxManagement::APPLY_COLD],true);
$running=$guest['status']==='running';
?><?php if(!$pendingRows): ?><p class="empty-note"><?= $t('pve_no_pending') ?></p><?php else: ?>
<?php if($pendingWorst): ?><p class="alert apply-summary" data-apply-summary="<?= $escape($pendingWorst) ?>"><?= $t('pve_apply_summary_'.$pendingWorst) ?></p><?php endif ?>
<?php if($needsShutdown&&$running&&$auth->allows('operate')&&!ActionPolicy::readOnly()): ?><p class="muted"><?= $t('pve_pending_shutdown_hint') ?> <a class="text-link" href="<?= $escape($link(['view'=>'action','action'=>'shutdown'])) ?>"><?= $t('shutdown') ?></a> · <a class="text-link" href="<?= $escape($link(['view'=>'manage','operation'=>'stop'])) ?>"><?= $t('pve_action_stop') ?></a></p>
<?php elseif($pendingWorst===ProxmoxManagement::APPLY_REBOOT&&$running&&$auth->allows('operate')&&!ActionPolicy::readOnly()): ?><p class="muted"><?= $t('pve_pending_reboot_hint') ?> <a class="text-link" href="<?= $escape($link(['view'=>'action','action'=>'reboot'])) ?>"><?= $t('reboot') ?></a></p>
<?php endif ?>
<div class="table-wrap"><table><thead><tr><th><?= $t('pve_setting') ?></th><th><?= $t('pve_current') ?></th><th><?= $t('pve_pending') ?></th><th><?= $t('pve_apply_after') ?></th></tr></thead><tbody><?php foreach($pendingRows as $item): ?><tr data-apply="<?= $escape($item['apply']) ?>"><td><?= $escape($item['key']) ?></td><td><?= $escape(is_scalar($item['value']??null)?$item['value']:'—') ?></td><td><?= $escape(is_scalar($item['pending']??null)?$item['pending']:'—') ?></td><td><span class="badge apply-<?= $escape($item['apply']) ?>"><?= $t('pve_apply_'.$item['apply']) ?></span></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<?php elseif($tab==='network'): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('pve_guest_network') ?></h2><?php $manage('network'); ?></div><div class="table-wrap"><table><thead><tr><th><?= $t('pve_interface') ?></th><th><?= $t('pve_configuration') ?></th><th><?= $t('actions') ?></th></tr></thead><tbody><?php foreach($config as $key=>$value): if(!preg_match('/^net[0-9]+$/D',$key))continue; ?><tr><td><?= $escape($key) ?></td><td class="breakable"><?= $escape($value) ?></td><td><?php $manage('network',['interface'=>$key]); ?></td></tr><?php endforeach ?></tbody></table></div><a class="text-link" href="<?= $escape(View::url('proxmox',['view'=>'node','node'=>$guest['node']])) ?>"><?= $t('pve_node_network') ?> →</a></section>
<?php elseif($tab==='snapshots'): ?>
<?php
$snapRows=ProxmoxProtection::snapshots($extra,time());$snapSummary=ProxmoxProtection::summary($snapRows,'snapshots');
$timeCell=static function(?int $time)use($escape):string{return $time===null?'—':'<time datetime="'.$escape(gmdate('c',$time)).'" data-timestamp="'.$escape(gmdate('Y-m-d H:i:s',$time)).'">'.$escape(gmdate('Y-m-d H:i:s',$time)).'</time>';};
?>
<section class="panel" data-pve-protection="snapshots" data-pve-protection-hint="<?= $escape($snapSummary['hint']) ?>">
<div class="metric-grid">
<section class="metric-card"><span><?= $t('pve_tab_snapshots') ?></span><strong><?= (int)$snapSummary['count'] ?></strong></section>
<section class="metric-card"><span><?= $t('pve_newest') ?></span><strong><?= $escape(ProxmoxProtection::ageText($snapSummary['newest']['age']??null)) ?></strong></section>
<section class="metric-card"><span><?= $t('pve_oldest') ?></span><strong><?= $escape(ProxmoxProtection::ageText($snapSummary['oldest']['age']??null)) ?></strong></section>
</div>
<?php if($snapSummary['hint']==='stale'): ?><p class="alert" role="status" data-pve-hint="stale"><?= $t('pve_snapshot_stale_hint',['days'=>(string)ProxmoxProtection::SNAPSHOT_STALE_DAYS]) ?></p><?php endif ?>
<p class="muted"><?= $t('pve_snapshot_not_backup') ?></p>
<?php if($auth->allows('operate')): ?><p class="muted" data-pve-confirm-hint><?= $t('pve_confirm_review_hint') ?></p><?php endif ?>
</section>
<?php if(!$snapRows): ?><p class="empty-note"><?= $t('pve_snapshots_empty') ?></p><?php endif ?>
<section class="panel"><div class="section-heading"><h2><?= $t('pve_tab_snapshots') ?></h2><?php $manage('snapshot_add'); ?></div><div class="table-wrap"><table><thead><tr><th><?= $t('name') ?></th><th><?= $t('pve_description') ?></th><th><?= $t('pve_created') ?></th><th><?= $t('pve_age') ?></th><th><?= $t('pve_parent') ?></th><th><?= $t('actions') ?></th></tr></thead><tbody><?php foreach($snapRows as $item): ?><tr data-pve-snapshot="<?= $escape($item['name']) ?>"><td><?= $escape($item['name']) ?><?php if($item['latest']): ?> <span class="badge"><?= $t('pve_latest') ?></span><?php endif ?><?php if($item['vmstate']): ?> <span class="badge"><?= $t('pve_with_ram') ?></span><?php endif ?></td><td><?= $escape($item['description']) ?></td><td><?= $timeCell($item['time']) ?></td><td><?= $escape(ProxmoxProtection::ageText($item['age'])) ?><?php if($item['stale']): ?> <span class="badge"><?= $t('pve_stale') ?></span><?php endif ?></td><td><?= $escape($item['parent']!==''?$item['parent']:'—') ?></td><td><div class="form-actions"><?php $manage('snapshot_rollback',['snapshot'=>$item['name']]);$manage('snapshot_delete',['snapshot'=>$item['name']]); ?></div></td></tr><?php endforeach ?></tbody></table></div></section>
<?php elseif($tab==='backups'): ?>
<?php
$backupRows=ProxmoxProtection::backups($extra,time());$backupSummary=ProxmoxProtection::summary($backupRows,'backups');
$timeCell=static function(?int $time)use($escape):string{return $time===null?'—':'<time datetime="'.$escape(gmdate('c',$time)).'" data-timestamp="'.$escape(gmdate('Y-m-d H:i:s',$time)).'">'.$escape(gmdate('Y-m-d H:i:s',$time)).'</time>';};
?>
<section class="panel" data-pve-protection="backups" data-pve-protection-hint="<?= $escape($backupSummary['hint']) ?>">
<div class="metric-grid">
<section class="metric-card"><span><?= $t('pve_tab_backups') ?></span><strong><?= (int)$backupSummary['count'] ?></strong></section>
<section class="metric-card"><span><?= $t('pve_newest') ?></span><strong><?= $escape(ProxmoxProtection::ageText($backupSummary['newest']['age']??null)) ?></strong></section>
<section class="metric-card"><span><?= $t('pve_backup_total_size') ?></span><strong><?= $escape(View::bytes($backupSummary['total_size'])) ?></strong></section>
<section class="metric-card"><span><?= $t('storage') ?></span><strong><?= $escape($backupSummary['storages']?implode(', ',$backupSummary['storages']):'—') ?></strong></section>
</div>
<?php if($backupSummary['hint']==='none'): ?><p class="alert" role="status" data-pve-hint="none"><?= $t('pve_backup_none_hint') ?></p>
<?php elseif($backupSummary['hint']==='stale'): ?><p class="alert" role="status" data-pve-hint="stale"><?= $t('pve_backup_stale_hint',['days'=>(string)ProxmoxProtection::BACKUP_STALE_DAYS]) ?></p><?php endif ?>
<?php if($auth->allows('operate')): ?><p class="muted" data-pve-confirm-hint><?= $t('pve_confirm_review_hint') ?></p><?php endif ?>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('pve_tab_backups') ?></h2><?php $manage('backup'); ?></div><div class="table-wrap"><table><thead><tr><th><?= $t('pve_backup_file') ?></th><th><?= $t('storage') ?></th><th><?= $t('pve_created') ?></th><th><?= $t('pve_age') ?></th><th><?= $t('pve_format') ?></th><th><?= $t('disk') ?></th></tr></thead><tbody><?php foreach($backupRows as $item): ?><tr data-pve-backup="<?= $escape($item['storage']) ?>"><td class="breakable"><?= $escape($item['volid']) ?><?php if($item['latest']): ?> <span class="badge"><?= $t('pve_latest') ?></span><?php endif ?><?php if($item['protected']): ?> <span class="badge"><?= $t('pve_protected') ?></span><?php endif ?><?php if($item['notes']!==''): ?><br><span class="muted"><?= $escape($item['notes']) ?></span><?php endif ?></td><td><?= $escape($item['storage']) ?></td><td><?= $timeCell($item['time']) ?></td><td><?= $escape(ProxmoxProtection::ageText($item['age'])) ?></td><td><?= $escape($item['format']!==''?$item['format']:'—') ?></td><td><?= $escape(View::bytes($item['size'])) ?></td></tr><?php endforeach ?></tbody></table></div><?php if(!$backupRows): ?><p class="empty-note"><?= $t('pve_backups_empty') ?></p><?php endif ?></section><?php elseif($tab==='logs'): ?>
<section class="panel"><h2><?= $t('pve_tasks') ?></h2><div class="table-wrap"><table><thead><tr><th><?= $t('pve_task_type') ?></th><th><?= $t('state') ?></th><th><?= $t('pve_started') ?></th><th><?= $t('details') ?></th></tr></thead><tbody><?php foreach($extra as $item): ?><tr><td><?= $escape($item['type']??'') ?></td><td><?= $escape($item['status']??'—') ?></td><td><time data-timestamp="<?= $escape($item['starttime']??'') ?>"><?= $escape($item['starttime']??'') ?></time></td><td><a href="<?= $escape($link(['view'=>'manage','operation'=>'task_log','upid'=>$item['upid']??''])) ?>"><?= $t('pve_open_log') ?></a></td></tr><?php endforeach ?></tbody></table></div></section>
<?php else: ?><section class="panel"><h2><?= $t('pve_tab_console') ?></h2><p><?= $t('pve_console_help') ?></p><?php if($console!==''): ?><a class="button" href="<?= $escape($console) ?>" target="_blank" rel="noopener noreferrer"><?= $t('pve_console_open') ?></a><?php endif ?></section><?php endif ?>
