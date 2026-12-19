<?php
declare(strict_types=1);

use Smf\WebUi\Core\{DatabaseManager, MailDelivery, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function mailCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Mail delivery contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-mail-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');
putenv('SMF_WEBUI_MAIL_ENABLED=');
putenv('SMF_WEBUI_MAIL_FROM=');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);

mailCheck(version_compare(WebUiVersion::VERSION, '5.6.5', '>='), 'webui >= 5.6.5');
mailCheck(MailDelivery::enabled($database) === false, 'disabled by default without settings/env');

$defaults = MailDelivery::settings($database);
mailCheck($defaults['mode'] === 'disabled', 'default mode disabled');

mailCheck(MailDelivery::transportHint(587, 'ssl') === 'mail_smtp_hint_587_starttls', 'hint ssl@587');
mailCheck(MailDelivery::transportHint(465, 'tls') === 'mail_smtp_hint_465_ssl', 'hint tls@465');
mailCheck(MailDelivery::transportHint(587, 'tls') === null, 'no hint for tls@587');
$kept = MailDelivery::normalizeTransport(['smtp_port' => 587, 'smtp_encryption' => 'ssl']);
mailCheck(($kept['smtp_encryption'] ?? '') === 'ssl', 'normalizeTransport does not rewrite encryption');

$sent = [];
MailDelivery::$sender = static function (string $to, string $subject, string $body, string $headers) use (&$sent): bool {
    $sent[] = compact('to', 'subject', 'body', 'headers');
    return true;
};

MailDelivery::saveSettings($database, [
    'mode' => 'local',
    'from' => 'noreply@example.test',
    'from_name' => 'SMF Test',
    'reply_to' => 'ops@example.test',
    'subject_prefix' => '[TEST]',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_password' => '',
]);
$saved = MailDelivery::settings($database);
mailCheck($saved['mode'] === 'local' && $saved['from'] === 'noreply@example.test', 'local mode saved');
mailCheck(MailDelivery::enabled($database) === true, 'enabled after local save');
mailCheck(MailDelivery::send('user@example.test', 'Hello', "Body\nline", $database) === true, 'local send via seam');
mailCheck(count($sent) === 1 && $sent[0]['to'] === 'user@example.test', 'recipient is profile/test address');
mailCheck(str_contains($sent[0]['headers'], 'From:') && str_contains($sent[0]['headers'], 'Reply-To: ops@example.test'), 'from and reply-to headers');
mailCheck(!str_contains(strtolower($sent[0]['headers'] . $sent[0]['body']), 'smtp_password'), 'no password leak');

$localProbe = MailDelivery::probe($database, [
    'mode' => 'local',
    'from' => 'noreply@example.test',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
]);
mailCheck(($localProbe['ok'] ?? false) === true, 'local probe ok');

$sent = [];
MailDelivery::sendTest($database, [
    'mode' => 'local',
    'from' => 'preview@example.test',
    'from_name' => 'Preview',
    'reply_to' => '',
    'subject_prefix' => '[PRE]',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_password' => '',
], 'admin@example.test');
mailCheck(count($sent) === 1 && $sent[0]['to'] === 'admin@example.test', 'test send uses candidate without permanent save of from');
$afterTest = MailDelivery::settings($database);
mailCheck($afterTest['from'] === 'noreply@example.test', 'test send does not persist candidate from');

MailDelivery::saveSettings($database, [
    'mode' => 'smtp',
    'from' => 'smtp@example.test',
    'from_name' => '',
    'reply_to' => '',
    'subject_prefix' => '[SMF]',
    'smtp_host' => 'smtp.example.test',
    'smtp_port' => '587',
    'smtp_encryption' => 'ssl',
    'smtp_username' => 'mailuser',
    'smtp_password' => 's3cret-pass',
]);
$smtp = MailDelivery::settings($database);
mailCheck($smtp['mode'] === 'smtp' && $smtp['has_smtp_password'] === true && $smtp['smtp_host'] === 'smtp.example.test', 'smtp settings public view');
mailCheck(($smtp['smtp_encryption'] ?? '') === 'ssl' && (int) ($smtp['smtp_port'] ?? 0) === 587, 'user encryption choice preserved on save');
$raw = $database->setting(MailDelivery::SETTING_KEY, []);
mailCheck(is_array($raw) && ($raw['smtp_encryption'] ?? '') === 'ssl', 'stored encryption kept as chosen');
mailCheck(is_array($raw) && is_string($raw['smtp_password'] ?? null) && $raw['smtp_password'] !== '', 'smtp password stored when set');
mailCheck(!isset($smtp['smtp_password']), 'public settings omit password field');
mailCheck(!str_contains(json_encode($smtp, JSON_THROW_ON_ERROR), 's3cret-pass'), 'public settings never echo plaintext password');

