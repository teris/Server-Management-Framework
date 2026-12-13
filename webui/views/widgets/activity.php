<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, ReadCache, View};
?>
<div class="section-heading"><h2><?= $t('activity') ?></h2><span class="muted"><?= $t('local_state') ?></span></div>
<?php if (!$activity): ?><p class="empty-note"><?= $t('no_activity') ?></p><?php else: ?><div class="activity-list"><?php foreach ($activity as $item): ?><div><span class="activity-dot <?= $item['status'] ?>"></span><div><strong><?= $t($item['action']) ?></strong><small><?= $escape($item['target']) ?> · <?= $escape($item['actor']) ?></small></div><time data-timestamp="<?= $escape($item['created_at']) ?>"><?= $escape($item['created_at']) ?></time></div><?php endforeach ?></div><?php endif ?>
