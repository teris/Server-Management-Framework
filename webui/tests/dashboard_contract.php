<?php
declare(strict_types=1);

use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth, CodeGenerator, DashboardOverview, DatabaseManager, Inventory, MetricCollector, MetricStore, QueryPipeline, RawCollections, RequestHistory, ResponseDiff, ResponsePreview, UiState};

require dirname(__DIR__) . '/bootstrap.php';

function assertDashboard(bool $condition, string $reason): void
{
    if (!$condition) throw new RuntimeException($reason);
}
function rejectDashboard(callable $operation): void
{
    try { $operation(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Invalid user input was accepted');
}

$databases = [new DatabaseManager('sqlite::memory:')];
if ($dsn = getenv('SMF_TEST_DB_DSN')) $databases[] = new DatabaseManager($dsn, getenv('SMF_TEST_DB_USER') ?: null, getenv('SMF_TEST_DB_PASSWORD') ?: null);
foreach ($databases as $database) {
    $database->migrate(dirname(__DIR__, 2));
    $owner = 'dashboard-' . bin2hex(random_bytes(5));
    $other = $owner . '-other';
    UiState::savePreferences($database, $owner, ['theme'=>'light', 'poll_interval'=>5, 'nav_order'=>['proxmox','docker','ispconfig']]);
    assertDashboard(UiState::preferences($database, $owner)['poll_interval'] === 5, 'Five second refresh accepted');
    assertDashboard(UiState::preferences($database, $owner)['nav_order'] === ['proxmox','docker','ispconfig'], 'Nav order persisted');
    assertDashboard(UiState::orderedProviders(['ispconfig','docker','proxmox','ovh'], ['proxmox','docker','ispconfig']) === ['proxmox','docker','ispconfig','ovh'], 'Nav order applies missing ids');
    assertDashboard(UiState::preferences($database, $other)['theme'] === 'dark', 'Preferences leaked across accounts');
    assertDashboard(UiState::preferences($database, $other)['nav_order'] === [], 'Nav order isolated per user');
    rejectDashboard(fn () => UiState::savePreferences($database, $owner, ['poll_interval'=>1]));
    rejectDashboard(fn () => UiState::savePreferences($database, $owner, ['theme'=>'<script>']));
    rejectDashboard(fn () => UiState::savePreferences($database, $owner, ['nav_order'=>['Bad-Id']]));
    $layout = [['id'=>'cpu', 'x'=>0, 'y'=>0, 'w'=>4, 'h'=>3]];
    $revision = UiState::saveLayout($database, $owner, $layout);
    assertDashboard($revision === 1 && UiState::layoutRevision($database, $owner) === 1, 'Layout revision starts at 1');
    assertDashboard(UiState::layout($database, $owner) === $layout && UiState::layout($database, $other) === UiState::DEFAULT_LAYOUT, 'Owner layout persistence');
    rejectDashboard(fn () => UiState::saveLayout($database, $owner, [$layout[0], $layout[0]]));
    rejectDashboard(fn () => UiState::saveLayout($database, $owner, [array_replace($layout[0], ['x'=>11])]));
    rejectDashboard(fn () => UiState::saveLayout($database, $owner, $layout, 0));
    UiState::saveLayout($database, $owner, []);
    assertDashboard(UiState::layout($database, $owner) === [], 'Intentionally empty layout');
    $database->deleteSetting('dashboard_layout_templates');
    $adminUsers = ['admin' => ['role' => 'admin', 'enabled' => true, 'password_hash' => password_hash('fixture-password', PASSWORD_DEFAULT)]];
    $admin = new Auth($adminUsers, sys_get_temp_dir());
    $_SESSION = ['user' => 'admin', 'credential' => Auth::credential($adminUsers['admin']), 'last_seen' => time()];
    $_POST = ['confirm' => '1'];
    $template = UiState::saveTemplate($database, $admin, 'Ops layout', $layout);
    assertDashboard($template['name'] === 'Ops layout' && count(UiState::templates($database)) === 1, 'Admin template saved without secrets');
    $viewerUsers = ['viewer' => ['role' => 'viewer', 'enabled' => true, 'password_hash' => password_hash('fixture-password', PASSWORD_DEFAULT)]];
    $viewer = new Auth($viewerUsers, sys_get_temp_dir());
    $_SESSION = ['user' => 'viewer', 'credential' => Auth::credential($viewerUsers['viewer']), 'last_seen' => time()];
    $_POST = ['confirm' => '1'];
    $applied = UiState::applyTemplate($database, $viewer, $template['id'], UiState::layoutRevision($database, 'viewer'));
    assertDashboard($applied['layout'] === $layout && UiState::layout($database, 'viewer') === $layout, 'Template applied as user copy');
    rejectDashboard(fn () => UiState::applyTemplate($database, $viewer, $template['id'], 0));
    UiState::savePreferences($database, $owner, ['threshold_activity' => true, 'compare_previous' => true]);
    assertDashboard(UiState::preferences($database, $owner)['threshold_activity'] === true, 'Threshold activity preference');
    $legacy=[$layout[0],['id'=>'retired-widget','x'=>0,'y'=>0,'w'=>6,'h'=>4],$layout[0],['id'=>'network','x'=>11,'y'=>0,'w'=>6,'h'=>4]];
    $database->saveSetting('dashboard:'.$owner,$legacy);
    assertDashboard(UiState::layout($database,$owner)===$layout,'Legacy IDs, duplicates and invalid coordinates ignored');
    assertDashboard($database->setting('dashboard:'.$owner)===$legacy,'Read normalization must not overwrite owned layout');
    $database->saveSetting('dashboard:'.$owner,[['id'=>'../../private']]);
    assertDashboard(UiState::layout($database,$owner)===UiState::DEFAULT_LAYOUT,'Obsolete-only layout uses safe defaults');
    // Underscores and percent signs must remain literal in owner prefixes.
    $database->saveSetting('snippet:a_b%:one', ['title'=>'owned']);
    $database->saveSetting('snippet:axbZ:other', ['title'=>'other']);
    assertDashboard(count($database->settingsWithPrefix('snippet:a_b%:')) === 1, 'LIKE wildcard isolation');
    $database->saveSetting('snippet:A_B%:two', ['title'=>'case-sensitive owner']);
    assertDashboard(count($database->settingsWithPrefix('snippet:a_b%:')) === 1, 'Case-sensitive snippet owner isolation');
    $now = time();
    MetricStore::write($database, $owner, $now-60, ['cpu_percent'=>95, 'memory_percent'=>null, 'storage_percent'=>-1]);
    MetricStore::write($database, $owner, $now-60, ['cpu_percent'=>96]);
    MetricStore::write($database, $other, $now, ['cpu_percent'=>13]);
    $series = MetricStore::series($database, [$owner], '15m')['series'];
    assertDashboard(count($series) === 1 && count($series[0]['points']) === 1 && $series[0]['points'][0]['y'] === 96.0, 'Metric upsert/unknown/owner provider projection');
    $alerts = MetricStore::alerts($database, [$owner], UiState::preferences($database, $owner));
    assertDashboard(count($alerts) === 1, 'Fresh threshold alert');
    assertDashboard($alerts[0]['url']==='?route='.$owner,'Threshold alert provider link');
    $beforeThreshold = count(array_filter($database->activity(50), static fn ($row) => ($row['action'] ?? '') === 'threshold_exceeded'));
    MetricStore::recordThresholdActivity($database, $alerts, UiState::preferences($database, $owner));
    MetricStore::recordThresholdActivity($database, $alerts, UiState::preferences($database, $owner));
    $afterThreshold = count(array_filter($database->activity(50), static fn ($row) => ($row['action'] ?? '') === 'threshold_exceeded'));
    assertDashboard($afterThreshold === $beforeThreshold + 1, 'Threshold activity deduped');
    MetricStore::write($database, $owner, $now - 1000, ['cpu_percent' => 40]);
    $compared = MetricStore::series($database, [$owner], '15m', true);
    assertDashboard($compared['compare_previous'] === true, 'Compare previous flag');
    assertDashboard(MetricStore::series($database, [], '7d')['series'] === [], 'Disabled providers hidden from history');
    $counter = ['timestamp'=>$now-30, 'counters'=>['c'=>['in'=>100,'out'=>200,'read'=>300,'write'=>400,'cpu'=>100,'system'=>1000]]];
    MetricCollector::counterRates($database, $owner, $counter);
    $counter['timestamp']=$now;
    $counter['counters']['c']['in']=400;
    $counter['counters']['c']['system']=2000;
    $counter['counters']['c']['cpu']=200;
    MetricCollector::counterRates($database, $owner, $counter);
    $rates = array_column(MetricStore::series($database, [$owner], '15m')['series'], null, 'metric');
    assertDashboard($rates['network_in_bps']['points'][0]['y'] === 10.0, 'Counter rate uses elapsed time');
    $historyId = RequestHistory::record(
        $database,
        $owner,
        'proxmox',
        'GET',
        '/nodes?token=never-persist',
        200,
        1.25,
        ResponseDiff::snapshotFromResult(['ok' => true, 'token' => 'never-export', 'nodes' => [1]])
    );
    assertDashboard(RequestHistory::rows($database, $other) === [], 'History owner isolation');
    assertDashboard(RequestHistory::rows($database, $owner)[0]['endpoint'] === '/nodes', 'History discards query/credentials');
    $snap = RequestHistory::snapshot($database, $owner, $historyId);
    assertDashboard(is_string($snap) && str_contains($snap, '[redacted]') && !str_contains($snap, 'never-export'), 'History snapshot is redacted');
    $historyId2 = RequestHistory::record(
        $database,
        $owner,
        'proxmox',
        'GET',
        '/version',
        200,
        2.0,
        ResponseDiff::snapshotFromResult(['ok' => true, 'version' => '1'])
    );
    $diff = ResponseDiff::compare(
        (string) RequestHistory::snapshot($database, $owner, $historyId),
        (string) RequestHistory::snapshot($database, $owner, $historyId2)
    );
    assertDashboard($diff !== [] && !str_contains(json_encode($diff), 'never-export'), 'Response diff has no secrets');
    $redacted = RequestHistory::redactHeaders(['Authorization' => 'Bearer never-export', 'X-Trace' => 'ok', 'x-api-key' => 'never-export']);
    assertDashboard($redacted['Authorization'] === '[redacted]' && $redacted['x-api-key'] === '[redacted]' && $redacted['X-Trace'] === 'ok', 'Header redaction masks secrets');
    assertDashboard(RequestHistory::redact(['nested' => ['password' => 'never-export', 'ok' => 1]])['nested']['password'] === '[redacted]', 'Nested field redaction');
    assertDashboard(RequestHistory::redact('Bearer never-export') === '[redacted]', 'Bearer string redaction');
    $collectionId = RawCollections::save($database, $owner, 'Nodes', 'proxmox', 'GET', '/nodes?token=strip');
    assertDashboard(RawCollections::rows($database, $other) === [], 'Collection owner isolation for private');
    assertDashboard(RawCollections::rows($database, $owner)[0]['path'] === '/nodes' && RawCollections::rows($database, $owner)[0]['id'] === $collectionId, 'Collection stores path without query');
    assertDashboard((RawCollections::rows($database, $owner)[0]['visibility'] ?? '') === 'private', 'Collection defaults to private');
    RawCollections::delete($database, $owner, $collectionId);
    $teamId = RawCollections::save($database, $owner, 'Shared', 'proxmox', 'GET', '/cluster', 'team', true);
    assertDashboard(count(RawCollections::rows($database, $other)) === 1 && RawCollections::rows($database, $other)[0]['id'] === $teamId, 'Team collection visible to other admin');
    try {
        RawCollections::save($database, $owner, 'Denied', 'proxmox', 'GET', '/x', 'team', false);
        assertDashboard(false, 'Team visibility requires allowTeam');
    } catch (RuntimeException $exception) {
        assertDashboard($exception->getMessage() === 'raw_collection_team_forbidden', 'Team visibility forbidden without admin flag');
    }
    RawCollections::delete($database, $owner, $teamId);
    assertDashboard(RawCollections::rows($database, $owner) === [] && RawCollections::rows($database, $other) === [], 'Collection delete is owner-scoped');
    foreach ([
        'preferences:'.$owner,'dashboard:'.$owner,'dashboard_revision:'.$owner,'dashboard:viewer','dashboard_revision:viewer',
        'dashboard_layout_templates','metric-counters:'.$owner,'snippet:a_b%:one','snippet:A_B%:two','snippet:axbZ:other',
        'threshold_dedupe:'.$owner.':cpu_percent',
    ] as $key) {
        $database->deleteSetting($key);
    }
    foreach (['webui_metrics'=>'provider','webui_history'=>'owner','webui_history_snapshots'=>'owner','webui_raw_collections'=>'owner'] as $table=>$field) {
        try {
            $database->getConnection()->prepare("DELETE FROM $table WHERE $field IN (?, ?)")->execute([$owner, $other]);
        } catch (PDOException) {
        }
    }
    echo 'Dashboard database contracts passed: ' . $database->getDriverType() . "\n";
}

final class QueryFixture implements TransportInterface
{
    public array $calls = [];
    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $this->calls[] = [$method, $url];
        $data = str_contains($url, '_search') ? ['hits'=>['total'=>['value'=>3,'relation'=>'eq'],'hits'=>[['_source'=>['container'=>['name'=>'api-web'],'message'=>'error']]]]] : ['data'=>[['node'=>'api-web','cpu'=>0.9],['node'=>'other','cpu'=>0.1]]];
        return Response::http(200, json_encode($data, JSON_THROW_ON_ERROR));
    }
}
$fixture = new QueryFixture();
$registry = new ProviderRegistry(['providers'=>[
    'proxmox'=>['enabled'=>true,'endpoint'=>'https://pve.test','auth'=>['token_id'=>'fixture@pve!api','token_secret'=>'fixture']],
    'opensearch'=>['enabled'=>true,'endpoint'=>'https://search.test'],
]], fn () => $fixture);
$catalog = json_decode(file_get_contents(dirname(__DIR__, 2).'/sdk/spec/operations.json'), true, flags:JSON_THROW_ON_ERROR);
$runner = new QueryPipeline($registry, $catalog);
$plan = ['steps'=>[
    ['id'=>'nodes','provider'=>'proxmox','operation'=>'list_nodes','filters'=>[['field'=>'cpu','operator'=>'gt','value'=>0.8]]],
    ['id'=>'logs','provider'=>'opensearch','operation'=>'search','parameters'=>['index'=>'_all']],
], 'join'=>['left'=>'nodes','left_field'=>'node','right'=>'logs','right_field'=>'container.name','mode'=>'inner']];
$result = $runner->execute($plan);
assertDashboard(count($result['rows']) === 1 && $result['rows'][0]['left']['node'] === 'api-web' && $result['limited'], 'Filtered cross-provider join with explicit truncation');
assertDashboard(($result['concurrency'] ?? 0) === QueryPipeline::CONCURRENCY && ($result['max_concurrent'] ?? 0) <= QueryPipeline::CONCURRENCY, 'Query concurrency limit applied');
assertDashboard(count($fixture->calls) === 2, 'Only planned SDK calls executed');
rejectDashboard(fn () => $runner->validate(['steps'=>[['id'=>'a','provider'=>'proxmox','operation'=>'create_qemu']]]));
rejectDashboard(fn () => $runner->validate(['steps'=>[['id'=>'a','provider'=>'nextcloud','operation'=>'status']]]));
rejectDashboard(fn () => $runner->natural('restart all Proxmox VMs'));
assertDashboard($runner->natural('show Proxmox nodes')['steps'][0]['operation'] === 'list_nodes', 'Natural language node template');
$code = CodeGenerator::examples('proxmox','POST','/example',['password'=>'never-export','nested'=>['token'=>'never-export']], ['api_key'=>'never-export'], ['Authorization'=>'never-export']);
assertDashboard(!str_contains(json_encode($code), 'never-export'), 'Code exports redact credentials recursively');
assertDashboard(isset($code['php'], $code['python'], $code['rust'], $code['curl']), 'Code export covers PHP Python Rust and curl');
assertDashboard(str_contains($code['python'], 'ProviderRegistry.from_file') && str_contains($code['rust'], 'BlockingRegistry::from_file'), 'Python and Rust snippets use SDK loaders');
$temporary=tempnam(sys_get_temp_dir(), 'smf-code-');
file_put_contents($temporary, $code['php']);
exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temporary), $output, $status);
unlink($temporary);
assertDashboard($status === 0, 'Exported PHP SDK code parses');
$preview = ResponsePreview::prepare(['success' => true, 'status_code' => 200, 'data' => str_repeat('x', ResponsePreview::LIMIT + 64), 'error' => null, 'raw' => null]);
assertDashboard($preview['truncated'] && str_ends_with($preview['preview'], '…') && is_string($preview['full']), 'Response preview truncates with expandable full body');
echo "Dashboard, query and export contracts passed.\n";

