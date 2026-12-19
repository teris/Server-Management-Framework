<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, View};

$escape = View::escape(...);
$tr = View::t(...);
$canWrite = $canConfigure && !ActionPolicy::readOnly();
?>
<div class="page-heading">
<div>
<p class="eyebrow"><?= $tr('workspace') ?></p>
<h1><?= $tr('fleet_title') ?></h1>
<p class="muted"><?= $tr('fleet_description') ?></p>
</div>
<div class="heading-actions">
<a class="button secondary" href="<?= $escape(View::url('connections')) ?>"><?= $tr('connections') ?></a>
</div>
</div>

<form method="get" class="panel fleet-filters">
<input type="hidden" name="route" value="fleet">
<label><?= $tr('provider') ?>
<select name="type">
<option value=""><?= $tr('fleet_all_types') ?></option>
<?php foreach ($types as $type): ?>
<option value="<?= $escape($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= $escape($type) ?></option>
<?php endforeach ?>
</select>
</label>
<label><?= $tr('fleet_tag') ?>
<select name="tag">
<option value=""><?= $tr('fleet_all_tags') ?></option>
<?php foreach ($allTags as $tag): ?>
<option value="<?= $escape($tag) ?>" <?= $tagFilter === $tag ? 'selected' : '' ?>><?= $escape($tag) ?></option>
<?php endforeach ?>
</select>
</label>
<button class="secondary"><?= $tr('fleet_filter') ?></button>
</form>

<?php if (!empty($pendingApprovals)): ?>
<section class="panel" data-fleet-approvals>
<h2><?= $tr('fleet_approvals_title') ?></h2>
<p class="muted"><?= $tr('fleet_approvals_help') ?></p>
<ul class="fleet-approval-list">
<?php foreach ($pendingApprovals as $approval): ?>
<li>
<code><?= $escape($approval['summary']) ?></code>
· <?= $tr('fleet_approval_by') ?> <?= $escape($approval['requester']) ?>
<?php if ($approval['requester'] !== $auth->username()): ?>
<form method="post" class="inline"><?= \Smf\WebUi\Core\Csrf::field() ?>
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_approval_approve">
<input type="hidden" name="approval_id" value="<?= $escape($approval['id']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $tr('confirmed_change') ?></label>
<button><?= $tr('fleet_approval_approve') ?></button>
</form>
<?php endif ?>
<form method="post" class="inline"><?= \Smf\WebUi\Core\Csrf::field() ?>
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_approval_reject">
<input type="hidden" name="approval_id" value="<?= $escape($approval['id']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $tr('confirmed_change') ?></label>
<button class="secondary"><?= $tr('fleet_approval_reject') ?></button>
</form>
</li>
<?php endforeach ?>
</ul>
</section>
<?php elseif (!empty($dualApprovalEnabled) && $auth->role() === 'admin'): ?>
<p class="muted"><?= $tr('fleet_approvals_empty') ?></p>
<?php endif ?>

<?php if ($notice === 'fleet_probe_done' && is_array($bulkSummary)): ?>
<p role="status" class="alert"><?= $tr('fleet_probe_summary', [
    'ok' => (string) ($bulkSummary['ok'] ?? 0),
    'fail' => (string) ($bulkSummary['fail'] ?? 0),
    'skipped' => (string) ($bulkSummary['skipped'] ?? 0),
]) ?></p>
<?php endif ?>

