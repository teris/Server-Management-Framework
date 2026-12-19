<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
$escape = View::escape(...);
$t = View::t(...);
?>
<div class="page-heading detail-header">
<div>
<p class="eyebrow"><?= $t('nav_group_administration') ?></p>
<h1><?= $t('status_config_title') ?></h1>
<p class="muted"><?= $t('status_config_help') ?></p>
</div>
<div class="heading-actions list-toolbar">
<a class="button secondary" href="<?= $escape($publicUrls['page'] ?? '?route=status') ?>" target="_blank" rel="noopener"><?= $t('status_public_open') ?></a>
<a class="button secondary" href="<?= $escape($publicUrls['embed'] ?? '?route=status-embed') ?>" target="_blank" rel="noopener"><?= $t('status_embed_open') ?></a>
</div>
</div>
<?php if ($error): ?><p class="alert error" role="alert"><?= $escape($error) ?></p><?php endif ?>
<?php if ($notice): ?><p class="alert" role="status"><?= $t($notice) ?></p><?php endif ?>
<?php if (is_array($issuedToken)): ?>
<p class="alert" role="status"><?= $t('status_heartbeat_token_once') ?> <code><?= $escape($issuedToken['token']) ?></code></p>
<?php endif ?>

<section class="panel" id="status-public-urls">
<h2><?= $t('status_public_urls_title') ?></h2>
<p class="muted"><?= $t('status_public_urls_help') ?></p>
<?php $publicUrls = is_array($publicUrls ?? null) ? $publicUrls : []; ?>
<dl class="review-list status-public-urls">
<?php foreach (['page' => 'status_public_url_page', 'embed' => 'status_public_url_embed', 'json' => 'status_public_url_json'] as $urlKey => $labelKey):
    $urlValue = (string) ($publicUrls[$urlKey] ?? '');
?>
<dt><?= $t($labelKey) ?></dt>
<dd class="status-url-row"><code class="wrap"><?= $escape($urlValue) ?></code>
<button type="button" class="button secondary" data-copy-text="<?= $escape($urlValue) ?>"><?= $t('copy') ?></button></dd>
<?php endforeach ?>
</dl>
<p class="muted"><?= $t('status_public_url_env_hint') ?></p>
</section>

<section class="panel" id="status-settings">
<h2><?= $t('status_settings') ?></h2>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="settings">
<label class="checkbox"><input type="checkbox" name="public_enabled" value="1" <?= $settings['public_enabled'] ? 'checked' : '' ?>><?= $t('status_public_enabled') ?></label>
<label class="checkbox"><input type="checkbox" name="maintenance_mode" value="1" <?= $settings['maintenance_mode'] ? 'checked' : '' ?>><?= $t('status_maintenance_mode') ?></label>
<label><?= $t('status_maintenance_banner') ?><input name="maintenance_banner" maxlength="280" value="<?= $escape($settings['maintenance_banner']) ?>"></label>
<label><?= $t('status_operator_note') ?><textarea name="operator_note" maxlength="500" rows="3" placeholder="<?= $escape($t('status_operator_note_ph')) ?>"><?= $escape($settings['operator_note'] ?? '') ?></textarea><span class="muted"><?= $t('status_operator_note_help') ?></span></label>
<label><?= $t('status_poll_interval') ?><input type="number" name="poll_interval_hint" min="15" max="300" value="<?= (int) $settings['poll_interval_hint'] ?>"></label>
<label><?= $t('status_cache_ttl') ?><input type="number" name="cache_ttl" min="5" max="120" value="<?= (int) $settings['cache_ttl'] ?>"></label>
<label class="checkbox"><input type="checkbox" name="show_incidents" value="1" <?= $settings['show_incidents'] ? 'checked' : '' ?>><?= $t('status_show_incidents') ?></label>
<label><?= $t('status_incident_limit') ?><input type="number" name="incident_limit" min="0" max="50" value="<?= (int) $settings['incident_limit'] ?>"></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t('save') ?></button>
</form>
</section>

