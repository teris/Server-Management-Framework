<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<div class="quick-grid">
<?php if($auth->allows('operate')): foreach(['vm'=>['proxmox','new_vm'],'lxc'=>['proxmox','new_lxc'],'container'=>['portainer','new_container'],'stack'=>['portainer','new_stack']] as $kind=>[$id,$label]):if(!isset($providers[$id]))continue;?><a href="<?= $escape(View::url($id,['view'=>'create','kind'=>$kind])) ?>"><?= $t($label) ?> →</a><?php endforeach;foreach(['ispconfig'=>['website','hc_create_website'],'nextcloud'=>['user','hc_create_user']] as $id=>[$kind,$label]):if(!isset($providers[$id]))continue;?><a href="<?= $escape(View::url($id,['view'=>'wizard','kind'=>$kind])) ?>"><?= View::t($label,module:$id) ?> →</a><?php endforeach;endif ?>
<a href="?route=profile"><?= $t('my_profile') ?> →</a><?php if($auth->allows('users')):?><a href="?route=users&amp;view=create"><?= $t('new_user') ?> →</a><?php endif ?></div>
