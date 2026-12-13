<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
$health=$snapshot['health']??'pending';
?>
<tr><td><a class="table-link" href="<?= $escape(\Smf\WebUi\Core\DashboardOverview::workspaceUrl($id)) ?>"><?= View::t('module_title',module:$module['language_module']) ?></a></td><td><span class="badge <?= $health==='healthy'?'online':($health==='danger'?'danger':($health==='warning'?'warning':'')) ?>"><?= $t(match($health){'healthy'=>'connected','danger'=>'overview_critical','warning'=>'overview_attention',default=>'loading_data'}) ?></span></td><td><?= isset($snapshot['duration_ms'])?$escape(number_format($snapshot['duration_ms'],1)).' ms':'—' ?></td><td><?php if(isset($snapshot['checked_at'])):?><time data-timestamp="<?= $escape($snapshot['checked_at']) ?>"><?= $escape($snapshot['checked_at']) ?></time><?php else:?>—<?php endif ?></td></tr>
