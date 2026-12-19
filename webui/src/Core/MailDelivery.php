<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * Notification mail transport for the PHP WebUI (base install).
 *
 * Admin Settings → Mail:
 *   - disabled
 *   - local  → PHP mail() / sendmail (php.ini)
 *   - smtp   → direct SMTP; password sealed via SecretAtRest when SMF_WEBUI_DATA_KEY is set
 *
 * Recipients for user notifications always come from the user profile e-mail.
 * Legacy env SMF_WEBUI_MAIL_* remains a bootstrap fallback when no DB row exists.
 */
final class MailDelivery
{
    public const SETTING_KEY = 'mail_delivery';
    public const MODES = ['disabled', 'local', 'smtp'];

    /** @var (callable(string,string,string,string):bool)|null test seam: (to, subject, body, headers) */
    public static $sender = null;

    /** @var (callable(array,string,string,string):bool)|null SMTP test seam */
    public static $smtpSender = null;

    /** @var (callable(array):array)|null SMTP probe test seam */
    public static $smtpProbe = null;

    /** @var array<string,mixed>|null temporary override for test-send without persisting */
    private static ?array $override = null;

    /** Last transport failure key (no secrets) for UI after silent false returns. */
    private static string $lastError = '';

    public static function lastError(): string
    {
        return self::$lastError;
    }

