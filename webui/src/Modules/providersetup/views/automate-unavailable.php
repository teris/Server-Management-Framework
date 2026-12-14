<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $escape($label) ?> · <?= $tm('path_automate') ?></h1></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId])) ?>"><?= $t('back') ?></a></div></div>
<section class="panel" data-setup-auto-blocked="1"><h2><?= $tm('auto_unavailable_title') ?></h2>
<p><?= $tm($entry['automation']['supported'] ? 'auto_blocked_no_proxmox' : 'auto_not_supported') ?></p>
<p class="muted"><?= $tm('auto_unavailable_help') ?></p>
<a class="button" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'manual'])) ?>"><?= $tm('path_manual') ?></a>
</section>
