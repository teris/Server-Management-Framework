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
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirm_session_revocation') ?></label><button><?= $t('revoke_other_sessions') ?></button></form></section>

<section class="panel span-full" aria-labelledby="api-tokens-heading" data-profile-tokens data-token-i18n="<?= $escape(json_encode([
    'show' => $t('api_token_show'),
    'hide' => $t('api_token_hide'),
], JSON_THROW_ON_ERROR)) ?>"><h2 id="api-tokens-heading"><?= $t('api_tokens_title') ?></h2>
<p class="muted"><?= $t('api_tokens_help') ?></p>
<?php if (!empty($apiTokenOnce) && is_array($apiTokenOnce)): ?>
<p role="status" class="alert success"><?= $t('api_token_created_once') ?></p>
<div class="token-secret-row">
<code class="wrap token-secret" data-token-secret="<?= $escape((string) ($apiTokenOnce['token'] ?? '')) ?>" data-visible="1"><?= $escape((string) ($apiTokenOnce['token'] ?? '')) ?></code>
<button type="button" class="icon-button" data-token-toggle aria-pressed="true" title="<?= $escape($t('api_token_hide')) ?>" aria-label="<?= $escape($t('api_token_hide')) ?>"><?= \Smf\WebUi\Core\Icons::svg('eye-off') ?></button>
<button type="button" class="icon-button" data-token-copy title="<?= $escape($t('api_token_copy')) ?>" aria-label="<?= $escape($t('api_token_copy')) ?>"><?= \Smf\WebUi\Core\Icons::svg('copy') ?></button>
</div>
<p class="muted"><?= $t('api_token_copy_hint') ?></p>
<?php if (!empty($apiTokenPairingQr)): ?>
<figure class="totp-qr token-pairing-qr">
<?= $apiTokenPairingQr ?>
<figcaption class="muted"><?= $t('api_token_pairing_qr_caption') ?></figcaption>
</figure>
<p class="muted"><?= $t('api_token_pairing_help') ?></p>
<?php if (!empty($apiTokenPairingUri)): ?>
<details class="totp-manual"><summary><?= $t('api_token_pairing_manual') ?></summary>
<p><code class="wrap"><?= $escape((string) $apiTokenPairingUri) ?></code></p>
</details>
<?php endif ?>
<?php endif ?>
<?php endif ?>
<?php
$apiTokens = is_array($apiTokens ?? null) ? $apiTokens : [];
$apiTokenScopes = is_array($apiTokenScopes ?? null) ? $apiTokenScopes : [];
$activeTokens = array_values(array_filter($apiTokens, static fn ($row) => empty($row['revoked_at'])));
?>
<?php if ($apiTokenScopes === []): ?>
<p class="muted"><?= $t('api_tokens_no_scopes') ?></p>
<?php else: ?>
<form method="post" class="api-token-create"><?= Csrf::field() ?>
<input type="hidden" name="action" value="api_token_create">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('api_token_name') ?><input name="token_name" maxlength="160" required placeholder="smf-win-monitor"></label>
<fieldset class="scope-set"><legend><?= $t('api_token_scopes') ?></legend>
<?php foreach ($apiTokenScopes as $scope): ?>
<label class="checkbox"><input type="checkbox" name="scopes[]" value="<?= $escape($scope) ?>" <?= in_array($scope, ['read', 'sync'], true) ? 'checked' : '' ?>><?php if ($scope === 'sync'): ?><?= $t('api_token_scope_sync') ?><?php else: ?><?= $escape($scope) ?><?php endif ?></label>
<?php endforeach ?>
</fieldset>
<?php if (in_array('sync', $apiTokenScopes, true)): ?>
<p class="muted"><?= $t('api_token_scope_sync_help') ?></p>
<?php endif ?>
<label><?= $t('api_token_bound_ip') ?><input name="bound_ip" maxlength="45" placeholder="<?= $escape($t('api_token_bound_ip_placeholder')) ?>" autocomplete="off"></label>
<p class="muted"><?= $t('api_token_bound_ip_help') ?></p>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('api_token_confirm_create') ?></label>
<button><?= $t('api_token_create') ?></button>
</form>
<?php endif ?>
<?php if ($activeTokens === []): ?>
<p class="empty-note"><?= $t('api_tokens_empty') ?></p>
<?php else: ?>
<p class="muted"><?= $t('api_token_prefix_help') ?></p>
<div class="table-wrap"><table><caption class="sr-only"><?= $t('api_tokens_title') ?></caption>
<thead><tr><th scope="col"><?= $t('api_token_name') ?></th><th scope="col"><?= $t('api_token_prefix') ?></th><th scope="col"><?= $t('api_token_scopes') ?></th><th scope="col"><?= $t('session_created') ?></th><th scope="col"><?= $t('api_token_last_used') ?></th><th scope="col"><?= $t('api_token_bound_ip') ?></th><th scope="col"><?= $t('actions') ?></th></tr></thead>
<tbody>
<?php foreach ($activeTokens as $tok):
    $prefix = (string) ($tok['token_prefix'] ?? '');
