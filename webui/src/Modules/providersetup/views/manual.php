<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
$label = ConnectionWizard::label($providerId);
$osLabel = static fn (string $os): string => $tm('os_' . $os);
$renderCommands = static function (array $commands) use ($escape, $tm, $osLabel): void {
    if ($commands === []) {
        return;
    }
    echo '<div class="setup-commands">';
    foreach ($commands as $command) {
        echo '<figure class="setup-command" data-os="' . $escape($command['os']) . '">';
        echo '<figcaption><span class="badge">' . $escape($osLabel($command['os'])) . '</span> ' . $tm($command['title_key']) . '</figcaption>';
        echo '<pre><code>' . $escape($command['shell']) . '</code></pre>';
        echo '</figure>';
    }
    echo '</div>';
};
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tm('module_title') ?></p>
<h1><?= $escape($label) ?> · <?= $tm($variant['label_key']) ?></h1>
<p class="muted"><?= $tm($variant['purpose_key']) ?></p></div>
<div class="heading-actions">
<?php if (count($entry['variants']) > 1): ?>
<a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId, 'path' => 'manual'])) ?>"><?= $tm('change_usage') ?></a>
<?php endif ?>
<a class="button secondary" href="<?= $escape(View::url('providersetup', ['provider' => $providerId])) ?>"><?= $t('back') ?></a>
<a class="button" href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('path_bind_cta') ?></a>
</div></div>

<section class="panel"><h2><?= $tm('section_purpose') ?></h2>
<p><?= $tm($variant['description_key']) ?></p>
<p class="muted"><?= $tm($entry['summary_key']) ?></p></section>

<section class="panel"><h2><?= $tm('section_software') ?></h2>
<p class="muted"><?= $tm('section_software_help') ?></p>
<?php if (!$variant['software']): ?><p class="empty-note"><?= $tm('software_none') ?></p>
<?php else: ?>
<div class="table-wrap"><table><thead><tr><th><?= $tm('software_name') ?></th><th><?= $tm('software_role') ?></th><th><?= $tm('software_systems') ?></th></tr></thead><tbody>
<?php foreach ($variant['software'] as $sw): ?>
<tr><td><?= $tm($sw['name_key']) ?></td><td><?= $tm($sw['role_key']) ?></td>
<td><?= $escape(implode(', ', array_map($osLabel, $sw['systems']))) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?></section>

<?php if ($variant['commands']): ?>
<section class="panel"><h2><?= $tm('section_install_commands') ?></h2>
<p class="muted"><?= $tm('section_install_commands_help') ?></p>
<?php $renderCommands($variant['commands']); ?></section>
<?php endif ?>

<?php if ($variant['ports']): ?>
<section class="panel"><h2><?= $tm('section_ports') ?></h2>
<ul class="setup-port-list"><?php foreach ($variant['ports'] as $port): ?><li><code><?= $escape($port) ?></code></li><?php endforeach ?></ul>
</section>
<?php endif ?>

<section class="panel"><h2><?= $tm('section_steps') ?></h2>
<p class="muted"><?= $tm('section_steps_help') ?></p>
<ol class="setup-guide-steps">
<?php foreach ($variant['steps'] as $index => $step): ?>
<li data-step="<?= (int) $index + 1 ?>">
<strong><?= $tm($step['title_key']) ?></strong>
<p><?= $tm($step['body_key']) ?></p>
<?php $renderCommands($step['commands']); ?>
</li>
<?php endforeach ?>
</ol></section>

<?php if ($variant['smf_auth_fields'] || $variant['smf_hint_key'] !== ''): ?>
<section class="panel"><h2><?= $tm('section_smf_fields') ?></h2>
<?php if ($variant['smf_hint_key'] !== ''): ?><p><?= $tm($variant['smf_hint_key']) ?></p><?php endif ?>
<?php if ($variant['smf_auth_fields']): ?>
<ul><?php foreach ($variant['smf_auth_fields'] as $field): ?><li><code><?= $escape($field) ?></code></li><?php endforeach ?></ul>
<?php endif ?>
</section>
<?php endif ?>

<section class="panel"><h2><?= $tm('section_docs') ?></h2><ul>
<?php foreach ($entry['links'] as $link): ?><li><code>docs/de/setup-guide.html#<?= $escape($link['anchor']) ?></code> · <code>docs/en/setup-guide.html#<?= $escape($link['anchor']) ?></code></li><?php endforeach ?>
<li><?= $tm('doc_full_guide') ?>: <code>docs/de/setup-guide.html</code></li>
</ul></section>

<?php foreach (array_merge($entry['notes'], $variant['notes']) as $note): ?><p class="muted"><?= $tm($note) ?></p><?php endforeach ?>
<p><a class="button" href="<?= $escape(View::url('setup', ['provider' => $providerId])) ?>"><?= $tm('continue_to_bind') ?> →</a></p>
