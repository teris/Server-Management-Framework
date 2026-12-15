<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
$label = ConnectionWizard::label($providerId);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p><h1><?= $escape($label) ?> · <?= $tm('choose_usage') ?></h1><p class="muted"><?= $tm('choose_usage_help') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId])) ?>"><?= $t('back') ?></a></div></div>
<p class="muted"><?= $tm($entry['summary_key']) ?></p>
<div class="setup-variant-grid">
<?php foreach ($entry['variants'] as $item): ?>
<section class="panel setup-variant-card" data-setup-variant="<?= $escape($item['id']) ?>">
<h2><?= $tm($item['label_key']) ?></h2>
<p><?= $tm($item['purpose_key']) ?></p>
<p class="muted"><?= $tm($item['description_key']) ?></p>
<?php if ($item['software']): ?><p class="muted"><strong><?= $tm('section_software') ?>:</strong>
<?= $escape(implode(', ', array_map(static fn (array $sw): string => $tm($sw['name_key']), $item['software']))) ?></p><?php endif ?>
<a class="button" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'manual', 'variant' => $item['id']])) ?>"><?= $tm('open_usage_guide') ?> →</a>
</section>
<?php endforeach ?>
</div>
