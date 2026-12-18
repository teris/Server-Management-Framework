<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, View};
$symbol = strtoupper(substr((string) ($cardType ?? $id), 0, 2));
$openUrl = DashboardOverview::workspaceUrl($id, '', is_string($cardInstance ?? null) ? $cardInstance : null);
?>
<section class="provider-card panel" data-provider-id="<?= $escape($id) ?>" data-health="<?= $escape($health) ?>">
<div class="section-heading"><span class="provider-symbol"><?= $escape($symbol) ?></span><span class="badge <?= $badge ?>"><?= $t($status) ?></span></div>
<h2><a href="<?= $escape($openUrl) ?>"><?= $escape($cardTitle) ?></a></h2>
<p class="muted"><?= View::t('module_description', module: $module['language_module'] ?? ($cardType ?? $id)) ?><?php if (!empty($cardInstance)): ?> · <code><?= $escape($cardInstance) ?></code><?php endif ?></p>
<?php if (!empty($snapshot['metrics'])): ?><dl class="overview-metrics"><?php foreach ($snapshot['metrics'] as $metric): ?><div><dt><?= $t($metric['label']) ?></dt><dd><?php if (!empty($metric['url'])): ?><a class="table-link" href="<?= $escape($metric['url']) ?>"><?= $escape(DashboardOverview::format($metric['value'], $metric['format'] ?? 'number')) ?></a><?php else: ?><?= $escape(DashboardOverview::format($metric['value'], $metric['format'] ?? 'number')) ?><?php endif ?></dd></div><?php endforeach ?></dl><?php elseif (!$pending): ?><p class="muted"><?= $t('overview_no_measurements') ?></p><?php endif ?>
<p class="alert error" data-provider-read-error hidden><?= $t('dashboard_provider_stale') ?></p><p class="alert" data-provider-threshold-note hidden><?= $t('dashboard_provider_threshold') ?></p>
<p class="muted provider-cache-meta" data-provider-cache hidden></p>
<div class="provider-card-footer"><a class="text-link" href="<?= $escape($openUrl) ?>"><?= ($cardType ?? $id)==='nextcloud'?View::t('nc_open_users',module:'nextcloud'):$t('open') ?> →</a><?php if (isset($snapshot['checked_at'])): ?><small><?= $t('overview_checked') ?> <time data-timestamp="<?= $escape($snapshot['checked_at']) ?>"><?= $escape($snapshot['checked_at']) ?></time></small><?php endif ?></div>
</section>
