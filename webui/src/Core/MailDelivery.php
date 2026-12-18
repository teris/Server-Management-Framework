<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/**
 * D3 optional e-mail channel (digest only). Configured exclusively via environment:
 *   SMF_WEBUI_MAIL_ENABLED=1, SMF_WEBUI_MAIL_FROM=smf@example.org, SMF_WEBUI_MAIL_SUBJECT_PREFIX=[SMF]
 * The transport is PHP mail() (sendmail_path / SMTP from php.ini). No credentials live in this repository.
 */
final class MailDelivery
{
    /** @var (callable(string,string,string,string):bool)|null test seam: (to, subject, body, headers) */
    public static $sender = null;

    public static function enabled(): bool
    {
        $flag = getenv('SMF_WEBUI_MAIL_ENABLED');
        return ($flag === '1' || strcasecmp((string) $flag, 'true') === 0) && self::from() !== '';
    }

    public static function from(): string
    {
        $from = trim((string) (getenv('SMF_WEBUI_MAIL_FROM') ?: ''));
        return self::validAddress($from) ? $from : '';
    }

    public static function validAddress(string $address): bool
    {
        return $address !== '' && strlen($address) <= 254 && !preg_match('/[\r\n]/', $address)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function send(string $to, string $subject, string $body): bool
    {
        if (!self::enabled() || !self::validAddress($to)) {
            return false;
        }
        $prefix = trim((string) (getenv('SMF_WEBUI_MAIL_SUBJECT_PREFIX') ?: ''));
        $subject = trim(preg_replace('/[\r\n]+/', ' ', ($prefix !== '' ? $prefix . ' ' : '') . $subject) ?? '');
        $subject = substr($subject, 0, 200);
        $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = 'From: ' . self::from() . "\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n"
            . 'X-SMF-Notification: digest';
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        if (self::$sender !== null) {
            return (bool) (self::$sender)($to, $encoded, $body, $headers);
        }
        return @mail($to, $encoded, $body, $headers);
    }
}
