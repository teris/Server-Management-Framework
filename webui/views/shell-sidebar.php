<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DocsPortal, Favorites, Icons, UiState, View, WebUiVersion};
use function Smf\WebUi\Core\t;
$mainProviders=['ispconfig','nextcloud','opensearch','portainer','proxmox'];
$analyticsOnly=$auth->role()==='analytics';
$navOrder=$uiPreferences['nav_order']??[];
$providerIds=array_keys($providers);
$orderedProviders=UiState::orderedProviders($providerIds,$navOrder);
$favorites=$auth->allows('view')||$analyticsOnly?Favorites::list($database,$auth->username()):[];
$nav=static function(string $url,string $label,string $icon,bool $selected=false,string $extra='',string $providerId='')use($escape):void {
    $pending=$escape(t('shell_status_pending'));
    $status=$providerId!==''?'<span class="nav-status status-dot" data-provider-status="'.$escape($providerId).'" data-health="pending" title="'.$pending.'" aria-label="'.$pending.'"></span>':'';
    ?>
<a href="<?= $escape($url) ?>" title="<?= $escape($label) ?>" aria-label="<?= $escape($label) ?>" class="<?= trim(($selected?'active':'').' '.$extra) ?>" <?= $selected?'aria-current="page"':'' ?> <?= $providerId!==''?'data-nav-provider="'.$escape($providerId).'"':'' ?>><span class="nav-icon"><?= Icons::svg($icon) ?></span><span class="nav-label"><?= $escape($label) ?><?= $status ?></span></a>
<?php };
$brandHref=$analyticsOnly?'?route=opensearch':'?';
?>
<aside class="sidebar" id="main-sidebar" aria-label="<?= $tr('navigation') ?>"><div class="sidebar-brand"><a class="brand" href="<?= $escape($brandHref) ?>"><span class="brand-mark">S</span><span class="nav-label"><?= $tr('brand_short') ?><small><?= $escape(WebUiVersion::VERSION) ?> <span class="status-dot"></span></small></span></a><button type="button" class="icon-button sidebar-collapse" data-sidebar-collapse aria-controls="main-sidebar" aria-expanded="<?= $uiPreferences['sidebar_collapsed']?'false':'true' ?>" title="<?= $tr('collapse_sidebar') ?>" aria-label="<?= $tr('collapse_sidebar') ?>"><?= Icons::svg('sidebar') ?></button><button type="button" class="icon-button mobile-sidebar-close" data-sidebar-dismiss aria-label="<?= $tr('shell_close_navigation') ?>"><?= Icons::svg('close') ?></button></div>
<button type="button" class="sidebar-search" data-command-open aria-haspopup="dialog" aria-controls="command-palette" aria-expanded="false" aria-label="<?= $tr('quick_search') ?>"><?= Icons::svg('search') ?><span class="nav-label"><?= $tr('quick_search') ?></span><kbd class="nav-label"><?= $tr('command_shortcut') ?></kbd></button>
<div class="sidebar-scroll"><p class="nav-caption"><?= $tr($analyticsOnly?'shell_analytics':'workspace') ?></p>
<?php if($favorites!==[]): ?>
<nav class="nav-favorites" aria-label="<?= $tr('favorites') ?>"><p class="nav-section nav-label"><?= $tr('favorites') ?></p>
<?php foreach($favorites as $favorite): ?>
<a href="<?= $escape($favorite['url']) ?>" class="nav-favorite" title="<?= $escape($favorite['label']) ?>" aria-label="<?= $escape($favorite['label']) ?>"><span class="nav-icon"><?= Icons::svg('grid') ?></span><span class="nav-label"><?= $escape($favorite['label']) ?></span>
<button type="button" class="icon-button nav-favorite-unpin" data-favorite-unpin="<?= $escape($favorite['id']) ?>" title="<?= $tr('favorites_unpin') ?>" aria-label="<?= $tr('favorites_unpin') ?>"><?= Icons::svg('close') ?></button></a>
<?php endforeach ?></nav>
<?php endif ?>
<nav aria-label="<?= $tr('navigation') ?>" data-nav-providers><p class="nav-section nav-label"><?= $tr($analyticsOnly?'shell_analytics':'infrastructure') ?></p>
<?php if($auth->allows('view')){$nav('?',t('overview'),'grid',$routeId==='');$nav('?route=fleet',t('fleet_title'),'server',$routeId==='fleet');} ?>
<?php foreach($orderedProviders as $id):
    if(!isset($providers[$id]))continue;
    $module=$providers[$id];
    $label=t('module_title',module:$module['language_module']??$id);
    $instanceCount=(int)(($providerInstanceCounts ?? [])[$id] ?? 0);
    if($instanceCount>1){
        $label.=' ('.$instanceCount.')';
    }
    $selected=$routeId===$id;
    ?>
