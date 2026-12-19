<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, LanguageManager, View};
$t = View::t(...); $escape = View::escape(...);
$isAdmin = $auth->role() === 'admin';
$allowedTabs = ['general', 'interface', 'notifications'];
if ($isAdmin) {
    $allowedTabs = array_merge($allowedTabs, ['mail', 'data', 'database', 'modules', 'security']);
}
$tab = isset($_GET['tab']) && is_string($_GET['tab']) ? $_GET['tab'] : 'general';
if (!in_array($tab, $allowedTabs, true)) {
    // Deep-link aliases from older anchors / redirects
    $tab = match ($tab) {
        'mail-settings', 'email' => $isAdmin ? 'mail' : 'general',
        'ui-preferences', 'ui' => 'interface',
        'data-retention', 'cache-settings', 'state-backup-link' => $isAdmin ? 'data' : 'general',
        'db', 'database-settings' => $isAdmin ? 'database' : 'general',
        'auth' => $isAdmin ? 'security' : 'general',
        default => 'general',
    };
    if (!in_array($tab, $allowedTabs, true)) {
        $tab = 'general';
    }
}
$tabUrl = static fn (string $id): string => '?route=settings&tab=' . rawurlencode($id);
$tabActive = fn (string $id): string => $tab === $id ? 'active' : '';
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('general_settings') ?></h1><p class="muted"><?= $t('settings_description') ?></p></div></div>

<nav class="tabs settings-tabs" aria-label="<?= $t('settings_tabs_label') ?>">
<a class="<?= $tabActive('general') ?>" href="<?= $escape($tabUrl('general')) ?>"<?= $tab === 'general' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_general') ?></a>
<a class="<?= $tabActive('interface') ?>" href="<?= $escape($tabUrl('interface')) ?>"<?= $tab === 'interface' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_interface') ?></a>
<a class="<?= $tabActive('notifications') ?>" href="<?= $escape($tabUrl('notifications')) ?>"<?= $tab === 'notifications' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_notifications') ?></a>
<?php if ($isAdmin): ?>
<a class="<?= $tabActive('mail') ?>" href="<?= $escape($tabUrl('mail')) ?>"<?= $tab === 'mail' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_mail') ?></a>
<a class="<?= $tabActive('data') ?>" href="<?= $escape($tabUrl('data')) ?>"<?= $tab === 'data' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_data') ?></a>
<a class="<?= $tabActive('database') ?>" href="<?= $escape($tabUrl('database')) ?>"<?= $tab === 'database' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_database') ?></a>
<a class="<?= $tabActive('modules') ?>" href="<?= $escape($tabUrl('modules')) ?>"<?= $tab === 'modules' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_modules') ?></a>
<a class="<?= $tabActive('security') ?>" href="<?= $escape($tabUrl('security')) ?>"<?= $tab === 'security' ? ' aria-current="page"' : '' ?>><?= $t('settings_tab_security') ?></a>
<?php endif ?>
</nav>

<?php if ($tab === 'general'): ?>
<section class="panel"><h2><?= $t('account') ?></h2><p class="muted"><?= $t('profile_description') ?></p><div class="form-actions"><a class="button" href="?route=profile"><?= $t('my_profile') ?></a><?php if ($auth->allows('users')): ?><a class="button secondary" href="?route=users"><?= $t('user_management') ?></a><?php endif ?></div></section>
<div class="settings-grid">
<section class="panel"><h2><?= $t('language') ?></h2><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="language"><label><?= $t('language') ?><select name="language"><option value="de" <?= LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? 'selected' : '' ?>><?= $t('language_de') ?></option><option value="en" <?= LanguageManager::getInstance()->getCurrentLanguage() === 'en' ? 'selected' : '' ?>><?= $t('language_en') ?></option></select></label><button><?= $t('save') ?></button></form></section>
<section class="panel"><h2><?= $t('workspace') ?></h2><dl class="review-list"><dt><?= $t('role') ?></dt><dd><?= $t($auth->role()) ?></dd><?php if($auth->allows('view')||$auth->allows('operate')): ?><dt><?= $t('state') ?></dt><dd><?= $t(ActionPolicy::readOnly() ? 'read_only' : 'write_mode') ?></dd><?php endif ?><dt><?= $t('database') ?></dt><dd><?= $escape($database->getDriverType()) ?> · <a href="<?= $escape($tabUrl('database')) ?>"><?= $t('settings_tab_database') ?></a></dd></dl><p class="muted"><?= $t('database_settings_source_hint') ?></p></section>
</div>
<?php endif ?>

