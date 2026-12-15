<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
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
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('audit_title') ?></h1><p class="muted"><?= $t('audit_description') ?></p></div>
<div class="heading-actions">
<a class="button secondary" href="?<?= $escape(http_build_query($query + ['export' => 'csv'])) ?>"><?= $t('audit_export_csv') ?></a>
<a class="button secondary" href="?<?= $escape(http_build_query($query + ['export' => 'json'])) ?>"><?= $t('audit_export_json') ?></a>
</div></div>
<nav class="tabs" aria-label="<?= $t('resources') ?>">
<a class="<?= $tab === 'audit' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'audit'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_log') ?></a>
<a class="<?= $tab === 'jobs' ? 'active' : '' ?>" href="?<?= $escape(http_build_query(['route' => 'audit', 'tab' => 'jobs'] + array_diff_key($query, ['route' => 1, 'tab' => 1]))) ?>"><?= $t('audit_tab_jobs') ?></a>
</nav>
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
<?php if ($tab === 'jobs'): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('audit_tab_jobs') ?></h2></div>
<div class="table-wrap"><table><thead><tr><th><?= $t('username') ?></th><th><?= $t('provider') ?></th><th><?= $t('operation') ?></th><th><?= $t('target') ?></th><th><?= $t('status') ?></th><th><?= $t('timestamp') ?></th></tr></thead><tbody>
<?php foreach ($jobs as $row): ?><tr>
<td><?= $escape($row['owner']) ?></td><td><?= $escape($row['provider']) ?></td><td><?= $escape($row['action']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td><td><span class="badge"><?= $escape($row['state']) ?></span></td>
<td><time datetime="<?= $escape(gmdate('c', $row['created_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', $row['created_at'])) ?></time></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$jobs): ?><p class="empty-note"><?= $t('audit_empty') ?></p><?php endif ?></section>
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
