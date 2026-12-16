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
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p><h1><?= $t('module_title') ?></h1>
<p class="muted"><?= $t('workspace_description') ?></p>
<?= InstanceContext::switcherHtml($module, $instanceContext) ?>
</div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url($module, $instanceQuery + ['refresh' => '1'])) ?>">↻ <?= $core('refresh') ?></a>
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
<section class="panel"><div class="section-heading"><h2><?= $t('home_agents_title') ?></h2></div>
<p class="muted"><?= $t('home_ogp_help') ?></p>
<?php if ($snapshot['agents']): ?>
<table class="data-table"><thead><tr><th><?= $t('home_agent_name') ?></th><th><?= $t('home_server_id') ?></th><th></th></tr></thead><tbody>
<?php foreach ($snapshot['agents'] as $agent): ?>
<tr><td><?= $escape($agent['name']) ?></td><td><code><?= $escape($agent['id']) ?></code></td>
<td><?php if ($canWrite && $agent['id'] !== ''): ?>
<a class="button secondary small" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'action', 'action' => 'restart_agent', 'remote_server_id' => $agent['id']])) ?>"><?= $t('home_action_restart_agent') ?></a>
<?php endif ?></td></tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('home_game_servers') ?></h2>
<?php if ($canWrite): ?><a class="button" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'create'])) ?>"><?= $t('home_create_title') ?></a><?php endif ?>
</div>
<p class="muted"><?= $t('home_servers_help') ?></p>
<?php if ($snapshot['servers']): ?>
<table class="data-table"><thead><tr><th><?= $t('home_server_name') ?></th><th><?= $t('home_home_id') ?></th><th><?= $t('home_game') ?></th><th><?= $t('home_address') ?></th><th></th></tr></thead><tbody>
<?php foreach ($snapshot['servers'] as $server): ?>
<tr>
<td><?= $escape($server['name']) ?></td>
<td><code><?= $escape($server['home_id']) ?></code></td>
<td><?= $escape($server['game']) ?></td>
<td><?= $escape(trim($server['ip'] . ($server['port'] !== '' ? ':' . $server['port'] : ''))) ?></td>
<td><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'detail', 'home_id' => $server['home_id']])) ?>"><?= $t('home_open_detail') ?> →</a></td>
</tr>
<?php endforeach ?>
</tbody></table>
<?php else: ?><p class="empty-note"><?= $t('home_no_game_servers') ?></p><?php endif ?>
</section>
<?php else: ?>
<?php
$activeProtocol = in_array($protocol, ['certbot', 'ssh', 'sentry'], true) ? $protocol : 'sentry';
?>
<section class="panel"><div class="section-heading"><h2><?= $t('home_protocol_title') ?></h2></div>
<p class="muted"><?= $t('home_protocol_compare_help') ?></p>
<ul class="protocol-compare">
<?php foreach (['certbot', 'ssh', 'sentry'] as $proto): ?>
<li class="<?= $proto === $activeProtocol ? 'is-active' : '' ?>"><strong><?= $escape($proto) ?><?= $proto === $activeProtocol ? ' · ' . $t('home_protocol_active') : '' ?></strong>
<span class="muted"><?= $t('home_protocol_' . $proto) ?></span></li>
<?php endforeach ?>
</ul>
</section>
<?php
$warn = $snapshot['warnings'] ?? [];
$expiring = (int) (($warn['critical'] ?? 0) + ($warn['warning'] ?? 0) + ($warn['soon'] ?? 0));
?>
<?php if ($expiring > 0): ?>
<p role="status" class="alert"><?= $t('home_le_calendar_alert', ['count' => (string) $expiring]) ?></p>
<?php endif ?>
<section class="panel"><div class="section-heading"><h2><?= $t('home_le_calendar') ?></h2></div>
<p class="muted"><?= $t('home_le_help') ?></p>
<?php if ($snapshot['certificates']): ?>
<table class="data-table"><thead><tr><th><?= $t('home_certificate_name') ?></th><th><?= $t('home_le_expires') ?></th><th><?= $t('home_le_days_left') ?></th><th><?= $t('home_quick_actions') ?></th></tr></thead><tbody>
<?php foreach ($snapshot['certificates'] as $cert): ?>
<tr class="le-level-<?= $escape($cert['level']) ?>">
<td><code><?= $escape($cert['name']) ?></code></td>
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
<?php if (!empty($snapshot['archived'])): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('home_le_archived_title') ?></h2></div>
<p class="muted"><?= $t('home_le_archived_help') ?></p>
<table class="data-table"><thead><tr><th><?= $t('home_certificate_name') ?></th><th><?= $t('home_le_expires') ?></th></tr></thead><tbody>
<?php foreach ($snapshot['archived'] as $cert): ?>
<tr><td><code><?= $escape($cert['name']) ?></code></td><td><?= $cert['expires_at'] ? $escape($cert['expires_at']) : '—' ?></td></tr>
<?php endforeach ?>
</tbody></table>
</section>
<?php endif ?>
<?php endif ?>
<section class="panel"><a class="text-link" href="<?= $escape(View::url($module, $instanceQuery + ['view' => 'api'])) ?>"><?= $core('api_tools') ?> →</a></section>
<?php endif ?>
