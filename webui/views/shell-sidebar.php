<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Icons, View, WebUiVersion};
use function Smf\WebUi\Core\t;
$mainProviders=['ispconfig','nextcloud','opensearch','portainer','proxmox'];
$analyticsOnly=$auth->role()==='analytics';
$nav=static function(string $url,string $label,string $icon,bool $selected=false,string $extra='')use($escape):void { ?>
<a href="<?= $escape($url) ?>" title="<?= $escape($label) ?>" aria-label="<?= $escape($label) ?>" class="<?= $selected?'active':'' ?> <?= $extra ?>" <?= $selected?'aria-current="page"':'' ?>><span class="nav-icon"><?= Icons::svg($icon) ?></span><span class="nav-label"><?= $escape($label) ?></span></a>
<?php };
$brandHref=$analyticsOnly?'?route=opensearch':'?';
?>
<aside class="sidebar" id="main-sidebar" aria-label="<?= $tr('navigation') ?>"><div class="sidebar-brand"><a class="brand" href="<?= $escape($brandHref) ?>"><span class="brand-mark">S</span><span class="nav-label"><?= $tr('brand_short') ?><small><?= $escape(WebUiVersion::VERSION) ?> <span class="status-dot"></span></small></span></a><button type="button" class="icon-button sidebar-collapse" data-sidebar-collapse aria-controls="main-sidebar" aria-expanded="<?= $uiPreferences['sidebar_collapsed']?'false':'true' ?>" title="<?= $tr('collapse_sidebar') ?>" aria-label="<?= $tr('collapse_sidebar') ?>"><?= Icons::svg('sidebar') ?></button><button type="button" class="icon-button mobile-sidebar-close" data-sidebar-dismiss aria-label="<?= $tr('shell_close_navigation') ?>"><?= Icons::svg('close') ?></button></div>
<button type="button" class="sidebar-search" data-command-open aria-haspopup="dialog" aria-controls="command-palette" aria-expanded="false" aria-label="<?= $tr('quick_search') ?>"><?= Icons::svg('search') ?><span class="nav-label"><?= $tr('quick_search') ?></span><kbd class="nav-label"><?= $tr('command_shortcut') ?></kbd></button>
<div class="sidebar-scroll"><p class="nav-caption"><?= $tr($analyticsOnly?'shell_analytics':'workspace') ?></p><nav aria-label="<?= $tr('navigation') ?>"><p class="nav-section nav-label"><?= $tr($analyticsOnly?'shell_analytics':'infrastructure') ?></p>
<?php if($auth->allows('view'))$nav('?',t('overview'),'grid',$routeId==='');foreach($mainProviders as $id)if(isset($providers[$id]))$nav(View::url($id),t('module_title',module:$id),'server',$routeId===$id); ?>
<?php foreach($providers as $id=>$module)if(!in_array($id,$mainProviders,true))$nav(View::url($id),t('module_title',module:$module['language_module']),'server',$routeId===$id); ?>
<?php if($auth->allows('configure')||$auth->allows('users')||isset($modules['playbooks'])): ?><div class="nav-divider"></div><?php endif ?>
<?php if($auth->allows('configure')){$nav('?route=connections',t('connections'),'link',in_array($routeId,['connections','setup','config'],true));$nav('?route=providersetup',t('module_title',module:'providersetup'),'server',$routeId==='providersetup');} ?>
<?php if($auth->allows('users'))$nav('?route=users',t('user_management'),'users',$routeId==='users'); ?>
<?php if(isset($modules['playbooks']))$nav('?route=playbooks',t('module_title',module:'playbooks'),'grid',$routeId==='playbooks'); ?>
</nav></div><div class="sidebar-bottom"><nav aria-label="<?= $tr('account') ?>"><?php $nav('?route=profile',t('my_profile'),'user',$routeId==='profile');$nav('?route=settings',t('settings'),'settings',$routeId==='settings');if($auth->allows('raw'))$nav('?route=raw',t('developer_tools'),'code',$routeId==='raw'); ?></nav>
<div class="sidebar-footer"><span class="avatar"><?= $escape(strtoupper(substr($auth->username(),0,1))) ?></span><div class="nav-label"><strong><a href="?route=profile"><?= $escape(($account['display_name']??'')?:$auth->username()) ?></a></strong><small><?= $tr($auth->role()) ?></small></div></div></div></aside>
<button class="sidebar-backdrop" type="button" data-sidebar-close tabindex="-1" aria-hidden="true" aria-label="<?= $tr('close') ?>" hidden></button>
