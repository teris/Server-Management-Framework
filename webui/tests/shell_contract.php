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
echo "Shell route, role, privacy and DE/EN contracts passed.\n";
