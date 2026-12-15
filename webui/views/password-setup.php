<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
$t = View::t(...);
$escape = View::escape(...);
?>
<div class="login-heading"><span class="login-mark">SMF</span><p class="eyebrow"><?= $t('account') ?></p><h1><?= $t('invite_setup_title') ?></h1><p class="muted"><?= $t('invite_setup_description') ?></p></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($invite === null): ?>
<section class="panel login-panel"><p class="alert error"><?= $t('invite_invalid') ?></p>
<p><a class="text-link" href="?route=login"><?= $t('login') ?> →</a></p></section>
<?php else: ?>
<section class="panel login-panel">
<p class="muted"><?= $t('invite_setup_for', ['user' => $invite['username']]) ?></p>
<p class="muted"><?= $t('invite_expires') ?> <time datetime="<?= $escape(gmdate('c', (int) $invite['expires_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', (int) $invite['expires_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $invite['expires_at'])) ?></time></p>
<form method="post" action="?route=password-setup"><?= Csrf::field() ?>
<input type="hidden" name="token" value="<?= $escape(is_string($_GET['token'] ?? null) ? $_GET['token'] : ($_POST['token'] ?? '')) ?>">
<label><?= $t('new_password') ?><input type="password" name="password" autocomplete="new-password" maxlength="72" aria-describedby="invite-password-policy" required></label>
<label><?= $t('repeat_password') ?><input type="password" name="password_confirm" autocomplete="new-password" maxlength="72" required></label>
<p id="invite-password-policy" class="muted"><?= $escape($passwordPolicyText) ?></p>
<?php if ($passwordPolicyError): ?><p role="alert" class="alert error"><?= $t('password_policy_configuration') ?></p><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirm_password_change') ?></label>
<button <?= $passwordPolicyError ? 'disabled' : '' ?>><?= $t('invite_set_password') ?></button>
</form></section>
<?php endif ?>
