<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy,Csrf,View};
use Smf\WebUi\Modules\Playbooks\PlaybookCatalog;
$t = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'playbooks');
$escape = View::escape(...);
$definition = $template !== '' ? PlaybookCatalog::definition($template) : null;
// Templates without node, guest or DNS choice go straight to their input form.
$direct = $definition !== null && !$definition['needs_node'] && !$definition['needs_dns'] && empty($definition['needs_guest']);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('module_title') ?></h1><p class="muted"><?= $t('pb_description') ?></p></div><a class="button secondary" href="?route=playbooks"><?= $t('pb_new') ?></a></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if (ActionPolicy::readOnly()): ?><p class="alert"><?= $t('read_only_notice') ?></p><?php endif ?>
<?php if ($run):
    $plan = $run['plan'];
    $planTemplate = (string) ($plan['template'] ?? 'lxc-dns');
    $templateTitle = PlaybookCatalog::definition($planTemplate)['title'] ?? 'pb_template_lxc_dns';
?>
<section class="panel" data-playbook-run data-playbook-state="<?= $escape($run['state']) ?>">
<h2><?= $t($templateTitle) ?></h2>
<p><?= $t('pb_state_' . $run['state']) ?> · <?= $t('pb_step', ['step' => (int) $run['step'] + 1]) ?></p>
<ol class="playbook-steps" data-playbook-steps aria-label="<?= $t('pb_step_progress') ?>">
<?php foreach ($timeline as $item): ?>
<li data-step-state="<?= $escape($item['state']) ?>" class="playbook-step playbook-step-<?= $escape($item['state']) ?>">
<span class="playbook-step-mark" aria-hidden="true"></span>
<span class="playbook-step-label"><?= $t($item['label']) ?></span>
<span class="muted"><?= $t('pb_step_state_' . $item['state']) ?></span>
</li>
<?php endforeach ?>
</ol>
<?php if ($run['state'] === 'failed'): ?>
<p class="alert" data-playbook-partial><?= $t('pb_abort_help') ?></p>
<?php if (!empty($run['results']['error_key'])): ?><p class="muted"><?= $t((string) $run['results']['error_key']) ?></p><?php endif ?>
<?php endif ?>
<?php $summary = $plan; require __DIR__ . '/plan-summary.php'; ?>
<?php if ($run['results']): ?>
<details class="playbook-results"><summary><?= $t('pb_results') ?></summary>
<ul><?php foreach ($run['results'] as $key => $value): if (!is_scalar($value)) continue; ?>
<li><code><?= $escape((string) $key) ?></code>: <?= $escape((string) $value) ?></li>
<?php endforeach ?></ul></details>
<?php endif ?>
<?php if ($run['state'] === 'ready'): ?>
<?php
    $steps = PlaybookCatalog::stepsForPlan($plan);
    $currentLabel = $steps[(int) $run['step']]['label'] ?? ('pb_step_' . (int) $run['step']);
