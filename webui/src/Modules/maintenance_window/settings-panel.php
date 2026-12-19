<?php
declare(strict_types=1);

/**
 * Optional settings_panel hook for maintenance_window (F1).
 * Included from Settings when the extension is enabled.
 * Variables from settings.php: $escape, $database, $auth
 */

require_once __DIR__ . '/MaintenanceWindowStore.php';

use Smf\WebUi\Core\View;
use Smf\WebUi\Modules\MaintenanceWindow\MaintenanceWindowStore;

$mt = static fn (string $key): string => View::t($key, [], 'maintenance_window');
$last = $database->setting(MaintenanceWindowStore::EVENT_SETTING, null);
?>
<section class="panel extension-settings-compact" data-extension-settings="maintenance_window">
<div class="detail-header list-toolbar">
<div>
<h2><?= $mt('mw_settings_panel_title') ?></h2>
<p class="muted"><?= $mt('mw_settings_panel_help') ?></p>
</div>
<a class="button secondary" href="?route=maintenance_window"><?= $mt('mw_open_module') ?></a>
</div>
<?php if (is_array($last)): ?>
<p class="muted"><?= $mt('mw_settings_panel_last_event') ?>:
<code><?= $escape((string) ($last['type'] ?? '')) ?></code>
<?php if (isset($last['at'])): ?> · <time datetime="<?= $escape(gmdate('c', (int) $last['at'])) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $last['at'])) ?> UTC</time><?php endif ?>
</p>
<?php else: ?>
<p class="muted"><?= $mt('mw_settings_panel_empty') ?></p>
<?php endif ?>
</section>
