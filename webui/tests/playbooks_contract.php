<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,DatabaseManager,Inventory,ModuleLoader,ProxmoxBulk,ProxmoxTasks};
use Smf\WebUi\Modules\Playbooks\{PlaybookCatalog,PlaybookEngine};
require dirname(__DIR__).'/bootstrap.php';
function pbCheck(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function pbReject(callable $call,string $key):void {try{$call();throw new LogicException('Expected rejection: '.$key);}catch(RuntimeException $e){pbCheck($e->getMessage()===$key,$key.' got '.$e->getMessage());}}
$spy=new class implements TransportInterface {
 public int $writes=0;public bool $failed=false;
 public int $dockerStops=0;public int $dockerStarts=0;public int $renewals=0;public string $dockerState='running';public array $renewBodies=[];
 public function send(string $method,string $url,?string $body,array $headers):Response {
  $path=parse_url($url,PHP_URL_PATH);$op=parse_url($url,PHP_URL_QUERY);
  if($path==='/isp'){
   $value=match($op){'login'=>'fixture-session','logout'=>true,'server_get_all'=>[['server_id'=>1]],'dns_zone_get'=>[['id'=>9,'origin'=>'example.test.','server_id'=>1,'sys_groupid'=>1]],'dns_a_get'=>[],'dns_a_add'=>19,default=>throw new RuntimeException('Unexpected fixture RPC')};
   if($op==='dns_a_add')$this->writes++;
   $data=['code'=>'ok','response'=>$value];
   if($op==='server_get_all'&&$this->failed)$data=['code'=>'remote_fault','response'=>false];
  }elseif($path==='/pve/version')$data=['data'=>['version'=>'fixture']];
  elseif($path==='/pve/nodes')$data=['data'=>[['node'=>'node-a']]];
  elseif($path==='/pve/cluster/resources')$data=['data'=>[['type'=>'lxc','vmid'=>100,'name'=>'web01','node'=>'node-a','status'=>'running'],['type'=>'qemu','vmid'=>101,'name'=>'tpl','node'=>'node-a','status'=>'stopped','template'=>1]]];
  elseif(str_contains($path,'/tasks/'))$data=['data'=>['id'=>'9033','status'=>'stopped','exitstatus'=>'OK']];
  elseif($path==='/dock/version')$data=['Version'=>'fixture'];
  elseif($path==='/dock/containers/json')$data=[
   ['Id'=>str_repeat('a',64),'Names'=>['/web'],'Image'=>'nginx:stable','State'=>$this->dockerState],
   ['Id'=>str_repeat('b',64),'Names'=>['/frozen'],'Image'=>'redis:7','State'=>'paused'],
   ['Id'=>str_repeat('c',64),'Names'=>['/batch'],'Image'=>'busybox:1','State'=>'exited'],
  ];
  elseif($method==='POST'&&preg_match('~^/dock/containers/[a-f0-9]{64}/stop$~D',$path)){$this->dockerStops++;$this->dockerState='exited';$data=[];}
  elseif($method==='POST'&&preg_match('~^/dock/containers/[a-f0-9]{64}/start$~D',$path)){$this->dockerStarts++;$this->dockerState='running';$data=[];}
  elseif($path==='/cert/api/public/sentry/inventory')$data=['certificates'=>[['name'=>'example.test'],'*.wild.test']];
  elseif($method==='POST'&&$path==='/cert/api/public/sentry/renewal'){$this->renewals++;$this->renewBodies[]=json_decode((string)$body,true);$data=['accepted'=>true];}
  elseif(str_starts_with($path,'/cert/'))$data=['certificates'=>[]];
  else throw new RuntimeException('Unexpected fixture path');
  return new Response(true,200,$data,raw:json_encode($data,JSON_THROW_ON_ERROR));
 }
};
$config=['providers'=>[
 'proxmox'=>['enabled'=>true,'endpoint'=>'https://fixture.test/pve','auth'=>['token_id'=>'fixture','token_secret'=>'provider-secret']],
 'ispconfig'=>['enabled'=>true,'endpoint'=>'https://fixture.test/isp','auth'=>['username'=>'fixture','password'=>'provider-secret']],
 'letsencrypt'=>['enabled'=>true,'endpoint'=>'https://fixture.test/cert','auth'=>['inventory_token'=>'fixture-secret','control_token'=>'fixture-control']],
 'docker'=>['enabled'=>true,'endpoint'=>'https://fixture.test/dock','auth'=>[]],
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
 pbCheck(isset($loader->routes(new ProviderRegistry(['providers'=>[]]),$auth,$database)['playbooks']),'enabled module can explain missing providers');
 $engine=new PlaybookEngine($registry,$inventory,$database);
 $catalog=$engine->catalog();
 pbCheck(count($catalog)===6,'six declarative templates');
 pbCheck(($catalog[4]['id']??'')==='container-redeploy'&&$catalog[4]['available']&&!$catalog[4]['needs_dns']&&!$catalog[4]['needs_node'],'container-redeploy available with docker');
 pbCheck(($catalog[5]['id']??'')==='le-renew-reload'&&$catalog[5]['available']&&!$catalog[5]['needs_dns'],'le-renew-reload available with letsencrypt');
 pbCheck(($catalog[0]['id']??'')==='lxc-dns'&&$catalog[0]['available'],'lxc-dns available with providers');
 pbCheck(($catalog[1]['id']??'')==='website-dns'&&$catalog[1]['available'],'website-dns available with ispconfig');
 pbCheck(($catalog[2]['id']??'')==='dns-cert'&&$catalog[2]['available'],'dns-cert available with letsencrypt');
 pbCheck(($catalog[3]['id']??'')==='guest-dns-handoff'&&$catalog[3]['available']&&$catalog[3]['needs_guest']&&$catalog[3]['needs_node']&&$catalog[3]['needs_dns'],'guest-dns-handoff available with proxmox + dns');
 pbReject(fn()=>$engine->preflight('',false),'pb_choose_dns');
 $empty=new PlaybookEngine(new ProviderRegistry(['providers'=>[]]),$inventory,$database);
 pbCheck(!$empty->preflight('ispconfig',false)['proxmox']['ok'],'required providers absent blocks');
 $emptyCatalog=$empty->catalog();
 pbCheck(!$emptyCatalog[0]['available']&&in_array('proxmox',$emptyCatalog[0]['missing'],true),'catalog marks missing providers');
 $plan=['template'=>'lxc-dns','node'=>'node-a','lxc'=>['vmid'=>9033],'dns'=>['provider'=>'ispconfig','zone'=>'9','origin'=>'example.test','domain'=>'new.example.test','subdomain'=>'new','ip'=>'192.0.2.33','server_id'=>1,'client_id'=>0],'check_certificate'=>true];
 $id=$engine->start($auth,$plan);$run=$engine->get($auth,$id);pbCheck($run['state']==='ready','portable insert');
 $timeline=$engine->stepTimeline($run);pbCheck(count($timeline)===3&&$timeline[0]['state']==='current','timeline ready');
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
 $failedPlan=['template'=>'lxc-dns','node'=>'node-a','lxc'=>['vmid'=>9034],'dns'=>['provider'=>'ispconfig','zone'=>'9','origin'=>'example.test','domain'=>'partial.example.test','subdomain'=>'partial','ip'=>'192.0.2.44','server_id'=>1,'client_id'=>0],'check_certificate'=>true];
 $failedId=$engine->start($auth,$failedPlan);
 $database->getConnection()->prepare('UPDATE webui_playbook_runs SET state=?,step=?,results_json=?,revision=? WHERE id=?')->execute(['ready',1,json_encode(['lxc_task'=>'kept']),3,$failedId]);
 $spy->failed=true;pbReject(fn()=>$engine->execute($auth,$failedId,3),'pb_dependencies_failed');$spy->failed=false;
 $database->getConnection()->prepare("UPDATE webui_playbook_runs SET state='failed',step=1,results_json=? WHERE id=?")->execute([json_encode(['lxc_task'=>'kept','failed_step'=>1,'error_key'=>'pb_provider_failed']),$failedId]);
 $partial=$engine->get($auth,$failedId);$marks=$engine->stepTimeline($partial);
 pbCheck($marks[0]['state']==='done'&&$marks[1]['state']==='failed'&&$marks[2]['state']==='aborted','partial failure timeline');
 pbCheck(($partial['results']['lxc_task']??'')==='kept','prior step result retained');
 $row=$database->getConnection()->query("SELECT target FROM webui_activity WHERE action='playbook_step_accepted'")->fetchAll();pbCheck(!str_contains(json_encode($row),'secret'),'audit metadata only');
 // C5: guest DNS handoff (Proxmox guest -> DNS A on ISPConfig/OVH) reuses dnsPlan/createDns
 pbReject(fn()=>$engine->prepare('guest-dns-handoff','node-a','ispconfig','9','web01.example.test',false,['guest'=>'999','dns_ip'=>'192.0.2.55']),'pb_guest_invalid');
 pbReject(fn()=>$engine->prepare('guest-dns-handoff','node-a','ispconfig','9','web01.example.test',false,['guest'=>'101','dns_ip'=>'192.0.2.55']),'pb_guest_invalid');
 pbReject(fn()=>$engine->prepare('guest-dns-handoff','node-a','ispconfig','9','web01.example.test',false,['guest'=>'100','dns_ip'=>'not-an-ip']),'pb_static_ip');
 pbReject(fn()=>$engine->prepare('guest-dns-handoff','node-a','ispconfig','9','web01.other.test',false,['guest'=>'100','dns_ip'=>'192.0.2.55']),'pb_zone_invalid');
 $hplan=$engine->prepare('guest-dns-handoff','node-a','ispconfig','9','web01.example.test',false,['guest'=>'100','dns_ip'=>'192.0.2.55']);
 pbCheck($hplan['template']==='guest-dns-handoff'&&$hplan['guest']['name']==='web01'&&$hplan['dns']['domain']==='web01.example.test','handoff plan');
 $hid=$engine->start($auth,$hplan);$hrun=$engine->get($auth,$hid);
 $hline=$engine->stepTimeline($hrun);pbCheck(count($hline)===2&&$hline[0]['id']==='handoff_verify','handoff timeline without optional cert');
 $hw=$spy->writes;$engine->execute($auth,$hid,(int)$hrun['revision']);pbCheck($spy->writes===$hw,'handoff verify step is read-only');
 $hrun=$engine->get($auth,$hid);pbCheck($hrun['state']==='ready'&&(int)$hrun['step']===1,'handoff verify advances');
 $engine->execute($auth,$hid,(int)$hrun['revision']);pbCheck($spy->writes===$hw+1&&$engine->get($auth,$hid)['state']==='completed','handoff dns exactly one write');
 $sug=PlaybookEngine::dnsSuggestions(['1'=>['origin'=>'example.test'],'2'=>['origin'=>'sub.example.test']],'web01');
 pbCheck(count($sug)===2&&$sug[0]['origin']==='sub.example.test'&&$sug[0]['domain']==='web01.sub.example.test','dns suggestions longest zone first');
 $sug=PlaybookEngine::dnsSuggestions(['1'=>['origin'=>'example.test'],'2'=>['origin'=>'other.test']],'app.example.test');
 pbCheck($sug[0]['zone']==='1'&&$sug[0]['exact']&&$sug[0]['domain']==='app.example.test'&&PlaybookEngine::dnsSuggestions(['1'=>['origin'=>'example.test']],'bad name!')===[],'dns suggestions exact + invalid');
 pbCheck(PlaybookEngine::guestIp(['net0'=>'name=eth0,bridge=vmbr0,ip=192.0.2.10/24,gw=192.0.2.1'],'lxc')==='192.0.2.10'&&PlaybookEngine::guestIp(['net0'=>'name=eth0,ip=dhcp'],'lxc')===null&&PlaybookEngine::guestIp(['ipconfig0'=>'ip=198.51.100.7/24,gw=198.51.100.1'],'qemu')==='198.51.100.7','guest ip hint parsing');
 // F2: container-redeploy (Docker verify -> stop -> start) and le-renew-reload (inventory -> renew -> hint)
 $spy->dockerState='running';
 $web=str_repeat('a',64);
 pbCheck(array_column($engine->containerChoices(),'name')===['batch','web'],'container choices exclude paused, sorted by name');
 pbCheck($engine->certificateChoices()===['example.test','*.wild.test']||$engine->certificateChoices()===['*.wild.test','example.test'],'certificate choices from inventory');
 pbReject(fn()=>$engine->prepare('container-redeploy','','','','',false,['container'=>'not-hex','stop_timeout'=>'10']),'pb_invalid');
 pbReject(fn()=>$engine->prepare('container-redeploy','','','','',false,['container'=>str_repeat('d',64),'stop_timeout'=>'10']),'pb_container_invalid');
 pbReject(fn()=>$engine->prepare('container-redeploy','','','','',false,['container'=>str_repeat('b',64),'stop_timeout'=>'10']),'pb_container_invalid');
 pbReject(fn()=>$engine->prepare('container-redeploy','','','','',false,['container'=>$web,'stop_timeout'=>'0']),'pb_invalid');
 pbReject(fn()=>$engine->prepare('container-redeploy','','','','',false,['container'=>$web,'stop_timeout'=>'301']),'pb_invalid');
 $writesBefore=[$spy->dockerStops,$spy->dockerStarts];
 $cplan=$engine->prepare('container-redeploy','','','','',false,['container'=>$web,'stop_timeout'=>'15']);
 pbCheck($cplan['template']==='container-redeploy'&&$cplan['container']['name']==='web'&&$cplan['stop_timeout']===15&&!isset($cplan['dns']),'container plan');
 pbCheck([$spy->dockerStops,$spy->dockerStarts]===$writesBefore,'container prepare (dry run) writes nothing');
 $cid=$engine->start($auth,$cplan);$crun=$engine->get($auth,$cid);
 $cline=$engine->stepTimeline($crun);pbCheck(array_column($cline,'id')===['container_verify','container_stop','container_start'],'container timeline');
 $_POST=[];pbReject(fn()=>$engine->execute($auth,$cid,(int)$crun['revision']),'confirmation_required');$_POST=['confirm'=>'1'];
 $engine->execute($auth,$cid,(int)$crun['revision']);$crun=$engine->get($auth,$cid);
 pbCheck($crun['state']==='ready'&&(int)$crun['step']===1&&[$spy->dockerStops,$spy->dockerStarts]===$writesBefore,'container verify is read-only');
 $engine->execute($auth,$cid,(int)$crun['revision']);$crun=$engine->get($auth,$cid);
 pbCheck($spy->dockerStops===$writesBefore[0]+1&&$spy->dockerStarts===$writesBefore[1]&&(int)$crun['step']===2,'container stop exactly once');
 pbReject(fn()=>$engine->execute($auth,$cid,(int)$crun['revision']-1),'pb_conflict');
 $engine->execute($auth,$cid,(int)$crun['revision']);$crun=$engine->get($auth,$cid);
 pbCheck($crun['state']==='completed'&&$spy->dockerStarts===$writesBefore[1]+1&&$crun['results']['container_start']==='accepted','container start completes run');
 pbReject(fn()=>$engine->execute($auth,$cid,(int)$crun['revision']),'pb_conflict');
 pbCheck(!str_contains(json_encode($crun['results']),'secret'),'container results carry no secrets');
 // A container that vanished/renamed between review and step aborts without a write.
 $gone=$cplan;$gone['container']['name']='renamed';
 $gid=$engine->start($auth,$gone);$grun=$engine->get($auth,$gid);
 $before=[$spy->dockerStops,$spy->dockerStarts];
 pbReject(fn()=>$engine->execute($auth,$gid,(int)$grun['revision']),'pb_step_failed');
 $grun=$engine->get($auth,$gid);
 pbCheck($grun['state']==='failed'&&$grun['results']['error_key']==='pb_container_invalid'&&[$spy->dockerStops,$spy->dockerStarts]===$before,'renamed container aborts before writes');
 // Stopped container: stop step is skipped without an API call, start still runs.
 $spy->dockerState='exited';
 $splan=$engine->prepare('container-redeploy','','','','',false,['container'=>$web,'stop_timeout'=>'10']);
 $sid=$engine->start($auth,$splan);$before=[$spy->dockerStops,$spy->dockerStarts];
 for($i=0;$i<3;$i++){$srun=$engine->get($auth,$sid);$engine->execute($auth,$sid,(int)$srun['revision']);}
 $srun=$engine->get($auth,$sid);
 pbCheck($srun['state']==='completed'&&$spy->dockerStops===$before[0]&&$spy->dockerStarts===$before[1]+1&&$srun['results']['container_stop']==='already_stopped','stopped container skips stop call');
 $spy->dockerState='running';
 $docker_off=new PlaybookEngine(new ProviderRegistry(['providers'=>[]]),$inventory,$database);
 pbCheck(!$docker_off->catalog()[4]['available']&&in_array('docker',$docker_off->catalog()[4]['missing'],true),'container-redeploy blocked without docker');
 // Let's Encrypt renewal
 pbReject(fn()=>$engine->prepare('le-renew-reload','','','','',false,['certificate'=>'missing.test']),'pb_cert_invalid');
 pbReject(fn()=>$engine->prepare('le-renew-reload','','','','',false,['certificate'=>'bad name!']),'pb_invalid');
 $lplan=$engine->prepare('le-renew-reload','','','','',false,['certificate'=>'example.test','dry_run'=>'1','reload_hint'=>'1']);
 pbCheck($lplan['dry_run']===true&&$lplan['reload_hint']===true&&$lplan['certificate']['name']==='example.test','le plan');
 $defaults=$engine->prepare('le-renew-reload','','','','',false,['certificate'=>'*.wild.test']);
 pbCheck($defaults['dry_run']===true&&$defaults['reload_hint']===false,'le defaults to dry run without hint');
 pbCheck(count(PlaybookCatalog::stepsForPlan($defaults))===2&&count(PlaybookCatalog::stepsForPlan($lplan))===3,'reload hint step is optional');
 pbCheck(PlaybookCatalog::impactKey($lplan,'le_renew')==='pb_le_renew_dry_impact'&&PlaybookCatalog::impactKey(['dry_run'=>false],'le_renew')==='pb_le_renew_impact'&&PlaybookCatalog::impactKey([],'container_verify')==='pb_container_verify_impact','impact keys per step');
 $renewalsBefore=$spy->renewals;$lid=$engine->start($auth,$lplan);$lrun=$engine->get($auth,$lid);
 $engine->execute($auth,$lid,(int)$lrun['revision']);$lrun=$engine->get($auth,$lid);
 pbCheck($spy->renewals===$renewalsBefore&&(int)$lrun['step']===1,'le inventory step is read-only');
 $engine->execute($auth,$lid,(int)$lrun['revision']);$lrun=$engine->get($auth,$lid);
 pbCheck($spy->renewals===$renewalsBefore+1&&($spy->renewBodies[0]['certificateId']??'')==='example.test'&&($spy->renewBodies[0]['dryRun']??null)===true&&$lrun['state']==='ready'&&(int)$lrun['step']===2,'le renew sends one dry-run request');
 $engine->execute($auth,$lid,(int)$lrun['revision']);$lrun=$engine->get($auth,$lid);
 pbCheck($spy->renewals===$renewalsBefore+1&&$lrun['state']==='completed'&&$lrun['results']['reload_hint']==='not_needed_dry_run','reload hint step makes no provider call');
 $real=$engine->prepare('le-renew-reload','','','','',false,['certificate'=>'example.test','dry_run'=>'0']);
 $rid=$engine->start($auth,$real);
 for($i=0;$i<2;$i++){$rrun=$engine->get($auth,$rid);$engine->execute($auth,$rid,(int)$rrun['revision']);}
 $rrun=$engine->get($auth,$rid);
 pbCheck($rrun['state']==='completed'&&($spy->renewBodies[1]['dryRun']??null)===false&&$rrun['results']['renewal']==='accepted','real renewal without hint completes after two steps');
 $leOff=new PlaybookEngine(new ProviderRegistry(['providers'=>[]]),$inventory,$database);
 pbCheck(!$leOff->catalog()[5]['available']&&in_array('letsencrypt',$leOff->catalog()[5]['missing'],true),'le-renew-reload blocked without letsencrypt');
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
