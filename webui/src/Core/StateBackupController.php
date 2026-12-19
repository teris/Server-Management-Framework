<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;
use Throwable;

/**
 * Admin-only wizard for WebUI state backup download and restore upload (?route=state-backup).
 * Shares WebUiStateArchive with the CLI tools. POST only for mutating/secret-bearing actions: CSRF is enforced by the
 * FrontController, confirmation here; restore additionally needs read-write mode, typed confirm word and a safety backup.
 * Audit/activity rows hold counts and file names only, never archive contents.
 */
final class StateBackupController
{
    private const RESTORE_ERRORS = ['state_archive_invalid', 'state_archive_too_large', 'manifest_missing'];

    public static function show(Auth $auth, DatabaseManager $database, string $project, bool $submitted): void
    {
        if ($auth->role() !== 'admin') {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        if ($submitted) {
            $action = View::text('action');
            if ($action === 'state_backup_download') {
                self::download($auth, $database, $project);
            } elseif ($action === 'state_backup_restore') {
                self::restore($auth, $database, $project);
            } else {
                throw new RuntimeException('action_forbidden');
            }
        }
        $result = $_SESSION['state_backup_result'] ?? null;
        unset($_SESSION['state_backup_result']);
        $blocked = ActionPolicy::readOnly() || HaRole::isStandby();
        $confirmWord = WebUiStateArchive::CONFIRM_WORD;
        $maxUploadMb = (int) (WebUiStateArchive::MAX_ARCHIVE_BYTES / 1048576);
        require dirname(__DIR__, 2) . '/views/state-backup.php';
    }

    private static function download(Auth $auth, DatabaseManager $database, string $project): void
    {
        ActionPolicy::confirmation();
        $file = sys_get_temp_dir() . '/smf-webui-state-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(4)) . '.tar';
        WebUiStateArchive::checkpoint($database);
        try {
            $created = WebUiStateArchive::create($project, $file);
        } catch (Throwable) {
            @unlink($file);
            $database->record($auth->username(), 'webui', 'state_backup_download', basename($file), false, ['reason' => 'create_failed']);
            throw new RuntimeException('state_backup_failed');
        }
        $name = 'smf-webui-state-' . gmdate('Ymd\THis\Z') . '.tar';
        $database->record($auth->username(), 'webui', 'state_backup_download', $name, true, [
            'files' => $created['files'],
            'bytes' => $created['bytes'],
        ]);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/x-tar');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . (string) $created['bytes']);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        session_write_close();
        readfile($file);
        @unlink($file);
        exit;
    }

    private static function restore(Auth $auth, DatabaseManager $database, string $project): void
    {
        $upload = $_FILES['archive'] ?? null;
        $name = is_array($upload) && is_string($upload['name'] ?? null) ? basename(str_replace('\\', '/', $upload['name'])) : '';
        $blockedBy = HaRole::isStandby() ? 'ha_standby_read_only' : (ActionPolicy::readOnly() ? 'read_only_notice' : null);
        if ($blockedBy !== null) {
            $database->record($auth->username(), 'webui', 'state_backup_restore', $name, false, ['reason' => $blockedBy]);
            throw new RuntimeException($blockedBy);
        }
        ActionPolicy::confirmation();
        if (($_POST['confirm_overwrite'] ?? '') !== '1') {
            throw new RuntimeException('confirmation_required');
        }
        $typed = $_POST['confirm_text'] ?? '';
        if (!is_string($typed) || !hash_equals(WebUiStateArchive::CONFIRM_WORD, trim($typed))) {
            throw new RuntimeException('state_backup_confirm_text_invalid');
        }
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException('state_backup_upload_failed');
        }
        if (!str_ends_with(strtolower($name), '.tar')) {
            throw new RuntimeException('state_backup_invalid_archive');
        }
        if ((int) ($upload['size'] ?? 0) > WebUiStateArchive::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('state_archive_too_large');
        }
        $tmp = sys_get_temp_dir() . '/smf-ui-restore-' . bin2hex(random_bytes(8)) . '.tar';
        if (!move_uploaded_file((string) $upload['tmp_name'], $tmp)) {
            throw new RuntimeException('state_backup_upload_failed');
        }
        try {
            $paths = WebUiStateArchive::paths($project);
            // Validate before touching anything, then keep a safety copy of the current state.
            WebUiStateArchive::validateEntries($tmp);
            $safety = rtrim($paths['state'], '/\\') . '/backups/smf-webui-pre-restore-' . gmdate('Ymd\THis\Z') . '.tar';
            WebUiStateArchive::checkpoint($database);
            try {
                WebUiStateArchive::create($project, $safety, $paths);
            } catch (Throwable) {
                throw new RuntimeException('state_backup_failed');
            }
            $skip = WebUiStateArchive::liveDatabasePaths($paths['state'], $database->getDriverType());
            $restored = WebUiStateArchive::restore($project, $tmp, $paths, $skip);
        } catch (Throwable $error) {
            $key = in_array($error->getMessage(), self::RESTORE_ERRORS, true) || $error->getMessage() === 'state_backup_failed'
                ? $error->getMessage() : 'state_restore_failed';
            $database->record($auth->username(), 'webui', 'state_backup_restore', $name, false, ['reason' => $key]);
            throw new RuntimeException($key);
        } finally {
            @unlink($tmp);
        }
        $database->record($auth->username(), 'webui', 'state_backup_restore', $name, true, [
            'count' => count($restored['restored']),
            'skipped' => count($restored['skipped']),
            'webui_version' => $restored['manifest']['webui_version'],
            'safety_backup' => basename($safety),
        ]);
        $_SESSION['notice'] = 'state_backup_restored';
        $_SESSION['state_backup_result'] = [
            'count' => count($restored['restored']),
            'skipped' => $restored['skipped'],
            'created_at' => $restored['manifest']['created_at'],
            'webui_version' => $restored['manifest']['webui_version'],
            'safety_backup' => basename($safety),
        ];
        header('Location: ?route=state-backup', true, 303);
        exit;
    }
}