<?php if ($tab === 'interface'): ?>
<section class="panel" id="ui-preferences"><h2><?= $t('ui_preferences') ?></h2>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="ui_preferences"><input type="hidden" name="return_tab" value="interface">
<?php // Preserve notification prefs when saving interface only
foreach (['notifications_toasts','notifications_push','notifications_email','notifications_webhook','notifications_digest'] as $flag): ?>
<?php if (!empty($uiPreferences[$flag])): ?><input type="hidden" name="<?= $flag ?>" value="1"><?php endif ?>
<?php endforeach ?>
<?php $mutedKeep = is_array($uiPreferences['notifications_muted'] ?? null) ? $uiPreferences['notifications_muted'] : [];
foreach ($mutedKeep as $muteType): if (!is_string($muteType)) continue; ?>
<input type="hidden" name="notifications_muted[]" value="<?= $escape($muteType) ?>">
<?php endforeach ?>
<input type="hidden" name="notifications_digest_time" value="<?= $escape($uiPreferences['notifications_digest_time'] ?? '08:00') ?>">
<input type="hidden" name="quiet_hours_start" value="<?= $escape($uiPreferences['quiet_hours_start'] ?? '') ?>">
<input type="hidden" name="quiet_hours_end" value="<?= $escape($uiPreferences['quiet_hours_end'] ?? '') ?>">
<input type="hidden" name="quiet_hours_tz" value="<?= $escape(($uiPreferences['quiet_hours_tz'] ?? '') !== '' ? $uiPreferences['quiet_hours_tz'] : 'UTC') ?>">
<div class="form-grid">
<label><?= $t('theme') ?><select name="theme"><?php foreach(['dark','light'] as $theme):?><option value="<?= $theme ?>" <?= $uiPreferences['theme']===$theme?'selected':'' ?>><?= $t('theme_'.$theme) ?></option><?php endforeach ?></select></label>
<?php if($auth->allows('view')): ?>
<label class="checkbox"><input type="checkbox" name="classic_dashboard" value="1" <?= !empty($uiPreferences['classic_dashboard'])?'checked':'' ?>><?= $t('classic_dashboard') ?></label>
<p class="muted"><?= $t('classic_dashboard_help') ?></p>
<label><?= $t('poll_interval') ?><input name="poll_interval" type="number" min="5" max="300" value="<?= $uiPreferences['poll_interval'] ?>" required></label>
<label><?= $t('default_timeframe') ?><select name="timeframe"><?php foreach(['15m','1h','24h','7d'] as $range):?><option <?= $uiPreferences['timeframe']===$range?'selected':'' ?>><?= $range ?></option><?php endforeach ?></select></label>
<?php foreach(['cpu_alert','memory_alert','storage_alert'] as $field):?><label><?= $t($field) ?><input name="<?= $field ?>" type="number" min="1" max="100" value="<?= $uiPreferences[$field] ?>" required></label><?php endforeach ?>
<label class="checkbox"><input type="checkbox" name="threshold_activity" value="1" <?= !empty($uiPreferences['threshold_activity'])?'checked':'' ?>><?= $t('threshold_activity') ?></label>
<label class="checkbox"><input type="checkbox" name="compare_previous" value="1" <?= !empty($uiPreferences['compare_previous'])?'checked':'' ?>><?= $t('metrics_compare_previous') ?></label>
<p class="muted"><?= $t('threshold_activity_help') ?></p>
<?php else: ?>
<input type="hidden" name="poll_interval" value="<?= (int)$uiPreferences['poll_interval'] ?>">
<input type="hidden" name="timeframe" value="<?= $escape($uiPreferences['timeframe']) ?>">
<?php foreach(['cpu_alert','memory_alert','storage_alert'] as $field):?><input type="hidden" name="<?= $field ?>" value="<?= (int)$uiPreferences[$field] ?>"><?php endforeach ?>
<?php endif ?>
</div><button><?= $t('save') ?></button></form></section>

<?php if($auth->allows('view')): ?>
<section class="panel"><h2><?= $t('metrics_settings_title') ?></h2>
<p><?= $t('metrics_settings_collection') ?></p>
<p class="muted"><?= $t('metrics_settings_retention') ?></p>
<p><?= $t('metrics_settings_retention_live', [
    'days' => (string) ($metricsRetention['days'] ?? \Smf\WebUi\Core\MetricStore::retentionDays()),
    'seconds' => (string) ($metricsRetention['seconds'] ?? \Smf\WebUi\Core\MetricStore::RETENTION_SECONDS),
    'rows' => (string) ($metricsRetention['rows'] ?? 0),
    'oldest' => ($metricsRetention['oldest_age_days'] ?? null) === null ? '—' : (string) $metricsRetention['oldest_age_days'],
    'newest' => ($metricsRetention['newest_age_seconds'] ?? null) === null ? '—' : (string) $metricsRetention['newest_age_seconds'],
    'pruned' => ($metricsRetention['last_pruned_at'] ?? null) === null ? '—' : gmdate('Y-m-d H:i', (int) $metricsRetention['last_pruned_at']),
]) ?></p>
</section>
<?php endif ?>
<?php endif ?>

<?php if ($tab === 'notifications'): ?>
<section class="panel" id="notifications">
<h2><?= $t('notifications_prefs_title') ?></h2>
<p class="muted"><?= $t('notifications_prefs_help') ?></p>
<?php if ($isAdmin): ?>
<p class="muted"><?= $t('settings_notifications_mail_hint') ?> <a href="<?= $escape($tabUrl('mail')) ?>"><?= $t('settings_tab_mail') ?></a></p>
<?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="ui_preferences"><input type="hidden" name="return_tab" value="notifications">
<input type="hidden" name="theme" value="<?= $escape($uiPreferences['theme'] ?? 'dark') ?>">
<input type="hidden" name="poll_interval" value="<?= (int)($uiPreferences['poll_interval'] ?? 30) ?>">
<input type="hidden" name="timeframe" value="<?= $escape($uiPreferences['timeframe'] ?? '1h') ?>">
<?php foreach(['cpu_alert','memory_alert','storage_alert'] as $field):?><input type="hidden" name="<?= $field ?>" value="<?= (int)($uiPreferences[$field] ?? 90) ?>"><?php endforeach ?>
<?php if (!empty($uiPreferences['classic_dashboard'])): ?><input type="hidden" name="classic_dashboard" value="1"><?php endif ?>
<?php if (!empty($uiPreferences['threshold_activity'])): ?><input type="hidden" name="threshold_activity" value="1"><?php endif ?>
<?php if (!empty($uiPreferences['compare_previous'])): ?><input type="hidden" name="compare_previous" value="1"><?php endif ?>
<?php
$quietTz = (string) (($uiPreferences['quiet_hours_tz'] ?? '') !== '' ? $uiPreferences['quiet_hours_tz'] : 'UTC');
$quietZones = \DateTimeZone::listIdentifiers();
if (!in_array($quietTz, $quietZones, true)) {
    array_unshift($quietZones, $quietTz);
}
?>
<div class="settings-stack" id="notifications-prefs-stack">
<div class="settings-block">
<label class="checkbox"><input type="checkbox" name="notifications_toasts" value="1" <?= !empty($uiPreferences['notifications_toasts'])?'checked':'' ?>><?= $t('notifications_toasts') ?></label>
<p class="muted"><?= $t('notifications_toasts_help') ?></p>
</div>

