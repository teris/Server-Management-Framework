<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy, Csrf, View};
$escape = View::escape(...); $t = View::t(...);
$rpcReads = [];
foreach ($providerRoutes as $id => $module) {
    foreach ($catalog[$id]['operations'] ?? [] as $operation) {
        if ($operation['method'] === 'RPC' && ($operation['read_only'] ?? false)) {
            $rpcReads[$id][] = $operation['path'];
        }
    }
}
$labels = ['php' => 'PHP SDK', 'python' => 'Python SDK', 'rust' => 'Rust SDK', 'curl' => 'cURL'];
$highlight = ['php' => 'php', 'python' => 'python', 'rust' => 'rust', 'curl' => 'bash'];
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('developer_tools') ?></p><h1><?= $t('raw_api') ?></h1><p class="muted"><?= $t('advanced_hint') ?></p></div></div>
<p class="alert" role="status"><?= $t('raw_admin_notice') ?></p>
<nav class="tabs"><a class="active" href="?route=raw"><?= $t('raw_api') ?></a><a href="?route=raw&amp;tab=query"><?= $t('query_assistant') ?></a><?php $docsUrl = \Smf\WebUi\Core\DocsPortal::entryUrl(); if ($docsUrl !== null): ?><a href="<?= $escape($docsUrl) ?>" target="_blank" rel="noopener"><?= $t('documentation') ?></a><?php endif ?></nav>
<?php if ($error !== null): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<div class="workbench-columns"><section class="panel">
<?php if (!$providerRoutes): ?><p><?= $t('empty_connections') ?></p>
<?php else: ?><form method="post" id="raw-form" data-rpc-reads="<?= $escape(json_encode($rpcReads, JSON_THROW_ON_ERROR)) ?>"><?= Csrf::field() ?>
<input type="hidden" name="action" value="request">
<div class="columns"><label><?= $t('provider') ?><select name="provider" id="raw-provider" required>
<?php foreach ($providerRoutes as $id => $module): ?><option value="<?= $escape($id) ?>" <?= $providerId === $id ? 'selected' : '' ?>><?= View::t('module_title', module: $module['language_module']) ?></option><?php endforeach ?>
</select></label><label><?= $t('method') ?><select name="method" id="raw-method">
<?php foreach (['GET','POST','PUT','PATCH','DELETE','RPC'] as $verb): ?><option <?= $method === $verb ? 'selected' : '' ?>><?= $verb ?></option><?php endforeach ?>
</select></label></div>
<label><?= $t('endpoint_or_rpc') ?><input name="endpoint" id="raw-endpoint" required placeholder="/version" value="<?= $escape($endpoint) ?>"></label>
<div class="columns"><label><?= $t('query_parameters') ?><textarea name="query" id="raw-query" rows="2" placeholder="{}" spellcheck="false"><?= $escape($formQuery) ?></textarea></label><label><?= $t('headers') ?><textarea name="headers" id="raw-headers" rows="2" placeholder="{}" spellcheck="false"><?= $escape($formHeaders) ?></textarea></label></div>
<label><?= $t('payload_format') ?><select name="encoding"><option value="json"><?= $t('json_value') ?></option><option value="raw"><?= $t('raw_text') ?></option></select></label>
<label><?= $t('payload') ?><textarea name="payload" id="raw-payload" rows="8" spellcheck="false"><?= $escape($formPayload) ?></textarea></label>
<div data-write-confirmation hidden><p class="alert"><?= $t(ActionPolicy::readOnly() ? 'read_only_notice' : 'confirm_action_description') ?></p><label class="checkbox"><input type="checkbox" name="confirm" value="1"><?= $t('confirmed_change') ?></label></div>
<button data-operation-submit data-readonly-mode="<?= ActionPolicy::readOnly() ? '1' : '0' ?>"><?= $t('send_request') ?></button>
</form><?php endif ?>
</section>
<section class="panel response-panel"><div class="section-heading"><h2><?= $t('response') ?></h2><?php if ($elapsed !== null): ?><span class="badge"><?= $escape(number_format($elapsed,1)) ?> ms · HTTP <?= $response?->jsonSerialize()['status_code'] ?? 0 ?></span><?php endif ?></div>
<?php if ($response === null || $responsePreview === null): ?><p class="empty-note"><?= $t('workbench_response_hint') ?></p>
<?php else: ?>
<div data-response-preview data-truncated="<?= $responsePreview['truncated'] ? '1' : '0' ?>" data-bytes="<?= (int) $responsePreview['bytes'] ?>"<?php if ($expandToken !== null): ?> data-expand-token="<?= $escape($expandToken) ?>"<?php endif ?>>
<pre><code data-highlight="json" data-response-code><?= $escape($responsePreview['preview']) ?></code></pre>
<?php if ($responsePreview['truncated']): ?>
<p class="muted"><?= $t('raw_response_truncated', ['bytes' => (string) $responsePreview['bytes'], 'limit' => (string) \Smf\WebUi\Core\ResponsePreview::LIMIT]) ?></p>
<button type="button" class="secondary" data-response-expand><?= $t('raw_response_expand') ?></button>
<?php if ($responsePreview['full'] !== null): ?><textarea hidden data-response-full><?= $escape($responsePreview['full']) ?></textarea><?php endif ?>
<?php endif ?>
</div>
<?php endif ?>
</section></div>
<?php if ($examples): ?>
<section class="panel" data-sdk-snippets>
<div class="section-heading"><h2><?= $t('workbench_code') ?></h2>
<label class="inline"><?= $t('raw_copy_sdk_snippet') ?>
<select data-snippet-language><?php foreach (array_keys($examples) as $language): ?><option value="<?= $escape($language) ?>"><?= $escape($labels[$language] ?? strtoupper($language)) ?></option><?php endforeach ?></select>
<button type="button" class="secondary" data-copy-snippet><?= $t('copy') ?></button>
</label>
</div>
<p class="muted"><?= $t('codegen_placeholder_notice') ?></p>
<?php foreach ($examples as $language => $code): ?>
<details<?= $language === 'php' ? ' open' : '' ?> data-snippet="<?= $escape($language) ?>">
<summary><?= $escape($labels[$language] ?? strtoupper($language)) ?></summary>
<button class="secondary" type="button" data-copy-code><?= $t('copy') ?></button>
<pre><code data-highlight="<?= $escape($highlight[$language] ?? 'bash') ?>"><?= $escape($code) ?></code></pre>
</details>
<?php endforeach ?>
</section>
<?php endif ?>
<section class="panel resource-panel">
<div class="section-heading"><h2><?= $t('raw_collections') ?></h2><span class="muted"><?= $t('raw_collections_notice') ?></span></div>
<?php if ($providerRoutes): ?>
<form method="post" class="form-grid" data-collection-save><?= Csrf::field() ?>
<input type="hidden" name="action" value="save_collection">
<label><?= $t('raw_collection_name') ?><input name="collection_name" maxlength="160" required placeholder="<?= $t('raw_collection_name') ?>"></label>
<label><?= $t('provider') ?><select name="provider" required><?php foreach ($providerRoutes as $id => $module): ?><option value="<?= $escape($id) ?>"><?= View::t('module_title', module: $module['language_module']) ?></option><?php endforeach ?></select></label>
<label><?= $t('method') ?><select name="method"><?php foreach (['GET','POST','PUT','PATCH','DELETE','RPC'] as $verb): ?><option><?= $verb ?></option><?php endforeach ?></select></label>
<label><?= $t('endpoint_or_rpc') ?><input name="endpoint" required placeholder="/version"></label>
<label><?= $t('raw_collection_visibility') ?><select name="visibility"><option value="private"><?= $t('raw_collection_visibility_private') ?></option><option value="team"><?= $t('raw_collection_visibility_team') ?></option></select></label>
<p class="muted"><?= $t('raw_collection_visibility_help') ?></p>
<button type="submit"><?= $t('raw_collection_save') ?></button>
</form>
<?php endif ?>
<div class="table-wrap"><table><thead><tr><th><?= $t('raw_collection_name') ?></th><th><?= $t('raw_collection_visibility') ?></th><th><?= $t('provider') ?></th><th><?= $t('method') ?></th><th><?= $t('endpoint_or_rpc') ?></th><th></th></tr></thead>
<tbody><?php foreach ($collections as $item): ?>
<tr data-collection-row data-provider="<?= $escape($item['provider']) ?>" data-method="<?= $escape($item['method']) ?>" data-path="<?= $escape($item['path']) ?>">
<td><?= $escape($item['name']) ?></td>
<td><?= $t(($item['visibility'] ?? 'private') === 'team' ? 'raw_collection_visibility_team' : 'raw_collection_visibility_private') ?><?php if (empty($item['mine'])): ?> · <?= $escape((string) ($item['owner'] ?? '')) ?><?php endif ?></td>
<td><?= $escape($item['provider']) ?></td><td><code><?= $escape($item['method']) ?></code></td><td><?= $escape($item['path']) ?></td>
<td class="actions">
<button type="button" class="secondary" data-collection-load><?= $t('raw_collection_load') ?></button>
<?php if (!empty($item['mine'])): ?>
<form method="post" class="inline"><?= Csrf::field() ?><input type="hidden" name="action" value="delete_collection"><input type="hidden" name="collection_id" value="<?= $escape($item['id']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label><button type="submit" class="secondary"><?= $t('delete') ?></button></form>
<?php endif ?>
</td>
</tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$collections): ?><p class="empty-note"><?= $t('raw_collections_empty') ?></p><?php endif ?>
</section>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('workbench_history') ?></h2><span class="muted"><?= $t('workbench_history_notice') ?></span></div>
<?php
$diffable = array_values(array_filter($history, static fn (array $item): bool => !empty($item['has_snapshot']) && !empty($item['id'])));
?>
<?php if (count($diffable) >= 2): ?>
<form method="post" class="form-grid"><?= Csrf::field() ?>
<input type="hidden" name="action" value="response_diff">
<label><?= $t('raw_diff_left') ?><select name="diff_left" required><?php foreach ($diffable as $item): ?><option value="<?= $escape($item['id']) ?>"><?= $escape($item['method'] . ' ' . $item['endpoint'] . ' · HTTP ' . $item['status_code']) ?></option><?php endforeach ?></select></label>
<label><?= $t('raw_diff_right') ?><select name="diff_right" required><?php foreach (array_reverse($diffable) as $item): ?><option value="<?= $escape($item['id']) ?>"><?= $escape($item['method'] . ' ' . $item['endpoint'] . ' · HTTP ' . $item['status_code']) ?></option><?php endforeach ?></select></label>
<button type="submit" class="secondary"><?= $t('raw_diff_compare') ?></button>
</form>
<p class="muted"><?= $t('raw_diff_help') ?></p>
<?php endif ?>
<?php if (is_array($responseDiff ?? null)): ?>
<section class="panel"><h3><?= $t('raw_diff_title') ?></h3>
<pre class="terminal-output config-diff" tabindex="0"><?php foreach ($responseDiff as $row):
    $mark = $row['type'] === 'add' ? '+' : ($row['type'] === 'remove' ? '-' : ' ');
    echo $escape($mark . $row['text']) . "\n";
endforeach ?></pre>
</section>
<?php endif ?>
<div class="table-wrap"><table><thead><tr><th><?= $t('provider') ?></th><th><?= $t('method') ?></th><th><?= $t('endpoint_or_rpc') ?></th><th>HTTP</th><th><?= $t('workbench_duration') ?></th><th><?= $t('raw_diff_snapshot') ?></th></tr></thead><tbody><?php foreach ($history as $item): ?><tr><td><?= $escape($item['provider']) ?></td><td><code><?= $escape($item['method']) ?></code></td><td><?= $escape($item['endpoint']) ?></td><td><?= $escape($item['status_code']) ?></td><td><?= $escape(number_format((float)$item['duration_ms'],1)) ?> ms</td><td><?= !empty($item['has_snapshot']) ? $t('enabled') : $t('disabled') ?></td></tr><?php endforeach ?></tbody></table></div><?php if (!$history): ?><p class="empty-note"><?= $t('no_activity') ?></p><?php endif ?></section>
