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

apiCheck(version_compare(WebUiVersion::VERSION, '5.0.0', '>='), 'webui >= 5.0.0');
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

$viewerFile = sys_get_temp_dir() . '/smf-api-viewer-' . bin2hex(random_bytes(4)) . '.json';
file_put_contents($viewerFile, json_encode([
    'viewer' => [
        'role' => 'viewer',
        'enabled' => true,
        'password_hash' => password_hash('TestPassw0rd!!', PASSWORD_DEFAULT),
        'session_version' => bin2hex(random_bytes(8)),
    ],
], JSON_THROW_ON_ERROR));
$viewerAuth = Auth::fromFile($viewerFile, sys_get_temp_dir());
apiCheck($viewerAuth->bindApiUser('viewer'), 'bind viewer');
$viewerScopes = \Smf\WebUi\Core\AccountController::allowedTokenScopes($viewerAuth);
apiCheck($viewerScopes === ['read'], 'viewer scopes read-only (no sync)');
$adminScopes = \Smf\WebUi\Core\AccountController::allowedTokenScopes($auth);
apiCheck(in_array('sync', $adminScopes, true), 'admin may grant sync');
apiCheck(in_array('sync', ApiTokenStore::SCOPES, true), 'SCOPES includes sync');
apiCheck(str_contains((string) file_get_contents(dirname(__DIR__) . '/src/Core/PublicApi.php'), 'capabilities'), 'capabilities route');
$viewerTok = $store->create('viewer', 'companion', $viewerScopes);
apiCheck(str_starts_with($viewerTok['token'], 'smf_'), 'viewer token minted');
@unlink($viewerFile);

apiCheck(str_contains((string) file_get_contents(dirname(__DIR__) . '/views/profile.php'), 'api_token_create'), 'profile token UI');

@unlink($usersFile);
echo "public_api_contract: ok\n";
