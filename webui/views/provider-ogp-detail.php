<?php
declare(strict_types=1);
use Smf\WebUi\Core\{InstanceContext, View};
$escape = View::escape(...);
$t = static fn (string $key): string => View::t($key, module: $module);
$core = View::t(...);
$instanceQuery = ['instance' => $instanceId ?? ($instanceContext['instance'] ?? 'default')];
$payload = array_filter([
    'home_id' => $server['home_id'],
    'ip_id' => $server['ip_id'] !== '' ? $server['ip_id'] : null,
    'server_id' => $server['server_id'] !== '' ? $server['server_id'] : null,
    'ip' => $server['ip'] !== '' ? $server['ip'] : null,
    'port' => $server['port'] !== '' ? $server['port'] : null,
    'mod_key' => $server['mod_key'] !== '' ? $server['mod_key'] : null,
], static fn ($v) => $v !== null) + $instanceQuery;
$badgeState = $statusBadge['state'] ?? 'unknown';
$badgeClass = match ($badgeState) {
    'running' => 'running',
    'stopped' => 'stopped',
    'offline' => 'offline',
    default => 'unknown',
};
$isRunning = $badgeState === 'running';
$isStopped = in_array($badgeState, ['stopped', 'offline'], true);
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p>
<h1><?= $escape($server['name']) ?> <span class="badge <?= $escape($badgeClass) ?>"><?= $t('home_status_' . $badgeState) ?></span></h1>
<p class="muted"><?= $t('home_detail_help') ?></p>
<?= InstanceContext::switcherHtml($module, $instanceContext ?? ['instance' => $instanceQuery['instance'], 'display_name' => '', 'options' => []]) ?>
</div>
<div class="heading-actions">
<a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery)) ?>"><?= $core('back') ?></a>
<a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'detail', 'home_id' => $server['home_id'], 'refresh' => '1'])) ?>">↻ <?= $core('refresh') ?></a>
<a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'api'])) ?>"><?= $core('api_tools') ?></a>
</div></div>
<section class="panel">
<dl class="review-list">
<dt><?= $t('home_home_id') ?></dt><dd><code><?= $escape($server['home_id']) ?></code></dd>
<dt><?= $t('home_game') ?></dt><dd><?= $escape($server['game'] !== '' ? $server['game'] : '—') ?></dd>
<dt><?= $t('home_address') ?></dt><dd><?= $escape(trim($server['ip'] . ($server['port'] !== '' ? ':' . $server['port'] : '')) ?: '—') ?></dd>
<dt><?= $t('home_server_id') ?></dt><dd><?= $escape($server['server_id'] !== '' ? $server['server_id'] : '—') ?></dd>
<dt><?= $t('home_status_label') ?></dt>
<dd><span class="badge <?= $escape($badgeClass) ?>"><?= $t('home_status_' . $badgeState) ?></span>
<?php if (($statusBadge['source'] ?? '') !== ''): ?><span class="muted"> · <?= $escape((string) $statusBadge['source']) ?></span><?php endif ?>
</dd>
</dl>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('home_action_game_server_status') ?></h2></div>
<?php if ($statusError): ?><p role="alert" class="alert error"><?= $escape($statusError) ?></p>
<?php elseif ($status === null): ?><p class="muted"><?= $t('home_status_unavailable') ?></p>
<?php else: ?>
<details class="ogp-status-raw"><summary><?= $t('home_status_raw') ?></summary>
<pre class="code-block"><?= $escape(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
</details>
<?php endif ?>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('home_lifecycle') ?></h2></div>
<p class="muted"><?= $t('home_lifecycle_help') ?></p>
<?php if (($server['ip'] ?? '') === '' || ($server['port'] ?? '') === ''): ?>
<p role="status" class="alert"><?= $t('ogp_ip_port_required') ?></p>
<?php endif ?>
<div class="heading-actions">
<?php
$actions = [
    'start_game_server' => ['read' => false, 'blocked' => $isRunning],
    'stop_game_server' => ['read' => false, 'blocked' => $isStopped],
    'restart_game_server' => ['read' => false, 'blocked' => $isStopped],
    'install_game_server' => ['read' => false, 'blocked' => false],
    'game_server_status' => ['read' => true, 'blocked' => false],
];
if (!empty($bridgeConfigured)) {
    $actions['delete_game_server'] = ['read' => false, 'blocked' => false];
}
foreach ($actions as $action => $meta):
$query = ['view' => 'action', 'action' => $action] + $payload;
if ($action === 'install_game_server') {
    $query['type'] = 'steam';
}
$needsAddress = in_array($action, ['start_game_server', 'stop_game_server', 'restart_game_server', 'install_game_server'], true);
$disabled = !$canOperate || (!$meta['read'] && !$canWrite) || $meta['blocked']
    || ($needsAddress && (($server['ip'] ?? '') === '' || ($server['port'] ?? '') === ''));
?>
<a class="button <?= str_contains($action, 'stop') || str_contains($action, 'delete') ? 'danger' : 'secondary' ?><?= $disabled ? ' is-disabled' : '' ?>"
   href="<?= $disabled ? '#' : $escape(View::url($module, $query)) ?>"
   <?= $disabled ? 'aria-disabled="true" tabindex="-1"' : '' ?>><?= $t('home_action_'.$action) ?></a>
<?php endforeach ?>
</div>
<?php if (empty($bridgeConfigured)): ?><p class="muted"><?= $t('home_delete_bridge_hint') ?></p><?php endif ?>
</section>
<section class="panel" id="ogp-logs"><div class="section-heading"><h2><?= $t('home_logs_title') ?></h2></div>
<p class="muted"><?= $t('home_logs_help') ?></p>
<?php if ($logError): ?><p role="alert" class="alert error"><?= $escape($logError) ?></p><?php endif ?>
<?php if ($logFiles === []): ?>
<p class="empty-note"><?= $t('home_logs_empty') ?></p>
<?php else: ?>
<ul class="ogp-log-list">
<?php foreach ($logFiles as $file): ?>
<li><a class="text-link<?= ($logPath ?? '') === $file ? ' is-active' : '' ?>" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'detail', 'home_id' => $server['home_id'], 'log' => $file])) ?>"><?= $escape($file) ?></a></li>
<?php endforeach ?>
</ul>
<?php if (is_string($logContent)): ?>
<pre class="code-block ogp-log-body" tabindex="0"><?= $escape($logContent) ?></pre>
<?php elseif (($logPath ?? '') !== ''): ?>
<p class="muted"><?= $t('home_logs_unreadable') ?></p>
<?php endif ?>
<?php endif ?>
</section>
<section class="panel"><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'api'])) ?>"><?= $core('api_tools') ?> →</a></section>
