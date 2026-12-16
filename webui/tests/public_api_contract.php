<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ApiTokenStore, Auth, DatabaseManager, PublicApi, WebUiVersion};

require dirname(__DIR__) . '/bootstrap.php';

function apiCheck(bool $ok, string $msg): void
{
    if (!$ok) {
        throw new RuntimeException($msg);
    }
}

apiCheck(WebUiVersion::VERSION === '5.0.2', 'webui version 5.0.2');
apiCheck(PublicApi::isApiRoute('api'), 'route api');
apiCheck(PublicApi::isApiRoute('api/v1/health'), 'route api/v1/health');
apiCheck(!PublicApi::isApiRoute('health'), 'legacy health route is not PublicApi');
apiCheck(!PublicApi::isApiRoute('dashboard'), 'dashboard not api');

$_GET = ['path' => 'v1/health'];
apiCheck(PublicApi::path('api') === 'v1/health', 'path from query');
apiCheck(PublicApi::path('api/v1/providers') === 'v1/providers', 'path from route');

$database = new DatabaseManager('sqlite::memory:');
$database->migrate(dirname(__DIR__, 2));
$store = new ApiTokenStore($database);

$usersFile = sys_get_temp_dir() . '/smf-api-users-' . bin2hex(random_bytes(4)) . '.json';
file_put_contents($usersFile, json_encode([
    'apitest' => [
        'role' => 'admin',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));
$auth = Auth::fromFile($usersFile, sys_get_temp_dir());
apiCheck($auth->bindApiUser('apitest'), 'bind api user');
apiCheck($auth->role() === 'admin', 'api user role');
apiCheck($auth->isApiTokenAuth(), 'flag api token auth');

$created = $store->create('apitest', 'ci-token', ['read', 'admin']);
apiCheck(isset($created['token']) && str_starts_with($created['token'], 'smf_'), 'token plaintext once');
$authed = $store->authenticate($created['token']);
apiCheck(is_array($authed) && $authed['username'] === 'apitest', 'authenticate authenticate');
apiCheck(in_array('read', $authed['scopes'], true), 'scopes retained');
apiCheck($store->revoke('apitest', $created['id']), 'revoke');
apiCheck($store->authenticate($created['token']) === null, 'revoked token rejected');

@unlink($usersFile);
echo "public_api_contract: ok\n";
