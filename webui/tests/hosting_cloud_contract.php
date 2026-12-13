<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth, DatabaseManager, HostingCloudWorkspace, Inventory, LanguageManager};

require dirname(__DIR__) . '/bootstrap.php';

function hcCheck(bool $valid, string $reason): void {
    if (!$valid) throw new RuntimeException($reason);
}
final class HostingCloudFixture implements TransportInterface {
    public array $writes = [];
    public array $calls = [];
    public bool $failLogin = false;
    public function send(string $method, string $url, ?string $body, array $headers): Response {
        $this->calls[] = [$method, $url];
        if (str_contains($url, 'isp.test')) {
            $operation = (string) parse_url($url, PHP_URL_QUERY);
            $payload = json_decode($body ?? '{}', true);
            if ($operation === 'login') {
                return Response::http(200, json_encode($this->failLogin
                    ? ['code'=>'remote_fault','message'=>'The login failed. Username or password wrong.','response'=>false]
                    : ['code'=>'ok','response'=>'fixture-session']));
            }
            if ($operation === 'logout') return Response::http(200, '{"code":"ok","response":true}');
            $data = match ($operation) {
                'sites_web_domain_get' => [['domain_id'=>3,'domain'=>'site.example.test','server_id'=>1,'active'=>'y','type'=>'vhost','php'=>'no','hd_quota'=>1024,'ssl_key'=>'SHOULD_NEVER_RENDER']],
                'dns_zone_get' => [],
                'server_get_all' => [['server_id'=>1,'server_name'=>'fixture-host','web_server'=>1,'dns_server'=>1]],
                'client_get_all' => [1],
                default => 7,
            };
            if (in_array($operation, ['sites_web_domain_add','dns_zone_add'], true)) $this->writes[] = [$operation,$payload];
            return Response::http(200,json_encode(['code'=>'ok','response'=>$data]));
        }
        parse_str($body ?? '',$payload);
        $path = (string) parse_url($url,PHP_URL_PATH);
        if ($method !== 'GET') {
            $this->writes[] = [$method.' '.$path,$payload];
            $data = [];
        } elseif (str_ends_with($path,'/cloud/user')) {
            $data = ['id'=>'fixture-admin'];
        } elseif (str_ends_with($path,'/cloud/users/alice')) {
            $data = ['id'=>'alice','displayname'=>'Alice','email'=>'alice@example.test','groups'=>['team'],'quota'=>['used'=>1024,'total'=>-3],'password'=>'SHOULD_NEVER_RENDER'];
        } elseif (str_ends_with($path,'/cloud/groups')) {
            $data = ['groups'=>['team']];
        } else {
            $data = ['users'=>['alice','<script>unsafe</script>']];
        }
        return Response::http(200,json_encode(['ocs'=>['meta'=>['status'=>'ok','statuscode'=>200],'data'=>$data]]));
    }
}

$fixture = new HostingCloudFixture();
$registry = new ProviderRegistry(['providers'=>[
    'ispconfig'=>['enabled'=>true,'endpoint'=>'https://isp.test/remote/json.php','auth'=>['username'=>'fixture','password'=>'fixture-password']],
    'nextcloud'=>['enabled'=>true,'endpoint'=>'https://cloud.test','auth'=>['username'=>'fixture','password'=>'fixture-password']],
]], static fn ()=>$fixture);
$inventory = new Inventory($registry,'fixture');
$database = new DatabaseManager('sqlite::memory:');
$database->migrate(dirname(__DIR__,2));
$hash = password_hash('fixture-password',PASSWORD_DEFAULT);
$_SESSION = ['user'=>'admin','credential'=>hash('sha256',$hash),'csrf'=>'fixture-csrf'];
$auth = new Auth(['admin'=>['role'=>'admin','password_hash'=>$hash]],sys_get_temp_dir());
$catalog = json_decode(file_get_contents(dirname(__DIR__,2).'/sdk/spec/operations.json'),true);
LanguageManager::getInstance()->setLanguage('en');

