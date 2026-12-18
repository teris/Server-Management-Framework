<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,DashboardOverview,Inventory,LanguageManager,NextcloudWorkspace,ReadCache,ShellNavigation,View};
require dirname(__DIR__).'/bootstrap.php';
function ncCheck(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$spy=new class implements TransportInterface {
 public array $calls=[];
 public function send(string $method,string $url,?string $body,array $headers):Response{
  $path=parse_url($url,PHP_URL_PATH);$this->calls[]=[$method,$path];
  $data=match($path){'/ocs/v2.php/cloud/users'=>['users'=>['alice']],'/ocs/v2.php/cloud/groups'=>['groups'=>['team']],'/ocs/v2.php/cloud/groups/team'=>['users'=>['alice']],'/ocs/v2.php/cloud/users/alice'=>['id'=>'alice','displayname'=>'Alice','quota'=>['used'=>1024,'total'=>-3],'password'=>'never-store-secret','recoveryCodes'=>['never-store-secret']],default=>throw new RuntimeException('Unexpected fixture request')};
  return Response::http(200,json_encode(['ocs'=>['meta'=>['status'=>'ok','statuscode'=>200],'data'=>$data]],JSON_THROW_ON_ERROR));
 }
};
$config=['providers'=>['nextcloud'=>['enabled'=>true,'endpoint'=>'https://cloud.test','auth'=>['username'=>'fixture','password'=>'never-show-password']]]];
$registry=new ProviderRegistry($config,static fn()=>$spy);
$temp=sys_get_temp_dir().'/smf-nextcloud-'.bin2hex(random_bytes(6));mkdir($temp,0700);ReadCache::configure($temp,'nextcloud-fixture');$_SERVER['REQUEST_METHOD']='GET';$_GET=[];
try{
 $state=NextcloudWorkspace::load($registry,'users');ncCheck($state['ok']&&$state['data']['ids']===['alice']&&count($spy->calls)===1,'user scope only');
 ncCheck(NextcloudWorkspace::load($registry,'users')===$state&&count($spy->calls)===1,'read cache respected');
 $state=NextcloudWorkspace::load($registry,'groups');ncCheck($state['ok']&&count($spy->calls)===2,'group scope independent');
 $state=NextcloudWorkspace::load($registry,'user',id:'alice');ncCheck($state['ok']&&$state['data']['groups_available']===false&&!str_contains(json_encode($state),'secret'),'detail field projection');
 $state=NextcloudWorkspace::load($registry,'group',id:'team');$calls=count($spy->calls);NextcloudWorkspace::load($registry,'group',25,'alice','team');ncCheck(count($spy->calls)===$calls,'member search/page reuses one bounded read');
 foreach(glob($temp.'/read-cache/'.hash('sha256','nextcloud-fixture').'/*.json')?:[] as $file)ncCheck(!str_contains(file_get_contents($file),'secret'),'no credential/recovery cache');
 foreach(['users','groups','user','group','account','status'] as $scope){
  $state=NextcloudWorkspace::read($scope,static fn()=>new Response(false,200,[],error:'OCS error 998'),static fn($data)=>$data);
  ncCheck($state['error']==='nc_'.$scope.'_forbidden'&&!$state['ok'],'OCS scope mapping');
 }
 $state=NextcloudWorkspace::read('users',static fn()=>new Response(false,401,error:'never-show-secret'),static fn($data)=>$data);ncCheck($state['error']==='nc_auth_failed','HTTP auth mapping');
 $state=NextcloudWorkspace::read('user',static fn()=>new Response(false,404),static fn($data)=>$data);ncCheck($state['error']==='nc_not_found','missing detail mapping');
 $hash=password_hash('fixture-password',PASSWORD_DEFAULT);$_SESSION=['user'=>'actor','credential'=>hash('sha256',$hash)];$auth=new Auth(['actor'=>['role'=>'viewer','password_hash'=>$hash]],'');
 foreach(['de','en'] as $language){
  LanguageManager::getInstance()->setLanguage($language);$strings=LanguageManager::getInstance()->loadModuleTranslations('nextcloud');
  foreach(['nc_users_empty','nc_groups_empty','nc_group_empty','nc_response_invalid','nc_scope_help','nc_auth_failed','nc_not_found','nc_tab_users','nc_tab_groups',...array_map(static fn($v)=>'nc_'.$v.'_forbidden',['users','groups','user','group','account','status'])] as $key)ncCheck(isset($strings[$key])&&trim($strings[$key])!=='','missing '.$language.':'.$key);
  $nav=ShellNavigation::context('nextcloud',['view'=>'users'],['nextcloud'=>[]],$auth);ncCheck($nav['recent']==='?route=nextcloud&view=users'&&str_contains($nav['title'],$strings['nc_tab_users']),'translated safe list navigation');
  $nav=ShellNavigation::context('nextcloud',['view'=>'user','id'=>'alice'],['nextcloud'=>[]],$auth);ncCheck($nav['recent']===null,'no account identifier in recent history');
  $card=View::providerCard('nextcloud',['language_module'=>'nextcloud'],['pending'=>true]);ncCheck(str_contains($card,'view=users'),'pending dashboard direct user link');
 }
 ncCheck(DashboardOverview::workspaceUrl('nextcloud')==='?route=nextcloud&view=users'&&DashboardOverview::workspaceUrl('proxmox')==='?route=proxmox','provider-specific dashboard URL');
 ncCheck(!NextcloudWorkspace::identifier('../')&&!NextcloudWorkspace::identifier("bad\0id")&&NextcloudWorkspace::identifier('alice@example.test'),'identifier guard');
 // C4: share/quota hints derive from existing SDK data only
 ncCheck(NextcloudWorkspace::quotaHint(['used'=>95,'total'=>100])['level']==='critical'&&NextcloudWorkspace::quotaHint(['used'=>80,'total'=>100])['level']==='warning'&&NextcloudWorkspace::quotaHint(['used'=>10,'total'=>100])['percent']===10&&NextcloudWorkspace::quotaHint(['used'=>1,'total'=>-3])['level']==='unlimited'&&NextcloudWorkspace::quotaHint([])['level']==='unknown','quota hint levels');
 $sharing=NextcloudWorkspace::sharing(['capabilities'=>['files_sharing'=>['api_enabled'=>true,'resharing'=>false,'public'=>['enabled'=>true,'upload'=>false],'secret'=>'never-store-secret']]]);
 ncCheck($sharing['present']&&$sharing['api']===true&&$sharing['resharing']===false&&$sharing['public']===true&&!str_contains(json_encode($sharing),'secret')&&NextcloudWorkspace::sharing([])['present']===false,'sharing capability projection');
 ncCheck(NextcloudWorkspace::isShareApp('files_sharing')&&!NextcloudWorkspace::isShareApp('calendar'),'share app badge ids');
 $ncSource=(string)file_get_contents(dirname(__DIR__).'/src/Core/NextcloudWorkspace.php');
 ncCheck(str_contains($ncSource,'Csrf::valid')&&str_contains($ncSource,'provider-home-confirm.php')&&str_contains($ncSource,"'enable_app'")&&str_contains($ncSource,"'disable_app'"),'app toggles keep CSRF + confirm');
 foreach(['de','en'] as $language){LanguageManager::getInstance()->setLanguage($language);$strings=LanguageManager::getInstance()->loadModuleTranslations('nextcloud');
  foreach(['nc_share_hints_title','nc_share_hint_apps','nc_share_hint_user','nc_share_hint_group','nc_quota_scope_hint','nc_quota_hint_ok','nc_quota_hint_warning','nc_quota_hint_critical','nc_quota_hint_unlimited','nc_quota_hint_unknown','nc_share_app_badge','nc_app_toggle_confirm_hint','nc_flag_on','nc_flag_off']as $key)ncCheck(isset($strings[$key])&&trim($strings[$key])!=='','C4 missing '.$language.':'.$key);} ncCheck(count(array_filter($spy->calls,static fn($call)=>$call[0]!=='GET'))===0,'read-first no mutations');
 echo "Nextcloud scope, projection, caching, DE/EN and dashboard link contracts passed.\n";
}finally{
 $cache=$temp.'/read-cache/'.hash('sha256','nextcloud-fixture');foreach(glob($cache.'/*')?:[] as $file)if(is_file($file))unlink($file);@rmdir($cache);@rmdir($temp.'/read-cache');@rmdir($temp);
}
