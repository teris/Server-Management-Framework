<?php
declare(strict_types=1);
use Smf\WebUi\Core\Csrf;
use Smf\WebUi\Modules\Tickets\TicketsStore;
/** @var callable $t @var callable $escape @var array $tickets @var array $filters @var array $prefill @var ?string $error @var \Smf\WebUi\Core\Auth $auth */
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('nav_group_operations') ?></p><h1><?= $t('tickets_title') ?></h1><p class="muted"><?= $t('tickets_description') ?></p></div>
<a class="button" href="?route=tickets#ticket-create"><?= $t('ticket_create') ?></a></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= $escape($error) ?></p><?php endif ?>

<section class="panel">
<form method="get" class="form-grid">
<input type="hidden" name="route" value="tickets">
<label><?= $t('ticket_status') ?><select name="status"><option value=""><?= $t('ticket_filter_any') ?></option>
<?php foreach (TicketsStore::STATUSES as $status): ?>
<option value="<?= $status ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>><?= $t('ticket_status_' . $status) ?></option>
<?php endforeach ?></select></label>
<label><?= $t('ticket_priority') ?><select name="priority"><option value=""><?= $t('ticket_filter_any') ?></option>
<?php foreach (TicketsStore::PRIORITIES as $priority): ?>
<option value="<?= $priority ?>" <?= ($filters['priority'] ?? '') === $priority ? 'selected' : '' ?>><?= $t('ticket_priority_' . $priority) ?></option>
<?php endforeach ?></select></label>
<label><?= $t('ticket_assignee') ?><input name="assignee" value="<?= $escape($filters['assignee'] ?? '') ?>" maxlength="128"></label>
<label><?= $t('ticket_search') ?><input name="q" value="<?= $escape($filters['q'] ?? '') ?>" maxlength="80"></label>
<button type="submit"><?= $t('ticket_filter') ?></button>
</form>
</section>

<section class="panel">
<table class="data-table">
<thead><tr><th><?= $t('ticket_number') ?></th><th><?= $t('ticket_subject') ?></th><th><?= $t('ticket_status') ?></th><th><?= $t('ticket_priority') ?></th><th><?= $t('ticket_assignee') ?></th><th><?= $t('ticket_updated') ?></th></tr></thead>
<tbody>
<?php if ($tickets === []): ?>
<tr><td colspan="6" class="muted"><?= $t('ticket_empty') ?></td></tr>
<?php else: foreach ($tickets as $row): ?>
<tr>
<td><a href="?route=tickets&amp;id=<?= $escape(rawurlencode((string) $row['id'])) ?>"><?= $escape((string) $row['number']) ?></a></td>
<td><?= $escape((string) $row['subject']) ?></td>
<td><?= $t('ticket_status_' . $row['status']) ?></td>
<td><?= $t('ticket_priority_' . $row['priority']) ?></td>
<td><?= $escape((string) ($row['assignee'] !== '' ? $row['assignee'] : '—')) ?></td>
<td><time datetime="<?= $escape(gmdate('c', (int) $row['updated_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $row['updated_at'])) ?></time></td>
</tr>
<?php endforeach; endif ?>
</tbody>
</table>
</section>

<section class="panel" id="ticket-create">
<h2><?= $t('ticket_create') ?></h2>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="create">
<div class="form-grid">
<label><?= $t('ticket_subject') ?><input name="subject" required maxlength="200" value="<?= $escape($prefill['subject'] ?? '') ?>"></label>
<label><?= $t('ticket_priority') ?><select name="priority">
<?php foreach (TicketsStore::PRIORITIES as $priority): ?>
<option value="<?= $priority ?>" <?= ($prefill['priority'] ?? 'normal') === $priority ? 'selected' : '' ?>><?= $t('ticket_priority_' . $priority) ?></option>
<?php endforeach ?></select></label>
<label><?= $t('ticket_category') ?><input name="category" maxlength="64"></label>
<label><?= $t('ticket_assignee') ?><input name="assignee" maxlength="128" value="<?= $escape($auth->username()) ?>"></label>
<label><?= $t('ticket_customer_email') ?><input type="email" name="email" maxlength="254"></label>
<label><?= $t('ticket_customer_name') ?><input name="display_name" maxlength="160"></label>
<label><?= $t('ticket_runtime_key') ?><input name="provider_runtime_key" maxlength="128" value="<?= $escape($prefill['provider_runtime_key'] ?? '') ?>"></label>
</div>
<label><?= $t('ticket_body') ?><textarea name="body" rows="6" required maxlength="20000"><?= $escape($prefill['body'] ?? '') ?></textarea></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit"><?= $t('ticket_create') ?></button>
</form>
</section>
