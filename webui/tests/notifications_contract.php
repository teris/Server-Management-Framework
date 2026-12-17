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
n10Check((int) $schema['version'] === 12, 'schema version 12');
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

n10Check(str_contains((string) file_get_contents($project . '/webui/src/Core/PublicApi.php'), "'notifications'"), 'api notifications');
n10Check(is_file($project . '/webui/public/ui/notifications.js'), 'notifications.js');
n10Check(is_file($project . '/docs/de/notifications.html') && is_file($project . '/docs/en/notifications.html'), 'docs de/en');

echo "Notifications contracts passed.\n";