MailDelivery::$smtpProbe = static function (array $settings): array {
    return [
        'ok' => true,
        'error' => '',
        'steps' => [
            ['id' => 'connect', 'ok' => true, 'error' => ''],
            ['id' => 'greeting', 'ok' => true, 'error' => ''],
            ['id' => 'ehlo', 'ok' => true, 'error' => ''],
            ['id' => 'implicit_tls', 'ok' => true, 'error' => ''],
            ['id' => 'auth', 'ok' => true, 'error' => ''],
        ],
    ];
};
$probe = MailDelivery::probe($database, [
    'mode' => 'smtp',
    'from' => 'smtp@example.test',
    'smtp_host' => 'smtp.example.test',
    'smtp_port' => '587',
    'smtp_encryption' => 'ssl',
    'smtp_username' => 'mailuser',
    'smtp_password' => '',
]);
mailCheck(($probe['ok'] ?? false) === true, 'smtp probe via seam');
mailCheck(($probe['hint'] ?? null) === 'mail_smtp_hint_587_starttls', 'probe surfaces soft encryption hint');
mailCheck(count($probe['steps'] ?? []) >= 3, 'probe returns steps');

MailDelivery::$smtpProbe = static function (): array {
    return [
        'ok' => false,
        'error' => 'mail_smtp_auth_failed',
        'steps' => [
            ['id' => 'connect', 'ok' => true, 'error' => ''],
            ['id' => 'ehlo', 'ok' => true, 'error' => ''],
            ['id' => 'auth', 'ok' => false, 'error' => 'mail_smtp_auth_failed'],
        ],
    ];
};
$failProbe = MailDelivery::probe($database, [
    'mode' => 'smtp',
    'from' => 'smtp@example.test',
    'smtp_host' => 'smtp.example.test',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => 'mailuser',
    'smtp_password' => '',
]);
mailCheck(($failProbe['ok'] ?? true) === false && ($failProbe['error'] ?? '') === 'mail_smtp_auth_failed', 'probe reports auth failure');

try {
    MailDelivery::sendTest($database, [
        'mode' => 'smtp',
        'from' => 'smtp@example.test',
        'smtp_host' => 'smtp.example.test',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',
        'smtp_username' => 'mailuser',
        'smtp_password' => '',
    ], 'admin@example.test');
    mailCheck(false, 'sendTest must abort when probe fails');
} catch (RuntimeException $e) {
    mailCheck($e->getMessage() === 'mail_smtp_auth_failed', 'sendTest surfaces probe error');
}

MailDelivery::$smtpProbe = static function (): array {
    return [
        'ok' => true,
        'error' => '',
        'steps' => [['id' => 'ehlo', 'ok' => true, 'error' => '']],
    ];
};
$smtpSent = [];
MailDelivery::$smtpSender = static function (array $settings, string $to, string $subject, string $body) use (&$smtpSent): bool {
    $smtpSent[] = compact('settings', 'to', 'subject', 'body');
    return true;
};
MailDelivery::$sender = null;
mailCheck(MailDelivery::send('dest@example.test', 'SMTP', 'hi', $database) === true, 'smtp send via seam');
mailCheck(count($smtpSent) === 1 && ($smtpSent[0]['settings']['smtp_password'] ?? '') === '***', 'smtp seam redacts password');

