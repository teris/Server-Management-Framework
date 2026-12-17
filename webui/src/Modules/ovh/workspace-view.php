<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, InstanceContext, View};
$escape = View::escape(...);
$t = static fn (string $key): string => View::t($key, module: 'ovh');
$core = View::t(...);
$canWrite = $auth->allows('operate') && !ActionPolicy::readOnly();
$tabs = ['overview' => 'ovh_tab_overview', 'vps' => 'ovh_tab_vps', 'dedicated' => 'ovh_tab_dedicated', 'domains' => 'ovh_tab_domains', 'ips' => 'ovh_tab_ips'];
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p><h1><?= $t('module_title') ?></h1><p class="muted"><?= $t('workspace_description') ?></p>
<?= InstanceContext::switcherHtml('ovh', $instanceContext ?? ($route['instance_context'] ?? ['instance' => 'default', 'display_name' => '', 'options' => []])) ?>
</div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => $view, 'refresh' => '1', 'instance' => ($instanceContext['instance'] ?? ($route['instance_context']['instance'] ?? 'default'))] + array_filter(['service' => $service, 'zone' => $zone, 'ip' => $ip]))) ?>">↻ <?= $core('refresh') ?></a>
<?php if ($auth->allows('configure')): ?><a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'api'])) ?>"><?= $core('api_tools') ?></a><?php endif ?>
</div></div>
<nav class="tabs" aria-label="<?= $core('resources') ?>">
<?php $ovhInstance = ['instance' => ($instanceContext['instance'] ?? ($route['instance_context']['instance'] ?? 'default'))]; ?>
<?php foreach ($tabs as $id => $label): ?><a class="<?= $view === $id ? 'active' : '' ?>" href="<?= $escape(View::url('ovh', $ovhInstance + ['view' => $id])) ?>"><?= $t($label) ?></a><?php endforeach ?>
<?php if ($auth->allows('configure')): ?><a href="<?= $escape(View::url('ovh', $ovhInstance + ['view' => 'api'])) ?>"><?= $core('api_tools') ?></a><?php endif ?>
</nav>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape(is_string($error) ? ($error === 'provider_error' ? $core('provider_error') : $error) : $error) ?></p><?php endif ?>
<?php if (!$snapshot['ok']): ?><section class="panel empty-state"><h2><?= $core('unavailable') ?></h2><p><?= $core('provider_error') ?></p></section>
<?php elseif ($view === 'overview'): ?>
<div class="metric-grid">
<?php foreach (['vps' => 'ovh_tab_vps', 'dedicated' => 'ovh_tab_dedicated', 'domains' => 'ovh_tab_domains', 'zones' => 'ovh_zones', 'ips' => 'ovh_tab_ips'] as $key => $label): ?>
<section class="metric-card"><span><?= $t($label) ?></span><strong><?= (int) ($snapshot['counts'][$key] ?? 0) ?></strong><a class="text-link" href="<?= $escape(View::url('ovh', ['view' => $key === 'zones' ? 'domains' : $key])) ?>"><?= $core('view_all') ?> →</a></section>
<?php endforeach ?>
</div>
<section class="panel"><h2><?= $t('ovh_quick_actions') ?></h2><div class="form-actions">
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'vps'])) ?>"><?= $t('ovh_tab_vps') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'dedicated'])) ?>"><?= $t('ovh_tab_dedicated') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'domains'])) ?>"><?= $t('ovh_tab_domains') ?></a>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'ips'])) ?>"><?= $t('ovh_tab_ips') ?></a>
</div>
<p class="muted"><?= $t('ovh_order_services_hint') ?></p>
</section>
<?php elseif ($view === 'vps'): ?>
<?php if ($detail): ?>
<section class="panel"><div class="section-heading"><h2><?= $escape($detail['name']) ?></h2><span class="badge"><?= $escape($detail['state'] ?: '—') ?></span></div>
<dl class="review-list">
<dt><?= $core('identifier') ?></dt><dd><code><?= $escape($detail['id']) ?></code></dd>
<?php if ($detail['model'] !== ''): ?><dt><?= $t('ovh_model') ?></dt><dd><?= $escape($detail['model']) ?></dd><?php endif ?>
<?php if ($detail['zone'] !== ''): ?><dt><?= $t('ovh_zone_location') ?></dt><dd><?= $escape($detail['zone']) ?></dd><?php endif ?>
<?php if ($detail['os'] !== ''): ?><dt><?= $t('ovh_os') ?></dt><dd><?= $escape($detail['os']) ?></dd><?php endif ?>
<?php if ($detail['memory'] !== null): ?><dt><?= $t('ovh_memory') ?></dt><dd><?= (int) $detail['memory'] ?> MB</dd><?php endif ?>
<?php if ($detail['vcore'] !== null): ?><dt><?= $t('ovh_vcores') ?></dt><dd><?= (int) $detail['vcore'] ?></dd><?php endif ?>
<?php if ($detail['ips'] !== []): ?><dt><?= $t('ovh_ip_addresses') ?></dt><dd><?php foreach ($detail['ips'] as $addr): ?><code><?= $escape($addr) ?></code> <?php endforeach ?></dd><?php elseif ($detail['ip'] !== ''): ?><dt><?= $t('ovh_ip_address') ?></dt><dd><code><?= $escape($detail['ip']) ?></code></dd><?php endif ?>
</dl>
<div class="form-actions"><?php if ($canWrite): ?><a class="button danger" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'reboot_vps', 'service' => $detail['id']])) ?>"><?= $t('ovh_action_reboot_vps') ?></a><?php else: ?><button class="secondary" disabled title="<?= $core(ActionPolicy::readOnly() ? 'read_only_notice' : 'action_forbidden') ?>"><?= $t('ovh_action_reboot_vps') ?></button><?php endif ?>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'vps'])) ?>"><?= $core('back') ?></a></div>
<p class="muted"><?= $t('ovh_rescue_docs_hint') ?></p>
</section>
<?php else: ?>
<section class="panel"><div class="section-heading"><h2><?= $t('ovh_tab_vps') ?></h2></div>
<p class="muted"><?= $t('ovh_order_services_hint') ?></p>
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr><th><?= $core('name') ?></th><th><?= $core('state') ?></th><th><?= $t('ovh_ip_address') ?></th><th><?= $t('ovh_model') ?></th><th><?= $core('identifier') ?></th><th></th></tr></thead><tbody>
<?php foreach (($catalog['vps'] ?? []) as $row): ?><tr>
<td data-label="<?= $escape($core('name')) ?>"><strong><?= $escape($row['name'] !== '' ? $row['name'] : $row['id']) ?></strong></td>
<td data-label="<?= $escape($core('state')) ?>"><span class="badge"><?= $escape($row['state'] ?: '—') ?></span></td>
<td data-label="<?= $escape($t('ovh_ip_address')) ?>"><?= $row['ip'] !== '' ? '<code>'.$escape($row['ip']).'</code>' : '—' ?></td>
<td data-label="<?= $escape($t('ovh_model')) ?>"><?= $escape($row['model'] ?: '—') ?></td>
<td data-label="<?= $escape($core('identifier')) ?>"><code class="muted"><?= $escape($row['id']) ?></code></td>
<td data-label="<?= $escape($core('details')) ?>"><a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'vps', 'service' => $row['id']])) ?>"><?= $core('details') ?> →</a></td>
</tr><?php endforeach ?>
</tbody></table></div><?php if (!($catalog['vps'] ?? [])): ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?></section>
<?php endif ?>
<?php elseif ($view === 'dedicated'): ?>
<?php if ($detail): ?>
<section class="panel"><div class="section-heading"><h2><?= $escape($detail['name']) ?></h2><span class="badge"><?= $escape($detail['state'] ?: '—') ?></span></div>
<dl class="review-list">
<dt><?= $core('identifier') ?></dt><dd><code><?= $escape($detail['id']) ?></code></dd>
<?php if ($detail['model'] !== ''): ?><dt><?= $t('ovh_model') ?></dt><dd><?= $escape($detail['model']) ?></dd><?php endif ?>
<?php if ($detail['zone'] !== ''): ?><dt><?= $t('ovh_datacenter') ?></dt><dd><?= $escape($detail['zone']) ?></dd><?php endif ?>
<?php if ($detail['os'] !== ''): ?><dt><?= $t('ovh_os') ?></dt><dd><?= $escape($detail['os']) ?></dd><?php endif ?>
<?php if (!empty($detail['hardware']['cpu'])): ?><dt><?= $t('ovh_cpu') ?></dt><dd><?= $escape((string) $detail['hardware']['cpu']) ?><?php
    $hwBits = [];
    if ($detail['hardware']['cores'] !== null) {
        $hwBits[] = (int) $detail['hardware']['cores'] . ' ' . $t('ovh_cores');
    }
    if ($detail['hardware']['threads'] !== null) {
        $hwBits[] = (int) $detail['hardware']['threads'] . ' ' . $t('ovh_threads');
    }
    echo $hwBits !== [] ? ' (' . $escape(implode(' / ', $hwBits)) . ')' : '';
