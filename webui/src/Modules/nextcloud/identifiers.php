<?php
declare(strict_types=1);
use Smf\WebUi\Core\{NextcloudWorkspace,View};
?>
<div class="table-wrap"><table><thead><tr><th><?= $h($kind==='users'?'hc_userid':'hc_groupid') ?></th><th><?= $h('details') ?></th></tr></thead><tbody>
<?php foreach($items as $item): ?><tr><td><?= $escape($item) ?></td><td><?php if(NextcloudWorkspace::identifier($item)): ?><a class="table-link" href="<?= $escape(View::url('nextcloud',['view'=>$kind==='users'?'user':'group','id'=>$item])) ?>"><?= $h('details') ?> →</a><?php else: ?>—<?php endif ?></td></tr><?php endforeach ?></tbody></table></div>