?>
<h3><?= $t($currentLabel) ?></h3>
<p class="alert"><?= $t(PlaybookCatalog::impactKey($plan, (string) ($steps[(int) $run['step']]['id'] ?? ''))) ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="step"><input type="hidden" name="revision" value="<?= (int) $run['revision'] ?>">
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button <?= !$auth->allows('operate') || ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('pb_execute_step') ?></button></form>
<?php elseif ($run['state'] === 'waiting'): ?>
<p><?= $t('pb_waiting_help') ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="poll"><button class="secondary"><?= $t('pb_poll') ?></button></form>
<?php elseif (in_array($run['state'], ['failed', 'running'], true)): ?>
<p class="alert"><?= $t('pb_failure_help') ?></p>
<?php else: ?>
<p role="status"><?= $t('pb_complete') ?></p>
<?php endif ?>
</section>
<?php elseif ($draft): ?>
<section class="panel wizard-panel" data-playbook-review>
<h2><?= $t('resource_review') ?></h2>
<p><?= $t('pb_review_help') ?></p>
<?php $summary = $draft['plan']; require __DIR__ . '/plan-summary.php'; ?>
<p><?= $t('pb_no_rollback') ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>">
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button <?= ActionPolicy::readOnly() ? 'disabled' : '' ?>><?= $t('pb_start') ?></button></form>
</section>
<?php elseif ($template === ''): ?>
<section class="panel"><h2><?= $t('pb_catalog') ?></h2><p><?= $t('pb_catalog_help') ?></p>
<div class="playbook-catalog"><?php foreach ($templates as $item): ?>
<article class="panel playbook-card<?= $item['available'] ? '' : ' is-blocked' ?>" data-playbook-template="<?= $escape($item['id']) ?>" <?= $item['available'] ? '' : 'data-playbook-blocked' ?>>
<h3><?= $t($item['title']) ?></h3>
<p class="muted"><?= $t($item['help']) ?></p>
<?php if ($item['available']): ?>
<a class="button" href="<?= $escape(View::url('playbooks', ['template' => $item['id']])) ?>"><?= $t('continue') ?></a>
<?php else: ?>
<p class="alert"><?= $t('pb_template_missing', ['providers' => implode(', ', $item['missing'])]) ?></p>
<?php endif ?>
</article>
<?php endforeach ?></div></section>
<?php else: ?>
<section class="panel">
<h2><?= $t($definition['title']) ?></h2>
<p><?= $t($definition['help']) ?></p>
<?php if ($direct): ?><p class="muted"><?= $t('pb_direct_help') ?></p><?php else: ?>
<p class="muted"><?= $t('pb_choose_help') ?></p>
<form method="get" class="form-grid">
<input type="hidden" name="route" value="playbooks">
<input type="hidden" name="template" value="<?= $escape($template) ?>">
<?php if ($definition['needs_node']): ?>
<label><?= $t('node') ?><select name="node" required><option value=""><?= $t('select_option') ?></option>
<?php foreach ($nodes as $item): ?><option value="<?= $escape($item['node']) ?>" <?= $node === $item['node'] ? 'selected' : '' ?>><?= $escape($item['node']) ?></option><?php endforeach ?>
</select></label>
<?php endif ?>
<?php if (!empty($definition['needs_guest']) && $guests): ?>
<label><?= $t('pb_guest') ?><select name="guest" required><option value=""><?= $t('select_option') ?></option>
<?php foreach ($guests as $item): ?><option value="<?= $escape($item['id']) ?>" <?= $guest === (string) $item['id'] ? 'selected' : '' ?>><?= $escape($item['id'] . ' · ' . $item['name'] . ' (' . $item['type'] . ')') ?></option><?php endforeach ?>
</select></label>
<?php endif ?>
<?php if ($definition['needs_dns']): ?>
<label><?= $t('pb_dns') ?><select name="dns" required><option value=""><?= $t('select_option') ?></option>
<?php foreach ($dnsChoices as $choice): ?><option <?= $dns === $choice ? 'selected' : '' ?> value="<?= $choice ?>"><?= $escape($choice) ?></option><?php endforeach ?>
</select></label>
<?php endif ?>
<button class="secondary"><?= $t('continue') ?></button>
</form>
<?php endif ?>
<?php if (($definition['needs_node'] && !$registry->get('proxmox')) || ($definition['needs_dns'] && !$dnsChoices)): ?>
<p class="alert" data-playbook-blocked><?= $t('pb_missing_providers') ?></p>
<?php endif ?>
<?php if ($direct && !$fields && !$error): ?><p class="alert" data-playbook-no-targets><?= $t('pb_no_targets') ?></p><?php endif ?>
</section>
<?php if ($checks): ?><section class="panel"><h3><?= $t('pb_preflight') ?></h3><ul><?php foreach ($checks as $provider => $check): ?><li><?= $escape($provider) ?> · <?= $t($check['ok'] ? 'connected' : 'unavailable') ?></li><?php endforeach ?></ul></section><?php endif ?>
<?php if ($dns !== '' && !$zones && !$error): ?><p class="alert"><?= $t('pb_no_zones') ?></p><?php endif ?>
<?php
$ready = ($direct || $zones) && $fields && (!$definition['needs_node'] || $node !== '') && (empty($definition['needs_guest']) || $guest !== '');
if ($ready && !empty($definition['needs_guest'])):
?>
<section class="panel" data-playbook-handoff-suggestions><h3><?= $t('pb_handoff_suggestions') ?></h3>
<p class="muted"><?= $t('pb_handoff_help') ?></p>
<?php if ($suggestions): ?><ul><?php foreach ($suggestions as $item): ?>
<li><code><?= $escape($item['domain']) ?></code> · <?= $escape($dns) ?> / <?= $escape($item['origin']) ?><?= $item['exact'] ? ' · ' . $t('pb_suggest_exact') : '' ?></li>
<?php endforeach ?></ul><?php else: ?><p class="empty-note"><?= $t('pb_suggest_none') ?></p><?php endif ?>
<p class="muted"><?= $guestHint !== null ? $t('pb_ip_hint_found', ['ip' => $guestHint]) : $t('pb_ip_hint_none') ?></p>
</section>
<?php endif ?>
<?php if ($ready):
?>
<section class="panel"><form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="prepare">
<div class="form-grid">
<?php if (!$direct): ?>
<label><?= $t('pb_zone') ?><select name="zone" required><?php foreach ($zones as $zoneId => $zone): ?><option value="<?= $escape($zoneId) ?>" <?= ($suggestions[0]['zone'] ?? '') === (string) $zoneId ? 'selected' : '' ?>><?= $escape($zone['origin']) ?></option><?php endforeach ?></select></label>
<label><?= $t('pb_domain') ?><input name="domain" required maxlength="253" value="<?= $escape($values['domain'] ?? '') ?>"></label>
<?php endif ?>
<?php foreach ($fields as $key => $field): if ($key === 'domain' && $template === 'website-dns') continue;
    $labelModule = str_starts_with((string) ($field['label'] ?? ''), 'hc_') ? 'ispconfig' : 'playbooks';
