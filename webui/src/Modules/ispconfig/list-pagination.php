<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
$pageUrl=static fn(int $target):string=>View::url('ispconfig',array_diff_key($listArgs,['route'=>true])+[$listNames['page']=>$target,$listNames['search']=>$listState['search'],$listNames['size']=>$listState['size']]).$listAnchor;
?>
<nav class="form-actions" aria-label="<?= $h('ic_pagination') ?>" data-isp-pagination>
<?php if($listState['page']>0): ?><a class="button secondary" rel="prev" href="<?= $escape($pageUrl($listState['page']-1)) ?>"><?= $h('ic_previous') ?></a><?php endif ?>
<span class="muted"><?= $h('ic_page_summary',['page'=>$listState['page']+1,'pages'=>$listState['pages'],'total'=>$listState['total']]) ?></span>
<?php if($listState['page']+1<$listState['pages']): ?><a class="button secondary" rel="next" href="<?= $escape($pageUrl($listState['page']+1)) ?>"><?= $h('ic_next') ?></a><?php endif ?></nav>