<div class="nav-provider-row" data-nav-row="<?= $escape($id) ?>">
<?php $nav(View::url($id),$label,'server',$selected,'',$id); ?>
<?php if($auth->allows('view')&&count($orderedProviders)>1): ?>
<span class="nav-reorder nav-label" role="group" aria-label="<?= $tr('shell_nav_reorder') ?>">
<button type="button" class="icon-button" data-nav-move="up" data-provider="<?= $escape($id) ?>" title="<?= $tr('shell_nav_move_up') ?>" aria-label="<?= $tr('shell_nav_move_up') ?>">↑</button>
<button type="button" class="icon-button" data-nav-move="down" data-provider="<?= $escape($id) ?>" title="<?= $tr('shell_nav_move_down') ?>" aria-label="<?= $tr('shell_nav_move_down') ?>">↓</button>
</span>
<?php endif ?>
</div>
<?php endforeach ?>
<?php
$extensionNav = [];
if ($auth->role() !== null) {
    $extensionNav = \Smf\WebUi\Core\ExtensionRegistry::enabledNavItems(dirname(__DIR__) . '/src/Modules', $database, $auth);
}
$hasExtraNav = $auth->allows('configure') || $auth->allows('users') || isset($modules['playbooks']) || $extensionNav !== [];
?>
<?php if($hasExtraNav): ?><div class="nav-divider"></div><?php endif ?>
<?php if($auth->allows('configure')){$nav('?route=connections',t('connections'),'link',in_array($routeId,['connections','setup','config'],true));$nav('?route=providersetup',t('module_title',module:'providersetup'),'server',$routeId==='providersetup');} ?>
<?php if($auth->role()==='admin')$nav('?route=audit',t('audit_title'),'grid',$routeId==='audit'); ?>
<?php if($auth->allows('users'))$nav('?route=users',t('user_management'),'users',$routeId==='users'); ?>
<?php if(isset($modules['playbooks']))$nav('?route=playbooks',t('module_title',module:'playbooks'),'grid',$routeId==='playbooks'); ?>
<?php foreach($extensionNav as $extNav):
    if ($extNav['id'] === 'playbooks') {
        continue;
    }
    $extLabel = t('module_title', module: $extNav['id']);
    if ($extLabel === 'module_title') {
        $extLabel = $extNav['label'];
    }
    $nav($extNav['url'], $extLabel, $extNav['icon'], $routeId === $extNav['id']);
endforeach ?>
</nav></div><div class="sidebar-bottom"><nav aria-label="<?= $tr('account') ?>"><?php $nav('?route=profile',t('my_profile'),'user',$routeId==='profile');$nav('?route=settings',t('settings'),'settings',$routeId==='settings');if($auth->allows('raw')){$nav('?route=raw',t('developer_tools'),'code',$routeId==='raw');$docsUrl=DocsPortal::entryUrl();if($docsUrl!==null){$nav($docsUrl,t('documentation'),'help',false);}} ?></nav>
<div class="sidebar-footer"><span class="avatar"><?= $escape(strtoupper(substr($auth->username(),0,1))) ?></span><div class="nav-label"><strong><a href="?route=profile"><?= $escape(($account['display_name']??'')?:$auth->username()) ?></a></strong><small><?= $tr($auth->role()) ?></small></div></div></div></aside>
<button class="sidebar-backdrop" type="button" data-sidebar-close tabindex="-1" aria-hidden="true" aria-label="<?= $tr('close') ?>" hidden></button>