<div class="settings-block">
<h3><?= $t('notifications_mute_title') ?></h3>
<p class="muted"><?= $t('notifications_mute_help') ?></p>
<div class="settings-check-list">
<?php $muted = is_array($uiPreferences['notifications_muted'] ?? null) ? $uiPreferences['notifications_muted'] : []; ?>
<?php foreach (\Smf\WebUi\Core\NotificationCenter::MUTE_TYPES as $muteType): ?>
<label class="checkbox"><input type="checkbox" name="notifications_muted[]" value="<?= $escape($muteType) ?>" <?= in_array($muteType, $muted, true)?'checked':'' ?>><?= $t(\Smf\WebUi\Core\NotificationCenter::muteLabelKey($muteType)) ?></label>
<?php endforeach ?>
</div>
</div>

<div class="settings-block">
<h3><?= $t('notifications_channels_title') ?></h3>
<p class="muted"><?= $t('notifications_channels_help') ?></p>
<div class="settings-check-list">
<label class="checkbox"><input type="checkbox" name="notifications_push" value="1" <?= !empty($uiPreferences['notifications_push'])?'checked':'' ?>><?= $t('notifications_channel_push') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_email" value="1" <?= !empty($uiPreferences['notifications_email'])?'checked':'' ?>><?= $t('notifications_channel_email') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_webhook" value="1" <?= !empty($uiPreferences['notifications_webhook'])?'checked':'' ?>><?= $t('notifications_channel_webhook') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_digest" value="1" <?= !empty($uiPreferences['notifications_digest'])?'checked':'' ?>><?= $t('notifications_digest') ?></label>
</div>
<p class="muted"><?= $t('notifications_digest_help') ?></p>
<div class="form-grid form-grid-compact">
<label><?= $t('notifications_digest_time') ?><input name="notifications_digest_time" type="time" step="60" value="<?= $escape($uiPreferences['notifications_digest_time'] ?? '08:00') ?>"></label>
</div>
</div>

<div class="settings-block" id="notifications-quiet-hours">
<h3><?= $t('notifications_quiet_title') ?></h3>
<p class="muted"><?= $t('notifications_quiet_help') ?></p>
<div class="form-grid form-grid-compact">
<label><?= $t('notifications_quiet_start') ?><input name="quiet_hours_start" type="time" step="60" value="<?= $escape($uiPreferences['quiet_hours_start'] ?? '') ?>"></label>
<label><?= $t('notifications_quiet_end') ?><input name="quiet_hours_end" type="time" step="60" value="<?= $escape($uiPreferences['quiet_hours_end'] ?? '') ?>"></label>
<label class="span-2"><?= $t('notifications_quiet_tz') ?>
<select name="quiet_hours_tz" id="quiet-hours-tz">
<?php foreach ($quietZones as $zone): ?>
<option value="<?= $escape($zone) ?>" <?= $quietTz === $zone ? 'selected' : '' ?>><?= $escape($zone) ?></option>
<?php endforeach ?>
</select>
</label>
</div>
<p class="muted"><?= $t('notifications_quiet_tz_help') ?></p>
</div>
</div>
<button><?= $t('save') ?></button></form>
</section>
<?php if ($isAdmin):
    $reportSettings = $scheduledReportSettings ?? \Smf\WebUi\Core\ScheduledReports::settings($database);
?>
<section class="panel" id="scheduled-reports"><h2><?= $t('scheduled_reports_title') ?></h2>
<p class="muted"><?= $t('scheduled_reports_help') ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="scheduled_reports">
<div class="form-grid">
<label class="checkbox"><input type="checkbox" name="enabled" value="1" <?= !empty($reportSettings['enabled']) ? 'checked' : '' ?>><?= $t('scheduled_reports_enabled') ?></label>
<label><?= $t('scheduled_reports_weekday') ?><input type="number" name="weekday" min="1" max="7" value="<?= (int) $reportSettings['weekday'] ?>"></label>
<label><?= $t('scheduled_reports_hour') ?><input type="number" name="hour" min="0" max="23" value="<?= (int) $reportSettings['hour'] ?>"></label>
<label class="checkbox"><input type="checkbox" name="mail" value="1" <?= !empty($reportSettings['mail']) ? 'checked' : '' ?>><?= $t('scheduled_reports_mail') ?></label>
<label class="checkbox"><input type="checkbox" name="webhook" value="1" <?= !empty($reportSettings['webhook']) ? 'checked' : '' ?>><?= $t('scheduled_reports_webhook') ?></label>
<label class="checkbox"><input type="checkbox" name="include_health" value="1" <?= !empty($reportSettings['include_health']) ? 'checked' : '' ?>><?= $t('scheduled_reports_health') ?></label>
<label class="checkbox"><input type="checkbox" name="include_tickets" value="1" <?= !empty($reportSettings['include_tickets']) ? 'checked' : '' ?>><?= $t('scheduled_reports_tickets') ?></label>
<label class="checkbox"><input type="checkbox" name="include_certificates" value="1" <?= !empty($reportSettings['include_certificates']) ? 'checked' : '' ?>><?= $t('scheduled_reports_certs') ?></label>
</div>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t('save') ?></button>
</form></section>
<?php endif ?>
<?php endif ?>

