<?php
declare(strict_types=1);

namespace Smf\WebUi\Modules\Tickets;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy, Auth, DatabaseManager, Inventory, View};

final class TicketsController
{
    public static function show(
        array $route,
        Auth $auth,
        array $catalog,
        bool $submitted,
        array $providers,
        ProviderRegistry $registry,
        Inventory $inventory,
        DatabaseManager $database
    ): void {
        unset($route, $catalog, $providers, $registry, $inventory);
        if (!$auth->allows('view')) {
            http_response_code(403);
            throw new RuntimeException('action_forbidden');
        }
        $t = static fn (string $key, array $parameters = []): string => View::t($key, $parameters, 'tickets');
        $escape = View::escape(...);
        $id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
        $notice = null;
        $error = null;

        if ($submitted) {
            try {
                ActionPolicy::write($auth);
                $action = View::text('action');
                if ($action === 'create') {
                    ActionPolicy::confirmation();
                    $created = TicketsStore::create($database, [
                        'subject' => View::text('subject'),
                        'body' => (string) ($_POST['body'] ?? ''),
                        'priority' => View::text('priority'),
                        'category' => View::text('category'),
                        'assignee' => View::text('assignee'),
                        'provider_runtime_key' => View::text('provider_runtime_key') !== '' ? View::text('provider_runtime_key') : null,
                        'email' => View::text('email'),
                        'display_name' => View::text('display_name'),
                        'requester_user' => $auth->username(),
                        'author_type' => 'staff',
                        'author_id' => $auth->username(),
                    ], $auth->username());
                    header('Location: ?route=tickets&id=' . rawurlencode((string) $created['ticket']['id']), true, 303);
                    return;
                }
                if ($action === 'reply' || $action === 'note') {
                    if ($action === 'note' || View::text('confirm') === '1') {
                        // reply without close needs confirm only when closing
                    }
                    if ($action === 'reply') {
                        ActionPolicy::confirmation();
                    } else {
                        if (View::text('confirm') !== '1') {
                            throw new RuntimeException('confirmation_required');
                        }
                    }
                    TicketsStore::reply(
                        $database,
                        View::text('ticket_id'),
                        'staff',
                        $auth->username(),
                        (string) ($_POST['body'] ?? ''),
                        $action === 'note',
                        $auth->username()
                    );
                    header('Location: ?route=tickets&id=' . rawurlencode(View::text('ticket_id')), true, 303);
                    return;
                }
                if ($action === 'update') {
                    $status = View::text('status');
                    if (in_array($status, ['closed', 'resolved'], true)) {
                        ActionPolicy::confirmation();
                    } else {
                        if (View::text('confirm') !== '1') {
                            throw new RuntimeException('confirmation_required');
                        }
                    }
                    TicketsStore::update($database, View::text('ticket_id'), [
                        'status' => $status,
                        'priority' => View::text('priority'),
                        'assignee' => View::text('assignee'),
                        'category' => View::text('category'),
                        'provider_runtime_key' => View::text('provider_runtime_key'),
                    ], $auth->username());
                    header('Location: ?route=tickets&id=' . rawurlencode(View::text('ticket_id')), true, 303);
                    return;
                }
                throw new RuntimeException('validation_failed');
            } catch (\Throwable $e) {
                $error = View::error($e);
            }
        }

        if ($id !== '') {
            $ticket = TicketsStore::get($database, $id, true);
            if ($ticket === null) {
                http_response_code(404);
                echo '<h1>' . $escape($t('ticket_missing')) . '</h1>';
                return;
            }
            require __DIR__ . '/views/detail.php';
            return;
        }

        $filters = [
            'status' => isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '',
            'priority' => isset($_GET['priority']) && is_string($_GET['priority']) ? $_GET['priority'] : '',
            'assignee' => isset($_GET['assignee']) && is_string($_GET['assignee']) ? $_GET['assignee'] : '',
            'q' => isset($_GET['q']) && is_string($_GET['q']) ? $_GET['q'] : '',
        ];
        $tickets = TicketsStore::list($database, $filters);
        $prefill = [
            'subject' => isset($_GET['subject']) && is_string($_GET['subject']) ? mb_substr($_GET['subject'], 0, 200) : '',
            'body' => isset($_GET['body']) && is_string($_GET['body']) ? mb_substr($_GET['body'], 0, 2000) : '',
            'provider_runtime_key' => isset($_GET['provider_runtime_key']) && is_string($_GET['provider_runtime_key']) ? $_GET['provider_runtime_key'] : '',
            'priority' => isset($_GET['priority']) && is_string($_GET['priority']) ? $_GET['priority'] : 'normal',
        ];
        require __DIR__ . '/views/list.php';
    }
}
