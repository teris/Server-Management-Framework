<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, InstanceContext, LanguageManager, View};
$escape = View::escape(...); $t = View::t(...);
$instanceContext = $route['instance_context'] ?? $instanceContext ?? ['instance' => 'default', 'display_name' => '', 'options' => []];
$instanceBase = ['instance' => $instanceContext['instance'] ?? 'default'];
$actionLinks = static function (array $row) use ($providerId, $environment, $auth, $escape, $t, $instanceBase): void {
    if (!$auth->allows('operate') || ($row['template'] ?? false)) return;
    $actions = ['start', 'shutdown', 'reboot', 'delete'];
    if ($providerId === 'docker') {
        $actions = ['start', 'shutdown', 'reboot', 'pause', 'unpause', 'delete'];
    }
    foreach ($actions as $action) {
        $arguments = $instanceBase + ['view' => 'action', 'action' => $action, 'id' => $row['id']];
        if ($providerId === 'proxmox') $arguments += ['kind' => $row['type'], 'node' => $row['node']];
        elseif ($providerId === 'portainer') $arguments['environment'] = $environment;
        $running = $row['status'] === 'running';
        $paused = $row['status'] === 'paused';
        $stateBlocked = ($action === 'start' && ($running || $paused))
            || (in_array($action, ['shutdown','reboot'], true) && !$running && !$paused)
            || ($action === 'delete' && ($running || $paused))
            || ($action === 'pause' && !$running)
            || ($action === 'unpause' && !$paused);
        if (ActionPolicy::readOnly() || $stateBlocked) {
            ?><button class="secondary <?= $action === 'delete' ? 'danger-text' : '' ?>" disabled title="<?= $t(ActionPolicy::readOnly() ? 'read_only_notice' : 'action_state_unavailable') ?>"><?= $t($action) ?></button><?php
        } else {
            ?><a class="button secondary <?= $action === 'delete' ? 'danger-text' : '' ?>" href="<?= $escape(View::url($providerId, $arguments)) ?>"><?= $t($action) ?></a><?php
        }
    }
};
$envQuery = $instanceBase + ($environment !== '' ? ['environment' => $environment] : []);
?>
<div class="page-heading detail-header">
<div><p class="eyebrow"><?= $t('workspace') ?> / <?= View::t('module_title', module: $route['language_module']) ?></p><h1><?= View::t('module_title', module: $route['language_module']) ?></h1><p class="muted"><?= View::t('workspace_description', module: $route['language_module']) ?></p>
<?= InstanceContext::switcherHtml($providerId, $instanceContext) ?>
</div>
<div class="heading-actions list-toolbar"><a class="button secondary" href="<?= $escape(View::url($providerId, ['refresh' => '1'] + $envQuery)) ?>">↻ <?= $t('refresh') ?></a>
<?php if ($auth->allows('operate') && $providerId === 'proxmox'): ?><a class="button" href="<?= $escape(View::url($providerId, $instanceBase + ['view' => 'create'])) ?>">＋ <?= $t('new_guest') ?></a>
<?php elseif ($auth->allows('operate') && $providerId === 'portainer' && $environment !== ''): ?><a class="button" href="<?= $escape(View::url($providerId, $instanceBase + ['view' => 'create', 'kind' => 'container', 'target' => $environment])) ?>">＋ <?= $t('new_container') ?></a><?php endif ?>
</div></div>
<?php
$resourceTab = in_array($providerId, ['docker', 'portainer'], true)
    ? (in_array($view ?? '', ['images', 'volumes', 'networks'], true) ? (string) $view : 'overview')
    : '';
