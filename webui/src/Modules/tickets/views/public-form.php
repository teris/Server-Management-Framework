<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
/** @var callable $t @var callable $escape @var ?string $error @var ?string $success @var ?array $ticket @var ?string $issuedToken */
?><!doctype html>
<html lang="<?= $escape(\Smf\WebUi\Core\LanguageManager::getInstance()->getCurrentLanguage()) ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $t('ticket_public_title') ?></title>
<link rel="stylesheet" href="<?= $escape(View::url()) ?>../ui/design.css" onerror="">
<link rel="stylesheet" href="/ui/design.css">
</head>
<body class="is-anonymous">
<main class="container" style="max-width:560px;margin:2rem auto;padding:1rem">
<h1><?= $t('ticket_public_title') ?></h1>
<p class="muted"><?= $t('ticket_public_help') ?></p>
<?php if ($error): ?><p class="alert error" role="alert"><?= $escape($error) ?></p><?php endif ?>
<?php if ($success): ?><p class="alert success" role="status"><?= $escape($success) ?></p>
<?php if ($issuedToken && $ticket): ?>
<p class="muted"><?= $t('ticket_public_token_help') ?></p>
<p><a href="?route=ticket-access&amp;number=<?= $escape(rawurlencode((string) $ticket['number'])) ?>&amp;token=<?= $escape(rawurlencode($issuedToken)) ?>"><?= $escape((string) $ticket['number']) ?></a></p>
<?php endif ?>
<?php else: ?>
<form method="post"><?= Csrf::field() ?>
<label><?= $t('ticket_customer_email') ?><input type="email" name="email" required maxlength="254"></label>
<label><?= $t('ticket_customer_name') ?><input name="display_name" maxlength="160"></label>
<label><?= $t('ticket_subject') ?><input name="subject" required maxlength="200"></label>
<label><?= $t('ticket_body') ?><textarea name="body" rows="8" required maxlength="20000"></textarea></label>
<label class="sr-only" aria-hidden="true"><?= $t('ticket_public_honeypot') ?><input name="website" tabindex="-1" autocomplete="off"></label>
<button type="submit"><?= $t('ticket_public_submit') ?></button>
</form>
<?php endif ?>
</main>
</body>
</html>
