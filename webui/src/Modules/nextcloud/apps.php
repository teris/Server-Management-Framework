<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, NextcloudWorkspace, View};
$canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
$items = $state['data']['ids'] ?? [];
$caps = $state['capabilities'] ?? ['ok' => false];
$sharing = ($caps['ok'] ?? false) ? ($caps['data']['sharing'] ?? null) : null;
$flag = static fn(?bool $v): string => $v === null ? 'nc_state_unknown' : ($v ? 'nc_flag_on' : 'nc_flag_off');
?>
<div class="metric-grid">
<section class="metric-card"><span><?= $h('nc_tab_apps') ?></span><strong><?= count($items) ?></strong></section>
<section class="metric-card"><span><?= $h('nc_area_status') ?></span><strong><?= $escape(($caps['ok'] ?? false) && ($caps['data']['version'] ?? null) ? (string) $caps['data']['version'] : '—') ?></strong></section>
</div>
<section class="panel resource-panel" data-nextcloud-share-hints>
<div class="section-heading"><h2><?= $h('nc_share_hints_title') ?></h2></div>
<?php if (is_array($sharing) && ($sharing['present'] ?? false)): ?>
<dl class="review-list">
<dt><?= $h('nc_share_api') ?></dt><dd><?= $h($flag($sharing['api'])) ?></dd>
<dt><?= $h('nc_share_public') ?></dt><dd><?= $h($flag($sharing['public'])) ?></dd>
<dt><?= $h('nc_share_public_upload') ?></dt><dd><?= $h($flag($sharing['public_upload'])) ?></dd>
<dt><?= $h('nc_share_resharing') ?></dt><dd><?= $h($flag($sharing['resharing'])) ?></dd>
</dl>
<?php else: ?><p class="muted"><?= $h('nc_share_caps_unavailable') ?></p><?php endif ?>
<p class="muted"><?= $h('nc_share_hint_apps') ?></p>
<p class="muted"><?= $h('nc_quota_scope_hint') ?></p>
</section>
<section class="panel resource-panel" data-nextcloud-apps>
<div class="section-heading"><h2><?= $h('nc_tab_apps') ?></h2></div>
<form method="get" class="isp-search"><input type="hidden" name="route" value="nextcloud"><input type="hidden" name="view" value="apps">
<label><?= $h('search') ?><input type="search" name="search" value="<?= $escape($search) ?>" maxlength="128"></label>
<button class="secondary"><?= $h('hc_search') ?></button></form>
<div class="table-wrap"><table><thead><tr><th><?= $h('name') ?></th><th></th></tr></thead><tbody>
<?php foreach ($items as $appId): ?><tr>
<td><code><?= $escape($appId) ?></code><?php if (NextcloudWorkspace::isShareApp($appId)): ?> <span class="badge" data-nextcloud-share-app title="<?= $h('nc_share_app_title') ?>"><?= $h('nc_share_app_badge') ?></span><?php endif ?></td>
<td class="form-actions"><?php if ($canWrite): ?>
<a class="table-link" href="<?= $escape(View::url('nextcloud', ['view' => 'action', 'action' => 'enable_app', 'id' => $appId])) ?>"><?= $h('home_action_enable_app') ?></a>
<a class="table-link danger-text" href="<?= $escape(View::url('nextcloud', ['view' => 'action', 'action' => 'disable_app', 'id' => $appId])) ?>"><?= $h('home_action_disable_app') ?></a>
<?php endif ?></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if ($canWrite): ?><p class="muted" data-nextcloud-app-confirm><?= $h('nc_app_toggle_confirm_hint') ?></p><?php endif ?>
<?php if (!$items): ?><p class="empty-note"><?= $h('nc_apps_empty') ?></p><?php endif ?>
</section>
