<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ProxmoxGuestOverview, UiState};
use function Smf\WebUi\Core\tMultiple;

$preferences = UiState::preferences($database, $auth->username());
$live = ProxmoxGuestOverview::present($guest, $status);
$messages = tMultiple(['pve_guest_auto_on', 'pve_guest_auto_off', 'pve_guest_enable', 'pve_guest_disable', 'pve_guest_polling', 'pve_guest_paused', 'pve_guest_off', 'pve_guest_loading', 'pve_guest_retry', 'pve_guest_refresh_failed', 'pve_guest_session_expired', 'pve_guest_never'], module: 'proxmox');
$messages['detail_unknown'] = $t('pve_detail_unknown');
$fields = $live['fields'];
$cpuValue = $fields['cpu']['value'] ?? null;
$cpuRatio = is_numeric($cpuValue) ? max(0, min(1, (float)$cpuValue)) : null;
$memUsed = $fields['mem']['value'] ?? null;
$memTotal = $fields['maxmem']['value'] ?? null;
$memRatio = is_numeric($memUsed) && is_numeric($memTotal) && (float)$memTotal > 0 ? max(0, min(1, (float)$memUsed / (float)$memTotal)) : null;
$secondary = ['disk' => ['disk', 'maxdisk'], 'network' => ['netin', 'netout'], 'uptime' => ['uptime']];
$extraKeys = ['qmpstatus', 'cpus', 'diskread', 'diskwrite', 'swap', 'maxswap', 'pid', 'ha'];
?>
<section class="panel pve-guest-overview" data-guest-overview data-endpoint="<?= $escape($link(['view'=>'guest-api'])) ?>" data-poll-interval="<?= ProxmoxGuestOverview::interval($preferences['poll_interval'] ?? null) ?>" data-auto-refresh="<?= ($preferences['auto_refresh'] ?? true) ? '1' : '0' ?>" data-guest-translations="<?= $escape(json_encode($messages, JSON_THROW_ON_ERROR)) ?>" aria-labelledby="pve-guest-title">
    <div class="section-heading guest-overview-toolbar">
        <h2 id="pve-guest-title"><?= $t('pve_guest_title') ?></h2>
        <div class="form-actions">
            <button type="button" class="secondary" data-guest-auto aria-pressed="<?= ($preferences['auto_refresh'] ?? true) ? 'true' : 'false' ?>" disabled><?= $t('pve_guest_auto_on') ?></button>
            <button type="button" class="secondary" data-guest-refresh disabled><?= $t('pve_guest_refresh') ?></button>
        </div>
    </div>
    <p class="guest-overview-status"><span data-guest-refresh-status role="status"><?= $t('pve_guest_waiting') ?></span><span><?= $t('pve_guest_last_fetch') ?> <time data-guest-last datetime="<?= $escape($live['fetched_at'] ?? '') ?>"><?= $t('pve_guest_never') ?></time></span></p>
    <p class="alert" data-guest-error role="status" hidden></p>

    <div class="guest-live-primary" data-guest-card="primary">
        <div class="guest-live-status">
            <small><?= $t('pve_guest_card_state') ?></small>
            <strong data-guest-metric="status" data-pve-live="status"><?= $escape($fields['status']['text']) ?></strong>
        </div>
        <div>
            <small><?= $escape($fields['cpu']['label']) ?></small>
            <strong data-guest-metric="cpu" data-pve-live="cpu"><?= $escape($fields['cpu']['text']) ?></strong>
            <progress max="1" value="<?= $escape($cpuRatio === null ? 0 : $cpuRatio) ?>" data-guest-progress="cpu"<?= $cpuRatio === null ? ' data-empty="1"' : '' ?>></progress>
        </div>
        <div>
            <small><?= $t('pve_guest_card_memory') ?></small>
            <strong><span data-guest-metric="mem" data-pve-live="mem"><?= $escape($fields['mem']['text']) ?></span> / <span data-guest-metric="maxmem" data-pve-live="maxmem"><?= $escape($fields['maxmem']['text']) ?></span></strong>
            <progress max="1" value="<?= $escape($memRatio === null ? 0 : $memRatio) ?>" data-guest-progress="mem"<?= $memRatio === null ? ' data-empty="1"' : '' ?>></progress>
        </div>
    </div>

    <dl class="overview-metrics guest-live-secondary">
        <?php foreach ($secondary as $card => $keys): ?>
            <div data-guest-card="<?= $escape($card) ?>">
                <dt><?= $t('pve_guest_card_'.$card) ?></dt>
                <?php foreach ($keys as $key): $field = $fields[$key]; ?>
                    <dd data-pve-live="<?= $escape($key) ?>"><span class="muted"><?= $escape($field['label']) ?></span> <strong data-guest-metric="<?= $escape($key) ?>"><?= $escape($field['text']) ?></strong></dd>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </dl>

    <details class="guest-runtime-extra">
        <summary><?= $t('pve_guest_more_runtime') ?></summary>
        <dl class="pve-runtime-grid">
            <?php foreach ($extraKeys as $key): if (!isset($fields[$key])) continue; $field = $fields[$key]; ?>
                <div data-pve-live="<?= $escape($key) ?>"><dt><?= $escape($field['label']) ?></dt><dd data-guest-metric="<?= $escape($key) ?>"><?= $escape($field['text']) ?></dd></div>
            <?php endforeach ?>
        </dl>
        <p class="empty-note" data-guest-history-empty><?= $t('pve_guest_history_empty') ?></p>
        <p class="muted"><?= $t('pve_detail_runtime_help') ?></p>
        <p class="muted"><?= $t($guest['type'] === 'qemu' ? 'pve_detail_qemu_disk_help' : 'pve_detail_lxc_disk_help') ?></p>
        <p class="muted"><?= $t('pve_guest_refresh_help') ?></p>
    </details>
</section>
