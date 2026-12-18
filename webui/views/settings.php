<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, LanguageManager, View};
$t = View::t(...); $escape = View::escape(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('general_settings') ?></h1><p class="muted"><?= $t('settings_description') ?></p></div></div>
<section class="panel"><h2><?= $t('account') ?></h2><p class="muted"><?= $t('profile_description') ?></p><div class="form-actions"><a class="button" href="?route=profile"><?= $t('my_profile') ?></a><?php if ($auth->allows('users')): ?><a class="button secondary" href="?route=users"><?= $t('user_management') ?></a><?php endif ?></div></section>
<div class="settings-grid"><section class="panel"><h2><?= $t('language') ?></h2><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="language"><label><?= $t('language') ?><select name="language"><option value="de" <?= LanguageManager::getInstance()->getCurrentLanguage() === 'de' ? 'selected' : '' ?>><?= $t('language_de') ?></option><option value="en" <?= LanguageManager::getInstance()->getCurrentLanguage() === 'en' ? 'selected' : '' ?>><?= $t('language_en') ?></option></select></label><button><?= $t('save') ?></button></form></section>
<section class="panel"><h2><?= $t('workspace') ?></h2><dl class="review-list"><dt><?= $t('role') ?></dt><dd><?= $t($auth->role()) ?></dd><?php if($auth->allows('view')||$auth->allows('operate')): ?><dt><?= $t('state') ?></dt><dd><?= $t(ActionPolicy::readOnly() ? 'read_only' : 'write_mode') ?></dd><?php endif ?><dt><?= $t('database') ?></dt><dd><?= $escape($database->getDriverType()) ?></dd></dl><p class="muted"><?= $t('configured_by_environment') ?></p></section></div>

<section class="panel"><h2><?= $t('ui_preferences') ?></h2><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="ui_preferences"><div class="form-grid">
<label><?= $t('theme') ?><select name="theme"><?php foreach(['dark','light'] as $theme):?><option value="<?= $theme ?>" <?= $uiPreferences['theme']===$theme?'selected':'' ?>><?= $t('theme_'.$theme) ?></option><?php endforeach ?></select></label>
<?php if($auth->allows('view')): ?>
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
<hr>
<h3><?= $t('notifications_prefs_title') ?></h3>
<p class="muted"><?= $t('notifications_prefs_help') ?></p>
<label class="checkbox"><input type="checkbox" name="notifications_toasts" value="1" <?= !empty($uiPreferences['notifications_toasts'])?'checked':'' ?>><?= $t('notifications_toasts') ?></label>
<?php $muted = is_array($uiPreferences['notifications_muted'] ?? null) ? $uiPreferences['notifications_muted'] : []; ?>
<?php foreach (['metric.threshold','analytics.kpi','webhook.test','provider.health','certificate.expiry','certificate.expiry.critical'] as $muteType): ?>
<label class="checkbox"><input type="checkbox" name="notifications_muted[]" value="<?= $escape($muteType) ?>" <?= in_array($muteType, $muted, true)?'checked':'' ?>><?= $t('notifications_mute_type', ['type' => $muteType]) ?></label>
<?php endforeach ?>
<h4><?= $t('notifications_channels_title') ?></h4>
<p class="muted"><?= $t('notifications_channels_help') ?></p>
<label class="checkbox"><input type="checkbox" name="notifications_push" value="1" <?= !empty($uiPreferences['notifications_push'])?'checked':'' ?>><?= $t('notifications_channel_push') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_email" value="1" <?= !empty($uiPreferences['notifications_email'])?'checked':'' ?>><?= $t('notifications_channel_email') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_webhook" value="1" <?= !empty($uiPreferences['notifications_webhook'])?'checked':'' ?>><?= $t('notifications_channel_webhook') ?></label>
<label class="checkbox"><input type="checkbox" name="notifications_digest" value="1" <?= !empty($uiPreferences['notifications_digest'])?'checked':'' ?>><?= $t('notifications_digest') ?></label>
<label><?= $t('notifications_digest_time') ?><input name="notifications_digest_time" type="time" value="<?= $escape($uiPreferences['notifications_digest_time'] ?? '08:00') ?>"></label>
<p class="muted"><?= $t('notifications_digest_help') ?></p>
<div id="notifications"></div>
<label><?= $t('notifications_quiet_start') ?><input name="quiet_hours_start" type="time" value="<?= $escape($uiPreferences['quiet_hours_start'] ?? '') ?>"></label>
<label><?= $t('notifications_quiet_end') ?><input name="quiet_hours_end" type="time" value="<?= $escape($uiPreferences['quiet_hours_end'] ?? '') ?>"></label>
<label><?= $t('notifications_quiet_tz') ?><input name="quiet_hours_tz" type="text" maxlength="64" value="<?= $escape(($uiPreferences['quiet_hours_tz'] ?? '') !== '' ? $uiPreferences['quiet_hours_tz'] : 'UTC') ?>" placeholder="UTC"></label>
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
<?php if (($metricsRetention['last_pruned_at'] ?? null) !== null): ?>
<p class="muted"><time datetime="<?= $escape(gmdate('c', (int) $metricsRetention['last_pruned_at'])) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', (int) $metricsRetention['last_pruned_at'])) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) $metricsRetention['last_pruned_at'])) ?></time></p>
<?php endif ?>
</section>
<?php endif ?>

<?php if($auth->role()==='admin'): ?>
<section class="panel" id="cache-settings"><h2><?= $t('cache_settings_title') ?></h2>
<p><?= $t('cache_settings_help') ?></p>
<?php if(is_array($cacheStatus ?? null)): ?>
<p class="muted"><?= $t('cache_settings_status', [
    'ttl' => (string) $cacheStatus['ttl'],
    'entries' => (string) $cacheStatus['entries'],
    'configured' => $cacheStatus['configured'] ? $t('enabled') : $t('disabled'),
]) ?></p>
<p class="muted"><?= $t('cache_settings_stats', [
    'hits' => (string) ($cacheStatus['hits'] ?? 0),
    'misses' => (string) ($cacheStatus['misses'] ?? 0),
    'ratio' => ($cacheStatus['hit_ratio'] ?? null) === null ? '—' : (string) round(((float) $cacheStatus['hit_ratio']) * 100, 1) . '%',
    'oldest' => ($cacheStatus['oldest_age_seconds'] ?? null) === null ? '—' : (string) $cacheStatus['oldest_age_seconds'],
    'newest' => ($cacheStatus['newest_age_seconds'] ?? null) === null ? '—' : (string) $cacheStatus['newest_age_seconds'],
]) ?></p>
<?php if (!empty($cacheStatus['providers']) && is_array($cacheStatus['providers'])): ?>
<ul class="muted review-list"><?php foreach ($cacheStatus['providers'] as $providerId => $count): ?>
<li><?= $escape((string) $providerId) ?>: <?= (int) $count ?></li>
<?php endforeach ?></ul>
<?php endif ?>
<?php endif ?>
<?php if(is_array($cacheClearStatus ?? null)): ?>
<p role="status" class="alert success"><?= $t('cache_clear_status', [
    'provider' => (string) ($cacheClearStatus['provider'] ?? ''),
    'removed' => isset($cacheClearStatus['removed']) ? (string) $cacheClearStatus['removed'] : '—',
    'remaining' => (string) ($cacheClearStatus['remaining'] ?? $cacheClearStatus['entries'] ?? 0),
]) ?></p>
<?php endif ?>
<div class="form-grid">
<?php foreach ($providers as $id => $module): ?>
<form method="post" class="inline"><?= Csrf::field() ?>
<input type="hidden" name="action" value="cache_clear">
<input type="hidden" name="provider" value="<?= $escape($id) ?>">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit"><?= $t('cache_clear_provider', ['provider' => \Smf\WebUi\Core\t('module_title', module: $module['language_module'])]) ?></button>
</form>
<?php endforeach ?>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="cache_clear">
<input type="hidden" name="provider" value="all">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit" class="secondary"><?= $t('cache_clear_all') ?></button>
</form>
</div>
</section>
<?php endif ?>

<?php if($auth->role()==='admin'): ?>
<?php
$modulesDir = dirname(__DIR__) . '/src/Modules';
$optionalModules = \Smf\WebUi\Core\ExtensionRegistry::discover($modulesDir);
?>
<section class="panel"><h2><?= $t('optional_modules') ?></h2>
<p class="muted"><?= $t('extensions_admin_help') ?></p>
<?php foreach ($optionalModules as $optional):
    $optId = (string) $optional['id'];
    $optEnabled = \Smf\WebUi\Core\ExtensionRegistry::isEnabled($database, $optional);
    $helpKey = $optId === 'playbooks' ? 'playbooks_activation_help' : ($optId === 'maintenance_window' ? 'mw_activation_help' : 'extension_activation_help');
    $title = $optId === 'playbooks' ? $t('playbooks_title') : View::t('module_title', module: $optId);
    if ($title === 'module_title') {
        $title = (string) $optional['label'];
    }
    $help = $t($helpKey);
    if ($help === $helpKey) {
        $help = $t('extension_activation_help');
    }
?>
<form method="post" class="optional-module-form"><?= Csrf::field() ?>
<input type="hidden" name="action" value="module_toggle">
<input type="hidden" name="module" value="<?= $escape($optId) ?>">
<input type="hidden" name="enabled" value="<?= $optEnabled ? '0' : '1' ?>">
<h3><?= $escape($title) ?></h3>
<p><?= $escape($help) ?></p>
<p class="muted"><?= $t($optEnabled ? 'enabled' : 'disabled') ?>
<?php if (($optional['kind'] ?? '') === 'extension'): ?> · <?= $t('extension_kind') ?><?php endif ?></p>
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t($optEnabled ? 'disable_module' : 'enable_module') ?></button>
</form>
<?php endforeach ?>
</section>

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