$dockerTab = $resourceTab;
$crossLinkPeer = $crossLinkPeer ?? null;
?>
<nav class="tabs" aria-label="<?= $t('resources') ?>">
<?php if (in_array($providerId, ['docker', 'portainer'], true)): ?>
<a class="<?= $resourceTab === 'overview' && !($detail ?? null) ? 'active' : '' ?>" href="<?= $escape(View::url($providerId, $envQuery)) ?>"><?= $t('containers') ?></a>
<a class="<?= $resourceTab === 'images' ? 'active' : '' ?>" href="<?= $escape(View::url($providerId, $envQuery + ['view' => 'images'])) ?>"><?= $t('images') ?></a>
<a class="<?= $resourceTab === 'volumes' ? 'active' : '' ?>" href="<?= $escape(View::url($providerId, $envQuery + ['view' => 'volumes'])) ?>"><?= $t('volumes') ?></a>
<a class="<?= $resourceTab === 'networks' ? 'active' : '' ?>" href="<?= $escape(View::url($providerId, $envQuery + ['view' => 'networks'])) ?>"><?= $t('networks') ?></a>
<?php else: ?>
<a class="active" href="<?= $escape(View::url($providerId, $envQuery)) ?>"><?= $t('overview') ?></a>
<?php endif ?>
<?php if ($auth->allows('operate') && $providerId === 'proxmox'): ?><a href="<?= $escape(View::url($providerId, $instanceBase + ['view' => 'create', 'kind' => 'lxc'])) ?>"><?= $t('new_lxc') ?></a><?php endif ?>
<?php if ($auth->allows('operate') && $providerId === 'portainer' && $environment !== ''): ?><a href="<?= $escape(View::url($providerId, $instanceBase + ['view' => 'create', 'kind' => 'stack', 'target' => $environment])) ?>"><?= $t('new_stack') ?></a><?php endif ?>
<?php if($providerId==='proxmox'): ?><a href="<?= $escape(View::url('proxmox', $instanceBase + ['view' => 'community'])) ?>"><?= $t('pve_community') ?></a><a href="<?= $escape(View::url('proxmox', $instanceBase + ['view' => 'templates'])) ?>"><?= $t('pve_templates') ?></a><?php endif ?>
<?php if ($auth->allows('configure')): ?><a href="<?= $escape(View::url($providerId, $instanceBase + ['view' => 'api'])) ?>"><?= $t('api_tools') ?></a><?php endif ?></nav>
<?php if (is_string($crossLinkPeer) && $crossLinkPeer !== ''): ?>
<p class="muted cross-link-peer"><?= $t('container_cross_link_help') ?>
<a class="text-link" href="<?= $escape(View::url($crossLinkPeer, $crossLinkPeer === 'portainer' && $environment !== '' ? ['environment' => $environment] : [])) ?>"><?= $t('container_cross_link_' . $crossLinkPeer) ?> →</a>
</p>
<?php endif ?>
<?php foreach ($snapshot['warnings'] ?? [] as $warning): ?><p class="alert"><?= $t($warning) ?></p><?php endforeach ?>
<?php if (!$snapshot['ok']): ?><section class="panel empty-state"><h2><?= $t('unavailable') ?></h2><p><?= $t('provider_error') ?></p></section>
<?php elseif ($detail): ?>
<section class="panel"><div class="section-heading detail-header"><div><p class="eyebrow"><?= $t('details') ?></p><h2><?= $escape($detail['name']) ?></h2></div><span class="badge status-badge <?= $detail['status'] ?>"><?= $t($detail['status']) ?></span></div>
<dl class="review-list"><dt><?= $t('identifier') ?></dt><dd><code><?= $escape($detail['id']) ?></code></dd>
<?php if ($providerId === 'proxmox'): ?><dt><?= $t('type') ?></dt><dd><?= $t($detail['type'] === 'qemu' ? 'virtual_machine' : 'lxc_container') ?></dd><dt><?= $t('node') ?></dt><dd><?= $escape($detail['node']) ?></dd><dt><?= $t('memory') ?></dt><dd><?= $escape(View::bytes($detail['memory'])) ?> / <?= $escape(View::bytes($detail['memory_total'])) ?></dd><dt><?= $t('disk') ?></dt><dd><?= $escape(View::bytes($detail['disk'])) ?></dd>
<?php else: ?><dt><?= $t('image') ?></dt><dd><?= $escape($detail['image']) ?></dd><dt><?= $t('ports') ?></dt><dd><?= $escape($detail['ports'] ?: '—') ?></dd><?php if ($providerId === 'portainer' && $environment !== ''): ?><dt><?= $t('environment') ?></dt><dd><?= $escape($environment) ?></dd><?php endif ?><?php endif ?></dl>
<div class="form-actions"><?php $actionLinks($detail) ?></div></section>
<?php if (in_array($providerId, ['docker', 'portainer'], true)): ?>
<section class="panel"><div class="section-heading"><h2><?= $t('container_logs') ?></h2><span class="muted"><?= $t('container_logs_tail') ?></span></div>
<?php if ($logs === null || $logs === ''): ?><p class="empty-note"><?= $t('container_logs_empty') ?></p>
<?php else: ?><pre class="terminal-output" tabindex="0"><?= $escape($logs) ?></pre><?php endif ?></section>
<?php endif ?>
<?php elseif ($providerId === 'proxmox'): ?>
<div class="metric-grid"><section class="metric-card"><span><?= $t('nodes') ?></span><strong><?= count($snapshot['nodes']) ?></strong></section><section class="metric-card"><span><?= $t('guests') ?></span><strong><?= count($snapshot['guests']) ?></strong></section><section class="metric-card"><span><?= $t('running') ?></span><strong><?= $snapshot['running'] ?></strong></section><section class="metric-card"><span><?= $t('stopped') ?></span><strong><?= count($snapshot['guests']) - $snapshot['running'] ?></strong></section></div>
<div class="node-grid"><?php foreach ($snapshot['nodes'] as $node): $state = ($node['status'] ?? '') === 'online' ? 'online' : 'offline'; ?>
<section class="panel node-card"><div class="section-heading detail-header"><h2><a href="<?= $escape(View::url('proxmox',['view'=>'node','node'=>$node['node']??''])) ?>"><?= $escape($node['node'] ?? '') ?></a></h2><span class="badge status-badge <?= $state ?>"><?= $t($state) ?></span></div>
<div class="node-metric"><span><?= $t('cpu') ?></span><strong><?= isset($node['cpu']) ? round((float) $node['cpu'] * 100, 1) . '%' : '—' ?></strong></div><progress max="1" value="<?= $escape(min(1, max(0, (float) ($node['cpu'] ?? 0)))) ?>"></progress>
<div class="node-metric"><span><?= $t('memory') ?></span><strong><?= $escape(View::bytes(isset($node['mem']) ? (int) $node['mem'] : null)) ?> / <?= $escape(View::bytes(isset($node['maxmem']) ? (int) $node['maxmem'] : null)) ?></strong></div>
</section><?php endforeach ?></div>
<section class="panel overview-guests"><div class="section-heading"><h2><?= $t('guests') ?></h2><span class="muted"><?= $t('live_data') ?></span></div>
<?php if($auth->allows('operate')): require __DIR__.'/proxmox/bulk-controls.php'; endif ?>
<div class="table-toolbar list-toolbar guest-toolbar"><label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="guest-table" placeholder="<?= $t('search_placeholder') ?>"></label><div class="filter-group" data-resource-filters="guest-table"><button type="button" class="selected" data-kind=""><?= $t('all') ?></button><button type="button" data-kind="qemu"><?= $t('virtual_machines') ?></button><button type="button" data-kind="lxc"><?= $t('lxc_containers') ?></button></div></div>
<div id="guest-table" class="guest-grid" role="list">
<?php foreach ($snapshot['guests'] as $row):
    $cpu = isset($row['cpu']) && is_numeric($row['cpu']) ? max(0, min(1, (float)$row['cpu'])) : null;
    $memUsed = isset($row['memory']) && is_numeric($row['memory']) ? max(0, (float)$row['memory']) : null;
    $memTotal = isset($row['memory_total']) && is_numeric($row['memory_total']) && (float)$row['memory_total'] > 0 ? (float)$row['memory_total'] : null;
    $memRatio = $memUsed !== null && $memTotal !== null ? max(0, min(1, $memUsed / $memTotal)) : null;
    $state = (string)($row['status'] ?? '');
    $detailUrl = View::url('proxmox', ['view' => 'detail', 'id' => $row['id'], 'node' => $row['node'], 'kind' => $row['type']]);
