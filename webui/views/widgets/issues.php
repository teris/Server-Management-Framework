<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<label class="checkbox widget-problem-filter" title="<?= $t('dashboard_problems_hint') ?>"><input type="checkbox" data-problems-only><?= $t('dashboard_problem_only') ?></label>

<div class="section-heading"><h2><?= $t('overview_issues') ?></h2><span class="badge" data-issue-count>—</span></div>
<p class="muted" data-no-issues><?= $t('overview_no_issues') ?></p>
<?php foreach (($providersForDashboard ?? $providers) as $id => $module): ?><div data-provider-issues="<?= $escape($id) ?>"><?= DashboardOverview::fragment('issues', $id, $module, $snapshots[$id]) ?></div><?php endforeach ?><div data-threshold-alerts></div>
