<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $tm('provision_done_title') ?></h1><p class="muted"><?= $tm('provision_done_help') ?></p></div></div>
<section class="panel" data-setup-provisioned="1"><h2><?= $escape($label) ?></h2>
<dl class="review-list">
<dt><?= $t('node') ?></dt><dd><?= $escape((string) ($provision['target'] ?? '')) ?></dd>
<dt><?= $tm('guest_mode') ?></dt><dd><?= $escape((string) ($provision['kind'] ?? '')) ?></dd>
<dt>VMID</dt><dd><?= $escape((string) ($provision['vmid'] ?? '')) ?></dd>
<dt><?= $t('name') ?></dt><dd><?= $escape((string) ($provision['name'] ?? '')) ?></dd>
</dl>
<p class="muted"><?= $tm('provision_next_token') ?></p>
<ol class="steps">
<?php foreach ($entry['config_steps'] as $stepKey): ?><li><?= $tm($stepKey) ?></li><?php endforeach ?>
</ol>
<div class="form-actions">
<a class="button" href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('continue_to_bind') ?> →</a>
<a class="button secondary" href="<?= $escape(View::url('proxmox')) ?>"><?= $tm('open_proxmox') ?></a>
<a class="button secondary" href="<?= $escape(View::url('providersetup')) ?>"><?= $tm('back_catalog') ?></a>
</div></section>
