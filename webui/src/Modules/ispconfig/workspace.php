<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
$escape = View::escape(...);
$h = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'ispconfig');
?>
<div class="page-heading"><div><p class="eyebrow"><?= $h('workspace') ?></p><h1><?= $h('module_title') ?></h1><p class="muted"><?= $h('hc_workspace_description') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('ispconfig', ['refresh' => '1'])) ?>">↻ <?= $h('refresh') ?></a><?php if ($auth->allows('operate')): ?><a class="button" href="<?= $escape(View::url('ispconfig', ['view' => 'wizard', 'kind' => 'website'])) ?>">＋ <?= $h('hc_create_website') ?></a><?php endif ?></div></div>
<nav class="tabs"><a class="active" href="<?= $escape(View::url('ispconfig')) ?>"><?= $h('overview') ?></a><?php if ($auth->allows('operate')): ?><a href="<?= $escape(View::url('ispconfig', ['view' => 'wizard', 'kind' => 'dns_zone'])) ?>"><?= $h('hc_create_dns_zone') ?></a><?php endif ?><?php if ($auth->allows('configure')): ?><a href="<?= $escape(View::url('ispconfig', ['view' => 'api'])) ?>"><?= $h('api_tools') ?></a><?php endif ?></nav>
<?php if ($errorKey): ?><p role="alert" class="alert error"><?= $h($errorKey) ?></p><?php endif ?>
<?php if ($snapshot['ok']): ?>
<div class="metric-grid"><section class="metric-card"><span><?= $h('hc_websites') ?></span><strong><?= count($snapshot['websites']) ?></strong></section><section class="metric-card"><span><?= $h('hc_active_websites') ?></span><strong><?= count(array_filter($snapshot['websites'], static fn ($site) => $site['active'])) ?></strong></section><section class="metric-card"><span><?= $h('hc_dns_zones') ?></span><strong><?= count($snapshot['zones']) ?></strong></section></div>
<?php foreach (array_unique($snapshot['warnings']) as $warning): ?><p class="alert"><?= $h($warning) ?></p><?php endforeach ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $h('hc_websites') ?></h2><span class="muted"><?= $h('live_data') ?></span></div>
<label class="search-field"><span class="sr-only"><?= $h('search') ?></span><input type="search" data-resource-search="hosting-websites" placeholder="<?= $h('search_placeholder') ?>"></label>
<div class="table-wrap"><table id="hosting-websites"><thead><tr><th><?= $h('hc_domain') ?></th><th><?= $h('hc_server') ?></th><th><?= $h('state') ?></th><th><?= $h('hc_php_mode') ?></th><th><?= $h('hc_disk_mb') ?></th></tr></thead><tbody>
<?php foreach ($snapshot['websites'] as $site): ?><tr data-resource-row data-search="<?= $escape(strtolower($site['domain'] . ' ' . $site['id'])) ?>"><td><strong><?= $escape($site['domain']) ?></strong><small><?= $escape($site['id']) ?></small></td><td><?= $escape($site['server']) ?></td><td><span class="badge <?= $site['active'] ? 'online' : 'offline' ?>"><?= $h($site['active'] ? 'enabled' : 'disabled') ?></span></td><td><?= $escape($site['php']) ?></td><td><?= $site['quota'] === '-1' ? $h('hc_unlimited') : $escape($site['quota']) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php if (!$snapshot['websites']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php endif ?></section>
<section class="panel"><div class="section-heading"><h2><?= $h('hc_dns_zones') ?></h2></div>
<?php if (!$snapshot['zones']): ?><p class="empty-note"><?= $h('empty_resources') ?></p><?php else: ?><div class="table-wrap"><table><thead><tr><th><?= $h('hc_domain') ?></th><th><?= $h('hc_nameserver') ?></th><th><?= $h('state') ?></th></tr></thead><tbody>
<?php foreach ($snapshot['zones'] as $zone): ?><tr><td><?= $escape($zone['domain']) ?></td><td><?= $escape($zone['nameserver']) ?></td><td><?= $h($zone['active'] ? 'enabled' : 'disabled') ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
<?php endif ?>