?>
<tr>
<td><?= $escape((string) ($tok['name'] ?? '')) ?></td>
<td><code><?= $escape($prefix !== '' ? $prefix : '—') ?></code></td>
<td><?= $escape(implode(', ', is_array($tok['scopes'] ?? null) ? $tok['scopes'] : [])) ?></td>
<td><?php if (!empty($tok['created_at'])): ?><time datetime="<?= gmdate('c', (int) $tok['created_at']) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $tok['created_at'])) ?> UTC</time><?php else: ?>—<?php endif ?></td>
<td><?php if (!empty($tok['last_used_at'])): ?><time datetime="<?= gmdate('c', (int) $tok['last_used_at']) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $tok['last_used_at'])) ?> UTC</time><?php else: ?><span class="muted"><?= $t('api_token_never_used') ?></span><?php endif ?></td>
<td><?php if (!empty($tok['bound_ip'])): ?><code><?= $escape((string) $tok['bound_ip']) ?></code><?php else: ?><span class="muted"><?= $t('api_token_unbound') ?></span><?php endif ?></td>
<td>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="api_token_revoke">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="token_id" value="<?= $escape((string) ($tok['id'] ?? '')) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('api_token_confirm_revoke') ?></label>
<button class="secondary"><?= $t('api_token_revoke') ?></button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</section>

<section class="panel span-full" aria-labelledby="push-devices-heading"><h2 id="push-devices-heading"><?= $t('push_devices_title') ?></h2>
<p class="muted"><?= $t('push_devices_help') ?></p>
<p class="muted"><?= $t('push_devices_quiet_hint') ?></p>
<?php if (empty($pushFcmEnabled)): ?>
<p class="muted"><?= $t('push_fcm_disabled_hint') ?></p>
<?php endif ?>
<?php if (empty($pushDevices)): ?>
<p class="empty-note"><?= $t('push_devices_empty') ?></p>
<?php else: ?>
<div class="table-wrap"><table><caption class="sr-only"><?= $t('push_devices_title') ?></caption>
<thead><tr><th scope="col"><?= $t('push_device_label') ?></th><th scope="col"><?= $t('push_device_platform') ?></th><th scope="col"><?= $t('push_device_token') ?></th><th scope="col"><?= $t('push_device_optin') ?></th><th scope="col"><?= $t('actions') ?></th></tr></thead>
<tbody>
<?php foreach ($pushDevices as $device): ?>
<tr>
<td><?= $escape($device['label'] !== '' ? $device['label'] : $device['id']) ?></td>
<td><?= $escape($device['platform']) ?></td>
<td><code><?= $escape($device['token_hint']) ?></code></td>
<td>
<form method="post" class="inline-form"><?= Csrf::field() ?>
<input type="hidden" name="action" value="device_optin">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="device_id" value="<?= $escape($device['id']) ?>">
<input type="hidden" name="confirm" value="1">
<label class="checkbox"><input type="checkbox" name="push_enabled" value="1" <?= !empty($device['push_enabled']) ? 'checked' : '' ?>><?= $t('push_device_optin') ?></label>
<button type="submit" class="secondary"><?= $t('push_device_confirm_optin') ?></button>
</form>
</td>
<td>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="device_delete">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="device_id" value="<?= $escape($device['id']) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('push_device_confirm_delete') ?></label>
<button class="secondary"><?= $t('push_device_delete') ?></button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php if (!empty($sseEnabled)): ?>
<p class="muted"><?= $t('sse_enabled_hint') ?></p>
<?php else: ?>
<p class="muted"><?= $t('sse_disabled_hint') ?></p>
<?php endif ?>

