<?php
declare(strict_types=1);
$planTemplate = (string) ($summary['template'] ?? 'lxc-dns');
?>
<dl class="review-list">
<?php if ($planTemplate === 'lxc-dns'): ?>
<dt><?= $t('node') ?></dt><dd><?= $escape(($summary['node'] ?? '') . ' / ' . ($summary['lxc']['vmid'] ?? '')) ?></dd>
<dt><?= $t('name') ?></dt><dd><?= $escape($summary['lxc']['hostname'] ?? '') ?></dd>
<dt><?= $t('cores') ?></dt><dd><?= $escape((string) ($summary['lxc']['cores'] ?? '')) ?></dd>
<dt><?= $t('memory_mib') ?></dt><dd><?= $escape((string) ($summary['lxc']['memory'] ?? '')) ?></dd>
<dt><?= $t('pb_rootfs') ?></dt><dd><?= $escape($summary['lxc']['rootfs'] ?? '') ?></dd>
<dt><?= $t('pb_network') ?></dt><dd><?= $escape($summary['lxc']['net0'] ?? '') ?></dd>
<dt><?= $t('template') ?></dt><dd><?= $escape($summary['lxc']['ostemplate'] ?? '') ?></dd>
<dt><?= $t('ssh_public_key') ?></dt><dd><?= $t('pb_public_key_supplied') ?></dd>
<?php elseif ($planTemplate === 'guest-dns-handoff'): ?>
<dt><?= $t('pb_guest') ?></dt><dd><?= $escape(($summary['node'] ?? '') . ' / ' . ($summary['guest']['id'] ?? '') . ' · ' . ($summary['guest']['name'] ?? '') . ' (' . ($summary['guest']['type'] ?? '') . ')') ?></dd>
<?php elseif ($planTemplate === 'container-redeploy'): ?>
<dt><?= $t('pb_container') ?></dt><dd><?= $escape(($summary['container']['name'] ?? '') . ' · ' . substr((string) ($summary['container']['id'] ?? ''), 0, 12)) ?></dd>
<dt><?= $t('image') ?></dt><dd><?= $escape($summary['container']['image'] ?? '') ?></dd>
<dt><?= $t('pb_stop_timeout') ?></dt><dd><?= $escape((string) ($summary['stop_timeout'] ?? '')) ?></dd>
<?php elseif ($planTemplate === 'le-renew-reload'): ?>
<dt><?= $t('pb_certificate_name') ?></dt><dd><?= $escape($summary['certificate']['name'] ?? '') ?></dd>
<dt><?= $t('pb_le_dry_run') ?></dt><dd><?= $t(!empty($summary['dry_run']) ? 'enabled' : 'disabled') ?></dd>
<dt><?= $t('pb_le_reload_hint') ?></dt><dd><?= $t(!empty($summary['reload_hint']) ? 'enabled' : 'disabled') ?></dd>
<?php elseif ($planTemplate === 'website-dns'): ?>
<dt><?= $t('pb_website') ?></dt><dd><?= $escape((string) ($summary['website']['target'] ?? '')) ?></dd>
<?php endif ?>
<?php if (isset($summary['dns'])): ?>
<dt><?= $t('pb_domain') ?></dt><dd><?= $escape(($summary['dns']['domain'] ?? '') . ' → ' . ($summary['dns']['ip'] ?? '')) ?></dd>
<dt><?= $t('pb_dns') ?></dt><dd><?= $escape(($summary['dns']['provider'] ?? '') . ' / ' . ($summary['dns']['origin'] ?? '')) ?></dd>
<?php endif ?>
<?php if (!empty($summary['check_certificate'])): ?>
<dt><?= $t('pb_certificate') ?></dt><dd><?= $t('enabled') ?></dd>
<?php endif ?>
</dl>
