<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
$t = View::t(...); $escape = View::escape(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('account') ?></p><h1><?= $t('my_profile') ?></h1><p class="muted"><?= $t('profile_description') ?></p></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<div class="settings-grid">
<section class="panel"><h2><?= $t('personal_details') ?></h2>
<form method="post" id="profile-form"><?= Csrf::field() ?><input type="hidden" name="action" value="profile"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<div class="form-grid"><label><?= $t('username') ?><input value="<?= $escape($record['username']) ?>" readonly></label>
<?php require __DIR__ . '/profile-fields.php'; ?>
<label><?= $t('language') ?><select name="language"><option value="de" <?= $selectedLanguage === 'de' ? 'selected' : '' ?>><?= $t('language_de') ?></option><option value="en" <?= $selectedLanguage === 'en' ? 'selected' : '' ?>><?= $t('language_en') ?></option></select></label>
<label><?= $t('role') ?><input value="<?= $t($record['role']) ?>" readonly></label></div>
<div class="form-actions"><button><?= $t('save_profile') ?></button></div></form></section>
<section class="panel"><h2><?= $t('change_password') ?></h2><p class="muted"><?= $t('password_change_description') ?></p>
<form method="post" id="password-form"><?= Csrf::field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('current_password') ?><input type="password" name="current_password" autocomplete="current-password" required></label>
<label><?= $t('new_password') ?><input type="password" name="password" autocomplete="new-password" maxlength="72" aria-describedby="profile-password-policy" required></label>
<label><?= $t('repeat_password') ?><input type="password" name="password_confirm" autocomplete="new-password" maxlength="72" required></label><p id="profile-password-policy" class="muted"><?= $escape($passwordPolicyText) ?></p>
<?php if ($passwordPolicyError): ?><p role="alert" class="alert error"><?= $t('password_policy_configuration') ?></p><?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirm_password_change') ?></label><button <?= $passwordPolicyError ? 'disabled' : '' ?>><?= $t('change_password') ?></button>
</form></section>
<section class="panel span-full" aria-labelledby="sessions-heading"><h2 id="sessions-heading"><?= $t('account_sessions') ?></h2><p class="muted"><?= $t('sessions_description') ?></p>
<p class="muted"><?= $t('sessions_tracking_help') ?></p>
<p class="muted"><?= $t('sessions_own_only') ?></p>
<?php if (!$activeSessions): ?><p class="empty-note"><?= $t('sessions_empty') ?></p>
<?php else: ?>
<div class="table-wrap"><table id="active-sessions"><caption class="sr-only"><?= $t('active_sessions') ?></caption><thead><tr><th scope="col"><?= $t('session_device') ?></th><th scope="col"><?= $t('session_address') ?></th><th scope="col"><?= $t('session_created') ?></th><th scope="col"><?= $t('session_last_seen') ?></th><th scope="col"><?= $t('actions') ?></th></tr></thead><tbody>
<?php foreach ($activeSessions as $session): $current = hash_equals($_SESSION['session_key'] ?? '', $session['id']); ?>
<tr data-session-current="<?= $current ? 'true' : 'false' ?>"><td><?= $t('session_browser_' . $session['browser']) ?> · <?= $t('session_platform_' . $session['platform']) ?><?php if ($current): ?><span class="badge online"><?= $t('session_current') ?></span><?php endif ?></td><td><?= $escape($session['address'] ?: '—') ?></td><td><time datetime="<?= gmdate('c', (int) $session['created_at']) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', (int) $session['created_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', (int) $session['created_at'])) ?></time></td><td><time datetime="<?= gmdate('c', (int) $session['last_seen']) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', (int) $session['last_seen'])) ?>"><?= $escape(gmdate('Y-m-d H:i:s', (int) $session['last_seen'])) ?></time></td><td><?php if (!$current): ?><form method="post" class="session-revoke-form"><?= Csrf::field() ?><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_key" value="<?= $escape($session['id']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirm_session_revoke_one') ?></label><button class="secondary"><?= $t('revoke_session') ?></button></form><?php else: ?><span class="muted"><?= $t('session_current_help') ?></span><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>
<form method="post" id="sessions-form"><?= Csrf::field() ?><input type="hidden" name="action" value="revoke_sessions"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirm_session_revocation') ?></label><button><?= $t('revoke_other_sessions') ?></button></form></section></div>