<?php if ($tab === 'mail' && $isAdmin): ?>
<section class="panel" id="mail-settings"><h2><?= $t('mail_settings_title') ?></h2>
<p class="muted"><?= $t('mail_settings_help') ?></p>
<p class="muted"><?= $t('mail_settings_recipient_help') ?></p>
<?php if (!is_array($mailSettings ?? null)): ?>
<p class="alert error"><?= $t('mail_settings_unavailable') ?></p>
<?php else: ?>
<?php if (is_array($mailProbeResult ?? null)): ?>
<section class="panel" id="mail-probe-result">
<h3><?= $t('mail_probe_title') ?></h3>
<p class="<?= !empty($mailProbeResult['ok']) ? 'alert success' : 'alert error' ?>">
<?= !empty($mailProbeResult['ok']) ? $t('mail_probe_ok') : $t((string) (($mailProbeResult['error'] ?? '') !== '' ? $mailProbeResult['error'] : 'mail_smtp_probe_failed')) ?>
</p>
<p class="muted"><?= $t('mail_probe_target', [
    'host' => (string) ($mailProbeResult['host'] ?? ''),
    'port' => (string) (int) ($mailProbeResult['port'] ?? 0),
    'encryption' => $t('mail_smtp_encryption_' . (string) ($mailProbeResult['encryption'] ?? 'tls')),
]) ?></p>
<?php if (!empty($mailProbeResult['hint'])): ?>
<p class="muted"><?= $t((string) $mailProbeResult['hint']) ?></p>
<?php endif ?>
<ul class="mail-probe-steps">
<?php foreach (($mailProbeResult['steps'] ?? []) as $step):
    $stepId = (string) ($step['id'] ?? 'smtp');
    $stepOk = !empty($step['ok']);
    $stepError = (string) ($step['error'] ?? '');
?>
<li class="<?= $stepOk ? 'ok' : 'fail' ?>"><?= $t('mail_probe_step_' . $stepId) ?><?php if (!$stepOk && $stepError !== ''): ?> — <?= $t($stepError) ?><?php endif ?></li>
<?php endforeach ?>
</ul>
</section>
<?php endif ?>
<form method="post" id="mail-settings-form"><?= Csrf::field() ?>
<input type="hidden" name="action" value="mail_save" id="mail-action">
<div class="form-grid">
<label><?= $t('mail_mode') ?><select name="mail_mode" id="mail-mode">
<?php foreach (['disabled','local','smtp'] as $mode): ?>
<option value="<?= $mode ?>" <?= ($mailSettings['mode'] ?? '') === $mode ? 'selected' : '' ?>><?= $t('mail_mode_' . $mode) ?></option>
<?php endforeach ?>
</select></label>
<label><?= $t('mail_from') ?><input type="email" name="mail_from" value="<?= $escape($mailSettings['from'] ?? '') ?>" maxlength="254" autocomplete="off"></label>
<label><?= $t('mail_from_name') ?><input name="mail_from_name" value="<?= $escape($mailSettings['from_name'] ?? '') ?>" maxlength="80" autocomplete="organization"></label>
<label><?= $t('mail_reply_to') ?><input type="email" name="mail_reply_to" value="<?= $escape($mailSettings['reply_to'] ?? '') ?>" maxlength="254" autocomplete="off"></label>
<label><?= $t('mail_subject_prefix') ?><input name="mail_subject_prefix" value="<?= $escape($mailSettings['subject_prefix'] ?? '[SMF]') ?>" maxlength="40"></label>
</div>
<div class="form-grid" id="mail-smtp-fields">
<label><?= $t('mail_smtp_host') ?><input name="mail_smtp_host" value="<?= $escape($mailSettings['smtp_host'] ?? '') ?>" maxlength="255" autocomplete="off"></label>
<label><?= $t('mail_smtp_port') ?><input name="mail_smtp_port" type="number" min="1" max="65535" value="<?= (int) ($mailSettings['smtp_port'] ?? 587) ?>"></label>
<label><?= $t('mail_smtp_encryption') ?><select name="mail_smtp_encryption">
<?php foreach (['tls','ssl','none'] as $enc): ?>
<option value="<?= $enc ?>" <?= ($mailSettings['smtp_encryption'] ?? '') === $enc ? 'selected' : '' ?>><?= $t('mail_smtp_encryption_' . $enc) ?></option>
<?php endforeach ?>
</select></label>
<label><?= $t('mail_smtp_username') ?><input name="mail_smtp_username" value="<?= $escape($mailSettings['smtp_username'] ?? '') ?>" maxlength="190" autocomplete="username"></label>
<label><?= $t('mail_smtp_password') ?><input type="password" name="mail_smtp_password" value="" maxlength="256" autocomplete="new-password" placeholder="<?= !empty($mailSettings['has_smtp_password']) ? $escape($t('mail_smtp_password_kept')) : '' ?>"></label>
<label class="checkbox"><input type="checkbox" name="mail_clear_smtp_password" value="1"><?= $t('mail_clear_smtp_password') ?></label>
</div>
<hr>
<label><?= $t('mail_test_to') ?><input type="email" name="mail_test_to" value="<?= $escape($mailTestTo ?? '') ?>" maxlength="254" autocomplete="email"></label>
<p class="muted"><?= $t('mail_probe_help') ?></p>
<p class="muted"><?= $t('mail_test_help') ?></p>
<div class="form-actions">
<button type="submit" class="secondary" onclick="document.getElementById('mail-action').value='mail_probe'"><?= $t('mail_probe_run') ?></button>
<button type="submit" class="secondary" onclick="document.getElementById('mail-action').value='mail_test'"><?= $t('mail_test_send') ?></button>
</div>
<hr>
<p class="muted"><?= $t('mail_save_help') ?></p>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" id="mail-save-confirm"><?= $t('confirmed_change') ?></label>
<div class="form-actions">
<button type="submit" onclick="document.getElementById('mail-action').value='mail_save'; if(!document.getElementById('mail-save-confirm').checked){document.getElementById('mail-save-confirm').required=true;}else{document.getElementById('mail-save-confirm').required=false;}"><?= $t('save') ?></button>
</div>
</form>
<?php endif ?>
</section>
<?php endif ?>

