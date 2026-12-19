<?php
declare(strict_types=1);

use Smf\WebUi\Core\{InstanceContext, IspconfigWorkspace, IspconfigCrud, View};

$escape = View::escape(...);
$h = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'ispconfig');
$listUrl = static fn (string $kind): string => View::url('ispconfig', ['view'=>$kind === 'servers' ? 'configuration' : 'resources', 'entity'=>$kind]);
$table = static function (string $kind, array $rows, string $tableId) use ($escape, $h, $auth, $labels): void { ?>
<div class="table-wrap"><table id="<?= $escape($tableId) ?>" class="table-mobile-cards"><thead><tr><th><?= $h('name') ?></th><th><?= $h('state') ?></th><th><?= $h('hc_server') ?></th><th><?= $h('ic_assignment') ?></th><th><?= $h('details') ?></th></tr></thead><tbody>
<?php foreach ($rows as $item):
    $title = IspconfigWorkspace::title($kind, $item);
    $itemId = (string)$item[IspconfigWorkspace::ENTITIES[$kind]['id']];
    $serverId = (string)($item['server_id'] ?? '');
    $serverLabel = $serverId !== '' && $serverId !== '0' ? ($labels['servers'][$serverId] ?? $serverId) : '—';
    $assignment = IspconfigWorkspace::assignment($labels, $kind, $item);
    $searchBits = [$title, $itemId, $serverLabel, $assignment['label'] ?? '', $item['email'] ?? '', $item['username'] ?? ''];
?>
<tr data-resource-row data-search="<?= $escape(mb_strtolower(implode(' ', array_filter($searchBits, static fn ($v) => $v !== '' && $v !== null)))) ?>">
<td data-label="<?= $escape($h('name')) ?>"><a class="table-link" href="<?= $escape(IspconfigWorkspace::url($kind, $item)) ?>"><strong><?= $escape($title) ?></strong></a><small>#<?= $escape($itemId) ?><?php if (!empty($item['username']) && $item['username'] !== $title): ?> · <?= $escape($item['username']) ?><?php endif ?><?php if (!empty($item['email']) && $item['email'] !== $title): ?> · <?= $escape($item['email']) ?><?php endif ?></small></td>
<td data-label="<?= $escape($h('state')) ?>"><?php if (!empty($item['unavailable'])): ?><span class="badge status-badge warn"><?= $h('unavailable') ?></span><?php elseif (isset($item['active'])): ?><span class="badge status-badge <?= in_array($item['active'],['y','Y',1,'1',true],true)?'ok online':'muted offline' ?>"><?= $h(in_array($item['active'],['y','Y',1,'1',true],true)?'enabled':'disabled') ?></span><?php elseif ($kind === 'clients'): ?><?= $h(in_array($item['locked'] ?? '',['y','Y',1,'1',true],true) || in_array($item['canceled'] ?? '',['y','Y',1,'1',true],true) ? 'ic_locked' : 'enabled') ?><?php else: ?>—<?php endif ?></td>
<td data-label="<?= $escape($h('hc_server')) ?>"><?= $escape($serverLabel) ?></td>
<td data-label="<?= $escape($h('ic_assignment')) ?>"><?php if ($assignment !== null): ?><a class="text-link" href="<?= $escape(View::url('ispconfig', isset($assignment['group']) ? ['view'=>'detail','entity'=>'clients','group'=>$assignment['group']] : ['view'=>'detail','entity'=>$assignment['entity'],'id'=>$assignment['id']])) ?>"><?= $escape($assignment['label']) ?></a><?php else: ?>—<?php endif ?></td>
<td data-label="<?= $escape($h('details')) ?>" class="actions-cell"><a class="text-link" href="<?= $escape(IspconfigWorkspace::url($kind,$item)) ?>"><?= $h('details') ?> →</a><?php if(IspconfigCrud::canEdit($kind,$auth)): ?> <a data-management-modal class="text-link" href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'edit','entity'=>$kind,'id'=>$itemId])) ?>"><?= $h('ic_action_edit') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php };
?>
<div class="page-heading detail-header"><div><p class="eyebrow"><?= $h('workspace') ?></p><h1><?= $h('module_title') ?></h1><p class="muted"><?= $h('ic_description') ?></p>
<?= InstanceContext::switcherHtml('ispconfig', $instanceContext ?? ['instance' => 'default', 'display_name' => '', 'options' => []]) ?>
</div><div class="heading-actions list-toolbar"><a class="button secondary" href="<?= $escape(View::url('ispconfig',array_merge(array_intersect_key($_GET,array_flip(['view','entity','id','group','page','search','size','related_from','related_id','related_kind','related_page','related_search','related_size'])),['refresh'=>'1']))) ?>">↻ <?= $h('refresh') ?></a><?php if ($auth->allows('operate')): ?><a class="button" href="<?= $escape(View::url('ispconfig',['view'=>'wizard','kind'=>'website'])) ?>"><?= $h('hc_create_website') ?></a><a class="button secondary" href="<?= $escape(View::url('ispconfig',['view'=>'wizard','kind'=>'dns_zone'])) ?>"><?= $h('hc_create_dns_zone') ?></a><?php endif ?></div></div>
<nav class="tabs"><a class="<?= $view === '' ? 'active' : '' ?>" href="?route=ispconfig"><?= $h('overview') ?></a><a class="<?= in_array($view,['resources','detail'],true) && $entity !== 'servers' ? 'active' : '' ?>" href="<?= $escape($listUrl('websites')) ?>"><?= $h('ic_resources') ?></a><a class="<?= $entity === 'servers' ? 'active' : '' ?>" href="<?= $escape($listUrl('servers')) ?>"><?= $h('ic_configuration') ?></a><a class="<?= $view === 'logs' ? 'active' : '' ?>" href="?route=ispconfig&amp;view=logs"><?= $h('ic_logs') ?></a><?php if ($auth->allows('configure')): ?><a href="?route=ispconfig&amp;view=api"><?= $h('api_tools') ?></a><?php endif ?></nav>
<nav class="isp-resource-nav" aria-label="<?= $h('ic_resources') ?>"><?php foreach (IspconfigWorkspace::ENTITIES as $kind=>$spec): ?><a class="<?= $entity === $kind && $view !== 'logs' ? 'selected' : '' ?>" href="<?= $escape($listUrl($kind)) ?>"><?= $h('ic_entity_'.$kind) ?></a><?php endforeach ?></nav>
<?php if ($error): ?><p role="alert" class="alert error"><?= $h($error) ?></p><?php endif ?>
<?php if ($view === '' && is_array($overview)): ?>
<div class="metric-grid">
<?php foreach (['websites','clients','mailboxes','databases','mail_domains','zones','cron'] as $kind): ?>
<section class="metric-card"><span><?= $h('ic_entity_'.$kind) ?></span><strong><?= $overview['counts'][$kind] === null ? '—' : (int) $overview['counts'][$kind] ?></strong>
<a class="text-link" href="<?= $escape($listUrl($kind)) ?>"><?= View::t('view_all') ?> →</a></section>
<?php endforeach ?>
</div>
<section class="panel"><h2><?= $h('ic_quick_actions') ?></h2><div class="form-actions">
<?php if ($auth->allows('operate')): ?>
<a class="button" href="<?= $escape(View::url('ispconfig',['view'=>'wizard','kind'=>'website'])) ?>"><?= $h('hc_create_website') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>'mailboxes'])) ?>" data-management-modal><?= $h('ic_action_add') ?> · <?= $h('ic_entity_mailboxes') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>'databases'])) ?>" data-management-modal><?= $h('ic_action_add') ?> · <?= $h('ic_entity_databases') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>'cron'])) ?>" data-management-modal><?= $h('ic_action_add') ?> · <?= $h('ic_entity_cron') ?></a>
<?php endif ?>
</div></section>
<?php elseif ($record !== null): require __DIR__.'/detail.php';
elseif ($view === 'logs'): ?>
<section class="panel"><h2><?= $h('ic_logs') ?></h2><p class="muted"><?= $h('ic_logs_description') ?></p><?php if (!$activity): ?><p class="empty-note"><?= $h('no_activity') ?></p><?php else: ?><div class="table-wrap"><table><thead><tr><th><?= $h('activity') ?></th><th><?= $h('username') ?></th><th><?= $h('state') ?></th><th><?= $h('ic_timestamp') ?></th></tr></thead><tbody><?php foreach ($activity as $item): ?><tr><td><?= $h($item['action']) ?><small><?= $escape($item['target']) ?></small></td><td><?= $escape($item['actor']) ?></td><td><?= $h($item['status']==='success'?'successful':'failed') ?></td><td><time data-timestamp="<?= $escape($item['created_at']) ?>"><?= $escape($item['created_at']) ?></time></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></section>
<?php elseif (!$error): ?>
<section class="panel resource-panel"><div class="section-heading detail-header list-toolbar"><h2><?= $h('ic_entity_'.$entity) ?></h2><?php if(IspconfigCrud::canEdit($entity,$auth)): ?><a class="button" data-management-modal href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>$entity])) ?>"><?= $h('ic_action_add') ?></a><?php endif ?><span class="badge status-badge muted"><?= $result['ok'] ? $escape($total) : '—' ?></span></div>
<?php if (!$result['ok']): ?><p role="alert" class="alert error"><?= $h('ic_read_failed') ?></p>
<?php else: ?>
<?php if ($entity === 'clients'): ?><p class="muted"><?= $h('ic_client_search') ?></p><?php endif ?>
<?php $listState=$pagination;$listNames=['page'=>'page','search'=>'search','size'=>'size'];$listArgs=['route'=>'ispconfig','view'=>$view==='configuration'?'configuration':'resources','entity'=>$entity];if($source!==null)$listArgs+=['related_from'=>$source,'related_id'=>$sourceRecord[IspconfigWorkspace::ENTITIES[$source]['id']]];$listAnchor='';require __DIR__.'/list-search.php'; ?>
<?php if($sourceRecord!==null): ?><p class="muted"><a class="text-link" href="<?= $escape(IspconfigWorkspace::url($source,$sourceRecord)) ?>"><?= $h('ic_related_to',['name'=>IspconfigWorkspace::title($source,$sourceRecord)]) ?></a></p><?php endif ?>
<?php if ($result['limited'] ?? false): ?><p class="alert"><?= $h('ic_limited') ?></p><?php endif ?>
<?php $table($entity,$result['rows'],$entity === 'websites' ? 'hosting-websites' : 'ispconfig-resources'); ?>
<?php if (!$result['rows']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php endif ?>
<?php require __DIR__.'/list-pagination.php'; ?>
<?php endif ?></section>
<?php endif ?>
