<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, DatabaseManager, EventBus, NotificationCenter, UiState, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function n10Check(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Notifications contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-n10-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
n10Check((int) $schema['version'] >= 16, 'schema version >= 16');
n10Check(version_compare(WebUiVersion::VERSION, '5.0.5', '>='), 'webui >= 5.0.5');
n10Check(isset($schema['tables']['webui_notifications'], $schema['tables']['webui_notification_reads']), 'notification tables');

$usersFile = $temp . '/users.json';
file_put_contents($usersFile, json_encode([
    'n10user' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));
$auth = Auth::fromFile($usersFile, $temp);
n10Check($auth->bindApiUser('n10user'), 'bind user');

$eventId = EventBus::emit($database, 'webhook.test', 'n10user', '', 'endpoint', [
    'password' => 'must-redact',
    'ok' => true,
]);
$prefs = UiState::preferences($database, 'n10user');
$feed = NotificationCenter::feed($database, $auth, $prefs, 20);
n10Check($feed['unread'] >= 1, 'unread after ingest');
n10Check($feed['items'] !== [], 'items present');
$bodyJson = json_encode($feed['items'][0]['body']);
n10Check(!str_contains((string) $bodyJson, 'must-redact'), 'notification body redacted');
n10Check(($feed['items'][0]['source_event_id'] ?? null) === $eventId, 'source event linked');

$id = (string) $feed['items'][0]['id'];
n10Check(NotificationCenter::markRead($database, 'n10user', $id), 'mark read');
$feed2 = NotificationCenter::feed($database, $auth, $prefs, 20);
$matched = array_values(array_filter($feed2['items'], static fn ($row) => $row['id'] === $id));
n10Check($matched !== [] && $matched[0]['read'] === true, 'read flag');

$muted = UiState::savePreferences($database, 'n10user', ['notifications_muted' => ['webhook.test']]);
n10Check(in_array('webhook.test', $muted['notifications_muted'], true), 'mute saved');
$feedMuted = NotificationCenter::feed($database, $auth, $muted, 20);
foreach ($feedMuted['items'] as $row) {
    n10Check($row['type'] !== 'webhook.test', 'muted type hidden');
}

n10Check(UiState::normalizeClockTime('08:00:00', false) === '08:00', 'HTML time with seconds normalized');
n10Check(UiState::normalizeClockTime('', true) === '', 'empty quiet hours allowed');
$clockOk = UiState::savePreferences($database, 'n10user', [
    'notifications_digest_time' => '09:30:00',
    'quiet_hours_start' => '22:00:00',
    'quiet_hours_end' => '06:15:00',
]);
n10Check($clockOk['notifications_digest_time'] === '09:30'
    && $clockOk['quiet_hours_start'] === '22:00'
    && $clockOk['quiet_hours_end'] === '06:15', 'prefs accept HH:MM:SS from browsers');
n10Check(NotificationCenter::muteLabelKey('certificate.expiry.critical') === 'notifications_mute_certificate_expiry_critical', 'mute label key');
foreach (NotificationCenter::MUTE_TYPES as $muteType) {
    $labelKey = NotificationCenter::muteLabelKey($muteType);
    foreach (['de', 'en'] as $language) {
        \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
        n10Check(\Smf\WebUi\Core\t($labelKey) !== $labelKey && !str_contains(\Smf\WebUi\Core\t($labelKey), $muteType), $language . ' human mute label for ' . $muteType);
    }
}
$settingsPhp = (string) file_get_contents($project . '/webui/views/settings.php');
n10Check(str_contains($settingsPhp, 'muteLabelKey') && !str_contains($settingsPhp, "notifications_mute_type', ['type'"), 'settings uses human mute labels');
n10Check(str_contains($settingsPhp, 'notifications-quiet-hours') && str_contains($settingsPhp, '<select name="quiet_hours_tz"'), 'quiet hours timezone select');
n10Check(str_contains($settingsPhp, 'settings-stack') && str_contains($settingsPhp, 'form-grid-compact'), 'notifications prefs stacked layout');
$toastJs = (string) file_get_contents($project . '/webui/public/ui/notifications.js');
n10Check(str_contains($toastJs, 'seen.delete'), 'toast seen respects toastable toggle');
foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['notifications_quiet_title', 'notifications_quiet_help', 'notifications_quiet_tz_help'] as $key) {
        n10Check(\Smf\WebUi\Core\t($key) !== $key && trim(\Smf\WebUi\Core\t($key)) !== '', $language . ':' . $key);
    }
}

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$quietPrefs = UiState::savePreferences($database, 'n10user', [
    'notifications_muted' => [],
    'quiet_hours_start' => $now->modify('-5 minutes')->format('H:i'),
    'quiet_hours_end' => $now->modify('+5 minutes')->format('H:i'),
    'quiet_hours_tz' => 'UTC',
    'notifications_toasts' => true,
]);
n10Check(NotificationCenter::inQuietHours($quietPrefs) === true, 'quiet hours active');
$quietFeed = NotificationCenter::feed($database, $auth, $quietPrefs, 5);
n10Check($quietFeed['quiet'] === true && $quietFeed['toastable'] === false, 'toasts suppressed in quiet hours');