    /** @return array{mode:string,from:string,from_name:string,reply_to:string,subject_prefix:string,smtp_host:string,smtp_port:int,smtp_encryption:string,smtp_username:string,has_smtp_password:bool} */
    public static function settings(?DatabaseManager $database = null): array
    {
        if (self::$override !== null) {
            return self::publicView(self::$override);
        }
        $raw = self::loadRaw($database);
        if ($raw === null) {
            return self::envFallback();
        }
        return self::publicView($raw);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{mode:string,from:string,from_name:string,reply_to:string,subject_prefix:string,smtp_host:string,smtp_port:int,smtp_encryption:string,smtp_username:string,has_smtp_password:bool}
     */
    public static function saveSettings(DatabaseManager $database, array $input): array
    {
        $payload = self::normalizeInput($input, self::loadRaw($database) ?? []);
        $database->saveSetting(self::SETTING_KEY, $payload);
        return self::publicView($payload);
    }

    public static function enabled(?DatabaseManager $database = null): bool
    {
        $settings = self::settings($database);
        return $settings['mode'] !== 'disabled' && $settings['from'] !== '';
    }

    public static function from(?DatabaseManager $database = null): string
    {
        return self::settings($database)['from'];
    }

    public static function validAddress(string $address): bool
    {
        return $address !== '' && strlen($address) <= 254 && !preg_match('/[\r\n]/', $address)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function send(string $to, string $subject, string $body, ?DatabaseManager $database = null): bool
    {
        self::$lastError = '';
        if (!self::validAddress($to)) {
            self::$lastError = 'mail_test_recipient_invalid';
            return false;
        }
        $raw = self::$override ?? self::loadRaw($database);
        if ($raw === null) {
            $view = self::envFallback();
            $raw = [
                'mode' => $view['mode'],
                'from' => $view['from'],
                'from_name' => $view['from_name'],
                'reply_to' => $view['reply_to'],
                'subject_prefix' => $view['subject_prefix'],
                'smtp_host' => '',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'smtp_username' => '',
                'smtp_password' => '',
            ];
        }
        $settings = self::publicView($raw);
        if ($settings['mode'] === 'disabled' || $settings['from'] === '') {
            self::$lastError = 'mail_disabled';
            return false;
        }
        $prefix = $settings['subject_prefix'];
        $subject = trim(preg_replace('/[\r\n]+/', ' ', ($prefix !== '' ? $prefix . ' ' : '') . $subject) ?? '');
        $subject = substr($subject, 0, 200);
        $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $fromHeader = $settings['from_name'] !== ''
            ? '=?UTF-8?B?' . base64_encode($settings['from_name']) . '?= <' . $settings['from'] . '>'
            : $settings['from'];
        $headers = 'From: ' . $fromHeader . "\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n"
            . 'X-SMF-Notification: mail';
        if ($settings['reply_to'] !== '') {
            $headers .= "\r\nReply-To: " . $settings['reply_to'];
        }
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        if (self::$sender !== null) {
            return (bool) (self::$sender)($to, $encoded, $body, $headers);
        }
        if ($settings['mode'] === 'smtp') {
            return self::sendSmtp($raw, $to, $encoded, $body, $headers);
        }
        $ok = @mail($to, $encoded, $body, $headers);
        if (!$ok) {
            self::$lastError = 'mail_local_failed';
        }
        return $ok;
    }

    /**
     * Send a test message using candidate form values without writing them permanently.
     * SMTP mode always runs an EHLO/AUTH probe first.
     * @param array<string,mixed> $candidate
     */
    public static function sendTest(DatabaseManager $database, array $candidate, string $to, bool $skipProbe = false): bool
    {
        if (!self::validAddress($to)) {
            throw new \RuntimeException('mail_test_recipient_invalid');
        }
        $payload = self::normalizeInput($candidate, self::loadRaw($database) ?? []);
        if (($payload['mode'] ?? 'disabled') === 'disabled') {
            throw new \RuntimeException('mail_disabled');
        }
        if (!self::validAddress((string) ($payload['from'] ?? ''))) {
            throw new \RuntimeException('mail_from_invalid');
        }
        if (!$skipProbe && ($payload['mode'] ?? '') === 'smtp') {
            $probe = self::probe($database, $candidate);
            if (!($probe['ok'] ?? false)) {
                throw new \RuntimeException((string) ($probe['error'] !== '' ? $probe['error'] : 'mail_smtp_probe_failed'));
            }
        }
        self::$override = $payload;
        try {
            $ok = self::send($to, t('mail_test_subject'), t('mail_test_body'), $database);
            if (!$ok) {
                throw new \RuntimeException(self::$lastError !== '' ? self::$lastError : 'mail_test_failed');
            }
            return true;
        } finally {
            self::$override = null;
        }
    }

    /**
     * Functional SMTP check (connect → greeting → EHLO → optional STARTTLS → optional AUTH).
     * Uses form candidate values and never persists them.
     *
     * @param array<string,mixed> $candidate
     * @return array{
     *   ok:bool,
     *   error:string,
     *   mode:string,
     *   host:string,
     *   port:int,
     *   encryption:string,
     *   hint:?string,
     *   steps:list<array{id:string,ok:bool,error:string}>
     * }
     */
    public static function probe(DatabaseManager $database, array $candidate): array
    {
        $payload = self::normalizeInput($candidate, self::loadRaw($database) ?? []);
        $mode = (string) ($payload['mode'] ?? 'disabled');
        $empty = [
            'ok' => false,
            'error' => '',
            'mode' => $mode,
            'host' => (string) ($payload['smtp_host'] ?? ''),
            'port' => (int) ($payload['smtp_port'] ?? 587),
            'encryption' => (string) ($payload['smtp_encryption'] ?? 'tls'),
            'hint' => self::transportHint((int) ($payload['smtp_port'] ?? 587), (string) ($payload['smtp_encryption'] ?? 'tls')),
            'steps' => [],
        ];
        if ($mode === 'disabled') {
            $empty['error'] = 'mail_disabled';
            return $empty;
        }
        if ($mode === 'local') {
            $ok = self::validAddress((string) ($payload['from'] ?? ''));
            return [
                'ok' => $ok,
                'error' => $ok ? '' : 'mail_from_invalid',
                'mode' => 'local',
                'host' => '',
                'port' => 0,
                'encryption' => 'none',
                'hint' => null,
                'steps' => [['id' => 'local', 'ok' => $ok, 'error' => $ok ? '' : 'mail_from_invalid']],
            ];
        }
        return self::probeSmtp($payload);
    }

    /**
     * Soft advice only — never rewrite the user’s chosen encryption.
     */
    public static function transportHint(int $port, string $enc): ?string
    {
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            return null;
        }
        if ($port === 465 && $enc === 'tls') {
            return 'mail_smtp_hint_465_ssl';
        }
        if (in_array($port, [25, 587, 2525], true) && $enc === 'ssl') {
            return 'mail_smtp_hint_587_starttls';
        }
        return null;
    }

    /**
     * Sanitize port/enc enums without changing the user’s encryption choice.
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public static function normalizeTransport(array $raw): array
    {
        $port = max(1, min(65535, (int) ($raw['smtp_port'] ?? 587)));
        $enc = (string) ($raw['smtp_encryption'] ?? 'tls');
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            $enc = 'tls';
        }
        $raw['smtp_port'] = $port;
        $raw['smtp_encryption'] = $enc;
        return $raw;
    }

    /** @return array<string,mixed>|null */
    private static function loadRaw(?DatabaseManager $database): ?array
    {
        if ($database === null) {
            return null;
        }
        try {
            $stored = $database->setting(self::SETTING_KEY, null);
        } catch (\Throwable) {
            return null;
        }
        return is_array($stored) ? $stored : null;
    }

    /** @return array{mode:string,from:string,from_name:string,reply_to:string,subject_prefix:string,smtp_host:string,smtp_port:int,smtp_encryption:string,smtp_username:string,has_smtp_password:bool} */
    private static function envFallback(): array
    {
        $envOn = getenv('SMF_WEBUI_MAIL_ENABLED');
        $enabled = ($envOn === '1' || strcasecmp((string) $envOn, 'true') === 0);
        $from = trim((string) (getenv('SMF_WEBUI_MAIL_FROM') ?: ''));
        return [
            'mode' => ($enabled && self::validAddress($from)) ? 'local' : 'disabled',
            'from' => self::validAddress($from) ? $from : '',
            'from_name' => '',
            'reply_to' => '',
            'subject_prefix' => trim((string) (getenv('SMF_WEBUI_MAIL_SUBJECT_PREFIX') ?: '[SMF]')),
            'smtp_host' => '',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'has_smtp_password' => false,
        ];
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{mode:string,from:string,from_name:string,reply_to:string,subject_prefix:string,smtp_host:string,smtp_port:int,smtp_encryption:string,smtp_username:string,has_smtp_password:bool}
     */
    private static function publicView(array $raw): array
    {
        $raw = self::normalizeTransport($raw);
        $mode = (string) ($raw['mode'] ?? 'disabled');
        if (!in_array($mode, self::MODES, true)) {
            $mode = 'disabled';
        }
        $from = is_string($raw['from'] ?? null) ? trim($raw['from']) : '';
        $reply = is_string($raw['reply_to'] ?? null) ? trim($raw['reply_to']) : '';
        return [
            'mode' => $mode,
            'from' => self::validAddress($from) ? $from : '',
            'from_name' => is_string($raw['from_name'] ?? null) ? mb_substr(trim($raw['from_name']), 0, 80) : '',
            'reply_to' => self::validAddress($reply) ? $reply : '',
            'subject_prefix' => is_string($raw['subject_prefix'] ?? null) ? mb_substr(trim($raw['subject_prefix']), 0, 40) : '[SMF]',
            'smtp_host' => is_string($raw['smtp_host'] ?? null) ? mb_substr(trim($raw['smtp_host']), 0, 255) : '',
            'smtp_port' => (int) $raw['smtp_port'],
            'smtp_encryption' => (string) $raw['smtp_encryption'],
            'smtp_username' => is_string($raw['smtp_username'] ?? null) ? mb_substr(trim($raw['smtp_username']), 0, 190) : '',
            'has_smtp_password' => is_string($raw['smtp_password'] ?? null) && $raw['smtp_password'] !== '',
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed> $existing
     * @return array<string,mixed>
     */
    private static function normalizeInput(array $input, array $existing): array
    {
        $mode = (string) ($input['mode'] ?? ($existing['mode'] ?? 'disabled'));
        if (!in_array($mode, self::MODES, true)) {
            throw new \RuntimeException('validation_failed');
        }
        $from = trim((string) ($input['from'] ?? ''));
        $reply = trim((string) ($input['reply_to'] ?? ''));
        if ($mode !== 'disabled' && !self::validAddress($from)) {
            throw new \RuntimeException('mail_from_invalid');
        }
        if ($reply !== '' && !self::validAddress($reply)) {
            throw new \RuntimeException('mail_reply_invalid');
        }
        $enc = (string) ($input['smtp_encryption'] ?? ($existing['smtp_encryption'] ?? 'tls'));
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            $enc = 'tls';
        }
        $host = mb_substr(trim((string) ($input['smtp_host'] ?? '')), 0, 255);
        $user = mb_substr(trim((string) ($input['smtp_username'] ?? '')), 0, 190);
        if ($mode === 'smtp') {
            if ($host === '' || preg_match('/[\s\/\\\\@]/', $host)) {
                throw new \RuntimeException('mail_smtp_host_invalid');
            }
        }
        $passwordPlain = isset($input['smtp_password']) && is_string($input['smtp_password']) ? $input['smtp_password'] : '';
        $sealed = is_string($existing['smtp_password'] ?? null) ? $existing['smtp_password'] : '';
        if ($passwordPlain !== '') {
            if (strlen($passwordPlain) > 256) {
                throw new \RuntimeException('validation_failed');
            }
            $sealed = SecretAtRest::seal($passwordPlain);
        } elseif (($input['clear_smtp_password'] ?? '') === '1' || ($input['clear_smtp_password'] ?? false) === true) {
            $sealed = '';
        }
        return self::normalizeTransport([
            'mode' => $mode,
            'from' => $from,
            'from_name' => mb_substr(trim((string) ($input['from_name'] ?? '')), 0, 80),
            'reply_to' => $reply,
            'subject_prefix' => mb_substr(trim((string) ($input['subject_prefix'] ?? '[SMF]')), 0, 40),
            'smtp_host' => $host,
            'smtp_port' => max(1, min(65535, (int) ($input['smtp_port'] ?? 587))),
            'smtp_encryption' => $enc,
            'smtp_username' => $user,
            'smtp_password' => $sealed,
        ]);
    }

    /**
     * @param array<string,mixed> $raw
     * @return array{
     *   ok:bool,
     *   error:string,
     *   mode:string,
     *   host:string,
     *   port:int,
     *   encryption:string,
     *   hint:?string,
     *   steps:list<array{id:string,ok:bool,error:string}>
     * }
     */
    private static function probeSmtp(array $raw): array
    {
        $raw = self::normalizeTransport($raw);
        $settings = self::publicView($raw);
        $host = (string) $settings['smtp_host'];
        $port = (int) $settings['smtp_port'];
        $enc = (string) $settings['smtp_encryption'];
        $hint = self::transportHint($port, $enc);
        $base = [
            'ok' => false,
            'error' => '',
            'mode' => 'smtp',
            'host' => $host,
            'port' => $port,
            'encryption' => $enc,
            'hint' => $hint,
            'steps' => [],
        ];
        if ($host === '') {
            $base['error'] = 'mail_smtp_host_invalid';
            $base['steps'][] = ['id' => 'connect', 'ok' => false, 'error' => 'mail_smtp_host_invalid'];
            return $base;
        }
        if (self::$smtpProbe !== null) {
            $probed = (array) (self::$smtpProbe)($settings + ['smtp_password' => !empty($raw['smtp_password']) ? '***' : '']);
            return array_merge($base, $probed, [
                'mode' => 'smtp',
                'host' => $host,
                'port' => $port,
                'encryption' => $enc,
                'hint' => $hint,
            ]);
        }
        $password = '';
        if (is_string($raw['smtp_password'] ?? null) && $raw['smtp_password'] !== '') {
            try {
                $password = SecretAtRest::open($raw['smtp_password']);
            } catch (\Throwable) {
                $password = (string) $raw['smtp_password'];
            }
        }
        $steps = [];
        $fp = null;
        try {
            try {
                $fp = self::smtpConnect($host, $port, $enc);
            } catch (\Throwable) {
                $steps[] = ['id' => 'connect', 'ok' => false, 'error' => 'mail_smtp_connect_failed'];
                $errno = 0;
                $errstr = '';
                if ($enc === 'ssl') {
                    $alt = @stream_socket_client($host . ':' . $port, $errno, $errstr, 8, STREAM_CLIENT_CONNECT);
                    if (is_resource($alt)) {
                        fclose($alt);
                        $base['hint'] = 'mail_smtp_hint_587_starttls';
                        $base['error'] = 'mail_smtp_connect_failed';
                        $base['steps'] = $steps;
                        return $base;
                    }
                } elseif ($enc === 'tls' || $enc === 'none') {
                    $alt = @stream_socket_client('ssl://' . $host . ':' . $port, $errno, $errstr, 8, STREAM_CLIENT_CONNECT);
                    if (is_resource($alt)) {
                        fclose($alt);
                        $base['hint'] = 'mail_smtp_hint_465_ssl';
                        $base['error'] = 'mail_smtp_connect_failed';
                        $base['steps'] = $steps;
                        return $base;
                    }
                }
                $base['error'] = 'mail_smtp_connect_failed';
                $base['steps'] = $steps;
                return $base;
            }
            stream_set_timeout($fp, 15);
            $steps[] = ['id' => 'connect', 'ok' => true, 'error' => ''];
            self::smtpExpect($fp, [220], 'mail_smtp_greeting_failed');
            $steps[] = ['id' => 'greeting', 'ok' => true, 'error' => ''];
            self::smtpCommand($fp, 'EHLO smf.local', [250], 'mail_smtp_ehlo_failed');
            $steps[] = ['id' => 'ehlo', 'ok' => true, 'error' => ''];
            if ($enc === 'tls') {
                self::smtpCommand($fp, 'STARTTLS', [220], 'mail_smtp_tls_failed');
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('mail_smtp_tls_failed');
                }
                self::smtpCommand($fp, 'EHLO smf.local', [250], 'mail_smtp_ehlo_failed');
                $steps[] = ['id' => 'starttls', 'ok' => true, 'error' => ''];
            } elseif ($enc === 'ssl') {
                $steps[] = ['id' => 'implicit_tls', 'ok' => true, 'error' => ''];
            } else {
                $steps[] = ['id' => 'plain', 'ok' => true, 'error' => ''];
            }
            $user = (string) $settings['smtp_username'];
            if ($user !== '') {
                self::smtpCommand($fp, 'AUTH LOGIN', [334], 'mail_smtp_auth_failed');
                self::smtpCommand($fp, base64_encode($user), [334], 'mail_smtp_auth_failed');
                self::smtpCommand($fp, base64_encode($password), [235], 'mail_smtp_auth_failed');
                $steps[] = ['id' => 'auth', 'ok' => true, 'error' => ''];
            } else {
                $steps[] = ['id' => 'auth_skipped', 'ok' => true, 'error' => ''];
            }
            try {
                self::smtpCommand($fp, 'QUIT', [221]);
            } catch (\Throwable) {
                // ignore QUIT failures after a successful probe
            }
            $base['ok'] = true;
            $base['error'] = '';
            $base['steps'] = $steps;
            return $base;
        } catch (\Throwable $e) {
            $key = $e->getMessage();
            $error = str_starts_with($key, 'mail_') ? $key : 'mail_smtp_probe_failed';
            $failedId = match (true) {
                $error === 'mail_smtp_greeting_failed' => 'greeting',
                $error === 'mail_smtp_ehlo_failed' => 'ehlo',
                $error === 'mail_smtp_tls_failed' => 'starttls',
                $error === 'mail_smtp_auth_failed' => 'auth',
                default => 'smtp',
            };
            $steps[] = ['id' => $failedId, 'ok' => false, 'error' => $error];
            $base['error'] = $error;
            $base['steps'] = $steps;
            return $base;
        } finally {
            if (is_resource($fp)) {
                fclose($fp);
            }
        }
    }

    /** @param array<string,mixed> $raw */
    private static function sendSmtp(array $raw, string $to, string $subject, string $body, string $headers): bool
    {
        $raw = self::normalizeTransport($raw);
        $settings = self::publicView($raw);
        $password = '';
        if (is_string($raw['smtp_password'] ?? null) && $raw['smtp_password'] !== '') {
            try {
                $password = SecretAtRest::open($raw['smtp_password']);
            } catch (\Throwable) {
                // Legacy plaintext row when SMF_WEBUI_DATA_KEY was unset.
                $password = (string) $raw['smtp_password'];
            }
        }
        if (self::$smtpSender !== null) {
            $ok = (bool) (self::$smtpSender)($settings + ['smtp_password' => $password !== '' ? '***' : ''], $to, $subject, $body);
            if (!$ok && self::$lastError === '') {
                self::$lastError = 'mail_smtp_failed';
            }
            return $ok;
        }
        $host = (string) $settings['smtp_host'];
        $port = (int) $settings['smtp_port'];
        $enc = (string) $settings['smtp_encryption'];
        try {
            $fp = self::smtpConnect($host, $port, $enc);
            stream_set_timeout($fp, 15);
            self::smtpExpect($fp, [220]);
            $ehloHost = 'smf.local';
            self::smtpCommand($fp, 'EHLO ' . $ehloHost, [250]);
            if ($enc === 'tls') {
                self::smtpCommand($fp, 'STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    self::$lastError = 'mail_smtp_tls_failed';
                    return false;
                }
                self::smtpCommand($fp, 'EHLO ' . $ehloHost, [250]);
            }
            $user = (string) $settings['smtp_username'];
            if ($user !== '') {
                self::smtpCommand($fp, 'AUTH LOGIN', [334]);
                self::smtpCommand($fp, base64_encode($user), [334]);
                self::smtpCommand($fp, base64_encode($password), [235], 'mail_smtp_auth_failed');
            }
            self::smtpCommand($fp, 'MAIL FROM:<' . $settings['from'] . '>', [250]);
            self::smtpCommand($fp, 'RCPT TO:<' . $to . '>', [250, 251], 'mail_smtp_recipient_rejected');
            self::smtpCommand($fp, 'DATA', [354]);
            $payload = $headers . "\r\nTo: " . $to . "\r\nSubject: " . $subject . "\r\n\r\n"
                . str_replace("\n.", "\n..", $body) . "\r\n.";
            self::smtpCommand($fp, $payload, [250]);
            self::smtpCommand($fp, 'QUIT', [221]);
            return true;
        } catch (\Throwable $e) {
            $key = $e->getMessage();
            self::$lastError = str_starts_with($key, 'mail_') ? $key : 'mail_smtp_failed';
            return false;
        } finally {
            if (isset($fp) && is_resource($fp)) {
                fclose($fp);
            }
        }
    }

    /** @return resource */
    private static function smtpConnect(string $host, int $port, string $enc)
    {
        $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if ($fp === false) {
            throw new \RuntimeException('mail_smtp_connect_failed');
        }
        return $fp;
    }

    /** @param resource $fp @param list<int> $ok */
    private static function smtpCommand($fp, string $command, array $ok, string $failKey = 'mail_smtp_failed'): void
    {
        fwrite($fp, $command . "\r\n");
        self::smtpExpect($fp, $ok, $failKey);
    }

    /** @param resource $fp @param list<int> $ok */
    private static function smtpExpect($fp, array $ok, string $failKey = 'mail_smtp_failed'): void
    {
        $response = '';
        while (($line = fgets($fp, 512)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $ok, true)) {
            throw new \RuntimeException($failKey);
        }
    }
}
