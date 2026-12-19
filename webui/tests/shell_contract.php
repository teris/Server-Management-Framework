<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Auth,LanguageManager,ShellNavigation};
require dirname(__DIR__).'/bootstrap.php';
function checkShell(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$hash=password_hash('fixture-password',PASSWORD_DEFAULT);
$users=['admin'=>['role'=>'admin','password_hash'=>$hash],'viewer'=>['role'=>'viewer','password_hash'=>$hash],'analyst'=>['role'=>'analytics','password_hash'=>$hash]];
$auth=new Auth($users,sys_get_temp_dir());$providers=array_fill_keys(['proxmox','portainer','ispconfig','opensearch'],[]);
$_SESSION=['user'=>'admin','credential'=>Auth::credential($users['admin'])];
foreach(['de','en'] as $lang){
 LanguageManager::getInstance()->setLanguage($lang);
 $query=['route'=>'proxmox','view'=>'detail','node'=>'node-a','kind'=>'qemu','id'=>'9010','tab'=>'resources'];
 $context=ShellNavigation::context('proxmox',$query,$providers,$auth);
 checkShell(str_contains($context['title'],'9010')&&count($context['breadcrumbs'])===4,'guest context');
 checkShell(!str_contains(json_encode($context),'shell_'),'missing shell translation');
 checkShell($context['recent']!==null&&str_contains($context['recent'],'tab=resources'),'canonical guest URL');
 $unsafe=$query+['password'=>'never-persist'];
 checkShell(ShellNavigation::context('proxmox',$unsafe,$providers,$auth)['recent']===null,'arbitrary query excluded');
 checkShell(ShellNavigation::context('proxmox',array_replace($query,['view'=>'manage']),$providers,$auth)['recent']===null,'write form excluded');
 checkShell(ShellNavigation::context('proxmox',$query,[],$auth)['recent']===null,'disabled provider excluded');
 $isp=ShellNavigation::context('ispconfig',['route'=>'ispconfig','view'=>'detail','entity'=>'clients','id'=>'7'],$providers,$auth);
 checkShell(count($isp['breadcrumbs'])===4&&!str_contains($isp['title'],'shell_'),'client breadcrumb');
 $items=ShellNavigation::recentItems([$context['recent'],$context['recent'],'https://external.test/?route=profile','?route=proxmox&view=action&action=delete','?route=profile&token=never-persist'],$providers,$auth);
 checkShell(count($items)===1&&$items[0]['recent']===true,'safe deduplicated recent list');
}
$_SESSION=['user'=>'viewer','credential'=>Auth::credential($users['viewer'])];
checkShell(ShellNavigation::recentItems(['?route=users','?route=connections','?route=raw'],$providers,$auth)===[],'role-filtered recents');
$_SESSION=['user'=>'analyst','credential'=>Auth::credential($users['analyst'])];
$items=ShellNavigation::recentItems(['?route=proxmox','?route=opensearch','?route=profile'],$providers,$auth);
checkShell(count($items)===2,'analytics role cannot recover infrastructure history');
$_SESSION=['user'=>'admin','credential'=>Auth::credential($users['admin'])];
LanguageManager::getInstance()->setLanguage('de');
$providers['docker']=[];$providers['ovh']=[];$providers['nextcloud']=[];
$docker=ShellNavigation::context('docker',['route'=>'docker','view'=>'detail','id'=>'abc123def456'],$providers,$auth);
checkShell(count($docker['breadcrumbs'])>=3&&str_contains($docker['title'],'abc123'),'docker detail breadcrumb');
$ovh=ShellNavigation::context('ovh',['route'=>'ovh','view'=>'vps','service'=>'vps-1'],$providers,$auth);
checkShell(count($ovh['breadcrumbs'])>=3&&$ovh['recent']!==null&&str_contains($ovh['recent'],'service=vps-1'),'ovh service breadcrumb');
$analytics=ShellNavigation::context('opensearch',['route'=>'opensearch','view'=>'analytics'],$providers,$auth);
checkShell(count($analytics['breadcrumbs'])>=3&&str_contains($analytics['title'],'Analytics'),'analytics breadcrumb');
$multi=ShellNavigation::context('letsencrypt',['route'=>'letsencrypt','instance'=>'default-2'],['letsencrypt'=>[]],$auth);
checkShell(count($multi['breadcrumbs'])>=3&&in_array('default-2',array_column($multi['breadcrumbs'],'label'),true),'instance crumb for non-default');
$fc=(string)file_get_contents(dirname(__DIR__).'/src/Core/FrontController.php');
checkShell(str_contains($fc,'topbar-trail')&&str_contains($fc,"t('workspace')")||str_contains($fc,'$tr(\'workspace\')'),'topbar trail uses workspace root');
$css=(string)file_get_contents(dirname(__DIR__).'/public/ui/design.css');
checkShell(str_contains($css,'position:sticky')&&str_contains($css,'.topbar-trail'),'sticky topbar trail styles');
// D4 palette actions: confirm-page links only, gated by operate + write mode, built from existing caches.
$stateDir=sys_get_temp_dir().'/smf-d4-'.bin2hex(random_bytes(4));mkdir($stateDir,0700);
\Smf\WebUi\Core\ReadCache::configure($stateDir,'d4-revision');
\Smf\WebUi\Core\ReadCache::remember('snapshot:proxmox:default',static fn():array=>['ok'=>true,'guests'=>[
    ['id'=>'9010','name'=>'web-vm','node'=>'node-a','type'=>'qemu','status'=>'running','template'=>false],
    ['id'=>'9011','name'=>'web-tpl','node'=>'node-a','type'=>'qemu','status'=>'stopped','template'=>true],
]]);
\Smf\WebUi\Core\ReadCache::remember('containers:docker:prod',static fn():array=>[
    ['id'=>'abc123def456','name'=>'api-web','image'=>'x','status'=>'stopped','ports'=>''],
]);
$users['operator']=['role'=>'operator','password_hash'=>$hash];
$authD4=new Auth($users,sys_get_temp_dir());
$actionProviders=['proxmox:default'=>[],'docker:prod'=>[]];
foreach(['de','en'] as $lang){
 LanguageManager::getInstance()->setLanguage($lang);
 $_SESSION=['user'=>'operator','credential'=>Auth::credential($users['operator'])];
 $actions=\Smf\WebUi\Core\InventorySearch::actions($actionProviders,$authD4,'web',true);
 checkShell(count($actions)===2,'palette actions for guest and container');
 foreach($actions as $action){
  checkShell(($action['kind']??'')==='action'&&($action['confirm']??false)===true,'action kind and confirm flag');
  checkShell(str_contains($action['url'],'view=action')&&!str_contains($action['url'],'delete'),'confirm page link, never delete');
  checkShell(!str_contains($action['title'],'palette_')&&!str_contains($action['group'],'palette_'),'palette action translated');
 }
 $byUrl=array_column($actions,'url');
 checkShell(count(array_filter($byUrl,static fn($u)=>str_contains($u,'action=shutdown')&&str_contains($u,'kind=qemu')&&str_contains($u,'node=node-a')&&str_contains($u,'id=9010')))===1,'running guest shutdown confirm link');
 checkShell(count(array_filter($byUrl,static fn($u)=>str_contains($u,'route=docker')&&str_contains($u,'action=start')&&str_contains($u,'instance=prod')))===1,'stopped container start confirm link with instance');
 checkShell(\Smf\WebUi\Core\InventorySearch::actions($actionProviders,$authD4,'tpl',true)===[],'templates excluded');
}
checkShell(\Smf\WebUi\Core\InventorySearch::actions($actionProviders,$authD4,'w',true)===[],'query below two characters yields no actions');
checkShell(\Smf\WebUi\Core\InventorySearch::actions($actionProviders,$authD4,'web',false)===[],'read-only hides resource actions');
$_SESSION=['user'=>'viewer','credential'=>Auth::credential($users['viewer'])];
checkShell(\Smf\WebUi\Core\InventorySearch::actions($actionProviders,$authD4,'web',true)===[],'viewer gets no resource actions');
$uiApi=(string)file_get_contents(dirname(__DIR__).'/src/Core/UiApi.php');
checkShell(str_contains($uiApi,"'kind'=>'action'")&&str_contains($uiApi,"allows('operate')")&&str_contains($uiApi,"role()==='admin'"),'UiApi action gating wired');
$shellJs=(string)file_get_contents(dirname(__DIR__).'/public/ui/shell.js');
checkShell(str_contains($shellJs,"item.kind === 'action'")&&str_contains($shellJs,'palette_action_badge'),'shell.js renders action badge');
foreach(['de','en'] as $lang){
 LanguageManager::getInstance()->setLanguage($lang);
 foreach(['palette_actions','palette_action_badge','palette_action_confirm_hint','palette_action_fleet_probe','palette_action_fleet_operate','palette_action_cache_clear','palette_action_start','palette_action_shutdown'] as $key)
  checkShell(\Smf\WebUi\Core\t($key)!==$key&&trim(\Smf\WebUi\Core\t($key))!=='','palette key '.$lang.':'.$key);
}
echo "Shell route, role, privacy and DE/EN contracts passed.\n";
