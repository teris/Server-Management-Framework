<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $escape($label) ?> · <?= $tm('path_manual') ?></h1><p class="muted"><?= $tm('manual_description') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId])) ?>"><?= $t('back') ?></a>
<a class="button" href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('path_bind_cta') ?></a></div></div>
<section class="panel"><h2><?= $tm('section_prerequisites') ?></h2><ul><?php foreach ($entry['prerequisites'] as $item): ?><li><?= $tm($item) ?></li><?php endforeach ?></ul></section>
<?php if ($entry['ports']): ?><section class="panel"><h2><?= $tm('section_ports') ?></h2><ul><?php foreach ($entry['ports'] as $port): ?><li><code><?= $escape($port) ?></code></li><?php endforeach ?></ul></section><?php endif ?>
<?php if ($entry['packages']): ?><section class="panel"><h2><?= $tm('section_packages') ?></h2><ul><?php foreach ($entry['packages'] as $pkg): ?><li><?= $tm($pkg) ?></li><?php endforeach ?></ul></section><?php endif ?>
<section class="panel"><h2><?= $tm('section_steps') ?></h2><ol class="steps"><?php foreach ($entry['config_steps'] as $stepKey): ?><li><?= $tm($stepKey) ?></li><?php endforeach ?></ol></section>
<?php if ($entry['smf_auth_fields']): ?><section class="panel"><h2><?= $tm('section_smf_fields') ?></h2><ul><?php foreach ($entry['smf_auth_fields'] as $field): ?><li><code><?= $escape($field) ?></code></li><?php endforeach ?></ul></section><?php endif ?>
<section class="panel"><h2><?= $tm('section_docs') ?></h2><ul>
<?php foreach ($entry['links'] as $link): ?><li><code>docs/de/setup-guide.html#<?= $escape($link['anchor']) ?></code> · <code>docs/en/setup-guide.html#<?= $escape($link['anchor']) ?></code></li><?php endforeach ?>
<li><?= $tm('doc_full_guide') ?>: <code>docs/de/setup-guide.html</code></li>
</ul></section>
<?php foreach ($entry['notes'] as $note): ?><p class="muted"><?= $tm($note) ?></p><?php endforeach ?>
<p><a class="button" href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('continue_to_bind') ?> →</a></p>
