<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,DatabaseManager,Inventory,ModuleLoader,ProxmoxBulk,ProxmoxTasks};
use Smf\WebUi\Modules\Playbooks\PlaybookEngine;
require dirname(__DIR__).'/bootstrap.php';
function pbCheck(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function pbReject(callable $call,string $key):void {try{$call();throw new LogicException('Expected rejection: '.$key);}catch(RuntimeException $e){pbCheck($e->getMessage()===$key,$key.' got '.$e->getMessage());}}
$spy=new class implements TransportInterface {
 public int $writes=0;public bool $failed=false;
 public function send(string $method,string $url,?string $body,array $headers):Response {
  $path=parse_url($url,PHP_URL_PATH);$op=parse_url($url,PHP_URL_QUERY);
  if($path==='/isp'){
   $value=match($op){'login'=>'fixture-session','logout'=>true,'server_get_all'=>[['server_id'=>1]],'dns_zone_get'=>[['id'=>9,'origin'=>'example.test.','server_id'=>1,'sys_groupid'=>1]],'dns_a_get'=>[],'dns_a_add'=>19,default=>throw new RuntimeException('Unexpected fixture RPC')};
   if($op==='dns_a_add')$this->writes++;
   $data=['code'=>'ok','response'=>$value];
   if($op==='server_get_all'&&$this->failed)$data=['code'=>'remote_fault','response'=>false];
  }elseif($path==='/pve/version')$data=['data'=>['version'=>'fixture']];
  elseif(str_contains($path,'/tasks/'))$data=['data'=>['id'=>'9033','status'=>'stopped','exitstatus'=>'OK']];
  elseif(str_starts_with($path,'/cert/'))$data=['certificates'=>[]];
  else throw new RuntimeException('Unexpected fixture path');
  return new Response(true,200,$data,raw:json_encode($data,JSON_THROW_ON_ERROR));
 }
};
$config=['providers'=>[
 'proxmox'=>['enabled'=>true,'endpoint'=>'https://fixture.test/pve','auth'=>['token_id'=>'fixture','token_secret'=>'provider-secret']],
 'ispconfig'=>['enabled'=>true,'endpoint'=>'https://fixture.test/isp','auth'=>['username'=>'fixture','password'=>'provider-secret']],
 'letsencrypt'=>['enabled'=>true,'endpoint'=>'https://fixture.test/cert','auth'=>['inventory_token'=>'fixture-secret']],
 'ovh'=>['enabled'=>false,'endpoint'=>'https://never-load.test'],
]];
$registry=new ProviderRegistry($config,static fn()=>$spy);$inventory=new Inventory($registry,'revision-a');
$hash=password_hash('fixture-password',PASSWORD_DEFAULT);$users=['owner'=>['role'=>'operator','password_hash'=>$hash],'other'=>['role'=>'operator','password_hash'=>$hash]];
$auth=new Auth($users,'');$_SESSION=['user'=>'owner','credential'=>Auth::credential($users['owner'])];$_POST=['confirm'=>'1'];putenv('SMF_WEBUI_READ_ONLY=0');
$databases=[new DatabaseManager('sqlite::memory:')];
if($dsn=getenv('SMF_TEST_DB_DSN'))$databases[]=new DatabaseManager($dsn,getenv('SMF_TEST_DB_USER')?:null,getenv('SMF_TEST_DB_PASSWORD')?:null);
$loader=new ModuleLoader(dirname(__DIR__).'/src/Modules');
pbCheck(!isset($loader->routes($registry,$auth)['playbooks'])&&!class_exists(PlaybookEngine::class,false),'disabled module code not loaded');
pbCheck($registry->get('ovh')===null,'disabled provider absent');
foreach($databases as $database){
 $database->migrate(dirname(__DIR__,2));$database->migrate(dirname(__DIR__,2));
 $database->saveSetting('module:playbooks',false);
 pbCheck(!isset($loader->routes($registry,$auth,$database)['playbooks']),'off flag hides route');
 $database->saveSetting('module:playbooks',true);
 pbCheck(isset($loader->routes(new ProviderRegistry([]),$auth,$database)['playbooks']),'enabled module can explain missing providers');
 $engine=new PlaybookEngine($registry,$inventory,$database);
 pbReject(fn()=>$engine->preflight('',false),'pb_choose_dns');
 $empty=new PlaybookEngine(new ProviderRegistry([]),$inventory,$database);
 pbCheck(!$empty->preflight('ispconfig',false)['proxmox']['ok'],'required providers absent blocks');
 $plan=['template'=>'lxc-dns','node'=>'node-a','lxc'=>['vmid'=>9033],'dns'=>['provider'=>'ispconfig','zone'=>'9','origin'=>'example.test','domain'=>'new.example.test','subdomain'=>'new','ip'=>'192.0.2.33','server_id'=>1,'client_id'=>0],'check_certificate'=>true];
 $id=$engine->start($auth,$plan);$run=$engine->get($auth,$id);pbCheck($run['state']==='ready','portable insert');
 $_SESSION=['user'=>'other','credential'=>Auth::credential($users['other'])];pbReject(fn()=>$engine->get($auth,$id),'pb_not_found');
 $_SESSION=['user'=>'owner','credential'=>Auth::credential($users['owner'])];
 $database->getConnection()->prepare('UPDATE webui_playbook_runs SET state=?,results_json=? WHERE id=?')->execute(['waiting',json_encode(['lxc_task'=>'UPID:node-a:0001:0002:0003:vzcreate:9033:root@pam!api:']),$id]);
 $engine->poll($auth,$id);$run=$engine->get($auth,$id);pbCheck($run['state']==='ready'&&(int)$run['step']===1,'task gate portable CAS');
 $revision=(int)$run['revision'];pbReject(fn()=>$engine->execute($auth,$id,$revision-1),'pb_conflict');
 $changed=new PlaybookEngine($registry,new Inventory($registry,'revision-b'),$database);pbReject(fn()=>$changed->execute($auth,$id,$revision),'pb_conflict');
 $spy->failed=true;pbReject(fn()=>$engine->execute($auth,$id,$revision),'pb_dependencies_failed');$spy->failed=false;
 $_POST=[];pbReject(fn()=>$engine->execute($auth,$id,$revision),'confirmation_required');$_POST=['confirm'=>'1'];
 putenv('SMF_WEBUI_READ_ONLY=1');pbReject(fn()=>$engine->execute($auth,$id,$revision),'read_only_notice');putenv('SMF_WEBUI_READ_ONLY=0');
 $before=$spy->writes;$engine->execute($auth,$id,$revision);pbCheck($spy->writes===$before+1,'exactly one DNS mutation');
 pbReject(fn()=>$engine->execute($auth,$id,$revision),'pb_conflict');pbCheck($spy->writes===$before+1,'replay blocked');
 $run=$engine->get($auth,$id);$engine->execute($auth,$id,(int)$run['revision']);pbCheck($engine->get($auth,$id)['state']==='completed','inventory read completes');
 $row=$database->getConnection()->query("SELECT target FROM webui_activity WHERE action='playbook_step_accepted'")->fetchAll();pbCheck(!str_contains(json_encode($row),'secret'),'audit metadata only');
 echo 'Playbook gates, ownership, replay and portable state passed: '.$database->getDriverType()."\n";
}
pbCheck(ProxmoxTasks::valid('node-a','UPID:node-a:0001:0002:0003:qmstart:9010:root@pam!api:'),'token UPID');
pbCheck(!ProxmoxTasks::valid('other','UPID:node-a:0001:0002:0003:qmstart:9010:root@pam:'),'node UPID binding');
$clean=ProxmoxTasks::clean("\033[31mhello\033[0m\npassword=do-not-show\n-----BEGIN PRIVATE KEY-----\n".str_repeat('A',70));
pbCheck(str_contains($clean,'hello')&&!str_contains($clean,'do-not-show')&&!str_contains($clean,str_repeat('A',70))&&!str_contains($clean,"\033"),'terminal redaction and controls');
$guest=['id'=>'1','node'=>'node-a','type'=>'lxc','template'=>true];
pbReject(fn()=>ProxmoxBulk::targets([['id'=>'1','node'=>'node-a','kind'=>'lxc']],['guests'=>[$guest]],'start'),'pve_bulk_template');
pbReject(fn()=>ProxmoxBulk::targets([],[],'stop'),'pve_bulk_invalid');
putenv('SMF_WEBUI_READ_ONLY');echo "Proxmox task and bulk contracts passed.\n";
