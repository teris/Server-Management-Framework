<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
?>
<?php foreach ($snapshot['issues'] ?? [] as $issue): ?><div class="overview-issue <?= $issue['severity'] === 'danger' ? 'critical' : '' ?>"><span class="status-dot"></span><div><strong><?= View::t('module_title', module: $module['language_module']) ?></strong><p><?= $t($issue['key']) ?></p><a class="text-link" href="<?= $escape(\Smf\WebUi\Core\DashboardOverview::workspaceUrl($id)) ?>"><?= $t('open') ?> →</a></div></div><?php endforeach ?>
