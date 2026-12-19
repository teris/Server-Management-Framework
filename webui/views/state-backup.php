<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
/** @var bool $blocked @var string $confirmWord @var int $maxUploadMb @var array|null $result */
$t = View::t(...); $escape = View::escape(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('state_backup_title') ?></h1><p class="muted"><?= $t('state_backup_description') ?></p></div></div>

<?php if ($blocked): ?>
<p class="alert" role="status"><?= $t('state_backup_readonly_notice') ?></p>
<?php endif ?>
<?php if (is_array($result ?? null)): ?>
<section class="panel" id="backup-result" role="status"><h2><?= $t('state_backup_result_title') ?></h2>
<p><?= $t('state_backup_result_summary', ['count' => (string) (int) $result['count'], 'created' => (string) ($result['created_at'] ?? '—'), 'version' => (string) ($result['webui_version'] ?? '—')]) ?></p>
<?php if (!empty($result['skipped'])): ?><p class="muted"><?= $t('state_backup_result_skipped', ['files' => implode(', ', array_map('strval', $result['skipped']))]) ?></p><?php endif ?>
<p class="muted"><?= $t('state_backup_result_safety', ['file' => (string) ($result['safety_backup'] ?? '')]) ?></p>
</section>
<?php endif ?>

<section class="panel" id="backup-download">
<h2><?= $t('state_backup_download_title') ?></h2>
<p class="muted"><?= $t('state_backup_download_help') ?></p>
<p class="alert"><?= $t('state_backup_download_secret_warning') ?></p>
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="state_backup_download">
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('state_backup_confirm_download') ?></label>
<button><?= $t('state_backup_download') ?></button>
</form>
</section>

<section class="panel" id="backup-restore">
<h2><?= $t('state_backup_restore_title') ?></h2>
<p class="muted"><?= $t('state_backup_restore_help') ?></p>
<p class="muted"><?= $t('state_backup_max_size', ['mb' => (string) $maxUploadMb]) ?></p>
<p class="muted"><?= $t('state_backup_db_note') ?></p>
<p class="muted"><?= $t('state_backup_login_note') ?></p>
<?php if ($blocked): ?>
<p class="alert error"><?= $t('state_backup_restore_blocked') ?></p>
<?php else: ?>
<form method="post" enctype="multipart/form-data"><?= Csrf::field() ?>
<input type="hidden" name="action" value="state_backup_restore">
<label><?= $t('state_backup_archive') ?><input type="file" name="archive" accept=".tar,application/x-tar" required></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('state_backup_confirm_restore') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm_overwrite" value="1" required><?= $t('state_backup_confirm_overwrite') ?></label>
<label><?= $t('state_backup_confirm_text', ['word' => $confirmWord]) ?><input name="confirm_text" autocomplete="off" required pattern="<?= $escape($confirmWord) ?>" placeholder="<?= $escape($confirmWord) ?>"></label>
<button class="secondary"><?= $t('state_backup_restore') ?></button>
</form>
<?php endif ?>
</section>

<section class="panel">
<h2><?= $t('state_backup_cli_title') ?></h2>
<pre><code>php webui/bin/backup-state.php --output /path/to/backup.tar
php webui/bin/restore-state.php --archive /path/to/backup.tar --confirm</code></pre>
</section>