?>
<label class="<?= ($field['type'] ?? '') === 'textarea' ? 'span-full' : '' ?> <?= ($field['type'] ?? '') === 'checkbox' ? 'checkbox' : '' ?>"><?= View::t($field['label'], module: $labelModule) ?>
<?php if (($field['type'] ?? '') === 'select'): ?><select name="<?= $key ?>" <?= !empty($field['required']) ? 'required' : '' ?>><?php foreach ($field['options'] as $value => $label): ?><option value="<?= $escape($value) ?>" <?= ($values[$key] ?? '') === (string) $value ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach ?></select>
<?php elseif (($field['type'] ?? '') === 'textarea'): ?><textarea name="<?= $key ?>" rows="3" <?= !empty($field['required']) ? 'required' : '' ?>><?= $escape($values[$key] ?? '') ?></textarea>
<?php elseif (($field['type'] ?? '') === 'checkbox'): ?><input type="checkbox" name="<?= $key ?>" value="1" <?= ($values[$key] ?? '') === '1' ? 'checked' : '' ?>>
<?php else: ?><input type="<?= $escape($field['type'] ?? 'text') ?>" name="<?= $key ?>" value="<?= $escape($values[$key] ?? '') ?>" <?= !empty($field['required']) ? 'required' : '' ?> <?= isset($field['min']) ? 'min="' . $field['min'] . '" max="' . $field['max'] . '"' : '' ?>><?php endif ?>
</label>
<?php endforeach ?>
<?php if (!empty($definition['cert_optional'])): ?>
<label class="checkbox"><input type="checkbox" name="check_certificate" value="1"><?= $t('pb_certificate') ?></label>
<?php endif ?>
</div>
<?php if (!empty($definition['cert_optional']) || $template === 'dns-cert'): ?><p class="muted"><?= $t('pb_certificate_help') ?></p><?php endif ?>
<button <?= !$auth->allows('operate') ? 'disabled' : '' ?>><?= $t('prepare_draft') ?></button>
</form></section>
<?php endif ?>
<?php endif ?>
<section class="panel"><h2><?= $t('pb_runs') ?></h2>
<?php if (!$runs): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?>
<ul><?php foreach ($runs as $item): ?>
<li><a href="<?= $escape(View::url('playbooks', ['run' => $item['id']])) ?>"><?= $escape(substr($item['id'], 0, 12)) ?></a>
· <?= $t(PlaybookCatalog::definition((string) ($item['template'] ?? 'lxc-dns'))['title'] ?? 'pb_template_lxc_dns') ?>
· <?= $t('pb_state_' . $item['state']) ?></li>
<?php endforeach ?></ul></section>
