<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ConnectionWizard, View};
use Smf\WebUi\Modules\ProviderSetup\ProviderSetupCatalog;
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('connections') ?></p><h1><?= $tm('module_title') ?></h1><p class="muted"><?= $tm('catalog_description') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="?route=connections"><?= $t('connections') ?></a><a class="button secondary" href="?route=setup"><?= $t('new_connection') ?></a></div></div>
<p class="muted"><?= $tm('catalog_docs_hint') ?> <code>docs/de/setup-guide.html</code> / <code>docs/en/setup-guide.html</code></p>
<div class="connection-grid">
<?php foreach ($entries as $row):
    $id = $row['id'];
    $ready = ProviderSetupCatalog::automationAvailable($row, $providers);
    ?>
<a class="connection-card panel" href="<?= $escape(View::url('providersetup', ['provider' => $id])) ?>" data-provider-setup="<?= $escape($id) ?>" data-automation="<?= $ready ? 'ready' : 'manual' ?>">
<span class="provider-symbol"><?= $escape(strtoupper(substr($id, 0, 2))) ?></span>
<h2><?= $escape(ConnectionWizard::label($id)) ?></h2>
<p class="muted"><?= View::t('module_description', module: $id) ?></p>
<span class="badge <?= $ready ? 'online' : '' ?>"><?= $tm($ready ? 'badge_auto_ready' : ($row['automation']['supported'] ? 'badge_auto_needs_proxmox' : 'badge_manual_only')) ?></span>
<span class="text-link"><?= $tm('open_guide') ?> →</span>
</a>
<?php endforeach ?>
</div>
