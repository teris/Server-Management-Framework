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
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('developer_tools') ?></p><h1><?= $t('raw_api') ?></h1><p class="muted"><?= $t('advanced_hint') ?></p></div></div>
<nav class="tabs"><a class="active" href="?route=raw"><?= $t('raw_api') ?></a><a href="?route=raw&amp;tab=query"><?= $t('query_assistant') ?></a></nav>
<?php if ($error !== null): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<div class="workbench-columns"><section class="panel">
<?php if (!$providerRoutes): ?><p><?= $t('empty_connections') ?></p>
<?php else: ?><form method="post" id="raw-form" data-rpc-reads="<?= $escape(json_encode($rpcReads, JSON_THROW_ON_ERROR)) ?>"><?= Csrf::field() ?>
<div class="columns"><label><?= $t('provider') ?><select name="provider" id="raw-provider" required>
<?php foreach ($providerRoutes as $id => $module): ?><option value="<?= $escape($id) ?>" <?= $providerId === $id ? 'selected' : '' ?>><?= View::t('module_title', module: $module['language_module']) ?></option><?php endforeach ?>
</select></label><label><?= $t('method') ?><select name="method" id="raw-method">
<?php foreach (['GET','POST','PUT','PATCH','DELETE','RPC'] as $verb): ?><option <?= $method === $verb ? 'selected' : '' ?>><?= $verb ?></option><?php endforeach ?>
</select></label></div>
<label><?= $t('endpoint_or_rpc') ?><input name="endpoint" id="raw-endpoint" required placeholder="/version" value="<?= $escape($endpoint) ?>"></label>
<div class="columns"><label><?= $t('query_parameters') ?><textarea name="query" rows="2" placeholder="{}" spellcheck="false"><?= $escape($_POST['query'] ?? '') ?></textarea></label><label><?= $t('headers') ?><textarea name="headers" rows="2" placeholder="{}" spellcheck="false"><?= $escape($_POST['headers'] ?? '') ?></textarea></label></div>
<label><?= $t('payload_format') ?><select name="encoding"><option value="json"><?= $t('json_value') ?></option><option value="raw"><?= $t('raw_text') ?></option></select></label>
<label><?= $t('payload') ?><textarea name="payload" rows="8" spellcheck="false"><?= $escape($_POST['payload'] ?? '') ?></textarea></label>
<div data-write-confirmation hidden><p class="alert"><?= $t(ActionPolicy::readOnly() ? 'read_only_notice' : 'confirm_action_description') ?></p><label class="checkbox"><input type="checkbox" name="confirm" value="1"><?= $t('confirmed_change') ?></label></div>
<button data-operation-submit data-readonly-mode="<?= ActionPolicy::readOnly() ? '1' : '0' ?>"><?= $t('send_request') ?></button>
</form><?php endif ?>
</section>
<section class="panel response-panel"><div class="section-heading"><h2><?= $t('response') ?></h2><?php if ($elapsed !== null): ?><span class="badge"><?= $escape(number_format($elapsed,1)) ?> ms · HTTP <?= $response?->jsonSerialize()['status_code'] ?? 0 ?></span><?php endif ?></div><?php if ($response === null): ?><p class="empty-note"><?= $t('workbench_response_hint') ?></p><?php else: $result=$response->jsonSerialize(); ?><pre><code data-highlight="json"><?= $escape(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PARTIAL_OUTPUT_ON_ERROR)) ?></code></pre><?php endif ?></section></div>
<?php if ($examples): ?><section class="panel"><h2><?= $t('workbench_code') ?></h2><p class="muted"><?= $t('codegen_placeholder_notice') ?></p><?php foreach ($examples as $language=>$code): ?><details><summary><?= $escape($language==='php'?'PHP SDK':'cURL') ?></summary><button class="secondary" type="button" data-copy-code><?= $t('copy') ?></button><pre><code data-highlight="<?= $language==='php'?'php':'bash' ?>"><?= $escape($code) ?></code></pre></details><?php endforeach ?></section><?php endif ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('workbench_history') ?></h2><span class="muted"><?= $t('workbench_history_notice') ?></span></div><div class="table-wrap"><table><thead><tr><th><?= $t('provider') ?></th><th><?= $t('method') ?></th><th><?= $t('endpoint_or_rpc') ?></th><th>HTTP</th><th><?= $t('workbench_duration') ?></th></tr></thead><tbody><?php foreach ($history as $item): ?><tr><td><?= $escape($item['provider']) ?></td><td><code><?= $escape($item['method']) ?></code></td><td><?= $escape($item['endpoint']) ?></td><td><?= $escape($item['status_code']) ?></td><td><?= $escape(number_format((float)$item['duration_ms'],1)) ?> ms</td></tr><?php endforeach ?></tbody></table></div><?php if (!$history): ?><p class="empty-note"><?= $t('no_activity') ?></p><?php endif ?></section>
