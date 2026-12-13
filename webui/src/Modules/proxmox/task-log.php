<?php
declare(strict_types=1);
use Smf\WebUi\Core\{LanguageManager,ProxmoxManagement,View};
$t=static fn(string $key):string=>View::t($key,module:'proxmox');
$labels=LanguageManager::getInstance()->loadModuleTranslations('proxmox');
$url=View::url('proxmox',ProxmoxManagement::args($guest,['view'=>'task-api','upid'=>$upid]));
?>
<section class="panel" data-pve-task data-url="<?= View::escape($url) ?>" data-next="<?= $task['next'] ?>" data-terminal="<?= $task['terminal']?'1':'0' ?>" data-more="<?= $task['more']?'1':'0' ?>" data-translations="<?= View::escape(json_encode($labels,JSON_THROW_ON_ERROR)) ?>"><h1><?= $t('pve_open_log') ?></h1><p class="muted"><?= View::escape($upid) ?></p>
<div class="form-actions"><span class="badge" data-task-state><?= $t('pve_task_'.$task['state']) ?></span><label class="checkbox"><input type="checkbox" data-task-auto checked><?= $t('pve_task_auto') ?></label><button type="button" class="secondary" data-task-refresh><?= $t('pve_task_refresh') ?></button><span class="muted" data-task-poll-state role="status"></span></div>
<p class="alert error" data-task-error role="alert" hidden></p><pre class="terminal-output" data-task-output><?= View::escape($task['text']) ?></pre><p class="muted"><?= $t('pve_task_limit') ?></p><a href="<?= View::escape(View::url('proxmox',ProxmoxManagement::args($guest,['tab'=>'logs']))) ?>"><?= $t('back') ?></a></section>
