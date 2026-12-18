<?php
declare(strict_types=1);
use Smf\WebUi\Core\{InstanceContext,NextcloudWorkspace,View};
$escape=View::escape(...);$h=static fn(string $key,array $args=[]):string=>View::t($key,$args,'nextcloud');
$active=in_array($view,['user','users'],true)?'users':(in_array($view,['group','groups'],true)?'groups':($view==='apps'?'apps':'overview'));
$args=['view'=>$view]+($id!==''?['id'=>$id]:[]);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $h('workspace') ?></p><h1><?= $h('module_title') ?></h1><p class="muted"><?= $h('nc_workspace_description') ?></p>
<?= InstanceContext::switcherHtml('nextcloud', $instanceContext ?? ['instance' => 'default', 'display_name' => '', 'options' => []]) ?>
</div><div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('nextcloud',$args+['refresh'=>'1','offset'=>$offset,'search'=>$search])) ?>">↻ <?= $h('refresh') ?></a></div></div>
<nav class="tabs" aria-label="<?= $h('nc_navigation') ?>"><?php foreach(['overview','users','groups','apps'] as $tab): ?><a href="<?= $escape(View::url('nextcloud',['view'=>$tab])) ?>" class="<?= $active===$tab?'active':'' ?>" <?= $active===$tab?'aria-current="page"':'' ?>><?= $h('nc_tab_'.$tab) ?></a><?php endforeach ?><?php if($auth->allows('configure')): ?><a href="?route=nextcloud&amp;view=api"><?= $h('api_tools') ?></a><?php endif ?></nav>
<?php if($auth->allows('operate')): ?><div class="form-actions"><?php foreach(['user','group','membership'] as $kind): ?><a class="button secondary" href="<?= $escape(View::url('nextcloud',['view'=>'wizard','kind'=>$kind])) ?>"><?= $h('hc_create_'.$kind) ?></a><?php endforeach ?></div><?php endif ?>
<?php if(!$state['ok']): ?><section class="panel"><p role="alert" class="alert error"><?= $h($state['error']??'nc_connection_failed') ?></p><p class="muted"><?= $h('nc_scope_help') ?></p></section>
<?php elseif($view==='overview'): require __DIR__.'/overview.php';
elseif($view==='user'): $user=$state['data'];require __DIR__.'/user.php';
elseif($view==='apps'): require __DIR__.'/apps.php';
else:
 $kind=$view==='group'?'users':$view;$items=$state['data']['ids'];$more=$state['data']['more'];
?>
<section class="panel resource-panel" data-nextcloud-list="<?= $view ?>"><div class="section-heading"><h2><?= $view==='group'?$h('nc_group_members',['group'=>$id]):$h('nc_tab_'.$view) ?></h2><span class="badge"><?= count($items) ?></span></div>
<?php if($view==='group'): ?><a class="text-link" href="?route=nextcloud&amp;view=groups"><?= $h('nc_back_groups') ?></a><?php endif ?>
<?php if($view==='group'): ?><p class="muted" data-nextcloud-share-hint><?= $h('nc_share_hint_group') ?></p><?php elseif($view==='users'): ?><p class="muted" data-nextcloud-share-hint><?= $h('nc_quota_scope_hint') ?></p><?php endif ?>
<form method="get" class="isp-search"><input type="hidden" name="route" value="nextcloud"><input type="hidden" name="view" value="<?= $view ?>"><?php if($id!==''): ?><input type="hidden" name="id" value="<?= $escape($id) ?>"><?php endif ?><label><?= $h('search') ?><input type="search" name="search" value="<?= $escape($search) ?>" maxlength="128" placeholder="<?= $h('search_placeholder') ?>"></label><button class="secondary"><?= $h('hc_search') ?></button></form>
<p class="muted"><?= $h($view==='group'?'nc_members_paging':'nc_list_paging') ?></p>
<?php if($state['data']['limited']??false): ?><p class="alert"><?= $h('nc_members_limited') ?></p><?php endif ?>
<?php require __DIR__.'/identifiers.php'; ?>
<?php if(!$items): ?><p class="empty-note" data-nextcloud-empty><?= $h($search!==''?'nc_search_empty':($offset>0?'nc_page_empty':'nc_'.$view.'_empty')) ?></p><?php endif ?>
<nav class="form-actions" aria-label="<?= $h('nc_pagination') ?>"><?php if($offset>0): ?><a class="button secondary" rel="prev" href="<?= $escape(View::url('nextcloud',$args+['offset'=>max(0,$offset-25),'search'=>$search])) ?>"><?= $h('nc_previous') ?></a><?php endif ?><span class="muted"><?= $h('nc_page',['page'=>(int)($offset/25)+1]) ?></span><?php if($more): ?><a class="button secondary" rel="next" href="<?= $escape(View::url('nextcloud',$args+['offset'=>$offset+25,'search'=>$search])) ?>"><?= $h('hc_next_page') ?></a><?php endif ?></nav>
</section><?php endif ?>
