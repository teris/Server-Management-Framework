<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf,LanguageManager};
$p=static fn(string $key):string=>\Smf\WebUi\Core\View::t($key,module:'proxmox');
?>
<form id="pve-bulk-form" method="post" action="?route=proxmox&amp;view=bulk" data-translations="<?= $escape(json_encode(LanguageManager::getInstance()->loadModuleTranslations('proxmox'),JSON_THROW_ON_ERROR)) ?>"><?= Csrf::field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="selected"><div class="form-actions"><button type="button" class="secondary" data-bulk-select><?= $p('pve_bulk_select_visible') ?></button><label><?= $p('pve_bulk_title') ?><select name="operation"><option value="start"><?= $p('pve_bulk_start') ?></option><option value="stop"><?= $p('pve_bulk_stop') ?></option></select></label><span data-bulk-count role="status"></span><button data-bulk-review disabled><?= $t('prepare_draft') ?></button></div><p class="muted"><?= $p('pve_bulk_help') ?></p></form>
