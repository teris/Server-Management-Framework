<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, View};
?>
<?php foreach (array_slice($snapshot['capacities'] ?? [], 0, 20) as $capacity): ?>
<div class="capacity-row" data-capacity-row>
<div><strong><?= $escape($capacity['name']) ?></strong><small><?= View::t('module_title', module: $module['language_module']) ?> · <?= $t($capacity['state']) ?></small></div>
<div><small><?= $t('cpu') ?></small><strong><?= $capacity['cpu'] === null ? '—' : $escape(DashboardOverview::format((float) $capacity['cpu'])) . '%' ?></strong><?php if ($capacity['cpu'] !== null): ?><progress max="100" value="<?= $escape(max(0, min(100, $capacity['cpu']))) ?>"></progress><?php endif ?><?php if ($capacity['cores'] !== null): ?><small><?= $escape(DashboardOverview::format($capacity['cores'])) ?> <?= $t('overview_cpu_cores') ?></small><?php endif ?></div>
<?php foreach (['memory' => 'memory', 'disk' => 'disk'] as $prefix => $label): $used = $capacity[$prefix . '_used']; $total = $capacity[$prefix . '_total']; ?>
<div><small><?= $t($label) ?></small><strong><?= $escape(View::bytes($used)) ?> / <?= $escape(View::bytes($total)) ?></strong><?php if ($used !== null && $total !== null && $total > 0): ?><progress max="100" value="<?= $escape(max(0, min(100, 100 * $used / $total))) ?>"></progress><?php endif ?></div>
<?php endforeach ?></div>
<?php endforeach ?>
<?php if (count($snapshot['capacities'] ?? []) > 20): ?><p class="muted"><?= $t('overview_capacity_limit') ?></p><?php endif ?>