<?php if ($tab === 'data' && $isAdmin): ?>
<section class="panel" id="inventory-export"><h2><?= $t('inventory_export_title') ?></h2>
<p class="muted"><?= $t('inventory_export_help') ?></p>
<form method="post" class="form-actions"><?= Csrf::field() ?>
<input type="hidden" name="action" value="inventory_export">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button name="format" value="json"><?= $t('inventory_export_json') ?></button>
<button name="format" value="csv" class="secondary"><?= $t('inventory_export_csv') ?></button>
</form></section>
<section class="panel" id="state-backup-link"><h2><?= $t('state_backup_title') ?></h2><p class="muted"><?= $t('state_backup_description') ?></p><div class="form-actions"><a class="button secondary" href="?route=state-backup"><?= $t('state_backup_title') ?></a></div></section>
<?php if(is_array($dataRetention ?? null)): ?>
<section class="panel" id="data-retention"><h2><?= $t('data_retention_title') ?></h2>
<p class="muted"><?= $t('data_retention_help') ?></p>
<p class="muted"><?= $t('data_retention_cli', ['command' => (string) ($dataRetention['cli'] ?? 'php webui/bin/retention.php')]) ?></p>
<?php if (($dataRetention['last_pruned_at'] ?? null) !== null): ?>
<p class="muted"><?= $t('data_retention_last_pruned', ['when' => gmdate('Y-m-d H:i', (int) $dataRetention['last_pruned_at'])]) ?></p>
<?php endif ?>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="data_retention">
<div class="form-grid">
<?php foreach (($dataRetention['windows_days'] ?? []) as $window => $days):
    $limits = $dataRetention['limits'][$window] ?? ['min' => 7, 'max' => 365];
    $default = (int) ($dataRetention['default_days'][$window] ?? $days);
?>
<label><?= $t('data_retention_' . $window) ?>
<input name="retention_<?= $escape($window) ?>" type="number" min="<?= (int) $limits['min'] ?>" max="<?= (int) $limits['max'] ?>" value="<?= (int) $days ?>" required>
<small class="muted"><?= $t('data_retention_default', ['days' => (string) $default, 'min' => (string) $limits['min'], 'max' => (string) $limits['max']]) ?></small>
</label>
<?php endforeach ?>
</div>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t('save') ?></button>
</form></section>
<?php endif ?>
<section class="panel" id="cache-settings"><h2><?= $t('cache_settings_title') ?></h2>
<p><?= $t('cache_settings_help') ?></p>
<?php if(is_array($cacheStatus ?? null)): ?>
<?php
$cacheRatio = ($cacheStatus['hit_ratio'] ?? null) === null ? '—' : (string) round(((float) $cacheStatus['hit_ratio']) * 100, 1) . '%';
$cacheOldest = ($cacheStatus['oldest_age_seconds'] ?? null) === null ? '—' : ((string) $cacheStatus['oldest_age_seconds'] . ' s');
$cacheNewest = ($cacheStatus['newest_age_seconds'] ?? null) === null ? '—' : ((string) $cacheStatus['newest_age_seconds'] . ' s');
$cacheMetrics = [
    ['label' => $t('cache_stat_state'), 'value' => $cacheStatus['configured'] ? $t('enabled') : $t('disabled')],
    ['label' => $t('cache_stat_ttl'), 'value' => ((string) $cacheStatus['ttl']) . ' s'],
    ['label' => $t('cache_stat_entries'), 'value' => (string) $cacheStatus['entries']],
    ['label' => $t('cache_stat_hits'), 'value' => (string) ($cacheStatus['hits'] ?? 0)],
    ['label' => $t('cache_stat_misses'), 'value' => (string) ($cacheStatus['misses'] ?? 0)],
    ['label' => $t('cache_stat_ratio'), 'value' => $cacheRatio],
    ['label' => $t('cache_stat_oldest'), 'value' => $cacheOldest],
    ['label' => $t('cache_stat_newest'), 'value' => $cacheNewest],
];
?>
<div class="cache-metrics" role="group" aria-label="<?= $escape($t('cache_settings_stats_heading')) ?>">
<?php foreach ($cacheMetrics as $metric): ?>
<div class="cache-metric"><span class="cache-metric-label"><?= $escape($metric['label']) ?></span><strong class="cache-metric-value"><?= $escape($metric['value']) ?></strong></div>
<?php endforeach ?>
</div>
<?php if (!empty($cacheStatus['providers']) && is_array($cacheStatus['providers'])): ?>
<h3 class="cache-provider-heading"><?= $t('cache_settings_by_provider') ?></h3>
<div class="table-wrap"><table class="table-mobile-cards"><caption class="sr-only"><?= $t('cache_settings_by_provider') ?></caption>
<thead><tr><th scope="col"><?= $t('provider') ?></th><th scope="col"><?= $t('cache_stat_entries') ?></th></tr></thead>
<tbody>
<?php foreach ($cacheStatus['providers'] as $providerId => $count): ?>
<tr><td data-label="<?= $escape($t('provider')) ?>"><code><?= $escape((string) $providerId) ?></code></td><td data-label="<?= $escape($t('cache_stat_entries')) ?>"><?= (int) $count ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php endif ?>
<?php if(is_array($cacheClearStatus ?? null)): ?>
<p role="status" class="alert success"><?= $t('cache_clear_status', [
    'provider' => (string) ($cacheClearStatus['provider'] ?? ''),
    'removed' => isset($cacheClearStatus['removed']) ? (string) $cacheClearStatus['removed'] : '—',
    'remaining' => (string) ($cacheClearStatus['remaining'] ?? $cacheClearStatus['entries'] ?? 0),
]) ?></p>
<?php endif ?>
<div class="form-grid cache-clear-actions">
<?php foreach ($providers as $id => $module): ?>
<form method="post" class="inline"><?= Csrf::field() ?>
<input type="hidden" name="action" value="cache_clear">
<input type="hidden" name="provider" value="<?= $escape($id) ?>">
<button type="submit"><?= $t('cache_clear_provider', ['provider' => \Smf\WebUi\Core\t('module_title', module: $module['language_module'])]) ?></button>
</form>
<?php endforeach ?>
<form method="post" class="span-full"><?= Csrf::field() ?>
<input type="hidden" name="action" value="cache_clear">
<input type="hidden" name="provider" value="all">
<button type="submit" class="secondary"><?= $t('cache_clear_all') ?></button>
</form>
</div>
</section>
<?php endif ?>

