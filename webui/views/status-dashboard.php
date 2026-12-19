<?php
declare(strict_types=1);
use Smf\WebUi\Core\{DashboardOverview, View};
$escape = View::escape(...);
$t = View::t(...);
$cards = $providersForDashboard ?? $providers;
$cardCount = count($cards);
$problemIds = [];
foreach ($cards as $id => $module) {
    $snap = $snapshots[$id] ?? null;
    if (!is_array($snap)) {
        continue;
    }
    $ok = ($snap['ok'] ?? null);
    if ($ok === false || !empty($snap['issues'])) {
        $problemIds[] = $id;
    }
}
$showSetup = $auth->allows('configure') && $cardCount === 0;
$calmOk = $cardCount > 0 && $problemIds === [];
$maxTiles = 6;
$tileIds = $problemIds !== [] ? array_slice($problemIds, 0, $maxTiles) : array_slice(array_keys($cards), 0, $maxTiles);
?>
<div class="page-heading status-dashboard-heading">
<div>
<p class="eyebrow"><?= $t('nav_group_overview') ?></p>
<h1><?= $t('status_dashboard_title') ?></h1>
<p class="muted"><?= $t('status_dashboard_help') ?></p>
</div>
<div class="heading-actions">
<?php if ($auth->allows('view')): ?>
<a class="button secondary" href="?route=fleet"><?= $t('fleet_title') ?></a>
<?php endif ?>
<?php if ($auth->allows('configure')): ?>
<a class="button" href="?route=setup">＋ <?= $t('new_connection') ?></a>
<?php endif ?>
<a class="button secondary" href="?classic=1"><?= $t('classic_dashboard_open') ?></a>
</div>
</div>

<?php if ($auth->role() === 'admin'): ?>
<?php
$failedJobs = 0;
try {
    $pdo = $database->getConnection();
    $failedJobs = (int) $pdo->query("SELECT COUNT(*) FROM webui_async_jobs WHERE state = 'error' AND finished_at IS NOT NULL AND finished_at > " . (time() - 86400))->fetchColumn();
} catch (\Throwable) {
    $failedJobs = 0;
}
$providerProblems = count($problemIds);
?>
<section class="panel status-today" data-status-today>
<h2><?= $t('status_today_title') ?></h2>
<ul class="status-today-list">
<li><span class="status-badge <?= $providerProblems === 0 && $cardCount > 0 ? 'ok' : ($providerProblems > 0 ? 'danger' : 'muted') ?>"><?= $t('status_today_providers', ['ok' => (string) max(0, $cardCount - $providerProblems), 'total' => (string) $cardCount]) ?></span></li>
<li><span class="status-badge muted"><?= $t('status_today_tickets_soon') ?></span></li>
<li><span class="status-badge <?= $failedJobs > 0 ? 'danger' : 'ok' ?>"><?= $t('status_today_failed_jobs', ['count' => (string) $failedJobs]) ?></span></li>
</ul>
</section>
<?php endif ?>

<?php if ($showSetup): ?>
<section class="panel guided-setup" data-guided-setup>
<h2><?= $t('guided_setup_title') ?></h2>
<p class="muted"><?= $t('guided_setup_help') ?></p>
<ol class="guided-setup-steps">
<li><strong><?= $t('guided_setup_step1') ?></strong><p class="muted"><?= $t('guided_setup_step1_help') ?></p><a class="button" href="?route=setup"><?= $t('new_connection') ?></a></li>
<li><strong><?= $t('guided_setup_step2') ?></strong><p class="muted"><?= $t('guided_setup_step2_help') ?></p><a class="button secondary" href="?route=connections"><?= $t('connections') ?></a></li>
<li><strong><?= $t('guided_setup_step3') ?></strong><p class="muted"><?= $t('guided_setup_step3_help') ?></p></li>
</ol>
</section>
<?php elseif ($calmOk): ?>
<section class="panel status-calm" data-status-calm>
<p class="status-calm-message"><?= $t('status_calm_ok') ?></p>
<p class="muted"><?= $t('status_calm_help') ?></p>
<div class="form-actions">
<a class="button secondary" href="?route=fleet"><?= $t('fleet_title') ?></a>
<a class="button secondary" href="?classic=1"><?= $t('classic_dashboard_open') ?></a>
</div>
</section>
<?php else: ?>
<section class="panel" data-status-problems>
<div class="detail-header">
<h2><?= $t('overview_issues') ?></h2>
<span class="status-badge <?= $problemIds !== [] ? 'danger' : 'ok' ?>"><?= $t('status_problem_count', ['count' => (string) count($problemIds)]) ?></span>
</div>
<?php if ($problemIds === []): ?>
<p class="muted" data-no-issues><?= $t('overview_no_issues') ?></p>
<?php else: ?>
<div class="status-issue-list">
<?php foreach ($problemIds as $id):
    $module = $cards[$id];
    ?>