<?php if ($rows === []): ?>
<section class="panel empty-state"><h2><?= $tr('fleet_empty') ?></h2><p><?= $tr('fleet_empty_hint') ?></p></section>
<?php else: ?>
<section class="panel">
<div class="section-heading"><h2><?= $tr('fleet_instances') ?></h2></div>
<?php if ($canWrite): ?>
<form method="post" id="fleet-probe-form">
<input type="hidden" name="csrf" value="<?= $escape(\Smf\WebUi\Core\Csrf::token()) ?>">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_bulk_probe">
<p class="form-actions">
<label class="confirm-inline"><input type="checkbox" name="confirm" value="1" required> <?= $tr('fleet_probe_confirm') ?></label>
<button><?= $tr('fleet_bulk_probe') ?></button>
</p>
<?php endif ?>
<div class="table-wrap">
<table class="table-mobile-cards">
<thead>
<tr>
<?php if ($canWrite): ?><th scope="col"><?= $tr('fleet_select') ?></th><?php endif ?>
<th scope="col"><?= $tr('provider') ?></th>
<th scope="col"><?= $tr('instance') ?></th>
<th scope="col"><?= $tr('fleet_tag') ?></th>
<th scope="col"><?= $tr('state') ?></th>
<th scope="col"><?= $tr('fleet_probe') ?></th>
<th scope="col"><?= $tr('details') ?></th>
</tr>
</thead>
<tbody>
<?php foreach ($rows as $row):
    $probe = $row['probe'];
    $health = $probe === null ? 'pending' : ($probe['ok'] ? 'healthy' : 'danger');
    $latency = $probe !== null && $probe['duration_ms'] > 0
        ? number_format($probe['duration_ms'], 0) . ' ms'
        : '—';
?>
<tr>
<?php if ($canWrite): ?>
<td data-label="<?= $escape($tr('fleet_select')) ?>">
<input type="checkbox" form="fleet-probe-form" name="runtime_keys[]" value="<?= $escape($row['runtime_key']) ?>" <?= $row['enabled'] ? '' : 'disabled' ?>>
</td>
<?php endif ?>
<td data-label="<?= $escape($tr('provider')) ?>"><code><?= $escape($row['type']) ?></code></td>
<td data-label="<?= $escape($tr('instance')) ?>">
<strong><?= $escape($row['display_name']) ?></strong>
<small><code><?= $escape($row['runtime_key']) ?></code></small>
</td>
<td data-label="<?= $escape($tr('fleet_tag')) ?>">
<?php if ($row['tags'] === []): ?><span class="muted">—</span>
<?php else: foreach ($row['tags'] as $tag): ?><span class="badge"><?= $escape($tag) ?></span> <?php endforeach; endif ?>
</td>
<td data-label="<?= $escape($tr('state')) ?>">
<span class="badge <?= $row['enabled'] ? ($row['live'] ? 'online' : 'warning') : 'offline' ?>">
<?= $tr($row['enabled'] ? ($row['live'] ? 'enabled' : 'fleet_enabled_offline') : 'disabled') ?>
</span>
</td>
<td data-label="<?= $escape($tr('fleet_probe')) ?>">
<span class="status-dot" data-health="<?= $escape($health) ?>"></span>
<?= $escape($latency) ?>
<?php if ($probe !== null && $probe['checked_at']): ?>
<small><time data-timestamp="<?= (int) $probe['checked_at'] ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $probe['checked_at'])) ?> UTC</time></small>
<?php endif ?>
</td>
<td data-label="<?= $escape($tr('details')) ?>">
<a class="text-link" href="<?= $escape($row['module_url']) ?>"><?= $tr('fleet_open') ?> →</a>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
<?php if ($canWrite): ?></form><?php endif ?>
</section>

<?php if ($canOperate):
    $operateQuery = array_filter(['type' => $typeFilter, 'tag' => $tagFilter], static fn (string $v): bool => $v !== '');
    $operateAction = View::url('fleet', $operateQuery);
    $operateWriteBlocked = ActionPolicy::readOnly();
