<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, Csrf, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $escape($label) ?></h1><p class="muted"><?= $tm($entry['summary_key']) ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup')) ?>"><?= $tm('back_catalog') ?></a></div></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>

<section class="panel"><h2><?= $tm('path_already_installed') ?></h2><p class="muted"><?= $tm('path_bind_help') ?></p>
<form method="post"><?= Csrf::field() ?><input type="hidden" name="action" value="start_bind"><label class="checkbox"><input name="confirm" type="checkbox" value="1" required> <?= $t('confirmed_change') ?></label>
<button><?= $tm('path_bind_cta') ?> →</button></form>
<p class="muted"><a href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('open_connection_wizard') ?></a>
<?php if (isset($catalog[$providerId])): ?> · <a href="<?= $escape(View::url('connections')) ?>"><?= $tm('use_duplicate_draft') ?></a><?php endif ?></p>
</section>

<section class="panel"><h2><?= $tm('choose_usage') ?></h2>
<p class="muted"><?= $tm('choose_usage_help') ?></p>
<div class="setup-variant-grid">
<?php foreach ($entry['variants'] as $item): ?>
<article class="setup-variant-card" data-setup-variant="<?= $escape($item['id']) ?>">
<h3><?= $tm($item['label_key']) ?></h3>
<p><?= $tm($item['purpose_key']) ?></p>
<p class="muted"><?= $tm($item['description_key']) ?></p>
<a class="button" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'manual', 'variant' => $item['id']])) ?>"><?= $tm('open_usage_guide') ?> →</a>
</article>
<?php endforeach ?>
</div>
</section>

<?php if ($entry['os_install']): ?>
<section class="panel"><h2><?= $tm('path_need_install') ?></h2><p class="muted"><?= $tm('path_install_help') ?></p>
<div class="form-actions">
<a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'manual'])) ?>"><?= $tm('path_manual') ?></a>
<?php if ($autoReady): ?>
<a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'automate'])) ?>" data-setup-auto="1"><?= $tm('path_automate') ?></a>
<?php elseif ($proxmoxMissing): ?>
<p class="muted" data-setup-auto-blocked="1"><?= $tm('auto_blocked_no_proxmox') ?></p>
<?php else: ?>
<p class="muted" data-setup-auto-blocked="1"><?= $tm('auto_not_supported') ?></p>
<?php endif ?>
</div></section>
<?php else: ?>
<section class="panel" data-setup-auto-blocked="1"><h2><?= $tm('path_credentials_only') ?></h2><p class="muted"><?= $tm('path_credentials_help') ?></p>
</section>
<?php endif ?>
<?php foreach ($entry['notes'] as $note): ?><p class="muted"><?= $tm($note) ?></p><?php endforeach ?>