<?php if ($tab === 'database' && $isAdmin): ?>
<?php
$dbConfig = is_array($databaseConfig ?? null) ? $databaseConfig : \Smf\WebUi\Core\DatabaseConfig::current(getenv('SMF_WEBUI_STATE_DIR') ?: (dirname(__DIR__, 2) . '/var/webui'));
$dbDriver = (string) ($dbConfig['driver'] ?? 'sqlite');
$dbMode = (string) ($_POST['db_mode'] ?? \Smf\WebUi\Core\DatabaseMigrator::MODE_MIGRATE);
if ($dbMode !== \Smf\WebUi\Core\DatabaseMigrator::MODE_FRESH) {
    $dbMode = \Smf\WebUi\Core\DatabaseMigrator::MODE_MIGRATE;
}
$dbProbe = is_array($databaseProbeResult ?? null) ? $databaseProbeResult : null;
$dbMigration = is_array($databaseMigrationStatus ?? null) ? $databaseMigrationStatus : null;
$dbPortValue = (int) ($dbConfig['port'] ?? 0);
if ($dbPortValue < 1) {
    $dbPortValue = $dbDriver === 'pgsql' ? 5432 : 3306;
}
$dbMigrationRunning = is_array($dbMigration) && ($dbMigration['status'] ?? '') === \Smf\WebUi\Core\DatabaseMigrationJob::STATUS_RUNNING;
$dbI18n = [
    'running' => $t('database_migration_progress'),
    'table' => $t('database_migration_table'),
    'rows' => $t('database_migration_rows'),
    'done' => $t('database_settings_migrated'),
    'error' => $t('database_migration_failed'),
    'cancelled' => $t('database_migration_cancelled'),
    'cancel' => $t('database_migration_cancel'),
    'keep_old' => $t('database_migration_keep_old'),
    'retry' => $t('database_migration_retry') . ' ({n})',
];
?>
<section class="panel" id="database-settings"><h2><?= $t('database_settings_title') ?></h2>
<p class="muted"><?= $t('database_settings_help') ?></p>
<p class="muted"><?= $t('database_settings_migration_warning') ?> <a href="?route=state-backup"><?= $t('state_backup_title') ?></a></p>
<p class="muted"><?= $t('database_migration_chunked_help') ?></p>
<dl class="review-list">
<dt><?= $t('database_settings_active') ?></dt><dd><code><?= $escape((string) $database->getDriverType()) ?></code></dd>
<dt><?= $t('database_settings_source') ?></dt><dd><?= $t('database_settings_source_' . (string) ($dbConfig['source'] ?? 'environment')) ?></dd>
</dl>
<?php if ($dbProbe !== null): ?>
<p role="status" class="alert <?= !empty($dbProbe['ok']) ? 'success' : 'error' ?>" data-database-flash><?= $escape((string) ($dbProbe['message'] ?? '')) ?></p>
<?php endif ?>
<div class="database-migration-panel" data-database-migration <?= $dbMigrationRunning ? '' : 'hidden' ?>
     data-migration-status="<?= $escape(json_encode($dbMigration ?? new \stdClass(), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>"
     data-i18n="<?= $escape(json_encode($dbI18n, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">
<p class="muted" data-migration-keep-old><?= $t('database_migration_keep_old') ?></p>
<p class="muted"><?= $t('database_migration_freeze') ?></p>
<label class="span-full"><?= $t('database_migration_progress') ?>
<progress data-migration-bar max="100" value="<?= (int) ($dbMigration['percent'] ?? 0) ?>"></progress>
</label>
<p role="status" data-migration-label><?= $escape((string) ($dbMigration['current_table'] ?? '')) ?></p>
<p class="muted" data-migration-detail></p>
<p role="alert" class="alert error" data-migration-error hidden></p>
<div class="form-actions">
<button type="button" class="secondary" data-migration-cancel><?= $t('database_migration_cancel') ?></button>
</div>
</div>
<form method="post" class="database-settings-form" data-database-form data-default-ports="<?= $escape(json_encode(['mysql' => 3306, 'pgsql' => 5432], JSON_THROW_ON_ERROR)) ?>" <?= $dbMigrationRunning ? 'hidden' : '' ?>><?= Csrf::field() ?>
<input type="hidden" name="action" value="database_save">
<label><?= $t('database_settings_driver') ?>
<select name="db_driver" id="db-driver" data-db-driver required>
<option value="sqlite" <?= $dbDriver === 'sqlite' ? 'selected' : '' ?>><?= $t('database_driver_sqlite') ?></option>
<option value="mysql" <?= $dbDriver === 'mysql' ? 'selected' : '' ?>><?= $t('database_driver_mysql') ?></option>
<option value="pgsql" <?= $dbDriver === 'pgsql' ? 'selected' : '' ?>><?= $t('database_driver_pgsql') ?></option>
</select>
</label>

