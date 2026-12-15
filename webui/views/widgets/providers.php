<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<label class="checkbox widget-problem-filter" title="<?= $t('dashboard_problems_hint') ?>"><input type="checkbox" data-problems-only><?= $t('dashboard_problem_only') ?></label>

<?php $cardProviders = $providersForDashboard ?? $providers; ?>
<div class="provider-grid" data-inventory-dashboard data-refresh="<?= ($_GET['refresh'] ?? '') === '1' ? '1' : '0' ?>"><?php foreach ($cardProviders as $id => $module): ?>
<?= View::providerCard($id, $module, $snapshots[$id] ?? ['pending' => true]) ?>
<?php endforeach ?></div><noscript><p class="alert"><?= $t('dashboard_noscript') ?></p></noscript>

<p class="empty-note" data-providers-empty hidden></p>
