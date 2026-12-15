<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
$escape = View::escape(...);
$t = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'ovh');
$core = View::t(...);
$okCount = count(array_filter($results, static fn (array $row): bool => (bool) ($row['ok'] ?? false)));
$failCount = count($results) - $okCount;
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('module_title') ?></p><h1><?= $t('ovh_dns_bulk_result_title') ?></h1>
<p class="muted"><?= $t('ovh_dns_bulk_result_help') ?></p></div></div>
<?php if ($failCount > 0): ?><p role="alert" class="alert error"><?= $escape($t('ovh_dns_bulk_partial', ['ok' => (string) $okCount, 'fail' => (string) $failCount])) ?></p>
<?php else: ?><p class="alert"><?= $escape($t('ovh_dns_bulk_all_ok', ['ok' => (string) $okCount])) ?></p><?php endif ?>
<?php if ($anyOk): ?>
<p class="<?= $refreshed ? 'alert' : 'alert error' ?>"><?= $escape($refreshed ? $t('ovh_dns_bulk_refresh_ok') : $t('ovh_dns_bulk_refresh_fail') . ($refreshError !== '' ? ' (' . $refreshError . ')' : '')) ?></p>
<?php else: ?><p class="muted"><?= $t('ovh_dns_bulk_refresh_skipped') ?></p><?php endif ?>
<section class="panel">
<div class="table-wrap"><table><thead><tr>
<th><?= $t('ovh_dns_subdomain') ?></th><th><?= $t('ovh_dns_type') ?></th><th><?= $t('ovh_dns_target') ?></th><th>TTL</th><th><?= $core('state') ?></th>
</tr></thead><tbody>
<?php foreach ($results as $row): ?><tr>
<td><strong><?= $escape($row['subDomain'] !== '' ? $row['subDomain'] : '@') ?></strong></td>
<td><?= $escape($row['fieldType']) ?></td>
<td class="breakable"><?= $escape($row['target']) ?></td>
<td><?= (int) $row['ttl'] ?></td>
<td><?php if ($row['ok']): ?><span class="badge"><?= $t('ovh_yes') ?></span><?php else: ?><span class="badge danger"><?= $escape($row['error'] !== '' ? $row['error'] : $core('provider_error')) ?></span><?php endif ?></td>
</tr><?php endforeach ?>
</tbody></table></div>
<div class="form-actions"><a class="button" href="<?= $escape(View::url('ovh', ['view' => 'domains', 'zone' => $zone])) ?>"><?= $t('ovh_dns_records') ?></a></div>
</section>
