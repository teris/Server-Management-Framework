<?php
declare(strict_types=1);

/**
 * Processes queued async jobs and webhook outbox deliveries.
 * Usage: php webui/bin/event-worker.php
 * Timer example: deploy/debian13/smf-event-worker.timer.example
 */

use Smf\WebUi\Core\{AsyncJobs, DatabaseManager, DataRetention, NotificationDigest, OutboxWorker, PushOutbox, RequestHistory, ScheduledReports};

require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
umask(0077);
$project = dirname(__DIR__, 2);
$state = getenv('SMF_WEBUI_STATE_DIR') ?: $project . '/var/webui';
try {
    $database = DatabaseManager::fromEnvironment($state);
    $database->migrate($project);
    $lock = fopen($state . '/event-worker.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        fwrite(STDOUT, json_encode(['ok' => true, 'skipped' => 'locked'], JSON_THROW_ON_ERROR) . "\n");
        exit(0);
    }

    $jobs = 0;
    $jobResults = [];
    while ($job = AsyncJobs::claimNext($database)) {
        $jobs++;
        try {
            if ($job['action'] === 'outbox.deliver') {
                $result = OutboxWorker::tick($database, 25);
                AsyncJobs::finish($database, $job['id'], 'success', $result);
                $jobResults[] = ['id' => $job['id'], 'action' => $job['action'], 'result' => $result];
            } elseif ($job['action'] === 'demo.echo') {
                AsyncJobs::finish($database, $job['id'], 'success', ['echo' => RequestHistory::redact($job['detail'])]);
                $jobResults[] = ['id' => $job['id'], 'action' => $job['action'], 'result' => 'echo'];
            } elseif ($job['action'] === 'retention.prune') {
                $result = DataRetention::tick($database, true);
                AsyncJobs::finish($database, $job['id'], 'success', $result);
                $jobResults[] = ['id' => $job['id'], 'action' => $job['action'], 'result' => $result];
            } else {
                AsyncJobs::finish($database, $job['id'], 'error', ['error' => 'unknown_job_action']);
                $jobResults[] = ['id' => $job['id'], 'action' => $job['action'], 'result' => 'unknown'];
            }
        } catch (Throwable $error) {
            AsyncJobs::finish($database, $job['id'], 'error', ['error' => 'job_failed']);
            $jobResults[] = ['id' => $job['id'], 'action' => $job['action'], 'result' => 'error'];
        }
        if ($jobs >= 20) {
            break;
        }
    }

    // Always drain due outbox even without queued jobs (timer cadence).
    $outbox = OutboxWorker::tick($database, 25);
    $push = PushOutbox::tick($database, 25);
    try {
        $digest = NotificationDigest::tick($database);
    } catch (Throwable) {
        $digest = ['error' => 'digest_failed'];
    }
    try {
        $reports = ScheduledReports::tick($database);
    } catch (Throwable) {
        $reports = ['error' => 'reports_failed'];
    }
    $retention = DataRetention::tick($database);

    fwrite(STDOUT, json_encode([
        'ok' => true,
        'jobs' => $jobs,
        'job_results' => $jobResults,
        'outbox' => $outbox,
        'push' => $push,
        'digest' => $digest,
        'reports' => $reports,
        'retention' => $retention,
        'finished_at' => gmdate('c'),
    ], JSON_THROW_ON_ERROR) . "\n");
    flock($lock, LOCK_UN);
    fclose($lock);
} catch (Throwable) {
    fwrite(STDERR, "Event worker failed; check configuration and database.\n");
    exit(1);
}