?></dd><?php endif ?>
<?php if (($detail['hardware']['memory_mb'] ?? null) !== null): ?><dt><?= $t('ovh_memory') ?></dt><dd><?= (int) $detail['hardware']['memory_mb'] ?> MB</dd><?php endif ?>
<?php if ($detail['link_speed'] !== null): ?><dt><?= $t('ovh_link_speed') ?></dt><dd><?= (int) $detail['link_speed'] ?> Mbps</dd><?php endif ?>
<?php if ($detail['ips'] !== []): ?><dt><?= $t('ovh_ip_addresses') ?></dt><dd><?php foreach ($detail['ips'] as $addr): ?><code><?= $escape($addr) ?></code> <?php endforeach ?></dd><?php endif ?>
<?php if ($detail['gateway'] !== ''): ?><dt><?= $t('ovh_gateway') ?></dt><dd><code><?= $escape($detail['gateway']) ?></code></dd><?php endif ?>
<?php if ($detail['reverse'] !== ''): ?><dt><?= $t('ovh_reverse') ?></dt><dd><code><?= $escape($detail['reverse']) ?></code></dd><?php endif ?>
<?php if ($detail['monitoring'] !== null): ?><dt><?= $t('ovh_monitoring') ?></dt><dd><?= $t($detail['monitoring'] ? 'ovh_yes' : 'ovh_no') ?></dd><?php endif ?>
</dl>
<div class="form-actions"><?php if ($canWrite): ?><a class="button danger" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'reboot_dedicated', 'service' => $detail['id']])) ?>"><?= $t('ovh_action_reboot_dedicated') ?></a><?php else: ?><button class="secondary" disabled><?= $t('ovh_action_reboot_dedicated') ?></button><?php endif ?>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'dedicated'])) ?>"><?= $core('back') ?></a></div>
<p class="muted"><?= $t('ovh_rescue_docs_hint') ?></p>
</section>
<section class="panel"><div class="section-heading"><h2><?= $t('ovh_virtual_macs') ?></h2></div>
<?php if ($virtualMacs): ?><ul><?php foreach ($virtualMacs as $mac): ?><li><code><?= $escape($mac) ?></code></li><?php endforeach ?></ul><?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
<?php if ($canWrite): ?>
<form class="form-grid" method="get" action="?"><input type="hidden" name="route" value="ovh"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="create_virtual_mac"><input type="hidden" name="service" value="<?= $escape($detail['id']) ?>">
<label><?= $t('ovh_virtual_address') ?><input name="virtualAddress" required maxlength="64" list="ovh-detail-ips"></label>
<label><?= $t('ovh_mac_type') ?><input name="type" value="ovh" maxlength="32"></label>
<button><?= $t('ovh_action_create_virtual_mac') ?></button></form>
<form class="form-grid" method="get" action="?"><input type="hidden" name="route" value="ovh"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="delete_virtual_mac"><input type="hidden" name="service" value="<?= $escape($detail['id']) ?>">
<label><?= $t('ovh_mac') ?><input name="mac" required maxlength="64"></label>
<label><?= $t('ovh_virtual_address') ?><input name="ip" required maxlength="64" list="ovh-detail-ips"></label>
<button class="danger"><?= $t('ovh_action_delete_virtual_mac') ?></button></form>
<datalist id="ovh-detail-ips"><?php foreach ($detail['ips'] as $addr): ?><option value="<?= $escape($addr) ?>"></option><?php endforeach ?></datalist>
<?php endif ?></section>
<?php else: ?>
<section class="panel"><div class="section-heading"><h2><?= $t('ovh_tab_dedicated') ?></h2></div>
<p class="muted"><?= $t('ovh_order_services_hint') ?></p>
<div class="table-wrap"><table><thead><tr><th><?= $core('name') ?></th><th><?= $core('state') ?></th><th><?= $t('ovh_ip_address') ?></th><th><?= $t('ovh_datacenter') ?></th><th><?= $core('identifier') ?></th><th></th></tr></thead><tbody>
<?php foreach (($catalog['dedicated'] ?? []) as $row): ?><tr>
<td><strong><?= $escape($row['name'] !== '' ? $row['name'] : $row['id']) ?></strong></td>
<td><span class="badge"><?= $escape($row['state'] ?: '—') ?></span></td>
<td><?= $row['ip'] !== '' ? '<code>'.$escape($row['ip']).'</code>' : '—' ?></td>
<td><?= $escape($row['zone'] ?: '—') ?></td>
<td><code class="muted"><?= $escape($row['id']) ?></code></td>
<td><a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'dedicated', 'service' => $row['id']])) ?>"><?= $core('details') ?> →</a></td>
</tr><?php endforeach ?>
</tbody></table></div><?php if (!($catalog['dedicated'] ?? [])): ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?></section>
<?php endif ?>
<?php elseif ($view === 'domains'): ?>
<?php if ($zone !== ''): ?>
<section class="panel"><div class="section-heading"><h2><?= $escape($zone) ?></h2>
<?php if ($canWrite): ?><a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'dns_refresh', 'zone' => $zone])) ?>"><?= $t('ovh_action_dns_refresh') ?></a><?php endif ?>
</div>
<p class="muted"><?= $t('ovh_dns_refresh_hint') ?></p>
<div class="table-wrap"><table><thead><tr><th><?= $t('ovh_dns_subdomain') ?></th><th><?= $t('ovh_dns_type') ?></th><th><?= $t('ovh_dns_target') ?></th><th>TTL</th><th><?= $t('ovh_dns_record_id') ?></th><th></th></tr></thead><tbody>
<?php foreach ($records as $row): ?><tr>
<td><strong><?= $escape($row['subDomain'] !== '' ? $row['subDomain'] : '@') ?></strong></td>
<td><?= $escape($row['fieldType']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td>
<td><?= (int) $row['ttl'] ?></td>
<td><code class="muted"><?= $escape($row['id']) ?></code></td>
<td class="form-actions"><?php if ($canWrite): ?>
<a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'dns_update', 'zone' => $zone, 'id' => $row['id'], 'target' => $row['target'], 'ttl' => (string) $row['ttl']])) ?>"><?= $core('edit') ?></a>
<a class="table-link danger-text" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'dns_delete', 'zone' => $zone, 'id' => $row['id']])) ?>"><?= $core('delete') ?></a>
<?php endif ?></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if ($canWrite): ?>
<form class="form-grid" method="get" action="?" id="ovh-dns-create"><input type="hidden" name="route" value="ovh"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="dns_create"><input type="hidden" name="zone" value="<?= $escape($zone) ?>">
<label><?= $t('ovh_dns_type') ?><select name="fieldType" required><?php foreach (['A','AAAA','CNAME','MX','TXT','NS','SRV'] as $type): ?><option><?= $type ?></option><?php endforeach ?></select></label>
<label><?= $t('ovh_dns_subdomain') ?><input name="subDomain" maxlength="253" placeholder="www"></label>
<label><?= $t('ovh_dns_target') ?><input name="target" required maxlength="255" list="ovh-address-hints" autocomplete="off" placeholder="203.0.113.10"></label>
<label>TTL<input name="ttl" type="number" min="60" max="86400" value="300"></label>
<button><?= $t('ovh_action_dns_create') ?></button></form>
<section class="panel"><div class="section-heading"><h3><?= $t('ovh_dns_bulk_title') ?></h3></div>
<p class="muted"><?= $t('ovh_dns_bulk_help') ?></p>
<form method="get" action="?" id="ovh-dns-bulk"><input type="hidden" name="route" value="ovh"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="dns_bulk"><input type="hidden" name="zone" value="<?= $escape($zone) ?>">
<div class="table-wrap"><table class="table-mobile-cards"><thead><tr>
<th><?= $t('ovh_dns_subdomain') ?></th><th><?= $t('ovh_dns_type') ?></th><th><?= $t('ovh_dns_target') ?></th><th>TTL</th>
</tr></thead><tbody>
<?php for ($i = 0; $i < 5; $i++): ?><tr>
<td><input name="bulk_subDomain[]" maxlength="253" placeholder="www" aria-label="<?= $escape($t('ovh_dns_subdomain')) ?>"></td>
<td><select name="bulk_fieldType[]" aria-label="<?= $escape($t('ovh_dns_type')) ?>"><?php foreach (['A','AAAA','CNAME','MX','TXT','NS','SRV'] as $type): ?><option><?= $type ?></option><?php endforeach ?></select></td>
<td><input name="bulk_target[]" maxlength="255" list="ovh-address-hints" autocomplete="off" placeholder="203.0.113.10" aria-label="<?= $escape($t('ovh_dns_target')) ?>"></td>
<td><input name="bulk_ttl[]" type="number" min="60" max="86400" value="300" aria-label="TTL"></td>
</tr><?php endfor ?>
</tbody></table></div>
<div class="form-actions"><button><?= $t('ovh_action_dns_bulk') ?></button></div>
</form></section>
<?php if ($addressHints !== []): ?>
<p class="muted"><?= $t('ovh_dns_target_pick_help') ?></p>
<div class="form-actions"><?php foreach (array_slice($addressHints, 0, 40) as $hint): ?>
<a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'action', 'action' => 'dns_create', 'zone' => $zone, 'fieldType' => 'A', 'target' => $hint['ip'], 'ttl' => '300'])) ?>"><?= $escape($hint['label']) ?></a>
<?php endforeach ?></div>
<datalist id="ovh-address-hints"><?php foreach ($addressHints as $hint): ?><option value="<?= $escape($hint['ip']) ?>"><?= $escape($hint['label']) ?></option><?php endforeach ?></datalist>
<?php endif ?>
<?php endif ?>
<a class="text-link" href="<?= $escape(View::url('ovh', ['view' => 'domains'])) ?>">← <?= $t('ovh_zones') ?></a></section>
<?php else: ?>
<section class="panel"><div class="section-heading"><h2><?= $t('ovh_zones') ?></h2></div>
<div class="table-wrap"><table><thead><tr><th><?= $t('ovh_zone') ?></th><th></th></tr></thead><tbody>
<?php foreach ($snapshot['zones'] as $name): ?><tr><td><code><?= $escape($name) ?></code></td><td><a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'domains', 'zone' => $name])) ?>"><?= $t('ovh_dns_records') ?> →</a></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$snapshot['zones']): ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
<details><summary><?= $t('ovh_domains_registered') ?></summary><ul><?php foreach ($snapshot['domains'] as $name): ?><li><code><?= $escape($name) ?></code></li><?php endforeach ?></ul></details>
</section>
<?php endif ?>
<?php else: ?>
<?php if ($detail): ?>
<section class="panel"><div class="section-heading"><h2><?= $escape($detail['name']) ?></h2><span class="badge"><?= $escape($detail['type'] ?: '—') ?></span></div>
<dl class="review-list">
<dt><?= $t('ovh_routed_to') ?></dt><dd><?php if ($detail['routedTo'] !== ''): ?><a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'dedicated', 'service' => $detail['routedTo']])) ?>"><code><?= $escape($detail['routedTo']) ?></code></a><?php else: ?>—<?php endif ?></dd>
<?php if ($detail['description'] !== '' && $detail['description'] !== 'string'): ?><dt><?= $t('ovh_ip_description') ?></dt><dd><?= $escape($detail['description']) ?></dd><?php endif ?>
<dt><?= $t('ovh_ip_addresses') ?></dt><dd><?= (int) count($detail['addresses'] ?? []) ?></dd>
<dt><?= $t('ovh_virtual_macs') ?></dt><dd><?= (int) ($detail['mac_count'] ?? 0) ?></dd>
</dl>
<?php if (!empty($detail['addresses'])): ?>
<div class="table-wrap"><table><thead><tr><th><?= $t('ovh_ip_address') ?></th><th><?= $t('ovh_mac') ?></th></tr></thead><tbody>
<?php foreach ($detail['addresses'] as $row): ?><tr>
<td><code><?= $escape($row['ip']) ?></code></td>
<td><?= $row['mac'] !== '' ? '<code>'.$escape($row['mac']).'</code>' : '—' ?></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php elseif (!($detail['expanded'] ?? false)): ?><p class="muted"><?= $t('ovh_ip_block_not_expanded') ?></p>
<?php else: ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?>
<?php if ($canWrite && ($detail['type'] ?? '') === 'failover'): ?>
<form class="form-grid" method="get" action="?"><input type="hidden" name="route" value="ovh"><input type="hidden" name="view" value="action"><input type="hidden" name="action" value="move_failover"><input type="hidden" name="ip" value="<?= $escape($detail['id']) ?>">
<label><?= $t('ovh_failover_target') ?><input name="target" required maxlength="128" placeholder="ns….ip-….eu"></label>
<button><?= $t('ovh_action_move_failover') ?></button></form>
<?php endif ?>
<a class="button secondary" href="<?= $escape(View::url('ovh', ['view' => 'ips'])) ?>"><?= $core('back') ?></a></section>
<?php else: ?>
<section class="panel"><div class="section-heading"><h2><?= $t('ovh_tab_ips') ?></h2></div>
<p class="muted"><?= $t('ovh_ips_help') ?></p>
<div class="table-wrap"><table><thead><tr><th><?= $t('ovh_ip_block') ?></th><th><?= $core('type') ?></th><th><?= $t('ovh_routed_to') ?></th><th><?= $t('ovh_ip_addresses') ?></th><th><?= $t('ovh_mac') ?></th><th></th></tr></thead><tbody>
<?php foreach ($ipInventory['blocks'] as $block): ?><tr>
<td><code><?= $escape($block['id']) ?></code><?php if (!empty($block['description']) && $block['description'] !== 'string'): ?><br><small class="muted"><?= $escape($block['description']) ?></small><?php endif ?></td>
<td><span class="badge"><?= $escape($block['type'] ?: '—') ?></span><?php if (!empty($block['isAdditionalIp'])): ?> <span class="badge"><?= $t('ovh_additional_ip') ?></span><?php endif ?></td>
<td><?= $block['routedTo'] !== '' ? '<code>'.$escape($block['routedTo']).'</code>' : '—' ?></td>
<td><?= (int) $block['address_count'] ?></td>
<td><?= (int) $block['mac_count'] ?></td>
<td><a class="table-link" href="<?= $escape(View::url('ovh', ['view' => 'ips', 'ip' => $block['id']])) ?>"><?= $core('details') ?> →</a></td>
</tr><?php endforeach ?>
</tbody></table></div>
<?php if (!$ipInventory['blocks']): ?><p class="empty-note"><?= $core('empty_resources') ?></p><?php endif ?></section>
<?php endif ?>
<?php endif ?>