final class CloudOverviewFixture implements TransportInterface
{
    public bool $rejectAuth = false;
    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $path = parse_url($url, PHP_URL_PATH);
        if ($this->rejectAuth && $path === '/ocs/v2.php/cloud/user') return Response::http(401, '{}');
        $data = match ($path) {
            '/status.php' => ['installed'=>true,'maintenance'=>false,'versionstring'=>'fixture'],
            '/ocs/v2.php/apps/serverinfo/api/v1/info' => ['nextcloud'=>['storage'=>['num_users'=>2,'num_disabled_users'=>1,'num_files'=>50], 'system'=>['mem_total'=>1024,'mem_free'=>256]]],
            '/ocs/v2.php/cloud/users' => ['users'=>['seen','unseen','new']],
            '/ocs/v2.php/cloud/groups' => ['groups'=>['team']],
            default => [],
        };
        if (str_starts_with($path, '/ocs/')) $data=['ocs'=>['meta'=>['status'=>'ok','statuscode'=>200],'data'=>$data]];
        return Response::http(200, json_encode($data, JSON_THROW_ON_ERROR));
    }
}
$cloudFixture=new CloudOverviewFixture();
$cloudRegistry=new ProviderRegistry(['providers'=>['nextcloud'=>['enabled'=>true,'endpoint'=>'https://cloud.test','auth'=>['username'=>'fixture','password'=>'fixture']]]], fn () => $cloudFixture);
$cloud=(new DashboardOverview($cloudRegistry,new Inventory($cloudRegistry,'fixture')))->snapshot('nextcloud');
$metrics=array_column($cloud['metrics'],null,'label');
assertDashboard($cloud['ok'] && $cloud['totals']['cloud_users']===3 && $metrics['overview_seen_users']['value']===2, 'Seen users must not replace the provisioning account total');
assertDashboard($cloud['capacities'][0]['memory_total']===1048576 && $cloud['capacities'][0]['memory_used']===786432, 'Nextcloud KiB conversion');
$cloudFixture->rejectAuth=true;
$cloud=(new DashboardOverview($cloudRegistry,new Inventory($cloudRegistry,'fixture')))->snapshot('nextcloud');
assertDashboard(!$cloud['ok'] && $cloud['health']==='danger', 'Public status cannot validate rejected Nextcloud credentials');
echo "Cloud dashboard projection contracts passed.\n";