EventBus::emit($database, 'provider.health', 'system', 'proxmox', 'proxmox', ['ok' => false, 'error' => 'provider_error']);
$healthFeed = NotificationCenter::feed($database, $auth, UiState::preferences($database, 'n10user'), 50);
$health = array_values(array_filter($healthFeed['items'], static fn ($row) => $row['type'] === 'provider.health'));
n10Check($health !== [], 'provider.health ingested');

// D3 channels + daily digest
use Smf\WebUi\Core\{MailDelivery, NotificationDigest, UserStore};

n10Check(version_compare(WebUiVersion::VERSION, '5.3.4', '>='), 'webui >= 5.3.4');
$defaults = UiState::preferences($database, 'd3-new');
n10Check($defaults['notifications_push'] === true && $defaults['notifications_email'] === false
    && $defaults['notifications_webhook'] === false && $defaults['notifications_digest'] === false
    && $defaults['notifications_digest_time'] === '08:00', 'channel defaults keep push on');
$badTime = false;
try {
    UiState::savePreferences($database, 'd3-new', ['notifications_digest_time' => '25:99']);
} catch (RuntimeException) {
    $badTime = true;
}
n10Check($badTime, 'digest time validated');
$flags = UiState::savePreferences($database, 'd3-new', ['notifications_push' => false, 'notifications_email' => '1', 'notifications_digest' => true]);
n10Check($flags['notifications_push'] === false && $flags['notifications_email'] === true && $flags['notifications_digest'] === true, 'channel flags saved as booleans');
n10Check($flags['notifications_muted'] === [] && $flags['quiet_hours_tz'] === 'UTC', 'mute and quiet hours untouched');

$channelFeed = NotificationCenter::feed($database, $auth, $flags, 5);
foreach (['inbox', 'push', 'email', 'webhook', 'digest'] as $channel) {
    n10Check(isset($channelFeed['channels'][$channel]), 'feed channels.' . $channel);
}
n10Check($channelFeed['channels']['inbox']['enabled'] === true && $channelFeed['channels']['push']['enabled'] === false
    && $channelFeed['channels']['email']['enabled'] === true && $channelFeed['channels']['digest']['enabled'] === true, 'feed reflects user flags');
n10Check(!str_contains((string) json_encode($channelFeed['channels']), 'password'), 'channel info has no secrets');

putenv('SMF_WEBUI_MAIL_ENABLED=');
n10Check(MailDelivery::enabled() === false, 'mail disabled by default');
n10Check(NotificationCenter::feed($database, $auth, $flags, 5)['channels']['email']['available'] === false, 'email unavailable without env');

UiState::savePreferences($database, 'd3-new', ['notifications_digest' => false]);
$d3Users = $temp . '/d3-users.json';
file_put_contents($d3Users, json_encode([
    'd3user' => ['role' => 'viewer', 'enabled' => true, 'email' => 'digest@example.test', 'password_hash' => 'x'],
    'd3quiet' => ['role' => 'viewer', 'enabled' => true, 'email' => 'quiet@example.test', 'password_hash' => 'x'],
], JSON_THROW_ON_ERROR));
$d3Store = new UserStore($d3Users);
$tickNow = time() + 5;
UiState::savePreferences($database, 'd3user', [
    'notifications_digest' => true, 'notifications_digest_time' => '00:00', 'notifications_email' => true,
    'notifications_webhook' => true, 'notifications_muted' => ['webhook.test'],
]);
$utcNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));
UiState::savePreferences($database, 'd3quiet', [
    'notifications_digest' => true, 'notifications_digest_time' => '00:00',
    'quiet_hours_start' => $utcNow->modify('-5 minutes')->format('H:i'),
    'quiet_hours_end' => $utcNow->modify('+30 minutes')->format('H:i'),
    'quiet_hours_tz' => 'UTC',
]);
NotificationCenter::create($database, 'd3user', 'analytics.kpi', 'warning', 'notification_analytics_kpi', ['n' => 1], '?route=opensearch');
NotificationCenter::create($database, 'd3user', 'analytics.kpi', 'warning', 'notification_analytics_kpi', ['n' => 2], '?route=opensearch');
NotificationCenter::create($database, 'd3user', 'provider.health', 'danger', 'notification_provider_health', ['n' => 3], '?route=connections');
$summary = NotificationDigest::aggregate($database, 'd3user', UiState::preferences($database, 'd3user'), 0);
n10Check(($summary['types']['analytics.kpi'] ?? 0) === 2 && $summary['severity'] === 'danger', 'aggregate groups unread by type');
n10Check(!isset($summary['types']['webhook.test']), 'aggregate respects mute');
n10Check(NotificationDigest::due(['notifications_digest' => false], $tickNow, null) === false, 'digest off is never due');
n10Check(NotificationDigest::due(['notifications_digest' => true, 'notifications_digest_time' => '00:00'], $tickNow, null) === true, 'digest due without previous run');
n10Check(NotificationDigest::due(['notifications_digest' => true, 'notifications_digest_time' => '00:00'], $tickNow, gmdate('Y-m-d', $tickNow)) === false, 'digest runs once per local day');

