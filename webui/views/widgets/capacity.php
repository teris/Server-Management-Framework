<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<div class="section-heading"><h2><?= $t('overview_capacity') ?></h2><span class="muted"><?= $t('overview_capacity_note') ?></span></div><p class="muted" data-no-capacity><?= $t('overview_no_measurements') ?></p>
<?php foreach (($providersForDashboard ?? $providers) as $id => $module): ?><div data-provider-capacity="<?= $escape($id) ?>"><?= DashboardOverview::fragment('capacity', $id, $module, $snapshots[$id]) ?></div><?php endforeach ?>