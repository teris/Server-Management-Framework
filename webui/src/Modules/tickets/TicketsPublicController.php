<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\Tickets;

use Smf\WebUi\Core\{Csrf, DatabaseManager, View};

/** Public / token-protected ticket form (honeypot + rate limit). No infrastructure details in thread. */
final class TicketsPublicController
{
    public static function render(string $routeId, DatabaseManager $database, bool $submitted): never
    {
        $t = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'tickets');
        $escape = View::escape(...);
        $error = null;
        $success = null;
        $ticket = null;
        $issuedToken = null;

        if ($routeId === 'ticket-access') {
            $number = isset($_GET['number']) && is_string($_GET['number']) ? trim($_GET['number']) : '';
            $token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
            if ($submitted) {
                if (!Csrf::valid($_POST['csrf'] ?? null)) {
                    http_response_code(403);
                    $error = View::t('csrf_failed');
                } else {
                    $number = View::text('number');
                    $token = View::text('token');
                    $body = (string) ($_POST['body'] ?? '');
                    $ticket = TicketsStore::getByAccessToken($database, $number, $token);
                    if ($ticket === null) {
                        http_response_code(404);
                        $error = $t('ticket_missing');
                    } else {
                        try {
                            $ticket = TicketsStore::reply($database, (string) $ticket['id'], 'customer', 'token', $body, false, 'public');
                            $success = $t('ticket_public_success', ['number' => (string) $ticket['number']]);
                        } catch (\Throwable $e) {
                            $error = View::error($e);
                        }
                    }
                }
            } else {
                $ticket = TicketsStore::getByAccessToken($database, $number, $token);
                if ($ticket === null) {
                    http_response_code(404);
                    $error = $t('ticket_missing');
                }
            }
            require __DIR__ . '/views/public-access.php';
            exit;
        }

        if ($submitted) {
            if (!Csrf::valid($_POST['csrf'] ?? null)) {
                http_response_code(403);
                $error = View::t('csrf_failed');
            } elseif (trim((string) ($_POST['website'] ?? '')) !== '') {
                // Honeypot filled → pretend success.
                $success = $t('ticket_public_success', ['number' => 'T-00000000-0000']);
            } else {
                $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
                if (TicketsStore::rateLimited($database, $ip)) {
                    http_response_code(429);
                    $error = $t('ticket_public_rate');
                } else {
                    try {
                        $created = TicketsStore::create($database, [
                            'email' => View::text('email'),
                            'display_name' => View::text('display_name'),
                            'subject' => View::text('subject'),
                            'body' => self::sanitizePublicBody((string) ($_POST['body'] ?? '')),
                            'priority' => 'normal',
                            'requester_user' => '',
                            'author_type' => 'customer',
                            'author_id' => View::text('email'),
                        ], 'public');
                        $ticket = $created['ticket'];
                        $issuedToken = $created['access_token'];
                        $success = $t('ticket_public_success', ['number' => (string) $ticket['number']]);
                        $accessUrl = '?route=ticket-access&number=' . rawurlencode((string) $ticket['number'])
                            . '&token=' . rawurlencode((string) $issuedToken);
                        if (!empty($ticket['customer_email'])) {
                            TicketsStore::notifyAccessToken(
                                $database,
                                (string) $ticket['customer_email'],
                                (string) $ticket['number'],
                                (string) $issuedToken,
                                $accessUrl
                            );
                        }
                    } catch (\Throwable $e) {
                        $error = View::error($e);
                    }
                }
            }
        }
        require __DIR__ . '/views/public-form.php';
        exit;
    }

    private static function sanitizePublicBody(string $body): string
    {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        // Drop lines that look like host/IP inventory dumps.
        $lines = preg_split("/\n/", $body) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $line)) {
                continue;
            }
            if (preg_match('/\b(root@|ssh |docker ps|proxmox|\/etc\/passwd)\b/i', $line)) {
                continue;
            }
            $kept[] = $line;
        }
        return mb_substr(implode("\n", $kept), 0, 20000);
    }
}