function hcRender(string $provider, array $get = [], array $post = []): string {
    global $registry,$inventory,$database,$auth,$catalog;
    $_GET = $get; $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    $route = ['provider'=>$provider,'language_module'=>$provider,'directory'=>dirname(__DIR__).'/src/Modules/'.$provider];
    ob_start();
    try { HostingCloudWorkspace::show($route,$auth,$catalog,(bool)$post,[],$registry,$inventory,$database); }
    catch (Throwable $e) { ob_end_clean();throw $e; }
    return ob_get_clean();
}

hcCheck(HostingCloudWorkspace::summary('ispconfig',$registry)['ok'], 'ISPConfig summary reads public SDK');
hcCheck(HostingCloudWorkspace::summary('nextcloud',$registry)['ok'], 'Nextcloud summary verifies authentication');
$html = hcRender('nextcloud');
hcCheck(str_contains($html,'Users') && str_contains($html,'alice'), 'Nextcloud inventory has user UI');
hcCheck(!str_contains($html,'<script>unsafe</script>') && str_contains($html,'&lt;script&gt;'), 'Provider values are escaped');
$html = hcRender('ispconfig');
hcCheck(str_contains($html,'site.example.test') && !str_contains($html,'SHOULD_NEVER_RENDER'),'Website view normalizes away secret fields');
$html = hcRender('nextcloud',['view'=>'user','id'=>'alice']);
hcCheck(str_contains($html,'alice@example.test') && !str_contains($html,'SHOULD_NEVER_RENDER'), 'User detail allowlists fields');

