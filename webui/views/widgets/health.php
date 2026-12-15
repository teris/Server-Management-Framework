<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<div class="table-wrap"><table class="health-matrix"><thead><tr><th><?= $t('provider') ?></th><th><?= $t('state') ?></th><th><?= $t('workbench_duration') ?></th><th><?= $t('overview_checked') ?></th></tr></thead>
<?php foreach(($providersForDashboard ?? $providers) as $id=>$module):?><tbody data-provider-health="<?= $escape($id) ?>"><?= DashboardOverview::fragment('health',$id,$module,$snapshots[$id]) ?></tbody><?php endforeach ?></table></div>