<div class="sync-programs-block" id="sync-programs">
<h3 id="sync-programs-heading"><?= $t('sync_programs_title') ?></h3>
<p class="muted"><?= $t('sync_programs_help') ?></p>
<?php $syncPrograms = is_array($syncPrograms ?? null) ? $syncPrograms : []; ?>
<?php if ($syncPrograms === []): ?>
<p class="empty-note"><?= $t('sync_programs_empty') ?></p>
<?php else: ?>
<div class="table-wrap"><table><caption class="sr-only"><?= $t('sync_programs_title') ?></caption>
<thead><tr><th scope="col"><?= $t('sync_program_device') ?></th><th scope="col"><?= $t('sync_program_platform') ?></th><th scope="col"><?= $t('sync_program_updated') ?></th><th scope="col"><?= $t('actions') ?></th></tr></thead>
<tbody>
<?php foreach ($syncPrograms as $program): ?>
<tr>
<td><code><?= $escape((string) ($program['device_id'] ?? '')) ?></code></td>
<td><?= $escape($t('sync_platform_' . (string) ($program['platform'] ?? 'unknown'))) ?></td>
<td><?php if (!empty($program['updated_at'])): ?><time datetime="<?= gmdate('c', (int) $program['updated_at']) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $program['updated_at'])) ?> UTC</time><?php else: ?>—<?php endif ?></td>
<td>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="sync_device_delete">
<input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<input type="hidden" name="device_id" value="<?= $escape((string) ($program['device_id'] ?? '')) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('sync_program_confirm_delete') ?></label>
<button class="secondary"><?= $t('sync_program_delete') ?></button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</div>
</section>

<?php if (!empty($totpFeature)): ?>
<section class="panel span-full" aria-labelledby="totp-heading"><h2 id="totp-heading"><?= $t('totp_title') ?></h2>
<p class="muted"><?= $t('totp_help') ?></p>
<?php if (!empty($totpRecoveryOnce) && is_array($totpRecoveryOnce)): ?>
<p role="status" class="alert success"><?= $t('totp_recovery_once') ?></p>
<ul class="review-list"><?php foreach ($totpRecoveryOnce as $code): ?><li><code><?= $escape((string) $code) ?></code></li><?php endforeach ?></ul>
<?php endif ?>
<?php if (!empty($record['totp_enabled'])): ?>
<p><span class="badge online"><?= $t('totp_status_on') ?></span></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="totp_recovery_regenerate"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('current_password') ?><input type="password" name="current_password" autocomplete="current-password" required></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('totp_confirm_recovery_regenerate') ?></label>
<button><?= $t('totp_recovery_regenerate') ?></button></form>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="totp_disable"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('current_password') ?><input type="password" name="current_password" autocomplete="current-password" required></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('totp_confirm_disable') ?></label>
<button class="secondary"><?= $t('totp_disable') ?></button></form>
<?php elseif ($totpSetupSecret !== ''): ?>
<p class="muted"><?= $t('totp_scan_help') ?></p>
<?php if ($totpSetupQr !== ''): ?>
<figure class="totp-qr">
<?= $totpSetupQr ?>
<figcaption class="muted"><?= $t('totp_qr_caption') ?></figcaption>
</figure>
<?php endif ?>
<details class="totp-manual"><summary><?= $t('totp_manual_entry') ?></summary>
<p class="muted"><?= $t('totp_secret_label') ?>: <code><?= $escape($totpSetupSecret) ?></code></p>
<p><code class="wrap"><?= $escape($totpSetupUri) ?></code></p>
</details>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="totp_enable"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<label><?= $t('totp_code') ?><input name="totp_code" inputmode="numeric" autocomplete="one-time-code" required maxlength="16"></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('totp_confirm_enable') ?></label>
<button><?= $t('totp_enable') ?></button></form>
<?php else: ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="totp_begin"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<button><?= $t('totp_begin') ?></button></form>
<?php endif ?>
</section>
<?php endif ?>
</div>