<section class="panel">
<div class="detail-header list-toolbar"><h2><?= $t('status_embed_snippet') ?></h2>
<button type="button" class="button secondary" data-copy-snippet><?= $t('copy') ?></button></div>
<p class="muted"><?= $t('status_embed_help') ?></p>
<pre id="status-embed-snippet" class="terminal-output"><?= $escape($embedSnippet) ?></pre>
</section>

<section class="panel" id="status-components">
<div class="detail-header list-toolbar">
<div>
<h2><?= $t('status_components') ?></h2>
<p class="muted"><?= $t('status_components_help') ?></p>
</div>
<?php if ($components !== []): ?>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="sync_providers"><input type="hidden" name="confirm" value="1"><button class="secondary" title="<?= $escape($t('status_sync_providers_help')) ?>"><?= $t('status_sync_providers') ?></button></form>
<?php endif ?>
</div>

<?php if ($components === []): ?>
<div class="ui-state ui-state-permission" data-ui-state="permission" role="status">
<span class="ui-state-body">
<span class="ui-state-title"><?= $t('status_components_empty_title') ?></span>
<span class="ui-state-message"><?= $t('status_components_empty_help') ?></span>
</span>
</div>
<ol class="guided-setup-steps">
<li><strong><?= $t('status_components_step1') ?></strong><p class="muted"><?= $t('status_components_step1_help') ?></p></li>
<li><strong><?= $t('status_components_step2') ?></strong><p class="muted"><?= $t('status_components_step2_help') ?></p></li>
<li><strong><?= $t('status_components_step3') ?></strong><p class="muted"><?= $t('status_components_step3_help') ?></p></li>
</ol>
<?php else: ?>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('status_source_type') ?></th><th><?= $t('state') ?></th><th></th></tr></thead><tbody>
<?php foreach ($components as $row):
    $sourceKey = 'status_source_' . (string) ($row['source_type'] ?? 'manual');
    $statusKey = 'status_level_' . (string) ($row['last_status'] ?? 'unknown');
?>
<tr>
<td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape((string) $row['label']) ?></strong><small><?= $escape((string) $row['component_key']) ?></small></td>
<td data-label="<?= $escape($t('status_source_type')) ?>"><?= $t($sourceKey) ?></td>
<td data-label="<?= $escape($t('state')) ?>"><span class="badge status-badge <?= $escape((string) ($row['last_status'] ?? '')) ?>"><?= $t($statusKey) ?></span><?= empty($row['enabled']) ? ' · ' . $t('disabled') : '' ?></td>
<td class="actions-cell">
<?php if (($row['source_type'] ?? '') === 'heartbeat'): ?>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="heartbeat_token"><input type="hidden" name="component_id" value="<?= $escape((string) $row['id']) ?>"><input type="hidden" name="confirm" value="1"><button class="secondary"><?= $t('status_issue_token') ?></button></form>
<?php endif ?>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="component_delete"><input type="hidden" name="component_id" value="<?= $escape((string) $row['id']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label><button class="danger-text"><?= $t('delete') ?></button></form>
</td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<p class="muted"><?= $t('status_sync_providers_help') ?></p>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="sync_providers"><input type="hidden" name="confirm" value="1"><button class="secondary"><?= $t('status_sync_providers') ?></button></form>
<?php endif ?>