MailDelivery::saveSettings($database, [
    'mode' => 'disabled',
    'from' => 'noreply@example.test',
    'from_name' => '',
    'reply_to' => '',
    'subject_prefix' => '[SMF]',
    'smtp_host' => 'smtp.example.test',
    'smtp_port' => '465',
    'smtp_encryption' => 'ssl',
    'smtp_username' => 'mailuser',
    'clear_smtp_password' => '1',
]);
mailCheck(MailDelivery::enabled($database) === false, 'disabled mode');
mailCheck(MailDelivery::settings($database)['has_smtp_password'] === false, 'password cleared');

try {
    MailDelivery::saveSettings($database, ['mode' => 'local', 'from' => 'not-an-email']);
    mailCheck(false, 'invalid from must throw');
} catch (RuntimeException $e) {
    mailCheck($e->getMessage() === 'mail_from_invalid', 'mail_from_invalid');
}

try {
    MailDelivery::saveSettings($database, ['mode' => 'smtp', 'from' => 'ok@example.test', 'smtp_host' => 'bad host']);
    mailCheck(false, 'invalid smtp host must throw');
} catch (RuntimeException $e) {
    mailCheck($e->getMessage() === 'mail_smtp_host_invalid', 'mail_smtp_host_invalid');
}

$settingsPhp = (string) file_get_contents($project . '/webui/views/settings.php');
mailCheck(!str_contains($settingsPhp, 'fn (string $id) use ('), 'settings.php no invalid arrow use()');
mailCheck(str_contains($settingsPhp, 'mail-settings') && str_contains($settingsPhp, 'mail_test'), 'settings UI has mail panel and test');
mailCheck(str_contains($settingsPhp, 'mail_probe') && str_contains($settingsPhp, 'mail_probe_run'), 'settings UI has EHLO probe');
mailCheck(!str_contains($settingsPhp, 'mail_secret_key_missing'), 'settings UI has no DATA_KEY scare alert');
mailCheck(str_contains($settingsPhp, 'tab=mail') || str_contains($settingsPhp, "'mail'"), 'settings mail tab');
mailCheck(str_contains($settingsPhp, 'settings-tabs') && str_contains($settingsPhp, 'settings_tab_mail'), 'settings uses tabs including mail');
$front = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
mailCheck(str_contains($front, 'mail_save') && str_contains($front, 'mail_test') && str_contains($front, 'mail_probe'), 'front controller mail actions');
mailCheck(str_contains($front, 'catch (Throwable $mailError)'), 'front controller keeps settings page on mail errors');
$profile = (string) file_get_contents($project . '/webui/views/profile-fields.php');
mailCheck(str_contains($profile, 'profile_email_notification_help'), 'profile email help');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach ([
        'mail_settings_title', 'mail_mode_local', 'mail_mode_smtp', 'mail_mode_disabled', 'mail_test_send', 'mail_test_subject',
        'profile_email_notification_help', 'mail_smtp_connect_failed', 'mail_smtp_auth_failed', 'mail_smtp_tls_failed',
        'mail_probe_run', 'mail_probe_ok', 'mail_probe_step_ehlo', 'mail_probe_step_auth', 'mail_smtp_hint_587_starttls',
        'mail_save_help', 'mail_probe_help',
    ] as $key) {
        mailCheck(\Smf\WebUi\Core\t($key) !== $key && trim(\Smf\WebUi\Core\t($key)) !== '', $language . ':' . $key);
    }
}

mailCheck(is_file($project . '/docs/de/notifications.html') && is_file($project . '/docs/en/notifications.html'), 'docs de/en');
$de = (string) file_get_contents($project . '/docs/de/notifications.html');
$en = (string) file_get_contents($project . '/docs/en/notifications.html');
mailCheck(str_contains($de, 'EHLO') || str_contains($de, 'SMTP prüfen'), 'de docs mention EHLO probe');
mailCheck(str_contains($en, 'EHLO') || str_contains($en, 'Check SMTP'), 'en docs mention EHLO probe');

MailDelivery::$sender = null;
MailDelivery::$smtpSender = null;
MailDelivery::$smtpProbe = null;
echo "Mail delivery contracts passed.\n";
