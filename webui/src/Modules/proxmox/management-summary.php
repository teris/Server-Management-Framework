<?php
declare(strict_types=1);

use Smf\WebUi\Core\ProxmoxGuestDetails;

$format = static fn(array $row): string => $escape(ProxmoxGuestDetails::value($row));
$runtime = $details['runtime'];
foreach (['status', 'cpu', 'mem', 'maxmem', 'disk', 'maxdisk', 'netin', 'netout', 'uptime'] as $key) {
    $runtime[$key] ??= ['key' => $key, 'label' => 'pve_detail_live_' . $key, 'value' => null];
}
?>
<?php if ($tab === 'overview'): require __DIR__.'/guest-overview.php'; else: ?>
<section class="panel pve-runtime" aria-labelledby="pve-runtime-title">
    <h2 id="pve-runtime-title"><?= $t('pve_detail_runtime') ?></h2>
    <p class="muted"><?= $t('pve_detail_runtime_help') ?></p>
    <dl class="pve-runtime-grid">
        <?php foreach ($runtime as $row): ?>
            <div data-pve-live="<?= $escape($row['key']) ?>"><dt><?= $t($row['label']) ?></dt><dd><?= $format($row) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <p class="muted"><?= $t($guest['type'] === 'qemu' ? 'pve_detail_qemu_disk_help' : 'pve_detail_lxc_disk_help') ?></p>
</section>
<?php endif ?>
<div class="pve-detail-grid">
    <?php foreach ($details['groups'] as $group => $rows): ?>
        <section class="panel pve-detail-group" data-pve-group="<?= $escape($group) ?>" aria-labelledby="pve-group-<?= $escape($group) ?>">
            <h2 id="pve-group-<?= $escape($group) ?>"><?= $t('pve_detail_group_' . $group) ?></h2>
            <?php if (!$rows): ?>
                <p class="empty-note"><?= $t('pve_detail_group_empty') ?></p>
            <?php else: ?>
                <dl class="pve-detail-list">
                    <?php foreach ($rows as $row): ?>
                        <div data-pve-key="<?= $escape($row['key']) ?>"><dt><?= $t($row['label']) ?> <code><?= $escape($row['key']) ?></code></dt><dd><?= $format($row) ?></dd></div>
                    <?php endforeach ?>
                </dl>
            <?php endif ?>
        </section>
    <?php endforeach ?>
</div>
<details class="panel pve-detail-raw">
    <summary><?= $t('pve_detail_raw') ?></summary>
    <p class="muted"><?= $t('pve_detail_raw_help') ?></p>
    <?php foreach (['config', 'status'] as $source): ?>
        <h3><?= $t('pve_detail_source_' . $source) ?></h3>
        <pre><?= $escape(json_encode(ProxmoxGuestDetails::display($details[$source]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre>
    <?php endforeach ?>
</details>
