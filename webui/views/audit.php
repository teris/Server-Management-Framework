<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
$query = array_filter([
    'route' => 'audit',
    'tab' => $tab,
    'actor' => $actor,
    'provider' => $provider,
    'action' => $action,
    'status' => $status,
    'from' => is_string($_GET['from'] ?? null) ? $_GET['from'] : '',
    'to' => is_string($_GET['to'] ?? null) ? $_GET['to'] : '',
], static fn ($value) => $value !== '' && $value !== null);
$readOnly = ActionPolicy::readOnly();
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('audit_title') ?></h1><p class="muted"><?= $t('audit_description') ?></p></div>
<div class="heading-actions">
<?php if ($tab === 'audit'): ?>
<a class="button secondary" href="?<?= $escape(http_build_query($query + ['export' => 'csv'])) ?>"><?= $t('audit_export_csv') ?></a>
<a class="button secondary" href="?<?= $escape(http_build_query($query + ['export' => 'json'])) ?>"><?= $t('audit_export_json') ?></a>
<?php endif ?>
</div></div>
<?php if (!empty($notice)): ?><p class="notice" role="status"><?= $t($notice) ?></p><?php endif ?>
<?php if (!empty($webhookSecretOnce)): ?>
<p class="alert" role="status"><?= $t('webhook_secret_once') ?> <code><?= $escape($webhookSecretOnce) ?></code></p>
<?php endif ?>
<nav class="tabs" aria-label="<?= $t('resources') ?>">
<a class="<?= $tab === 'audit' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'audit'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_log') ?></a>
<a class="<?= $tab === 'jobs' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'jobs'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_jobs') ?></a>
<a class="<?= $tab === 'events' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'events'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_events') ?></a>
<a class="<?= $tab === 'webhooks' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'webhooks'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_webhooks') ?></a>
</nav>
<?php if ($tab === 'audit' || $tab === 'jobs'): ?>
<section class="panel"><form method="get" class="form-grid" action="?"><input type="hidden" name="route" value="audit"><input type="hidden" name="tab" value="<?= $escape($tab) ?>">
<label><?= $t('username') ?><input name="actor" value="<?= $escape($actor) ?>" maxlength="128"></label>
<label><?= $t('provider') ?><input name="provider" value="<?= $escape($provider) ?>" maxlength="32"></label>
<label><?= $t('operation') ?><input name="action" value="<?= $escape($action) ?>" maxlength="64" placeholder="user_create"></label>
<label><?= $t('status') ?><select name="status"><option value=""><?= $t('all') ?></option>
<option value="success" <?= $status === 'success' ? 'selected' : '' ?>><?= $t('audit_status_success') ?></option>
<option value="error" <?= $status === 'error' ? 'selected' : '' ?>><?= $t('audit_status_error') ?></option></select></label>
<label><?= $t('audit_from') ?><input type="date" name="from" value="<?= $escape((string) ($_GET['from'] ?? '')) ?>"></label>
<label><?= $t('audit_to') ?><input type="date" name="to" value="<?= $escape((string) ($_GET['to'] ?? '')) ?>"></label>
<button><?= $t('filter') ?></button></form></section>
<?php endif ?>
<?php if ($tab === 'jobs'): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_tab_jobs') ?></h2>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="job_demo">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $readOnly ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<button <?= $readOnly ? 'disabled' : '' ?>><?= $t('job_enqueue_demo') ?></button></form>
</div>
<div class="table-wrap"><table><thead><tr><th><?= $t('username') ?></th><th><?= $t('provider') ?></th><th><?= $t('operation') ?></th><th><?= $t('target') ?></th><th><?= $t('status') ?></th><th><?= $t('timestamp') ?></th></tr></thead><tbody>
<?php foreach ($jobs as $row): ?><tr>
<td><?= $escape($row['owner']) ?></td><td><?= $escape($row['provider']) ?></td><td><?= $escape($row['action']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td><td><span class="badge"><?= $escape($row['state']) ?></span></td>
<td><time datetime="<?= $escape(gmdate('c', $row['created_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?></time></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$jobs): ?><p class="empty-note"><?= $t('audit_empty') ?></p><?php endif ?>
<p class="muted"><?= $t('job_worker_hint') ?></p>
</section>
<?php elseif ($tab === 'events'): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_tab_events') ?></h2>
<p class="muted"><?= $t('events_outbox_summary', [
    'pending' => (string) ($outbox['pending'] ?? 0),
    'delivered' => (string) ($outbox['delivered'] ?? 0),
    'failed' => (string) ($outbox['failed'] ?? 0),
    'dead' => (string) ($outbox['dead'] ?? 0),
]) ?></p></div>
<div class="table-wrap"><table><thead><tr><th><?= $t('event_type') ?></th><th><?= $t('provider') ?></th><th><?= $t('username') ?></th><th><?= $t('target') ?></th><th><?= $t('timestamp') ?></th></tr></thead><tbody>
<?php foreach ($events as $row): ?><tr>
<td><?= $escape($row['type']) ?></td><td><?= $escape($row['provider']) ?></td><td><?= $escape($row['actor']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td>
<td><time datetime="<?= $escape(gmdate('c', $row['created_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?></time></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$events): ?><p class="empty-note"><?= $t('audit_empty') ?></p><?php endif ?>
<p class="muted"><?= $t('events_redaction_notice') ?></p>
</section>
<?php elseif ($tab === 'webhooks'): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('webhook_create_title') ?></h2></div>
<?php if ($readOnly): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<form method="post" class="form-grid"><?= Csrf::field() ?><input type="hidden" name="action" value="webhook_create">
<label><?= $t('name') ?><input name="name" required maxlength="160" <?= $readOnly ? 'disabled' : '' ?>></label>
<label><?= $t('webhook_url') ?><input name="url" type="url" required maxlength="512" placeholder="https://…" <?= $readOnly ? 'disabled' : '' ?>></label>
<label><?= $t('webhook_event_filter') ?><input name="event_filter" maxlength="255" placeholder="activity.*,webhook.test" <?= $readOnly ? 'disabled' : '' ?>></label>
<label class="checkbox"><input type="checkbox" name="enabled" value="1" checked <?= $readOnly ? 'disabled' : '' ?>><?= $t('enabled') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $readOnly ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<button <?= $readOnly ? 'disabled' : '' ?>><?= $t('webhook_create') ?></button>
</form>
<p class="muted"><?= $t('webhook_https_only') ?></p>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_tab_webhooks') ?></h2></div>
<div class="table-wrap"><table><thead><tr><th><?= $t('name') ?></th><th><?= $t('webhook_url') ?></th><th><?= $t('webhook_secret_prefix') ?></th><th><?= $t('status') ?></th><th><?= $t('timestamp') ?></th><th></th></tr></thead><tbody>
<?php foreach ($webhooks as $row): ?><tr>
<td><?= $escape($row['name']) ?></td>
<td class="breakable"><?= $escape($row['url']) ?></td>
<td><code><?= $escape($row['secret_prefix']) ?>…</code></td>
<td><span class="badge <?= $row['enabled'] ? 'online' : 'unknown' ?>"><?= $t($row['enabled'] ? 'enabled' : 'disabled') ?></span>
<?php if ($row['last_status']): ?> · <?= $escape($row['last_status']) ?><?php endif ?></td>
<td><?php if ($row['last_delivery_at']): ?><time datetime="<?= $escape(gmdate('c', $row['last_delivery_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', $row['last_delivery_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', $row['last_delivery_at'])) ?></time><?php else: ?>—<?php endif ?></td>
<td class="table-actions">
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="webhook_test"><input type="hidden" name="id" value="<?= $escape($row['id']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $readOnly ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<button class="secondary" <?= $readOnly ? 'disabled' : '' ?>><?= $t('webhook_test') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="webhook_toggle"><input type="hidden" name="id" value="<?= $escape($row['id']) ?>"><input type="hidden" name="enabled" value="<?= $row['enabled'] ? '0' : '1' ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $readOnly ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<button class="secondary" <?= $readOnly ? 'disabled' : '' ?>><?= $t($row['enabled'] ? 'webhook_disable' : 'webhook_enable') ?></button></form>
<form method="post" class="inline-form"><?= Csrf::field() ?><input type="hidden" name="action" value="webhook_delete"><input type="hidden" name="id" value="<?= $escape($row['id']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $readOnly ? 'disabled' : '' ?>><?= $t('confirmed_change') ?></label>
<button class="danger" <?= $readOnly ? 'disabled' : '' ?>><?= $t('delete') ?></button></form>
</td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$webhooks): ?><p class="empty-note"><?= $t('audit_empty') ?></p><?php endif ?>
</section>
<?php else: ?>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_tab_log') ?></h2></div>
<div class="table-wrap"><table><thead><tr><th><?= $t('username') ?></th><th><?= $t('provider') ?></th><th><?= $t('operation') ?></th><th><?= $t('target') ?></th><th><?= $t('status') ?></th><th><?= $t('timestamp') ?></th><th></th></tr></thead><tbody>
<?php foreach ($audit as $row): ?><tr>
<td><?= $escape($row['actor']) ?></td><td><?= $escape($row['provider']) ?></td><td><?= $escape($row['action']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td>
<td><span class="badge <?= $row['status'] === 'success' ? 'online' : 'danger' ?>"><?= $t($row['status'] === 'success' ? 'audit_status_success' : 'audit_status_error') ?></span></td>
<td><time datetime="<?= $escape(gmdate('c', $row['created_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?></time></td>
<td><a class="table-link" href="?<?= $escape(http_build_query($query + ['id' => $row['id']])) ?>"><?= $t('details') ?> →</a></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$audit): ?><p class="empty-note"><?= $t('audit_empty') ?></p><?php endif ?></section>
<?php if ($detail): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_detail') ?></h2></div>
<p class="muted"><?= $t('audit_redaction_notice') ?></p>
<pre class="terminal-output" tabindex="0"><?= $escape(json_encode($detail['detail'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
</section>
<?php endif ?>
<?php endif ?>