putenv('SMF_WEBUI_READ_ONLY=0');
$review = ['csrf'=>'fixture-csrf','action'=>'review','userid'=>'new-user','display_name'=>'New User','email'=>'new@example.test','password'=>'FixtureSecret-12345','quota_gib'=>'5','groupid'=>'team'];
$before = count($fixture->writes);
$html = hcRender('nextcloud',['view'=>'wizard','kind'=>'user'],$review);
hcCheck(str_contains($html,'Review') && !str_contains($html,'FixtureSecret-12345'),'Password is not rendered during review');
hcCheck(count($fixture->writes)===$before,'Review never changes provider resources');
$token = $_SESSION['hosting_cloud_draft']['nextcloud']['token'];
hcRender('nextcloud',['view'=>'wizard','kind'=>'user'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token]);
hcCheck(count($fixture->writes)===$before,'Missing confirmation blocks commit');
putenv('SMF_WEBUI_READ_ONLY=1');
hcRender('nextcloud',['view'=>'wizard','kind'=>'user'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
hcCheck(count($fixture->writes)===$before,'Read-only policy blocks forged writes');
putenv('SMF_WEBUI_READ_ONLY=0');
hcRender('nextcloud',['view'=>'wizard','kind'=>'user'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1','userid'=>'tampered']);
hcCheck(count($fixture->writes)===$before+1,'Confirmed create executes once');
$last = $fixture->writes[array_key_last($fixture->writes)];
hcCheck($last[1]['userid']==='new-user' && $last[1]['groups']===['team'] && $last[1]['quota']==='5 GB','Server-side draft controls Nextcloud payload');
hcRender('nextcloud',['view'=>'wizard','kind'=>'user'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
hcCheck(count($fixture->writes)===$before+1,'Replayed token cannot create a duplicate');

$before = count($fixture->calls);
try {
    hcRender('nextcloud',['view'=>'wizard','kind'=>'group'],['action'=>'review','groupid'=>'group']);
    throw new RuntimeException('CSRF was not checked');
} catch (RuntimeException $error) {
    hcCheck($error->getMessage()==='csrf_failed','Missing CSRF rejected before calls');
}
hcCheck(count($fixture->calls)===$before,'Invalid CSRF causes no API call');

$group = ['csrf'=>'fixture-csrf','action'=>'review','groupid'=>'new-group'];
hcRender('nextcloud',['view'=>'wizard','kind'=>'group'],$group);
$token = $_SESSION['hosting_cloud_draft']['nextcloud']['token'];
hcRender('nextcloud',['view'=>'wizard','kind'=>'group'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
hcCheck($fixture->writes[array_key_last($fixture->writes)][1]['groupid']==='new-group','Group assistant uses SDK createGroups');

$membership = ['csrf'=>'fixture-csrf','action'=>'review','userid'=>'alice','groupid'=>'team'];
hcRender('nextcloud',['view'=>'wizard','kind'=>'membership'],$membership);
$token = $_SESSION['hosting_cloud_draft']['nextcloud']['token'];
hcRender('nextcloud',['view'=>'wizard','kind'=>'membership'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
hcCheck(str_ends_with($fixture->writes[array_key_last($fixture->writes)][0],'/users/alice/groups'),'Membership assistant uses public SDK');

$site = ['csrf'=>'fixture-csrf','action'=>'review','domain'=>'test.example.test','client_id'=>'1','server_id'=>'1','ip_address'=>'*','disk_mb'=>'1024','traffic_mb'=>'10240','php'=>'no'];
hcRender('ispconfig',['view'=>'wizard','kind'=>'website'],$site);
$token = $_SESSION['hosting_cloud_draft']['ispconfig']['token'];
hcRender('ispconfig',['view'=>'wizard','kind'=>'website'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
$last = $fixture->writes[array_key_last($fixture->writes)];
hcCheck($last[0]==='sites_web_domain_add' && $last[1]['client_id']===1,'Website assistant uses typed SDK method');
hcCheck($last[1]['params']['ssl']==='n' && $last[1]['params']['ssl_letsencrypt']==='n','Website assistant never implicitly issues certificates');
$zone = ['csrf'=>'fixture-csrf','action'=>'review','domain'=>'dns.example.test','client_id'=>'1','server_id'=>'1','nameserver'=>'ns.example.test','email'=>'dns.admin@example.test'];
hcRender('ispconfig',['view'=>'wizard','kind'=>'dns_zone'],$zone);
$token = $_SESSION['hosting_cloud_draft']['ispconfig']['token'];
hcRender('ispconfig',['view'=>'wizard','kind'=>'dns_zone'],['csrf'=>'fixture-csrf','action'=>'commit','draft_token'=>$token,'confirm'=>'1']);
$last = $fixture->writes[array_key_last($fixture->writes)];
hcCheck($last[0]==='dns_zone_add' && $last[1]['params']['mbox']==='dns\\.admin.example.test.','DNS assistant preserves SOA mailbox semantics');
hcCheck(count($database->activity(100))===5,'Only completed mutations are audited without payloads');

$fixture->failLogin = true;
hcCheck(!HostingCloudWorkspace::summary('ispconfig',$registry)['ok'],'Failed ISPConfig login is not shown as connected');
$html = hcRender('ispconfig');
hcCheck(str_contains($html,'API sign-in was rejected') && !str_contains($html,'fixture-password'),'Failed login displays localized safe error');
$fixture->failLogin = false;
$auth = new Auth(['admin'=>['role'=>'viewer','password_hash'=>$hash]],sys_get_temp_dir());
try {
    hcRender('nextcloud',['view'=>'wizard','kind'=>'group']);
    throw new RuntimeException('Viewer entered mutation wizard');
} catch (RuntimeException $error) {
    hcCheck($error->getMessage()==='action_forbidden','Viewer cannot enter creation wizard');
}
LanguageManager::getInstance()->setLanguage('de');
hcCheck(str_contains(hcRender('nextcloud'),'Benutzer'),'German module translations are active');
fwrite(STDOUT,"Hosting and cloud workspace contracts passed.\n");
