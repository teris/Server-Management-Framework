<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, View};
?>
<section class="provider-card panel" data-provider-id="<?= $escape($id) ?>" data-health="<?= $escape($health) ?>">
<div class="section-heading"><span class="provider-symbol"><?= $escape(strtoupper(substr($id, 0, 2))) ?></span><span class="badge <?= $badge ?>"><?= $t($status) ?></span></div>
<h2><a href="<?= $escape(DashboardOverview::workspaceUrl($id)) ?>"><?= View::t('module_title', module: $module['language_module']) ?></a></h2><p class="muted"><?= View::t('module_description', module: $module['language_module']) ?></p>
<?php if (!empty($snapshot['metrics'])): ?><dl class="overview-metrics"><?php foreach ($snapshot['metrics'] as $metric): ?><div><dt><?= $t($metric['label']) ?></dt><dd><?php if (!empty($metric['url'])): ?><a class="table-link" href="<?= $escape($metric['url']) ?>"><?= $escape(DashboardOverview::format($metric['value'], $metric['format'] ?? 'number')) ?></a><?php else: ?><?= $escape(DashboardOverview::format($metric['value'], $metric['format'] ?? 'number')) ?><?php endif ?></dd></div><?php endforeach ?></dl><?php elseif (!$pending): ?><p class="muted"><?= $t('overview_no_measurements') ?></p><?php endif ?>
<p class="alert error" data-provider-read-error hidden><?= $t('dashboard_provider_stale') ?></p><p class="alert" data-provider-threshold-note hidden><?= $t('dashboard_provider_threshold') ?></p>
<div class="provider-card-footer"><a class="text-link" href="<?= $escape(DashboardOverview::workspaceUrl($id)) ?>"><?= $id==='nextcloud'?View::t('nc_open_users',module:'nextcloud'):$t('open') ?> →</a><?php if (isset($snapshot['checked_at'])): ?><small><?= $t('overview_checked') ?> <time data-timestamp="<?= $escape($snapshot['checked_at']) ?>"><?= $escape($snapshot['checked_at']) ?></time></small><?php endif ?></div>
</section>
