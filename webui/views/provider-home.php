<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, InstanceContext, View};
$escape = View::escape(...);
$t = static fn (string $key, array $params = []): string => View::t($key, $params, module: $module);
$core = View::t(...);
$canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
$canOperate = $auth->allows('operate');
$instanceContext = $instanceContext ?? ['instance' => 'default', 'display_name' => '', 'options' => []];
$instanceQuery = ['instance' => $instanceId ?? ($instanceContext['instance'] ?? 'default')];
?>
<div class="page-heading detail-header">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p><h1><?= $t('module_title') ?></h1>
<p class="muted"><?= $t('workspace_description') ?></p>
<?= InstanceContext::switcherHtml($module, $instanceContext) ?>
</div>
<div class="heading-actions list-toolbar"><a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery + ['refresh' => '1'])) ?>">↻ <?= $core('refresh') ?></a>
<?php if ($auth->allows('configure')): ?><a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'api'])) ?>"><?= $core('api_tools') ?></a><?php endif ?>
</div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error === 'provider_error' ? $core('provider_error') : $error) ?></p><?php endif ?>
<?php if (!$snapshot['ok']): ?><section class="panel empty-state"><h2><?= $core('unavailable') ?></h2><p><?= $core('provider_error') ?></p></section>
<?php else: ?>
<div class="metric-grid">
<?php foreach ($snapshot['metrics'] as $metric): ?>
<section class="metric-card"><span><?= $t($metric['label']) === $metric['label'] ? $core($metric['label']) : $t($metric['label']) ?></span><strong><?= (int) $metric['value'] ?></strong></section>
<?php endforeach ?>
</div>
<?php if ($module === 'opengamepanel'): ?>
<section class="panel"><div class="section-heading detail-header"><h2><?= $t('home_agents_title') ?></h2></div>
<p class="muted"><?= $t('home_ogp_help') ?></p>
<?php if ($snapshot['agents']): ?>
<table class="data-table"><thead><tr><th><?= $t('home_agent_name') ?></th><th><?= $t('home_server_id') ?></th><th></th></tr></thead><tbody>
<?php foreach ($snapshot['agents'] as $agent): ?>
<tr><td><?= $escape($agent['name']) ?></td><td><code><?= $escape($agent['id']) ?></code></td>
<td class="actions-cell"><?php if ($canWrite && $agent['id'] !== ''): ?>
<a class="button secondary small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'restart_agent', 'remote_server_id' => $agent['id']])) ?>"><?= $t('home_action_restart_agent') ?></a>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
</section>
<section class="panel"><div class="section-heading detail-header list-toolbar"><h2><?= $t('home_game_servers') ?></h2>
<?php if ($canWrite): ?><a class="button" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'create'])) ?>"><?= $t('home_create_title') ?></a><?php endif ?>
</div>
<p class="muted"><?= $t('home_servers_help') ?></p>
<?php if ($snapshot['servers']): ?>
<table class="data-table"><thead><tr><th><?= $t('home_server_name') ?></th><th><?= $t('home_home_id') ?></th><th><?= $t('home_game') ?></th><th><?= $t('home_address') ?></th><th><?= $t('home_lifecycle') ?></th><th></th></tr></thead><tbody>
<?php foreach ($snapshot['servers'] as $server): ?>
<?php
$serverPayload = array_filter([
    'home_id' => $server['home_id'],
    'ip_id' => ($server['ip_id'] ?? '') !== '' ? $server['ip_id'] : null,
    'server_id' => ($server['server_id'] ?? '') !== '' ? $server['server_id'] : null,
    'ip' => ($server['ip'] ?? '') !== '' ? $server['ip'] : null,
    'port' => ($server['port'] ?? '') !== '' ? $server['port'] : null,
    'mod_key' => ($server['mod_key'] ?? '') !== '' ? $server['mod_key'] : null,
], static fn ($v) => $v !== null) + $instanceQuery;
$addrOk = ($server['ip'] ?? '') !== '' && ($server['port'] ?? '') !== '';
?>
<tr>
<td><?= $escape($server['name']) ?></td>
<td><code><?= $escape($server['home_id']) ?></code></td>
<td><?= $escape($server['game']) ?></td>
<td><?= $escape(trim($server['ip'] . ($server['port'] !== '' ? ':' . $server['port'] : ''))) ?></td>
<td class="actions actions-cell">
<?php if ($canWrite && $addrOk): ?>
<a class="button secondary small" href="<?= $escape(View::url($module, ['view' => 'action', 'action' => 'start_game_server'] + $serverPayload)) ?>"><?= $t('home_action_start_game_server') ?></a>
<a class="button danger small" href="<?= $escape(View::url($module, ['view' => 'action', 'action' => 'stop_game_server'] + $serverPayload)) ?>"><?= $t('home_action_stop_game_server') ?></a>
<a class="button secondary small" href="<?= $escape(View::url($module, ['view' => 'action', 'action' => 'restart_game_server'] + $serverPayload)) ?>"><?= $t('home_action_restart_game_server') ?></a>
<?php else: ?>—<?php endif ?>
</td>
<td class="actions-cell"><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'detail', 'home_id' => $server['home_id']])) ?>"><?= $t('home_open_detail') ?> →</a></td>
</tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $t('home_no_game_servers') ?></p><?php endif ?>
</section>
<?php else: ?>
<?php
$activeProtocol = in_array($protocol, ['certbot', 'ssh', 'sentry'], true) ? $protocol : 'sentry';
$leFocus = $leFocus ?? '';
$leLevelFilter = $leLevelFilter ?? '';
$archiveQuery = $archiveQuery ?? '';
if (!in_array($leLevelFilter, ['critical', 'warning', 'soon', 'ok', 'unknown', ''], true)) {
    $leLevelFilter = '';
}
?>
<section class="panel le-protocol-panel"><div class="section-heading detail-header"><h2><?= $t('home_protocol_title') ?></h2>
<span class="badge status-badge ok online"><?= $escape($activeProtocol) ?> · <?= $t('home_protocol_active') ?></span></div>
<p class="muted"><?= $t('home_protocol_compare_help') ?></p>
<div class="protocol-compare-grid" role="list">
<?php foreach (['certbot', 'ssh', 'sentry'] as $proto): ?>
<article class="protocol-card <?= $proto === $activeProtocol ? 'is-active' : '' ?>" role="listitem">
<strong><?= $escape($proto) ?></strong>
<p class="muted"><?= $t('home_protocol_' . $proto) ?></p>
</article>
<?php endforeach ?>
</div>
</section>
<?php
$warn = $snapshot['warnings'] ?? [];
$expiring = (int) (($warn['critical'] ?? 0) + ($warn['warning'] ?? 0) + ($warn['soon'] ?? 0));
$calendarCerts = array_values(array_filter(
    is_array($snapshot['certificates'] ?? null) ? $snapshot['certificates'] : [],
    static fn ($cert): bool => is_array($cert) && ($leLevelFilter === '' || ($cert['level'] ?? '') === $leLevelFilter)
));
?>
<?php if ($expiring > 0): ?>
<p role="status" class="alert"><?= $t('home_le_calendar_alert', ['count' => (string) $expiring]) ?>
<a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['le_level' => 'critical'])) ?>"><?= $t('home_le_filter_critical') ?></a>
· <a class="text-link" href="<?= $escape(View::url('settings')) ?>#notifications"><?= $t('home_le_open_notifications') ?></a>
</p>
<?php endif ?>
<section class="panel" id="le-calendar"><div class="section-heading"><h2><?= $t('home_le_calendar') ?></h2></div>
<p class="muted"><?= $t('home_le_help') ?></p>
<form method="get" class="filter-bar le-level-filter" action="">
<input type="hidden" name="route" value="<?= $escape($module) ?>">
<?php if (($instanceQuery['instance'] ?? 'default') !== 'default'): ?><input type="hidden" name="instance" value="<?= $escape((string) $instanceQuery['instance']) ?>"><?php endif ?>
<label><?= $t('home_le_filter_level') ?>
<select name="le_level" onchange="this.form.submit()">
<option value=""><?= $t('home_le_filter_all') ?></option>
<?php foreach (['critical', 'warning', 'soon', 'ok', 'unknown'] as $lvl): ?>
<option value="<?= $escape($lvl) ?>"<?= $leLevelFilter === $lvl ? ' selected' : '' ?>><?= $t('home_le_level_' . $lvl) ?></option>
<?php endforeach ?>
</select>
</label>
<?php if ($leFocus !== ''): ?><input type="hidden" name="focus" value="<?= $escape($leFocus) ?>"><?php endif ?>
</form>
<?php if ($calendarCerts): ?>
<table class="data-table"><thead><tr><th><?= $t('home_certificate_name') ?></th><th><?= $t('home_le_expires') ?></th><th><?= $t('home_le_days_left') ?></th><th><?= $t('home_quick_actions') ?></th></tr></thead><tbody>
<?php foreach ($calendarCerts as $cert): ?>
<tr class="le-level-<?= $escape($cert['level']) ?><?= $leFocus === ($cert['name'] ?? '') ? ' is-focused' : '' ?>"<?= $leFocus === ($cert['name'] ?? '') ? ' id="le-focus"' : '' ?>>
<td><code><?= $escape($cert['name']) ?></code>
<?php if ($leFocus === ($cert['name'] ?? '')): ?><span class="badge warning"><?= $t('home_le_focused') ?></span><?php endif ?>
</td>
<td><?= $cert['expires_at'] ? $escape($cert['expires_at']) : '—' ?></td>
<td><?php if ($cert['days_left'] === null): ?>—<?php else: ?><span class="badge <?= $cert['level'] === 'ok' ? 'online' : ($cert['level'] === 'critical' ? 'danger' : 'warning') ?>"><?= (int) $cert['days_left'] ?></span><?php endif ?></td>
<td class="actions">
<?php if ($canWrite): ?>
<a class="button secondary small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'renew_certificate', 'certificateId' => $cert['name']])) ?>"><?= $t('home_action_renew_certificate') ?></a>
<a class="button secondary small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'renew_certificate', 'certificateId' => $cert['name'], 'dryRun' => '1'])) ?>"><?= $t('home_dry_run') ?></a>
<a class="button secondary small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'archive_certificate', 'name' => $cert['name']])) ?>"><?= $t('home_action_archive_certificate') ?></a>
<a class="button danger small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'delete_certificate', 'name' => $cert['name']])) ?>"><?= $t('home_action_delete_certificate') ?></a>
<?php else: ?>—<?php endif ?>
</td>
</tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
</section>
<?php
$archived = is_array($snapshot['archived'] ?? null) ? $snapshot['archived'] : [];
$archivedFiltered = $archiveQuery === '' ? $archived : array_values(array_filter(
    $archived,
    static function ($cert) use ($archiveQuery): bool {
        if (!is_array($cert)) {
            return false;
        }
        $hay = strtolower((string) ($cert['name'] ?? '') . ' ' . (string) ($cert['expires_at'] ?? ''));
        return str_contains($hay, strtolower($archiveQuery));
    }
));
?>
<?php if ($archived !== []): ?>
<section class="panel" id="le-archive"><div class="section-heading"><h2><?= $t('home_le_archived_title') ?></h2></div>
<p class="muted"><?= $t('home_le_archived_help') ?></p>
<form method="get" class="filter-bar" action="">
<input type="hidden" name="route" value="<?= $escape($module) ?>">
<?php if (($instanceQuery['instance'] ?? 'default') !== 'default'): ?><input type="hidden" name="instance" value="<?= $escape((string) $instanceQuery['instance']) ?>"><?php endif ?>
<?php if ($leLevelFilter !== ''): ?><input type="hidden" name="le_level" value="<?= $escape($leLevelFilter) ?>"><?php endif ?>
<label><?= $t('home_le_archive_filter') ?>
<input type="search" name="archive_q" value="<?= $escape($archiveQuery) ?>" placeholder="<?= $escape($t('home_le_archive_filter_placeholder')) ?>">
</label>
<button type="submit" class="button secondary"><?= $core('filter') ?></button>
<?php if ($archiveQuery !== ''): ?><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ($leLevelFilter !== '' ? ['le_level' => $leLevelFilter] : []))) ?>"><?= $t('home_le_archive_clear') ?></a><?php endif ?>
</form>
<?php if ($archivedFiltered): ?>
<table class="data-table"><thead><tr><th><?= $t('home_certificate_name') ?></th><th><?= $t('home_le_expires') ?></th></tr></thead><tbody>
<?php foreach ($archivedFiltered as $cert): ?>
<tr><td><code><?= $escape($cert['name']) ?></code></td><td><?= $cert['expires_at'] ? $escape($cert['expires_at']) : '—' ?></td></tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $t('home_le_archive_empty_filter') ?></p><?php endif ?>
</section>
<?php endif ?>
<?php endif ?>
<section class="panel"><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'api'])) ?>"><?= $core('api_tools') ?> →</a></section>
<?php endif ?>
