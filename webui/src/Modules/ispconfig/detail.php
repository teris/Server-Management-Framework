<?php
declare(strict_types=1);

use Smf\WebUi\Core\{IspconfigWorkspace, IspconfigFields, IspconfigCrud, LanguageManager, View};

$label = static fn(string $field):string=>View::escape(IspconfigFields::label($entity,$field));
$value = static function (mixed $data) use ($h, $escape): string {
    if ($data === '[redacted]') return $h('ic_redacted');
    if ($data === null || $data === '') return '—';
    if (is_bool($data)) return $h($data ? 'enabled' : 'disabled');
    return $escape(is_array($data) ? json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) : $data);
};
?>
<section class="panel"><div class="section-heading detail-header"><div><p class="eyebrow"><?= $h('ic_entity_'.$entity) ?></p><h2><?= $escape(IspconfigWorkspace::title($entity,$record)) ?></h2></div><a class="button secondary" href="<?= $escape($listUrl($entity)) ?>"><?= $h('back') ?></a></div><p class="muted"><?= $h('ic_detail_description') ?></p><?php if(IspconfigCrud::canEdit($entity,$auth)): ?><div class="form-actions"><?php foreach(['edit','delete'] as $op): ?><a class="button secondary" data-management-modal href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>$op,'entity'=>$entity,'id'=>$record[IspconfigWorkspace::ENTITIES[$entity]['id']]])) ?>"><?= $h('ic_action_'.$op) ?></a><?php endforeach ?></div><?php endif ?></section>
<div class="isp-detail-grid">
<?php foreach (IspconfigWorkspace::groups($record) as $group=>$fields): ?>
<section class="panel"><h2><?= $h('ic_group_'.$group) ?></h2><dl class="isp-field-list">
<?php foreach ($fields as $field=>$data): $target = match ($field) { 'parent_domain_id'=>'websites', 'database_user_id','database_ro_user_id'=>'database_users', 'server_id'=>'servers', 'client_id'=>'clients', default=>null };
$refId = is_scalar($data) ? (string)$data : '';
$refLabel = match ($field) {
    'parent_domain_id' => $labels['websites'][$refId] ?? null,
    'database_user_id','database_ro_user_id' => $labels['databaseUsers'][$refId] ?? null,
    'server_id' => $labels['servers'][$refId] ?? null,
    'client_id' => $labels['clients'][$refId] ?? null,
    default => null,
};
$owner = ($field === 'sys_groupid' && $entity !== 'clients' && preg_match('/^[1-9][0-9]{0,9}$/D', $refId)) ? ($labels['owners'][$refId] ?? null) : null;
?>
<dt title="<?= $h(IspconfigFields::describe($entity,$field)['help']) ?>"><?= $label($field) ?> <span class="muted" aria-hidden="true">ⓘ</span></dt><dd><?php if ($target && preg_match('/^[1-9][0-9]{0,9}$/D',$refId)): ?><a class="text-link" href="<?= $escape(View::url('ispconfig',['view'=>'detail','entity'=>$target,'id'=>$refId])) ?>"><?= $escape($refLabel ?? $refId) ?> →</a>
<?php elseif (is_array($owner)): ?><a class="text-link" href="<?= $escape(View::url('ispconfig',['view'=>'detail','entity'=>'clients','id'=>$owner['id']])) ?>"><?= $escape($owner['label']) ?> →</a>
<?php elseif ($field === 'sys_groupid' && $entity !== 'clients' && preg_match('/^[1-9][0-9]{0,9}$/D',$refId)): ?><a class="text-link" href="<?= $escape(View::url('ispconfig',['view'=>'detail','entity'=>'clients','group'=>$refId])) ?>"><?= $h('ic_owner_group',['id'=>$refId]) ?> →</a>
<?php elseif (in_array($field,['active','locked','canceled','ssi','ssl','ssl_letsencrypt','cgi','suexec','remote_access','dkim','local_delivery','rewrite_to_https'],true) && in_array($data,['y','Y','n','N'],true)): ?><?= $h(in_array($data,['y','Y'],true)?'enabled':'disabled') ?>
<?php elseif (is_array($data) || (is_string($data) && (strlen($data)>180 || str_contains($data,"\n")))): ?><details><summary><?= $h('ic_expand_value') ?></summary><pre><?= $value($data) ?></pre></details>
<?php else: ?><?= $value($data) ?><?php endif ?></dd>
<?php endforeach ?></dl></section>
<?php endforeach ?></div>
<?php if ($versions !== null): ?>
<section class="panel"><h2><?= $h('ic_php_versions') ?></h2><p class="muted"><?= $h('ic_php_description') ?></p><?php if (!$versions['ok']): ?><p class="alert"><?= $h('ic_read_failed') ?></p><?php elseif (!$versions['rows']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php else: ?><div class="isp-detail-grid"><?php foreach ($versions['rows'] as $version): ?><dl class="isp-field-list"><?php foreach ($version as $field=>$data): ?><dt title="<?= $h(IspconfigFields::describe('php_versions',$field)['help']) ?>"><?= View::escape(IspconfigFields::label('php_versions',$field)) ?> <span class="muted" aria-hidden="true">ⓘ</span></dt><dd><?= $value($data) ?></dd><?php endforeach ?></dl><?php endforeach ?></div><?php endif ?></section>
<?php endif ?>
<?php if ($records !== null): ?>
<section class="panel"><div class="section-heading"><h2><?= $h('ic_dns_records') ?></h2><?php if(IspconfigCrud::canEdit('dns_records',$auth)): ?><a class="button secondary" data-management-modal href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>'dns_records','zone'=>$record['id']])) ?>"><?= $h('ic_record_add') ?></a><?php endif ?></div><?php if ($records['failed_types']): ?><p class="alert"><?= $h('ic_dns_partial',['types'=>implode(', ',$records['failed_types'])]) ?></p><?php endif ?><div class="table-wrap"><table><thead><tr><th><?= $h('name') ?></th><th><?= $h('ic_type') ?></th><th><?= $h('ic_value') ?></th><th><?= $h('ic_priority') ?></th><th><?= $h('ic_ttl') ?></th><th><?= $h('state') ?></th></tr></thead><tbody><?php foreach ($records['rows'] as $rr): ?><tr><td><?= $escape($rr['name'] ?? '') ?></td><td><?= $escape($rr['type'] ?? '') ?></td><td><?= $escape($rr['data'] ?? '') ?></td><td><?= $escape($rr['aux'] ?? '') ?></td><td><?= $escape($rr['ttl'] ?? '') ?></td><td><?= $escape($rr['active'] ?? '') ?><?php if(IspconfigCrud::canEdit('dns_records',$auth)&&isset($rr['id'])): foreach(['edit','delete'] as $op): ?> <a class="text-link" data-management-modal href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>$op,'entity'=>'dns_records','id'=>$rr['id'],'zone'=>$record['id'],'rrtype'=>strtolower($rr['type']??'a')])) ?>"><?= $h('ic_action_'.$op) ?></a><?php endforeach;endif ?></td></tr><?php endforeach ?></tbody></table></div><?php if (!$records['rows']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php endif ?></section>
<?php endif ?>
<?php foreach ($related as $kind=>$resource):
$selected=($_GET['related_kind']??'')===$kind;
$relatedSearch=$selected&&is_string($_GET['related_search']??null)?$_GET['related_search']:'';
$relatedPage=$selected?(filter_var($_GET['related_page']??0,FILTER_VALIDATE_INT)?:0):0;
$relatedSize=$selected?(filter_var($_GET['related_size']??25,FILTER_VALIDATE_INT)?:25):25;
$listState=IspconfigWorkspace::paginate($kind,$resource['rows'],$relatedSearch,$relatedPage,$relatedSize);
$listNames=['page'=>'related_page','search'=>'related_search','size'=>'related_size'];
$listArgs=['route'=>'ispconfig','view'=>'detail','entity'=>$entity,'id'=>$record[IspconfigWorkspace::ENTITIES[$entity]['id']],'related_kind'=>$kind];$listAnchor='#related-'.$kind;
$scoped=View::url('ispconfig',['view'=>'resources','entity'=>$kind,'related_from'=>$entity,'related_id'=>$record[IspconfigWorkspace::ENTITIES[$entity]['id']]]);
?>
<section class="panel" id="related-<?= $escape($kind) ?>"><div class="section-heading"><h2><?= $h('ic_entity_'.$kind) ?></h2>
<?php if(IspconfigCrud::canEdit($kind,$auth)): $context=$entity==='clients'?['client'=>$record['client_id'],'return_client'=>$record['client_id']]:($entity==='websites'?['website'=>$record['domain_id']]:[]); ?><a class="button secondary" data-management-modal href="<?= $escape(View::url('ispconfig',['view'=>'manage','operation'=>'add','entity'=>$kind]+$context)) ?>"><?= $h('ic_action_add') ?></a><?php endif ?>
<span class="badge"><?= $resource['ok']?count($resource['rows']):'—' ?></span></div>
<?php if(!$resource['ok']): ?><p class="alert"><?= $h($resource['error']??'ic_read_failed') ?></p>
<?php else: ?><a class="text-link" href="<?= $escape($scoped) ?>"><?= $h('ic_related_open') ?> →</a>
<?php require __DIR__.'/list-search.php';$table($kind,$listState['rows'],'isp-related-'.$kind);require __DIR__.'/list-pagination.php'; ?>
<?php if(!$listState['rows']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php endif ?>
<?php if($resource['limited']??false): ?><p class="alert"><?= $h('ic_limited') ?></p><?php endif ?><?php endif ?></section>
<?php endforeach ?>
