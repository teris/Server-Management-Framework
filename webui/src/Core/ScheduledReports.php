<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

/** Weekly operations report via MailDelivery / EventBus webhooks. */
final class ScheduledReports
{
    public const SETTING_KEY = 'scheduled_reports';

    /** @return array{enabled:bool,weekday:int,hour:int,mail:bool,webhook:bool,include_health:bool,include_tickets:bool,include_certificates:bool,last_sent_at:?int} */
    public static function settings(DatabaseManager $database): array
    {
        $raw = $database->setting(self::SETTING_KEY, []);
        if (!is_array($raw)) {
            $raw = [];
        }
        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'weekday' => max(1, min(7, (int) ($raw['weekday'] ?? 1))),
            'hour' => max(0, min(23, (int) ($raw['hour'] ?? 8))),
            'mail' => ($raw['mail'] ?? true) === true,
            'webhook' => ($raw['webhook'] ?? false) === true,
            'include_health' => ($raw['include_health'] ?? true) === true,
            'include_tickets' => ($raw['include_tickets'] ?? true) === true,
            'include_certificates' => ($raw['include_certificates'] ?? true) === true,
            'last_sent_at' => isset($raw['last_sent_at']) && is_int($raw['last_sent_at']) ? $raw['last_sent_at'] : null,
        ];
    }

    /** @param array<string,mixed> $input */
    public static function save(DatabaseManager $database, array $input): array
    {
        $current = self::settings($database);
        $next = [
            'enabled' => ($input['enabled'] ?? false) === true || ($input['enabled'] ?? '') === '1',
            'weekday' => isset($input['weekday']) ? max(1, min(7, (int) $input['weekday'])) : $current['weekday'],
            'hour' => isset($input['hour']) ? max(0, min(23, (int) $input['hour'])) : $current['hour'],
            'mail' => ($input['mail'] ?? false) === true || ($input['mail'] ?? '') === '1',
            'webhook' => ($input['webhook'] ?? false) === true || ($input['webhook'] ?? '') === '1',
            'include_health' => ($input['include_health'] ?? false) === true || ($input['include_health'] ?? '') === '1',
            'include_tickets' => ($input['include_tickets'] ?? false) === true || ($input['include_tickets'] ?? '') === '1',
            'include_certificates' => ($input['include_certificates'] ?? false) === true || ($input['include_certificates'] ?? '') === '1',
            'last_sent_at' => $current['last_sent_at'],
        ];
        if (array_key_exists('enabled', $input) && $input['enabled'] !== true && $input['enabled'] !== '1') {
            $next['enabled'] = false;
        }
        $database->saveSetting(self::SETTING_KEY, $next);
        return $next;
    }

    /** @return array{sent:bool,reason?:string,channels?:list<string>} */
    public static function tick(DatabaseManager $database, ?UserStore $users = null, ?int $now = null): array
    {
        $cfg = self::settings($database);
        if (!$cfg['enabled']) {
            return ['sent' => false, 'reason' => 'disabled'];
        }
        $now = $now ?? time();
        $dt = new \DateTimeImmutable('@' . $now);
        $dt = $dt->setTimezone(new \DateTimeZone('UTC'));
        $weekday = (int) $dt->format('N');
        $hour = (int) $dt->format('G');
        if ($weekday !== $cfg['weekday'] || $hour !== $cfg['hour']) {
            return ['sent' => false, 'reason' => 'not_due'];
        }
        if ($cfg['last_sent_at'] !== null && ($now - $cfg['last_sent_at']) < 82800) {
            return ['sent' => false, 'reason' => 'already_sent'];
        }

        $report = self::build($database, $cfg);
        $channels = [];
        if ($cfg['webhook']) {
            EventBus::emit($database, 'report.weekly', 'system', 'reports', 'weekly', [
                'summary' => $report['summary'],
                'sections' => $report['sections'],
            ]);
            $channels[] = 'webhook';
        }
        if ($cfg['mail'] && MailDelivery::enabled($database)) {
            $users = $users ?? new UserStore($database);
            $sentAny = false;
            foreach ($users->all() as $user) {
                if (($user['role'] ?? '') !== 'admin' || ($user['enabled'] ?? true) !== true) {
                    continue;
                }
                $email = trim((string) ($user['email'] ?? ''));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                try {
                    if (MailDelivery::send($email, $report['subject'], $report['body_text'], $database)) {
                        $sentAny = true;
                    }
                } catch (\Throwable) {
                    // continue other admins
                }
            }
            if ($sentAny) {
                $channels[] = 'mail';
            }
        }
        if ($channels === []) {
            return ['sent' => false, 'reason' => 'no_channel'];
        }
        $cfg['last_sent_at'] = $now;
        $database->saveSetting(self::SETTING_KEY, $cfg);
        return ['sent' => true, 'channels' => $channels];
    }

    /**
     * @param array<string,mixed> $cfg
     * @return array{subject:string,body_text:string,summary:array<string,mixed>,sections:array<string,mixed>}
     */
    public static function build(DatabaseManager $database, array $cfg): array
    {
        $sections = [];
        $summary = [];
        if ($cfg['include_health']) {
            $ok = $fail = 0;
            try {
                $keys = $database->settingsWithPrefix('connection-check:');
                foreach ($keys as $key => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (($row['ok'] ?? false) === true) {
                        $ok++;
                    } else {
                        $fail++;
                    }
                }
            } catch (\Throwable) {
                $ok = $fail = 0;
            }
            $sections['health'] = ['ok' => $ok, 'fail' => $fail];
            $summary['providers_ok'] = $ok;
            $summary['providers_fail'] = $fail;
        }
        if ($cfg['include_tickets']) {
            $open = 0;
            try {
                $open = (int) $database->getConnection()
                    ->query("SELECT COUNT(*) FROM webui_tickets WHERE status NOT IN ('closed','resolved')")
                    ->fetchColumn();
            } catch (\Throwable) {
                $open = 0;
            }
            $sections['tickets'] = ['open' => $open];
            $summary['tickets_open'] = $open;
        }
        if ($cfg['include_certificates']) {
            $certs = CertificateWatch::dashboardSummary([]);
            $sections['certificates'] = [
                'critical' => $certs['critical'],
                'warning' => $certs['warning'],
                'soon' => $certs['soon'],
            ];
            $summary['certificates_attention'] = $certs['total'];
        }
        $subject = 'SMF weekly operations report';
        $lines = [$subject, '', 'Generated at ' . gmdate('c')];
        foreach ($sections as $name => $data) {
            $lines[] = '';
            $lines[] = strtoupper($name);
            foreach ($data as $k => $v) {
                $lines[] = '- ' . $k . ': ' . (string) $v;
            }
        }
        return [
            'subject' => $subject,
            'body_text' => implode("\n", $lines),
            'summary' => $summary,
            'sections' => $sections,
        ];
    }
}