?>
<section class="panel" id="fleet-operate">
<div class="section-heading"><h2><?= $tr('fleet_operate_title') ?></h2></div>
<p class="muted"><?= $tr('fleet_operate_help') ?></p>
<?php if ($operateWriteBlocked): ?><p class="alert"><?= $tr('read_only_notice') ?></p><?php endif ?>
<?php if ($notice === 'fleet_operate_done' && is_array($operateResults)): ?>
<p role="status" class="alert"><?= $tr('fleet_operate_done') ?></p>
<ul class="fleet-operate-results">
<?php foreach ($operateResults as $result): ?>
<li><code><?= $escape($result['runtime_key']) ?></code> · <?= $escape(($result['node'] !== '' ? $result['node'] . ' / ' : '') . $result['name']) ?> · <?= $tr('fleet_operate_' . $result['state']) ?></li>
<?php endforeach ?>
</ul>
<a class="button secondary" href="<?= $escape($operateAction) ?>"><?= $tr('back') ?></a>
<?php elseif ($notice === 'fleet_operate_review' && is_array($operateReview)): ?>
<h3><?= $tr('resource_review') ?></h3>
<p><?= $tr('fleet_operate_' . $operation) ?> · <?= count($operateReview['targets']) ?></p>
<?php if ($operateReview['skipped'] !== []): ?>
<p class="alert"><?= $tr('fleet_operate_skipped_instances', ['instances' => implode(', ', $operateReview['skipped'])]) ?></p>
<?php endif ?>
<?php if (is_array($operateDraft)): ?>
<ul>
<?php foreach ($operateReview['targets'] as $target): ?>
<li><code><?= $escape($target['runtime_key']) ?></code> · <?= $escape(($target['node'] !== '' ? $target['node'] . ' / ' : '') . $target['name'] . ' (' . $target['id'] . ')') ?> · <?= $tr($target['status']) ?></li>
<?php endforeach ?>
</ul>
<form method="post" action="<?= $escape($operateAction) ?>">
<input type="hidden" name="csrf" value="<?= $escape(\Smf\WebUi\Core\Csrf::token()) ?>">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_operate_commit">
<input type="hidden" name="draft_token" value="<?= $escape($operateDraft['token']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $operateWriteBlocked ? 'disabled' : '' ?>> <?= $tr('confirmed_change') ?></label>
<p class="form-actions"><a class="button secondary" href="<?= $escape($operateAction) ?>"><?= $tr('cancel') ?></a>
<button <?= $operateWriteBlocked ? 'disabled' : '' ?>><?= $tr('fleet_operate_execute') ?></button></p>
</form>
<?php else: ?>
<p class="muted"><?= $tr('fleet_operate_no_targets') ?></p>
<a class="button secondary" href="<?= $escape($operateAction) ?>"><?= $tr('back') ?></a>
<?php endif ?>
<?php elseif ($operableRows === []): ?>
<p class="muted"><?= $tr('fleet_operate_none_eligible') ?></p>
<?php else: ?>
<form method="post" action="<?= $escape($operateAction) ?>" id="fleet-operate-form">
<input type="hidden" name="csrf" value="<?= $escape(\Smf\WebUi\Core\Csrf::token()) ?>">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_operate_review">
<fieldset>
<legend><?= $tr('fleet_operate_instances') ?></legend>
<?php foreach ($operableRows as $row): ?>
<label class="checkbox"><input type="checkbox" name="operate_keys[]" value="<?= $escape($row['runtime_key']) ?>"> <?= $escape($row['display_name']) ?> <code><?= $escape($row['runtime_key']) ?></code></label>
<?php endforeach ?>
</fieldset>
<label><?= $tr('operation') ?>
<select name="operation">
<option value="start"><?= $tr('fleet_operate_start') ?></option>
<option value="stop"><?= $tr('fleet_operate_stop') ?></option>
</select>
</label>
<p class="muted"><?= $tr('fleet_operate_review_hint') ?></p>
<button class="secondary"><?= $tr('prepare_draft') ?></button>
</form>
<?php endif ?>
</section>
<?php endif ?>

<?php if ($canWrite): ?>
<section class="panel">
<h2><?= $tr('fleet_edit_tags') ?></h2>
<p class="muted"><?= $tr('fleet_tags_help') ?></p>
<?php foreach ($rows as $row): ?>
<form method="post" class="fleet-tag-row">
<input type="hidden" name="csrf" value="<?= $escape(\Smf\WebUi\Core\Csrf::token()) ?>">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="action" value="fleet_save_tags">
<input type="hidden" name="runtime_key" value="<?= $escape($row['runtime_key']) ?>">
<input type="hidden" name="filter_type" value="<?= $escape($typeFilter) ?>">
<input type="hidden" name="filter_tag" value="<?= $escape($tagFilter) ?>">
<input type="hidden" name="confirm" value="1">
<label><span><?= $escape($row['display_name']) ?> <code><?= $escape($row['runtime_key']) ?></code></span>
<input type="text" name="tags" value="<?= $escape(implode(', ', $row['tags'])) ?>" maxlength="128" placeholder="prod, staging">
</label>
<button class="secondary"><?= $tr('save') ?></button>
</form>
<?php endforeach ?>
</section>
<?php endif ?>
<?php endif ?>