<div class="status-issue-row" data-provider-issues="<?= $escape($id) ?>">
<?= DashboardOverview::fragment('issues', $id, $module, $snapshots[$id] ?? null) ?>
</div>
<?php endforeach ?>
</div>
<?php endif ?>
</section>
<?php endif ?>

<?php
$certSummary = $certificateSummary ?? \Smf\WebUi\Core\CertificateWatch::dashboardSummary($cards);
if (($certSummary['total'] ?? 0) > 0):
?>
<section class="panel" data-certificate-watch>
<div class="detail-header list-toolbar">
<h2><?= $t('cert_widget_title') ?></h2>
<a href="?route=letsencrypt"><?= $t('cert_widget_open_le') ?></a>
</div>
<p class="muted"><?= $t('cert_widget_help') ?></p>
<ul class="status-today-list">
<li><span class="status-badge danger"><?= $t('cert_widget_critical', ['count' => (string) $certSummary['critical']]) ?></span></li>
<li><span class="status-badge warn"><?= $t('cert_widget_warning', ['count' => (string) $certSummary['warning']]) ?></span></li>
<li><span class="status-badge muted"><?= $t('cert_widget_soon', ['count' => (string) $certSummary['soon']]) ?></span></li>
</ul>
<?php if ($certSummary['items'] !== []): ?>
<ul class="cert-expiry-list">
<?php foreach ($certSummary['items'] as $cert): ?>
<li><a href="<?= $escape($cert['url']) ?>"><?= $escape($cert['label']) ?></a>
<span class="status-badge <?= $cert['level'] === 'critical' ? 'danger' : ($cert['level'] === 'warning' ? 'warn' : 'muted') ?>"><?= $escape((string) ($cert['days_remaining'] ?? '?')) ?>d</span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</section>
<?php endif ?>

<?php if (!$showSetup && $tileIds !== []): ?>
<section class="panel">
<div class="detail-header list-toolbar">
<h2><?= $t($problemIds !== [] ? 'status_tiles_problems' : 'status_tiles_providers') ?></h2>
<a href="?classic=1"><?= $t('status_all_providers') ?></a>
</div>
<div class="status-tile-grid">
<?php foreach ($tileIds as $id):
    $module = $cards[$id];
    $label = View::t('module_title', module: $module['language_module'] ?? $id);
    $snap = $snapshots[$id] ?? null;
    $ok = is_array($snap) ? (($snap['ok'] ?? null) !== false) : null;
    $badge = $ok === true ? 'ok' : ($ok === false ? 'danger' : 'muted');
    ?>
<a class="status-tile" href="<?= $escape(View::url($id)) ?>">
<span class="status-badge <?= $badge ?>"><?= $t($ok === true ? 'connected' : ($ok === false ? 'unavailable' : 'shell_status_pending')) ?></span>
<strong><?= $escape($label) ?></strong>
</a>
<?php endforeach ?>
</div>
</section>
<?php endif ?>

<p class="muted status-dashboard-foot"><?= $t('classic_dashboard_hint') ?> · <a href="?route=settings&amp;tab=interface"><?= $t('settings') ?></a></p>
