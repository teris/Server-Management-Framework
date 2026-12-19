<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, DatabaseManager, DataRetention, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/src/Modules/tickets/TicketsStore.php';

use Smf\WebUi\Modules\Tickets\TicketsStore;

function tixCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "Tickets contract failed: {$message}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
$temp = sys_get_temp_dir() . '/smf-tix-' . bin2hex(random_bytes(4));
mkdir($temp, 0700);
putenv('SMF_WEBUI_STATE_DIR=' . $temp);
putenv('SMF_WEBUI_DB_DSN=sqlite:' . $temp . '/webui.sqlite3');

$database = DatabaseManager::fromEnvironment($temp);
$database->migrate($project);
$schema = json_decode((string) file_get_contents($project . '/database/schema.json'), true, flags: JSON_THROW_ON_ERROR);
$versions = json_decode((string) file_get_contents($project . '/VERSIONS.json'), true, flags: JSON_THROW_ON_ERROR);

tixCheck(version_compare(WebUiVersion::VERSION, '5.5.8', '>='), 'webui >= 5.5.8');
tixCheck((int) $schema['version'] >= 17, 'schema >= 17');
tixCheck((int) ($versions['schema'] ?? 0) >= 17, 'VERSIONS schema >= 17');
foreach (['webui_ticket_customers', 'webui_tickets', 'webui_ticket_messages'] as $table) {
    tixCheck(isset($schema['tables'][$table]), $table . ' in schema');
}
tixCheck(isset(DataRetention::WINDOWS['tickets']), 'retention window tickets');

$created = TicketsStore::create($database, [
    'subject' => 'Disk full',
    'body' => "Please check volume.\nNo secrets here.",
    'priority' => 'high',
    'email' => 'customer@example.test',
    'display_name' => 'Cust',
    'external_ref' => 'shop-42',
    'requester_user' => 'agent1',
    'author_type' => 'staff',
    'author_id' => 'agent1',
    'provider_runtime_key' => 'proxmox:node1',
], 'agent1');
tixCheck(isset($created['ticket']['number'], $created['access_token']), 'create returns ticket + token');
tixCheck(str_starts_with((string) $created['ticket']['number'], 'T-'), 'ticket number format');
tixCheck($created['ticket']['customer_external_ref'] === 'shop-42', 'external_ref stored');
tixCheck(TicketsStore::openCount($database) === 1, 'open count');

$listed = TicketsStore::list($database, ['status' => 'open', 'priority' => 'high']);
tixCheck(count($listed) === 1, 'list filter');
$got = TicketsStore::get($database, (string) $created['ticket']['id'], true);
tixCheck($got !== null && count($got['messages']) === 1, 'get with messages');

$replied = TicketsStore::reply($database, (string) $created['ticket']['id'], 'staff', 'agent1', 'Looking into it', false, 'agent1');
tixCheck($replied['status'] === 'pending', 'staff reply moves to pending');
$note = TicketsStore::reply($database, (string) $created['ticket']['id'], 'staff', 'agent1', 'internal only', true, 'agent1');
tixCheck(count($note['messages']) === 3, 'internal note stored');

$public = TicketsStore::getByAccessToken($database, (string) $created['ticket']['number'], (string) $created['access_token']);
tixCheck($public !== null && count($public['messages']) === 2, 'public token hides internal notes');
tixCheck(TicketsStore::getByAccessToken($database, (string) $created['ticket']['number'], 'wrong') === null, 'bad token rejected');

TicketsStore::update($database, (string) $created['ticket']['id'], ['status' => 'closed'], 'agent1');
tixCheck(TicketsStore::openCount($database) === 0, 'closed not open');

// Rate limit
$hit = false;
for ($i = 0; $i < TicketsStore::RATE_LIMIT + 1; $i++) {
    $hit = TicketsStore::rateLimited($database, '203.0.113.9');
}
tixCheck($hit === true, 'public rate limit trips');

$users = $temp . '/users.json';
file_put_contents($users, json_encode([
    'admin' => ['role' => 'admin', 'enabled' => true, 'password_hash' => 'x', 'session_version' => 'v'],
], JSON_THROW_ON_ERROR));
$auth = Auth::fromFile($users, $temp);
tixCheck($auth->bindApiUser('admin'), 'bind admin');

$mod = (string) file_get_contents($project . '/webui/src/Modules/tickets/module.json');
tixCheck(str_contains($mod, '"tickets"'), 'module.json');
tixCheck(is_file($project . '/webui/src/Modules/tickets/lang/de.xml') && is_file($project . '/webui/src/Modules/tickets/lang/en.xml'), 'module lang');
tixCheck(is_file($project . '/docs/de/tickets.html') && is_file($project . '/docs/en/tickets.html'), 'tickets docs');
tixCheck(is_file($project . '/docs/de/tickets-shop-prep.html') && is_file($project . '/docs/en/tickets-shop-prep.html'), 'shop-prep docs');
$api = (string) file_get_contents($project . '/webui/src/Core/PublicApi.php');
tixCheck(str_contains($api, "self::tickets(") && str_contains($api, "'tickets' => ["), 'api tickets + capabilities');
tixCheck(str_contains((string) file_get_contents($project . '/webui/views/dashboard-issues.php'), 'ticket-create'), 'problem → ticket link');
tixCheck(str_contains((string) file_get_contents($project . '/webui/views/shell-sidebar.php'), 'route=tickets'), 'sidebar tickets');

$payload = json_encode($got);
tixCheck(!str_contains((string) $payload, 'access_token') && !str_contains((string) $payload, 'password'), 'no secret leak in ticket public view');

foreach (['de', 'en'] as $language) {
    \Smf\WebUi\Core\LanguageManager::getInstance()->setLanguage($language);
    foreach (['tickets_title', 'ticket_status_open', 'ticket_public_title', 'ticket_from_problem'] as $key) {
        tixCheck(\Smf\WebUi\Core\t($key, module: 'tickets') !== $key, $language . ':' . $key);
    }
}

$openapi = (string) file_get_contents($project . '/docs/openapi-webui-v1.yaml');
tixCheck(str_contains($openapi, '/tickets') || str_contains($openapi, 'tickets:'), 'openapi mentions tickets');

echo "Tickets contracts passed.\n";
