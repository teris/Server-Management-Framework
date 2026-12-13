<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy,Csrf,View};
$t=static fn(string $key):string=>View::t($key,module:'proxmox');$escape=View::escape(...);
?>
<section class="panel wizard-panel"><h1><?= $t('pve_bulk_title') ?></h1><p class="alert"><?= $t('pve_bulk_impact') ?></p>
<?php if($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if($results!==null): ?><h2><?= $t('pve_bulk_results') ?></h2><ul><?php foreach($results as $result): ?><li><?= $escape($result['node'].' / '.$result['id']) ?> · <?= $t('pve_bulk_'.$result['state']) ?></li><?php endforeach ?></ul>
<?php elseif($draft): ?><h2><?= $t('resource_review') ?></h2><p><?= $t('pve_bulk_'.$draft['operation']) ?> · <?= count($draft['targets']) ?></p><ul><?php foreach($draft['targets'] as $guest): ?><li><?= $escape($guest['name'].' · '.$guest['node'].' / '.$guest['id']) ?> · <?= $t($guest['status']) ?></li><?php endforeach ?></ul>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="commit"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label><button <?= ActionPolicy::readOnly()?'disabled':'' ?>><?= $t('pve_bulk_execute') ?></button></form><?php endif ?><a class="button secondary" href="?route=proxmox"><?= $t('back') ?></a></section>