<div class="form-grid db-panel" data-db-panel="sqlite" <?= $dbDriver === 'sqlite' ? '' : 'hidden' ?>>
<label class="span-full"><?= $t('database_settings_sqlite_path') ?>
<input name="db_path" value="<?= $escape((string) ($dbConfig['path'] ?? '')) ?>" placeholder="/var/lib/smf/state/webui.sqlite3" autocomplete="off">
</label>
<p class="muted span-full"><?= $t('database_settings_sqlite_help') ?></p>
</div>

<div class="form-grid db-panel" data-db-panel="server" <?= $dbDriver === 'sqlite' ? 'hidden' : '' ?>>
<label><?= $t('database_settings_host') ?><input name="db_host" value="<?= $escape((string) (($dbConfig['host'] ?? '') !== '' ? $dbConfig['host'] : '127.0.0.1')) ?>" autocomplete="off"></label>
<label><?= $t('database_settings_port') ?><input name="db_port" data-db-port type="number" min="1" max="65535" value="<?= $dbPortValue ?>"></label>
<label><?= $t('database_settings_name') ?><input name="db_name" value="<?= $escape((string) (($dbConfig['dbname'] ?? '') !== '' ? $dbConfig['dbname'] : 'smf')) ?>" autocomplete="off"></label>
<label><?= $t('database_settings_user') ?><input name="db_user" value="<?= $escape((string) ($dbConfig['user'] ?? '')) ?>" autocomplete="username"></label>
<label><?= $t('database_settings_password') ?><input name="db_password" type="password" value="" autocomplete="new-password" placeholder="<?= !empty($dbConfig['has_password']) ? $escape($t('database_settings_password_keep')) : '' ?>"></label>
<?php if (!empty($dbConfig['has_password'])): ?>
<label class="checkbox span-full" data-db-keep-password><input type="checkbox" name="db_keep_password" value="1" checked><?= $t('database_settings_keep_password') ?></label>
<?php endif ?>
<label class="span-full" data-db-panel="mysql" <?= $dbDriver === 'mysql' ? '' : 'hidden' ?>><?= $t('database_settings_charset') ?><input name="db_charset" value="<?= $escape((string) ($dbConfig['charset'] ?? 'utf8mb4')) ?>"></label>
<p class="muted span-full"><?= $t('database_settings_create_db_help') ?></p>
</div>

<fieldset class="db-mode-set">
<legend><?= $t('database_settings_mode') ?></legend>
<label class="checkbox"><input type="radio" name="db_mode" value="migrate" <?= $dbMode === 'migrate' ? 'checked' : '' ?>><?= $t('database_settings_mode_migrate') ?></label>
<p class="muted"><?= $t('database_settings_mode_migrate_help') ?></p>
<label class="checkbox"><input type="radio" name="db_mode" value="fresh" <?= $dbMode === 'fresh' ? 'checked' : '' ?>><?= $t('database_settings_mode_fresh') ?></label>
<p class="muted"><?= $t('database_settings_mode_fresh_help') ?></p>
</fieldset>

<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<div class="form-actions">
<button type="submit" name="database_intent" value="test" class="secondary"><?= $t('database_settings_test') ?></button>
<button type="submit" name="database_intent" value="save"><?= $t('database_settings_save') ?></button>
</div>
</form>
</section>
<?php endif ?>

<?php if ($tab === 'modules' && $isAdmin): ?>
<?php
$modulesDir = dirname(__DIR__) . '/src/Modules';
$optionalModules = \Smf\WebUi\Core\ExtensionRegistry::discover($modulesDir);
$moduleHelpKeys = [
    'playbooks' => 'playbooks_activation_help',
    'maintenance_window' => 'mw_activation_help',
    'tickets' => 'tickets_activation_help',
    'fleet' => 'fleet_activation_help',
    'audit' => 'audit_activation_help',
    'status_monitor' => 'status_monitor_activation_help',
    'state_backup' => 'state_backup_activation_help',
];
$moduleTitleKeys = [
    'playbooks' => 'playbooks_title',
    'fleet' => 'fleet_title',
    'audit' => 'audit_title',
    'status_monitor' => 'status_config_title',
    'state_backup' => 'state_backup_title',
];
$moduleOpenRoutes = [
    'playbooks' => 'playbooks',
    'tickets' => 'tickets',
    'fleet' => 'fleet',
    'audit' => 'audit',
    'status_monitor' => 'status-config',
    'state_backup' => 'state-backup',
    'maintenance_window' => 'maintenance_window',
];
?>
<section class="panel" id="optional-modules"><h2><?= $t('optional_modules') ?></h2>
<p class="muted"><?= $t('extensions_admin_help') ?></p>
<div class="table-wrap"><table class="optional-modules-table table-mobile-cards">
<caption class="sr-only"><?= $t('optional_modules') ?></caption>
<thead><tr>
<th scope="col"><?= $t('optional_module_name') ?></th>
<th scope="col"><?= $t('optional_module_status') ?></th>
<th scope="col"><?= $t('actions') ?></th>
</tr></thead>
<tbody>
<?php foreach ($optionalModules as $optional):
    $optId = (string) $optional['id'];
    $optEnabled = \Smf\WebUi\Core\ExtensionRegistry::isEnabled($database, $optional);
    $helpKey = $moduleHelpKeys[$optId] ?? 'extension_activation_help';
    if (isset($moduleTitleKeys[$optId])) {
        $title = $t($moduleTitleKeys[$optId]);
    } else {
        $title = View::t('module_title', module: $optId);
        if ($title === 'module_title') {
            $title = (string) $optional['label'];
        }
    }
    $help = $t($helpKey);
    if ($help === $helpKey) {
        $help = $t('extension_activation_help');
    }
    $openRoute = $moduleOpenRoutes[$optId] ?? $optId;
    $isExtension = ($optional['kind'] ?? '') === 'extension';
