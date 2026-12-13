<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, LanguageManager, View};
$escape = View::escape(...); $t = View::t(...);
$actionLinks = static function (array $row) use ($providerId, $environment, $auth, $escape, $t): void {
    if (!$auth->allows('operate') || ($row['template'] ?? false)) return;
    foreach (['start', 'shutdown', 'reboot', 'delete'] as $action) {
        $arguments = ['view' => 'action', 'action' => $action, 'id' => $row['id']];
        if ($providerId === 'proxmox') $arguments += ['kind' => $row['type'], 'node' => $row['node']];
        else $arguments['environment'] = $environment;
        $running = $row['status'] === 'running';
        $stateBlocked = ($action === 'start' && $running) || (in_array($action, ['shutdown','reboot'], true) && !$running) || ($action === 'delete' && $running);
        if (ActionPolicy::readOnly() || $stateBlocked) {
            ?><button class="secondary <?= $action === 'delete' ? 'danger-text' : '' ?>" disabled title="<?= $t(ActionPolicy::readOnly() ? 'read_only_notice' : 'action_state_unavailable') ?>"><?= $t($action) ?></button><?php
        } else {
            ?><a class="button secondary <?= $action === 'delete' ? 'danger-text' : '' ?>" href="<?= $escape(View::url($providerId, $arguments)) ?>"><?= $t($action) ?></a><?php
        }
    }
};
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $t('workspace') ?> / <?= View::t('module_title', module: $route['language_module']) ?></p><h1><?= View::t('module_title', module: $route['language_module']) ?></h1><p class="muted"><?= View::t('workspace_description', module: $route['language_module']) ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url($providerId, ['refresh' => '1'] + ($environment !== '' ? ['environment' => $environment] : []))) ?>">↻ <?= $t('refresh') ?></a>
<?php if ($auth->allows('operate')): ?><a class="button" href="<?= $escape(View::url($providerId, ['view' => 'create'])) ?>">＋ <?= $t($providerId === 'proxmox' ? 'new_vm' : 'new_container') ?></a><?php endif ?>
</div></div>
<nav class="tabs" aria-label="<?= $t('resources') ?>"><a class="active" href="<?= $escape(View::url($providerId)) ?>"><?= $t('overview') ?></a>
<?php if ($auth->allows('operate')): ?><a href="<?= $escape(View::url($providerId, ['view' => 'create', 'kind' => $providerId === 'proxmox' ? 'lxc' : 'stack'])) ?>"><?= $t($providerId === 'proxmox' ? 'new_lxc' : 'new_stack') ?></a><?php endif ?>
<?php if($providerId==='proxmox'): ?><a href="?route=proxmox&amp;view=community"><?= $t('pve_community') ?></a><a href="?route=proxmox&amp;view=templates"><?= $t('pve_templates') ?></a><?php endif ?>
<?php if ($auth->allows('configure')): ?><a href="<?= $escape(View::url($providerId, ['view' => 'api'])) ?>"><?= $t('api_tools') ?></a><?php endif ?></nav>
<?php foreach ($snapshot['warnings'] ?? [] as $warning): ?><p class="alert"><?= $t($warning) ?></p><?php endforeach ?>
<?php if (!$snapshot['ok']): ?><section class="panel empty-state"><h2><?= $t('unavailable') ?></h2><p><?= $t('provider_error') ?></p></section>
<?php elseif ($detail): ?>
<section class="panel"><div class="section-heading"><div><p class="eyebrow"><?= $t('details') ?></p><h2><?= $escape($detail['name']) ?></h2></div><span class="badge <?= $detail['status'] ?>"><?= $t($detail['status']) ?></span></div>
<dl class="review-list"><dt><?= $t('identifier') ?></dt><dd><code><?= $escape($detail['id']) ?></code></dd>
<?php if ($providerId === 'proxmox'): ?><dt><?= $t('type') ?></dt><dd><?= $t($detail['type'] === 'qemu' ? 'virtual_machine' : 'lxc_container') ?></dd><dt><?= $t('node') ?></dt><dd><?= $escape($detail['node']) ?></dd><dt><?= $t('memory') ?></dt><dd><?= $escape(View::bytes($detail['memory'])) ?> / <?= $escape(View::bytes($detail['memory_total'])) ?></dd><dt><?= $t('disk') ?></dt><dd><?= $escape(View::bytes($detail['disk'])) ?></dd>
<?php else: ?><dt><?= $t('image') ?></dt><dd><?= $escape($detail['image']) ?></dd><dt><?= $t('ports') ?></dt><dd><?= $escape($detail['ports'] ?: '—') ?></dd><?php endif ?></dl>
<div class="form-actions"><?php $actionLinks($detail) ?></div></section>
<?php elseif ($providerId === 'proxmox'): ?>
<div class="metric-grid"><section class="metric-card"><span><?= $t('nodes') ?></span><strong><?= count($snapshot['nodes']) ?></strong></section><section class="metric-card"><span><?= $t('guests') ?></span><strong><?= count($snapshot['guests']) ?></strong></section><section class="metric-card"><span><?= $t('running') ?></span><strong><?= $snapshot['running'] ?></strong></section><section class="metric-card"><span><?= $t('stopped') ?></span><strong><?= count($snapshot['guests']) - $snapshot['running'] ?></strong></section></div>
<div class="node-grid"><?php foreach ($snapshot['nodes'] as $node): $state = ($node['status'] ?? '') === 'online' ? 'online' : 'offline'; ?>
<section class="panel node-card"><div class="section-heading"><h2><a href="<?= $escape(View::url('proxmox',['view'=>'node','node'=>$node['node']??''])) ?>"><?= $escape($node['node'] ?? '') ?></a></h2><span class="badge <?= $state ?>"><?= $t($state) ?></span></div>
<div class="node-metric"><span><?= $t('cpu') ?></span><strong><?= isset($node['cpu']) ? round((float) $node['cpu'] * 100, 1) . '%' : '—' ?></strong></div><progress max="1" value="<?= $escape(min(1, max(0, (float) ($node['cpu'] ?? 0)))) ?>"></progress>
<div class="node-metric"><span><?= $t('memory') ?></span><strong><?= $escape(View::bytes(isset($node['mem']) ? (int) $node['mem'] : null)) ?> / <?= $escape(View::bytes(isset($node['maxmem']) ? (int) $node['maxmem'] : null)) ?></strong></div>
</section><?php endforeach ?></div>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('guests') ?></h2><span class="muted"><?= $t('live_data') ?></span></div>
<?php if($auth->allows('operate')): require __DIR__.'/proxmox/bulk-controls.php'; endif ?>
<div class="table-toolbar"><label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="guest-table" placeholder="<?= $t('search_placeholder') ?>"></label><div class="filter-group" data-resource-filters="guest-table"><button type="button" class="selected" data-kind=""><?= $t('all') ?></button><button type="button" data-kind="qemu"><?= $t('virtual_machines') ?></button><button type="button" data-kind="lxc"><?= $t('lxc_containers') ?></button></div></div>
<div class="table-wrap"><table id="guest-table"><thead><tr><th><?= $t('name') ?></th><th><?= $t('node') ?></th><th><?= $t('state') ?></th><th><?= $t('cpu') ?></th><th><?= $t('memory') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($snapshot['guests'] as $row): ?>
<tr data-resource-row data-kind="<?= $row['type'] ?>" data-search="<?= $escape(strtolower($row['name'] . ' ' . $row['id'] . ' ' . $row['node'])) ?>"><td><?php if ($providerId==='proxmox' && $auth->allows('operate') && empty($row['template'])): ?><input type="checkbox" data-bulk-choice aria-label="<?= View::t('pve_bulk_select_guest',['id'=>$row['id']],'proxmox') ?>" value="<?= $escape(json_encode(['id'=>$row['id'],'node'=>$row['node'],'kind'=>$row['type']],JSON_THROW_ON_ERROR)) ?>"><?php endif ?><strong><?= $escape($row['name']) ?></strong><small><?= $escape($row['id']) ?> · <?= $t($row['type'] === 'qemu' ? 'virtual_machine' : 'lxc_container') ?></small></td><td><?= $escape($row['node']) ?></td><td><span class="badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></td><td><?= $row['cpu'] === null ? '—' : round($row['cpu'] * 100, 1) . '%' ?></td><td><?= $escape(View::bytes($row['memory'])) ?><small><?= $escape(View::bytes($row['memory_total'])) ?></small></td><td><a class="table-link" href="<?= $escape(View::url('proxmox', ['view' => 'detail', 'id' => $row['id'], 'node' => $row['node'], 'kind' => $row['type']])) ?>"><?= $t('details') ?> →</a><?php if(($row['template']??false)&&$auth->allows('operate')): ?> <a class="text-link" data-management-modal href="<?= $escape(View::url('proxmox',['view'=>'manage','operation'=>'clone','id'=>$row['id'],'node'=>$row['node'],'kind'=>$row['type']])) ?>"><?= $t('pve_action_clone') ?></a><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$snapshot['guests']): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php else: ?>
<div class="metric-grid"><section class="metric-card"><span><?= $t('environments') ?></span><strong><?= count($snapshot['environments']) ?></strong></section><section class="metric-card"><span><?= $t('containers') ?></span><strong><?= $snapshot['running'] === null ? '—' : $snapshot['running'] + $snapshot['stopped'] ?></strong></section><section class="metric-card"><span><?= $t('running') ?></span><strong><?= $snapshot['running'] ?? '—' ?></strong></section><section class="metric-card"><span><?= $t('stopped') ?></span><strong><?= $snapshot['stopped'] ?? '—' ?></strong></section></div>
<div class="environment-grid"><?php foreach ($snapshot['environments'] as $row): ?>
<a class="panel environment-card <?= $environment === $row['id'] ? 'selected' : '' ?>" href="<?= $escape(View::url('portainer', ['environment' => $row['id']])) ?>"><div class="section-heading"><h2><?= $escape($row['name']) ?></h2><span class="badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></div><div class="environment-meta"><span><?= $t('containers') ?></span><strong><?= $row['running'] === null ? '—' : $row['running'] + ($row['stopped'] ?? 0) ?></strong></div></a>
<?php endforeach ?></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('containers') ?></h2><?php if ($environment !== '' && $auth->allows('operate')): ?><a class="text-link" href="<?= $escape(View::url('portainer', ['view' => 'create', 'kind' => 'container', 'target' => $environment])) ?>">＋ <?= $t('new_container') ?></a><?php endif ?></div>
<label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="container-table" placeholder="<?= $t('search_placeholder') ?>"></label>
<div class="table-wrap"><table id="container-table"><thead><tr><th><?= $t('name') ?></th><th><?= $t('image') ?></th><th><?= $t('state') ?></th><th><?= $t('ports') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($containers as $row): ?><tr data-resource-row data-search="<?= $escape(strtolower($row['name'] . ' ' . $row['image'])) ?>"><td><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 12)) ?></small></td><td class="breakable"><?= $escape($row['image']) ?></td><td><span class="badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></td><td><?= $escape($row['ports'] ?: '—') ?></td><td><a class="table-link" href="<?= $escape(View::url('portainer', ['view' => 'detail', 'environment' => $environment, 'id' => $row['id']])) ?>"><?= $t('details') ?> →</a></td></tr><?php endforeach ?>
</tbody></table></div><?php if (!$containers): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<section class="panel"><div class="section-heading"><h2><?= $t('stacks') ?></h2><?php if ($environment !== '' && $auth->allows('operate')): ?><a class="text-link" href="<?= $escape(View::url('portainer', ['view' => 'create', 'kind' => 'stack', 'target' => $environment])) ?>">＋ <?= $t('new_stack') ?></a><?php endif ?></div>
<?php if (!$stacks): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php else: ?><div class="stack-list"><?php foreach ($stacks as $stack): ?><div><strong><?= $escape($stack['Name'] ?? '') ?></strong><span class="badge"><?= $t((int) ($stack['Status'] ?? 0) === 1 ? 'running' : 'stopped') ?></span></div><?php endforeach ?></div><?php endif ?></section>
<?php endif ?>
