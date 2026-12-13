<?php
declare(strict_types=1);
?>
<form method="get" class="isp-search" action="<?= $escape($listAnchor) ?>" data-isp-list-search>
<?php foreach($listArgs as $key=>$value): ?><input type="hidden" name="<?= $escape($key) ?>" value="<?= $escape($value) ?>"><?php endforeach ?>
<input type="hidden" name="<?= $listNames['page'] ?>" value="0">
<label><?= $h('search') ?><input type="search" name="<?= $listNames['search'] ?>" value="<?= $escape($listState['search']) ?>" maxlength="128" placeholder="<?= $h('search_placeholder') ?>"></label>
<label><?= $h('ic_page_size') ?><select name="<?= $listNames['size'] ?>"><?php foreach([25,50,100] as $choice): ?><option value="<?= $choice ?>" <?= $listState['size']===$choice?'selected':'' ?>><?= $choice ?></option><?php endforeach ?></select></label><button class="secondary"><?= $h('search') ?></button></form>
