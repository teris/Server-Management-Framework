<?php
declare(strict_types=1);
use Smf\WebUi\Core\Csrf;
use Smf\WebUi\Modules\Tickets\TicketsStore;
/** @var callable $t @var callable $escape @var array $ticket @var ?string $error */
?>
<div class="page-heading"><div><p class="eyebrow"><a href="?route=tickets"><?= $t('tickets_title') ?></a></p>
<h1><?= $escape((string) $ticket['number']) ?> · <?= $escape((string) $ticket['subject']) ?></h1>
<p class="muted"><?= $t('ticket_status_' . $ticket['status']) ?> · <?= $t('ticket_priority_' . $ticket['priority']) ?></p></div></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= $escape($error) ?></p><?php endif ?>

<section class="panel">
<dl class="review-list">
<dt><?= $t('ticket_requester') ?></dt><dd><?= $escape((string) $ticket['requester_user']) ?></dd>
<dt><?= $t('ticket_customer_email') ?></dt><dd><?= $escape((string) ($ticket['customer_email'] ?? '—')) ?></dd>
<dt><?= $t('ticket_assignee') ?></dt><dd><?= $escape((string) ($ticket['assignee'] !== '' ? $ticket['assignee'] : '—')) ?></dd>
<?php if (!empty($ticket['provider_runtime_key'])): ?>
<dt><?= $t('ticket_runtime_key') ?></dt>
<dd><a href="?route=<?= $escape(rawurlencode(explode(':', (string) $ticket['provider_runtime_key'], 2)[0])) ?>"><?= $escape((string) $ticket['provider_runtime_key']) ?></a></dd>
<?php endif ?>
</dl>
<form method="post" class="form-grid"><?= Csrf::field() ?>
<input type="hidden" name="action" value="update">
<input type="hidden" name="ticket_id" value="<?= $escape((string) $ticket['id']) ?>">
<label><?= $t('ticket_status') ?><select name="status">
<?php foreach (TicketsStore::STATUSES as $status): ?>
<option value="<?= $status ?>" <?= $ticket['status'] === $status ? 'selected' : '' ?>><?= $t('ticket_status_' . $status) ?></option>
<?php endforeach ?></select></label>
<label><?= $t('ticket_priority') ?><select name="priority">
<?php foreach (TicketsStore::PRIORITIES as $priority): ?>
<option value="<?= $priority ?>" <?= $ticket['priority'] === $priority ? 'selected' : '' ?>><?= $t('ticket_priority_' . $priority) ?></option>
<?php endforeach ?></select></label>
<label><?= $t('ticket_assignee') ?><input name="assignee" value="<?= $escape((string) $ticket['assignee']) ?>" maxlength="128"></label>
<label><?= $t('ticket_category') ?><input name="category" value="<?= $escape((string) $ticket['category']) ?>" maxlength="64"></label>
<label><?= $t('ticket_runtime_key') ?><input name="provider_runtime_key" value="<?= $escape((string) ($ticket['provider_runtime_key'] ?? '')) ?>" maxlength="128"></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit"><?= $t('ticket_update') ?></button>
</form>
</section>

<section class="panel">
<h2><?= $t('ticket_thread') ?></h2>
<?php foreach ($ticket['messages'] as $msg): ?>
<article class="ticket-message<?= !empty($msg['is_internal']) ? ' ticket-message-internal' : '' ?>">
<p class="muted"><?= $t('ticket_author_' . $msg['author_type']) ?> · <?= $escape((string) $msg['author_id']) ?>
· <time datetime="<?= $escape(gmdate('c', (int) $msg['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $msg['created_at'])) ?></time>
<?php if (!empty($msg['is_internal'])): ?> · <?= $t('ticket_internal') ?><?php endif ?></p>
<pre class="terminal-output"><?= $escape((string) $msg['body']) ?></pre>
</article>
<?php endforeach ?>
</section>

<section class="panel">
<h2><?= $t('ticket_reply') ?></h2>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="reply">
<input type="hidden" name="ticket_id" value="<?= $escape((string) $ticket['id']) ?>">
<label><?= $t('ticket_body') ?><textarea name="body" rows="5" required maxlength="20000"></textarea></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit"><?= $t('ticket_reply_public') ?></button>
</form>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="note">
<input type="hidden" name="ticket_id" value="<?= $escape((string) $ticket['id']) ?>">
<label><?= $t('ticket_body') ?><textarea name="body" rows="4" required maxlength="20000"></textarea></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit" class="secondary"><?= $t('ticket_reply_internal') ?></button>
</form>
</section>