putenv('SMF_WEBUI_MAIL_ENABLED=1');
putenv('SMF_WEBUI_MAIL_FROM=smf@example.test');
$sent = [];
MailDelivery::$sender = static function (string $to, string $subject, string $body, string $headers) use (&$sent): bool {
    $sent[] = compact('to', 'subject', 'body', 'headers');
    return true;
};
n10Check(MailDelivery::enabled() === true, 'mail enabled via env');
$tick = NotificationDigest::tick($database, $d3Store, $tickNow);
n10Check($tick['digests'] === 1 && $tick['mails'] === 1 && $tick['webhooks'] === 1 && $tick['deferred'] === 1, 'digest tick delivered once, quiet hours deferred');
n10Check(count($sent) === 1 && $sent[0]['to'] === 'digest@example.test' && !str_contains($sent[0]['headers'], "\n\n"), 'one digest mail to profile address');
n10Check(str_contains($sent[0]['body'], 'analytics.kpi: 2'), 'mail lists aggregated types');
$d3Auth = new Auth(['d3user' => ['role' => 'viewer', 'enabled' => true, 'password_hash' => 'x', 'session_version' => 'v']], $temp);
n10Check($d3Auth->bindApiUser('d3user'), 'bind digest user');
$digestFeed = NotificationCenter::feed($database, $d3Auth, UiState::preferences($database, 'd3user'), 50);
$digestRows = array_values(array_filter($digestFeed['items'], static fn ($row) => $row['type'] === NotificationDigest::TYPE));
n10Check(count($digestRows) === 1 && (int) ($digestRows[0]['body']['total'] ?? 0) >= 3 && $digestRows[0]['title'] !== 'notification_digest', 'one translated digest inbox notification');
$eventCount = $database->getConnection()->query("SELECT COUNT(*) FROM webui_events WHERE type = 'notification.digest'")->fetchColumn();
n10Check((int) $eventCount === 1, 'webhook relay event emitted once');
$again = NotificationDigest::tick($database, $d3Store, $tickNow + 60);
n10Check($again['digests'] === 0 && $again['mails'] === 0, 'second tick same day sends nothing');
MailDelivery::$sender = null;
putenv('SMF_WEBUI_MAIL_ENABLED=');
putenv('SMF_WEBUI_MAIL_FROM=');
n10Check(MailDelivery::send('digest@example.test', 'x', 'y') === false, 'send is a no-op when disabled');
$pushSource = (string) file_get_contents($project . '/webui/src/Core/PushOutbox.php');
n10Check(str_contains($pushSource, "'notifications_push'"), 'push respects channel flag');
$worker = (string) file_get_contents($project . '/webui/bin/event-worker.php');
n10Check(str_contains($worker, 'NotificationDigest::tick'), 'worker runs digest tick');
$env = (string) file_get_contents($project . '/config/webui.env.example');
n10Check(str_contains($env, 'SMF_WEBUI_MAIL_ENABLED') && !preg_match('/SMF_WEBUI_MAIL_\w*(PASSWORD|SECRET)\w*=\S/', $env), 'env example documents mail flags without secrets');
foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['notifications_channels_title', 'notifications_channel_push', 'notifications_channel_email', 'notifications_channel_webhook', 'notifications_digest', 'notifications_digest_time', 'notification_digest', 'notification_digest_mail_intro'] as $key) {
        n10Check(\Smf\WebUi\Core\t($key) !== $key && trim(\Smf\WebUi\Core\t($key)) !== '', $language . ':' . $key);
    }
}

n10Check(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), "'notifications'"), 'api notifications');
n10Check(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), 'MailDelivery::enabled($database)'), 'capabilities expose notification channels');
n10Check(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), 'mail_modes'), 'capabilities list mail modes');
n10Check(is_file($project . '/webui/public/ui/notifications.js'), 'notifications.js');
n10Check(is_file($project . '/docs/de/notifications.html') && is_file($project . '/docs/en/notifications.html'), 'docs de/en');

echo "Notifications contracts passed.\n";
