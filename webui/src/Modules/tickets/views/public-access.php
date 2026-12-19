<?php
declare(strict_types=1);
use Smf\WebUi\Core\Csrf;
/** @var callable $t @var callable $escape @var ?string $error @var ?string $success @var ?array $ticket */
$number = isset($_GET['number']) && is_string($_GET['number']) ? $_GET['number'] : (string) ($_POST['number'] ?? '');
$token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : (string) ($_POST['token'] ?? '');
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $ticket ? $t('ticket_public_view_title', ['number' => (string) $ticket['number']]) : $t('ticket_missing') ?></title>
<link rel="stylesheet" href="/ui/design.css">
</head>
<body class="is-anonymous">
<main class="container" style="max-width:640px;margin:2rem auto;padding:1rem">
<?php if ($error && $ticket === null): ?>
<p class="alert error"><?= $escape($error) ?></p>
<?php else: ?>
<h1><?= $t('ticket_public_view_title', ['number' => (string) ($ticket['number'] ?? '')]) ?></h1>
<p><?= $escape((string) ($ticket['subject'] ?? '')) ?> · <?= $t('ticket_status_' . ($ticket['status'] ?? 'open')) ?></p>
<?php if ($error): ?><p class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($success): ?><p class="alert success"><?= $escape($success) ?></p><?php endif ?>
<?php foreach (($ticket['messages'] ?? []) as $msg): ?>
<article>
<p class="muted"><?= $t('ticket_author_' . $msg['author_type']) ?> · <?= $escape(gmdate('Y-m-d H:i', (int) $msg['created_at'])) ?></p>
<pre><?= $escape((string) $msg['body']) ?></pre>
</article>
<?php endforeach ?>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="number" value="<?= $escape($number) ?>">
<input type="hidden" name="token" value="<?= $escape($token) ?>">
<label><?= $t('ticket_body') ?><textarea name="body" rows="5" required maxlength="20000"></textarea></label>
<button type="submit"><?= $t('ticket_reply_public') ?></button>
</form>
<?php endif ?>
</main>
</body>
</html>