?>
<tr>
<td data-label="<?= $escape($t('optional_module_name')) ?>">
<strong><?= $escape($title) ?></strong>
<?php if ($isExtension): ?><span class="badge"><?= $t('extension_kind') ?></span><?php endif ?>
<p class="muted optional-module-help" title="<?= $escape($help) ?>"><?= $escape($help) ?></p>
</td>
<td data-label="<?= $escape($t('optional_module_status')) ?>">
<span class="badge <?= $optEnabled ? 'online' : '' ?>"><?= $t($optEnabled ? 'enabled' : 'disabled') ?></span>
<?php if ($optEnabled): ?>
<a class="text-link" href="?route=<?= $escape(rawurlencode($openRoute)) ?>"><?= $t('optional_module_open') ?></a>
<?php endif ?>
</td>
<td data-label="<?= $escape($t('actions')) ?>">
<form method="post" class="optional-module-row-form"><?= Csrf::field() ?>
<input type="hidden" name="action" value="module_toggle">
<input type="hidden" name="module" value="<?= $escape($optId) ?>">
<input type="hidden" name="enabled" value="<?= $optEnabled ? '0' : '1' ?>">
<label class="checkbox optional-module-confirm"><input name="confirm" type="checkbox" value="1" required><?= $t('optional_module_confirm') ?></label>
<button type="submit" class="<?= $optEnabled ? 'secondary' : '' ?>"><?= $t($optEnabled ? 'disable_module' : 'enable_module') ?></button>
</form>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table></div>
</section>
<?php
$extensionPanels = \Smf\WebUi\Core\ExtensionRegistry::enabledSettingsPanels($modulesDir, $database, $auth);
foreach ($extensionPanels as $panel):
    require $panel['view'];
endforeach;
?>
<?php endif ?>

<?php if ($tab === 'security' && $isAdmin): ?>
<section class="panel" id="write-lock"><h2><?= $t('write_lock_title') ?></h2>
<p class="muted"><?= $t('write_lock_help') ?></p>
<p class="muted"><?= $t(\Smf\WebUi\Core\ActionPolicy::writeLockSetting() ? 'write_lock_on' : 'write_lock_off') ?></p>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="write_lock">
<input type="hidden" name="enabled" value="<?= \Smf\WebUi\Core\ActionPolicy::writeLockSetting() ? '0' : '1' ?>">
<label class="checkbox"><input type="checkbox" name="also_status_maintenance" value="1"><?= $t('write_lock_also_status') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t(\Smf\WebUi\Core\ActionPolicy::writeLockSetting() ? 'write_lock_disable' : 'write_lock_enable') ?></button>
</form></section>
<section class="panel" id="fleet-dual-approval"><h2><?= $t('fleet_dual_title') ?></h2>
<p class="muted"><?= $t('fleet_dual_help') ?></p>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="fleet_dual_approval">
<input type="hidden" name="enabled" value="<?= \Smf\WebUi\Core\DualApproval::enabled($database) ? '0' : '1' ?>">
<p class="muted"><?= $t(\Smf\WebUi\Core\DualApproval::enabled($database) ? 'enabled' : 'disabled') ?></p>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t(\Smf\WebUi\Core\DualApproval::enabled($database) ? 'fleet_dual_disable' : 'fleet_dual_enable') ?></button>
</form></section>
<section class="panel"><h2><?= $t('auth_features_title') ?></h2>
<p class="muted"><?= $t('auth_features_help') ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="auth_toggle"><input type="hidden" name="feature" value="totp"><input type="hidden" name="enabled" value="<?= $database->setting(\Smf\WebUi\Core\Totp::SETTING_KEY,false)===true?'0':'1' ?>">
<h3><?= $t('totp_title') ?></h3>
<p><?= $t('totp_admin_help') ?></p>
<p class="muted"><?= $t($database->setting(\Smf\WebUi\Core\Totp::SETTING_KEY,false)===true?'enabled':'disabled') ?></p>
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t($database->setting(\Smf\WebUi\Core\Totp::SETTING_KEY,false)===true?'totp_feature_disable':'totp_feature_enable') ?></button></form>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="auth_toggle"><input type="hidden" name="feature" value="oidc"><input type="hidden" name="enabled" value="<?= $database->setting(\Smf\WebUi\Core\OidcClient::SETTING_KEY,false)===true?'0':'1' ?>">
<h3><?= $t('oidc_title') ?></h3>
<p><?= $t('oidc_admin_help') ?></p>
<p class="muted"><?= $t($database->setting(\Smf\WebUi\Core\OidcClient::SETTING_KEY,false)===true?'enabled':'disabled') ?> · <?= \Smf\WebUi\Core\OidcClient::isConfigured()?$t('oidc_configured'):$t('oidc_not_configured') ?></p>
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button <?= (!$database->setting(\Smf\WebUi\Core\OidcClient::SETTING_KEY,false) && !\Smf\WebUi\Core\OidcClient::isConfigured())?'disabled':'' ?>><?= $t($database->setting(\Smf\WebUi\Core\OidcClient::SETTING_KEY,false)===true?'oidc_feature_disable':'oidc_feature_enable') ?></button></form>
</section>
<?php endif ?>
