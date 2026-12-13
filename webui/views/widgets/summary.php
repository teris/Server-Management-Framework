<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<div class="overview-health-strip" aria-label="<?= $t('overview_service_health') ?>">
<span><?= $t('connections') ?> <strong><?= count($providers) ?></strong></span>
<span class="health-good"><?= $t('overview_healthy') ?> <strong data-health-count="healthy">—</strong></span>
<span class="health-warning"><?= $t('overview_attention') ?> <strong data-health-count="warning">—</strong></span>
<span class="health-danger"><?= $t('overview_critical') ?> <strong data-health-count="danger">—</strong></span>
<span><?= $t('loading_data') ?> <strong data-health-count="pending">—</strong></span></div>
<div class="metric-grid overview-top-metrics">
<?php foreach (['proxmox' => ['nodes' => 'nodes', 'guests' => 'guests'], 'portainer' => ['containers' => 'containers', 'environments' => 'environments'], 'ispconfig' => ['websites' => 'overview_websites'], 'nextcloud' => ['cloud_users' => 'overview_cloud_users'], 'opensearch' => ['indices' => 'overview_indices']] as $providerId => $metrics): if (!isset($providers[$providerId])) continue; foreach ($metrics as $key => $label): ?>
<section class="metric-card"><span><?= $t($label) ?></span><strong data-inventory-value="<?= $key ?>"><?= $escape(DashboardOverview::format($snapshots[$providerId]['totals'][$key] ?? null)) ?></strong><small><?= View::t('module_title', module: $providerId) ?></small></section>
<?php endforeach; endforeach ?></div>
