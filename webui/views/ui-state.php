<?php
declare(strict_types=1);
/**
 * Shared D3 empty/load/error fragment.
 * @var string $kind loading|stale|offline|permission|timeout
 * @var string|null $message optional detail override (already translated)
 */
use Smf\WebUi\Core\View;
$kind = in_array($kind ?? '', ['loading', 'stale', 'offline', 'permission', 'timeout'], true) ? $kind : 'offline';
$title = View::t('ui_state_' . $kind);
$detail = $message ?? View::t('ui_state_' . $kind . '_help');
?>
<div class="ui-state ui-state-<?= View::escape($kind) ?>" data-ui-state="<?= View::escape($kind) ?>" role="<?= $kind === 'loading' ? 'status' : 'alert' ?>">
<span class="ui-state-icon" aria-hidden="true"></span>
<span class="ui-state-body">
<span class="ui-state-title"><?= View::escape($title) ?></span>
<span class="ui-state-message"><?= View::escape($detail) ?></span>
</span>
</div>
