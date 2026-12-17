<?php
declare(strict_types=1);

use Smf\WebUi\Core\View;
use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowStore;

require_once dirname(__DIR__, 2) . '/src/Modules/maintenance_window/MaintenanceWindowStore.php';

$t = static fn (string $key): string => View::t($key, module: 'maintenance_window');
$cfg = MaintenanceWindowStore::get($database);
$active = MaintenanceWindowStore::isActive($database);
$last = MaintenanceWindowStore::lastEvent($database);
?>
<p><span class="badge <?= $active ? 'warning' : 'online' ?>"><?= $t($active ? 'mw_active' : 'mw_inactive') ?></span></p>
<?php if ($cfg['label'] !== ''): ?><p><strong><?= View::escape($cfg['label']) ?></strong></p><?php endif ?>
<?php if ($cfg['starts_at'] || $cfg['ends_at']): ?>
<p class="muted">
<?php if ($cfg['starts_at']): ?><?= $t('mw_starts') ?> <?= View::escape(gmdate('Y-m-d H:i', (int) $cfg['starts_at'])) ?> UTC<?php endif ?>
<?php if ($cfg['ends_at']): ?><?= $cfg['starts_at'] ? ' · ' : '' ?><?= $t('mw_ends') ?> <?= View::escape(gmdate('Y-m-d H:i', (int) $cfg['ends_at'])) ?> UTC<?php endif ?>
</p>
<?php endif ?>
<?php if ($last): ?><p class="muted"><?= $t('mw_last_event') ?>: <code><?= View::escape((string) ($last['type'] ?? '')) ?></code></p><?php endif ?>
<p><a class="text-link" href="?route=maintenance_window"><?= View::t('details') ?> →</a></p>