?>
<article class="guest-card" role="listitem" data-resource-row data-kind="<?= $escape($row['type']) ?>" data-search="<?= $escape(strtolower($row['name'] . ' ' . $row['id'] . ' ' . $row['node'])) ?>" data-status="<?= $escape($state) ?>">
<div class="guest-card-heading">
<div class="guest-card-title"><?php if ($auth->allows('operate') && empty($row['template'])): ?><input type="checkbox" data-bulk-choice aria-label="<?= View::t('pve_bulk_select_guest',['id'=>$row['id']],'proxmox') ?>" value="<?= $escape(json_encode(['id'=>$row['id'],'node'=>$row['node'],'kind'=>$row['type']],JSON_THROW_ON_ERROR)) ?>"><?php endif ?>
<div><strong><a href="<?= $escape($detailUrl) ?>"><?= $escape($row['name']) ?></a></strong>
<small><?= $escape($row['id']) ?> · <?= $t($row['type'] === 'qemu' ? 'virtual_machine' : 'lxc_container') ?> · <?= $escape($row['node']) ?></small></div></div>
<span class="badge status-badge <?= $escape($state) ?>"><?= $t($state !== '' ? $state : 'unavailable') ?></span>
</div>
<div class="guest-card-metrics" aria-label="<?= $escape($t('cpu') . ' / ' . $t('memory')) ?>">
<div><small><?= $t('cpu') ?></small><strong><?= $cpu === null ? '—' : round($cpu * 100, 1) . '%' ?></strong>
<progress max="1" value="<?= $escape($cpu === null ? 0 : $cpu) ?>"<?= $cpu === null ? ' data-empty="1"' : '' ?>></progress></div>
<div><small><?= $t('memory') ?></small><strong><?= $escape(View::bytes($memUsed === null ? null : (int)$memUsed)) ?> / <?= $escape(View::bytes($memTotal === null ? null : (int)$memTotal)) ?></strong>
<progress max="1" value="<?= $escape($memRatio === null ? 0 : $memRatio) ?>"<?= $memRatio === null ? ' data-empty="1"' : '' ?>></progress></div>
</div>
<div class="guest-card-actions list-toolbar"><a class="table-link" href="<?= $escape($detailUrl) ?>"><?= $t('details') ?> →</a><?php if(($row['template']??false)&&$auth->allows('operate')): ?> <a class="text-link" data-management-modal href="<?= $escape(View::url('proxmox',['view'=>'manage','operation'=>'clone','id'=>$row['id'],'node'=>$row['node'],'kind'=>$row['type']])) ?>"><?= $t('pve_action_clone') ?></a><?php endif ?></div>
</article>
<?php endforeach ?>
</div>
<?php if (!$snapshot['guests']): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php elseif ($providerId === 'docker'): ?>
<?php
$dockerImages = $dockerImages ?? [];
$dockerVolumes = $dockerVolumes ?? [];
$dockerNetworks = $dockerNetworks ?? [];
$dockerTab = in_array($view ?? '', ['images', 'volumes', 'networks'], true) ? (string) $view : 'overview';
?>
<div class="metric-grid">
<section class="metric-card"><span><?= $t('containers') ?></span><strong><?= count($containers) ?></strong></section>
<section class="metric-card"><span><?= $t('running') ?></span><strong><?= $snapshot['running'] ?? 0 ?></strong></section>
<section class="metric-card"><span><?= $t('paused') ?></span><strong><?= $snapshot['paused'] ?? 0 ?></strong></section>
<section class="metric-card"><span><?= $t('images') ?></span><strong><?= (int) ($snapshot['image_count'] ?? count($dockerImages)) ?></strong></section>
<section class="metric-card"><span><?= $t('volumes') ?></span><strong><?= (int) ($snapshot['volume_count'] ?? count($dockerVolumes)) ?></strong></section>
<section class="metric-card"><span><?= $t('networks') ?></span><strong><?= (int) ($snapshot['network_count'] ?? count($dockerNetworks)) ?></strong></section>
</div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($dockerTab === 'images'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('images') ?></h2>
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly()): ?>
<a class="button" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'pull_image'])) ?>"><?= $t('pull_image_action') ?></a>
<?php endif ?></div>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_image_tags') ?></th><th><?= $t('size') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($dockerImages as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 19)) ?></small></td>
<td class="breakable" data-label="<?= $escape($t('docker_image_tags')) ?>"><?= $escape($row['tags']) ?></td>
<td data-label="<?= $escape($t('size')) ?>"><?= $escape(View::bytes($row['size'])) ?></td>
<td data-label="<?= $escape($t('actions')) ?>">
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly()): ?>
<a class="text-link danger-text" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'delete_image', 'id' => $row['id']])) ?>"><?= $t('delete') ?></a>
<?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerImages): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php elseif ($dockerTab === 'volumes'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('volumes') ?></h2>
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly()): ?>
<a class="button" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'create_volume'])) ?>"><?= $t('create_volume') ?></a>
<?php endif ?></div>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_driver') ?></th><th><?= $t('docker_mountpoint') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($dockerVolumes as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong></td>
<td data-label="<?= $escape($t('docker_driver')) ?>"><?= $escape($row['driver']) ?></td>
<td class="breakable" data-label="<?= $escape($t('docker_mountpoint')) ?>"><?= $escape($row['mountpoint'] ?: '—') ?></td>
<td data-label="<?= $escape($t('actions')) ?>">
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly()): ?>
<a class="text-link danger-text" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'delete_volume', 'id' => $row['id']])) ?>"><?= $t('delete') ?></a>
<?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerVolumes): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php elseif ($dockerTab === 'networks'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('networks') ?></h2>
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly()): ?>
<a class="button" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'create_network'])) ?>"><?= $t('create_network') ?></a>
<?php endif ?></div>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_driver') ?></th><th><?= $t('docker_scope') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($dockerNetworks as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 12)) ?></small></td>
<td data-label="<?= $escape($t('docker_driver')) ?>"><?= $escape($row['driver']) ?></td>
<td data-label="<?= $escape($t('docker_scope')) ?>"><?= $escape($row['scope'] ?: '—') ?></td>
<td data-label="<?= $escape($t('actions')) ?>">
<?php if ($auth->allows('operate') && !ActionPolicy::readOnly() && !in_array($row['name'], ['bridge', 'host', 'none'], true)): ?>
<a class="text-link danger-text" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'asset', 'action' => 'delete_network', 'id' => $row['id']])) ?>"><?= $t('delete') ?></a>
<?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerNetworks): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php else: ?>
<section class="panel resource-panel"><div class="section-heading detail-header list-toolbar"><h2><?= $t('containers') ?></h2>
<label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="container-table" placeholder="<?= $t('search_placeholder') ?>"></label></div>
<div class="table-wrap"><table id="container-table" class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('image') ?></th><th><?= $t('state') ?></th><th><?= $t('ports') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($containers as $row): ?><tr data-resource-row data-search="<?= $escape(strtolower($row['name'] . ' ' . $row['image'])) ?>"><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 12)) ?></small></td><td class="breakable" data-label="<?= $escape($t('image')) ?>"><?= $escape($row['image']) ?></td><td data-label="<?= $escape($t('state')) ?>"><span class="badge status-badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></td><td data-label="<?= $escape($t('ports')) ?>"><?= $escape($row['ports'] ?: '—') ?></td><td data-label="<?= $escape($t('details')) ?>" class="actions-cell"><a class="table-link" href="<?= $escape(View::url('docker', $instanceBase + ['view' => 'detail', 'id' => $row['id']])) ?>"><?= $t('details') ?> →</a></td></tr><?php endforeach ?>
</tbody></table></div><?php if (!$containers): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php endif ?>
<?php else: ?>
<?php
$dockerImages = $dockerImages ?? [];
$dockerVolumes = $dockerVolumes ?? [];
$dockerNetworks = $dockerNetworks ?? [];
$portainerTab = in_array($view ?? '', ['images', 'volumes', 'networks'], true) ? (string) $view : 'overview';
?>
<div class="metric-grid"><section class="metric-card"><span><?= $t('environments') ?></span><strong><?= count($snapshot['environments']) ?></strong></section><section class="metric-card"><span><?= $t('containers') ?></span><strong><?= $snapshot['running'] === null ? '—' : $snapshot['running'] + $snapshot['stopped'] ?></strong></section><section class="metric-card"><span><?= $t('running') ?></span><strong><?= $snapshot['running'] ?? '—' ?></strong></section><section class="metric-card"><span><?= $t('images') ?></span><strong><?= (int) ($snapshot['image_count'] ?? count($dockerImages)) ?></strong></section><section class="metric-card"><span><?= $t('volumes') ?></span><strong><?= (int) ($snapshot['volume_count'] ?? count($dockerVolumes)) ?></strong></section><section class="metric-card"><span><?= $t('networks') ?></span><strong><?= (int) ($snapshot['network_count'] ?? count($dockerNetworks)) ?></strong></section></div>
<div class="environment-grid" role="navigation" aria-label="<?= $t('environment_switcher') ?>"><?php foreach ($snapshot['environments'] as $row): ?>
<a class="panel environment-card <?= $environment === $row['id'] ? 'selected' : '' ?>" href="<?= $escape(View::url('portainer', array_filter($envQuery + ['environment' => $row['id'], 'view' => $portainerTab === 'overview' ? '' : $portainerTab], static fn ($v) => $v !== '' && $v !== null))) ?>"><div class="section-heading detail-header"><h2><?= $escape($row['name']) ?></h2><span class="badge status-badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></div><div class="environment-meta"><span><?= $t('containers') ?></span><strong><?= $row['running'] === null ? '—' : $row['running'] + ($row['stopped'] ?? 0) ?></strong></div></a>
<?php endforeach ?></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if ($portainerTab === 'images'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('images') ?></h2></div>
<p class="muted"><?= $t('portainer_assets_read_help') ?></p>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_image_tags') ?></th><th><?= $t('size') ?></th></tr></thead><tbody>
<?php foreach ($dockerImages as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 19)) ?></small></td>
<td class="breakable" data-label="<?= $escape($t('docker_image_tags')) ?>"><?= $escape($row['tags']) ?></td>
<td data-label="<?= $escape($t('size')) ?>"><?= $escape(View::bytes($row['size'])) ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerImages): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php elseif ($portainerTab === 'volumes'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('volumes') ?></h2></div>
<p class="muted"><?= $t('portainer_assets_read_help') ?></p>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_driver') ?></th><th><?= $t('docker_mountpoint') ?></th></tr></thead><tbody>
<?php foreach ($dockerVolumes as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong></td>
<td data-label="<?= $escape($t('docker_driver')) ?>"><?= $escape($row['driver']) ?></td>
<td class="breakable" data-label="<?= $escape($t('docker_mountpoint')) ?>"><?= $escape($row['mountpoint'] ?: '—') ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerVolumes): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php elseif ($portainerTab === 'networks'): ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('networks') ?></h2></div>
<p class="muted"><?= $t('portainer_assets_read_help') ?></p>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('docker_driver') ?></th><th><?= $t('docker_scope') ?></th></tr></thead><tbody>
<?php foreach ($dockerNetworks as $row): ?>
<tr><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 12)) ?></small></td>
<td data-label="<?= $escape($t('docker_driver')) ?>"><?= $escape($row['driver']) ?></td>
<td data-label="<?= $escape($t('docker_scope')) ?>"><?= $escape($row['scope'] ?: '—') ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$dockerNetworks): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<?php else: ?>
<section class="panel resource-panel"><div class="section-heading detail-header list-toolbar"><h2><?= $t('containers') ?></h2>
<label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="container-table" placeholder="<?= $t('search_placeholder') ?>"></label>
<?php if ($environment !== '' && $auth->allows('operate')): ?><a class="text-link" href="<?= $escape(View::url('portainer', ['view' => 'create', 'kind' => 'container', 'target' => $environment])) ?>">＋ <?= $t('new_container') ?></a><?php endif ?></div>
<div class="table-wrap"><table id="container-table" class="table-mobile-cards"><thead><tr><th><?= $t('name') ?></th><th><?= $t('image') ?></th><th><?= $t('state') ?></th><th><?= $t('ports') ?></th><th><span class="sr-only"><?= $t('actions') ?></span></th></tr></thead><tbody>
<?php foreach ($containers as $row): ?><tr data-resource-row data-search="<?= $escape(strtolower($row['name'] . ' ' . $row['image'])) ?>"><td data-label="<?= $escape($t('name')) ?>"><strong><?= $escape($row['name']) ?></strong><small><?= $escape(substr($row['id'], 0, 12)) ?></small></td><td class="breakable" data-label="<?= $escape($t('image')) ?>"><?= $escape($row['image']) ?></td><td data-label="<?= $escape($t('state')) ?>"><span class="badge status-badge <?= $row['status'] ?>"><?= $t($row['status']) ?></span></td><td data-label="<?= $escape($t('ports')) ?>"><?= $escape($row['ports'] ?: '—') ?></td><td data-label="<?= $escape($t('details')) ?>" class="actions-cell"><a class="table-link" href="<?= $escape(View::url('portainer', ['view' => 'detail', 'environment' => $environment, 'id' => $row['id']])) ?>"><?= $t('details') ?> →</a><?php if (is_string($crossLinkPeer) && $crossLinkPeer === 'docker'): ?> · <a class="text-link" href="<?= $escape(View::url('docker', ['view' => 'detail', 'id' => $row['id']])) ?>"><?= $t('container_cross_link_docker') ?></a><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div><?php if (!$containers): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php endif ?></section>
<section class="panel"><div class="section-heading"><h2><?= $t('stacks') ?></h2><?php if ($environment !== '' && $auth->allows('operate')): ?><a class="text-link" href="<?= $escape(View::url('portainer', ['view' => 'create', 'kind' => 'stack', 'target' => $environment])) ?>">＋ <?= $t('new_stack') ?></a><?php endif ?></div>
<p class="muted"><?= $t('stack_wizard_hint') ?></p>
<?php if (!$stacks): ?><p class="empty-note"><?= $t('empty_resources') ?></p><?php else: ?><div class="stack-list"><?php foreach ($stacks as $stack): ?><div><strong><?= $escape($stack['Name'] ?? '') ?></strong><span class="badge"><?= $t((int) ($stack['Status'] ?? 0) === 1 ? 'running' : 'stopped') ?></span></div><?php endforeach ?></div><?php endif ?></section>
<?php endif ?>
<?php endif ?>