<details class="status-component-form" <?= $components === [] ? 'open' : '' ?>>
<summary><?= $t($components === [] ? 'status_component_add' : 'status_component_add_another') ?></summary>
<p class="muted"><?= $t('status_component_form_help') ?></p>
<form method="post" class="form-grid"><?= Csrf::field() ?>
<input type="hidden" name="action" value="component_add">
<label><?= $t('status_component_label') ?><input name="label" required maxlength="160" placeholder="<?= $escape($t('status_component_label_ph')) ?>"><span class="muted"><?= $t('status_component_label_help') ?></span></label>
<label><?= $t('status_component_key') ?><input name="component_key" required pattern="[a-z][a-z0-9_-]{1,63}" placeholder="website"><span class="muted"><?= $t('status_component_key_help') ?></span></label>
<label><?= $t('status_source_type') ?><select name="source_type" data-status-source>
<option value="manual"><?= $t('status_source_manual') ?></option>
<option value="provider"><?= $t('status_source_provider') ?></option>
<option value="heartbeat"><?= $t('status_source_heartbeat') ?></option>
</select><span class="muted"><?= $t('status_source_type_help') ?></span></label>
<label data-status-ref-field><?= $t('status_source_ref') ?><select name="source_ref"<?= $providerOptions === [] ? ' disabled' : '' ?>><option value="">—</option><?php foreach ($providerOptions as $opt): ?><option value="<?= $escape($opt['id']) ?>"><?= $escape($opt['label']) ?></option><?php endforeach ?></select><span class="muted"><?= $providerOptions === [] ? $t('status_source_ref_empty') : $t('status_source_ref_help') ?></span></label>
<label><?= $t('status_initial_state') ?><select name="last_status">
<option value="ok"><?= $t('status_level_ok') ?></option>
<option value="unknown"><?= $t('status_level_unknown') ?></option>
<option value="warn"><?= $t('status_level_warn') ?></option>
<option value="crit"><?= $t('status_level_crit') ?></option>
<option value="maintenance"><?= $t('status_level_maintenance') ?></option>
</select><span class="muted"><?= $t('status_initial_state_help') ?></span></label>
<label><?= $t('status_sort_order') ?><input type="number" name="sort_order" value="100"><span class="muted"><?= $t('status_sort_order_help') ?></span></label>
<label class="checkbox"><input type="checkbox" name="enabled" value="1" checked><?= $t('enabled') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t('status_component_add') ?></button>
</form>
</details>
</section>

<section class="panel">
<h2><?= $t('status_incidents_title') ?></h2>
<form method="post" class="form-grid"><?= Csrf::field() ?>
<input type="hidden" name="action" value="incident_open">
<label><?= $t('status_incident_title') ?><input name="title" required maxlength="200"></label>
<label><?= $t('status_incident_message') ?><input name="message" maxlength="2000"></label>
<label><?= $t('status_incident_severity') ?><select name="severity"><option value="warn">warn</option><option value="crit">crit</option><option value="maintenance">maintenance</option></select></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button><?= $t('status_incident_open') ?></button>
</form>
<div class="table-wrap"><table><thead><tr><th><?= $t('status_incident_title') ?></th><th><?= $t('state') ?></th><th></th></tr></thead><tbody>
<?php foreach ($incidents as $incident): ?>
<tr>
<td><strong><?= $escape((string) $incident['title']) ?></strong><small><?= $escape((string) $incident['severity']) ?></small></td>
<td><?= $escape((string) $incident['state']) ?></td>
<td class="actions-cell"><?php if ($incident['state'] === 'open'): ?>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="incident_resolve"><input type="hidden" name="incident_id" value="<?= $escape((string) $incident['id']) ?>"><input type="hidden" name="confirm" value="1"><button class="secondary"><?= $t('status_incident_resolve') ?></button></form>
<?php endif ?></td>
</tr>
<?php endforeach ?>
</tbody></table></div>
</section>

<section class="panel">
<h2><?= $t('status_preview') ?></h2>
<pre class="terminal-output"><?= $escape(json_encode($preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?></pre>
</section>
<script>
(() => {
  const copy = async (text) => {
    try { await window.Smf.copy(text || ''); } catch (e) { window.Smf?.toast?.(String(e.message || e)); }
  };
  document.querySelector('[data-copy-snippet]')?.addEventListener('click', () => {
    copy(document.querySelector('#status-embed-snippet')?.textContent || '');
  });
  document.querySelectorAll('[data-copy-text]').forEach((button) => {
    button.addEventListener('click', () => copy(button.getAttribute('data-copy-text') || ''));
  });
  const source = document.querySelector('[data-status-source]');
  const refField = document.querySelector('[data-status-ref-field]');
  const syncRef = () => {
    if (!source || !refField) return;
    refField.hidden = source.value !== 'provider';
  };
  source?.addEventListener('change', syncRef);
  syncRef();
})();
</script>
