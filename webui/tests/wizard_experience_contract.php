<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,Inventory,InventorySearch,LanguageManager,ReadCache,WizardExperience};
require dirname(__DIR__).'/bootstrap.php';
function wizardCheck(bool $ok,string $why):void { if(!$ok)throw new RuntimeException($why); }
$spy=new class implements TransportInterface {
 public int $calls=0;
 public function send(string $method,string $url,?string $body,array $headers):Response{$this->calls++;throw new RuntimeException('Unexpected API request');}
};
$config=['providers'=>[
 'proxmox'=>['enabled'=>true,'endpoint'=>'https://pve.test','auth'=>['token_id'=>'fixture','token_secret'=>'fixture-secret']],
 'portainer'=>['enabled'=>true,'endpoint'=>'https://containers.test','auth'=>['api_key'=>'fixture-secret']],
 'ispconfig'=>['enabled'=>true,'endpoint'=>'https://sites.test','auth'=>['username'=>'fixture','password'=>'fixture-secret']],
 'nextcloud'=>['enabled'=>true,'endpoint'=>'https://cloud.test','auth'=>['username'=>'fixture','password'=>'fixture-secret']],
]];
$registry=new ProviderRegistry($config,static fn()=>$spy);$inventory=new Inventory($registry,'fixture');
$hash=password_hash('fixture-password',PASSWORD_DEFAULT);$users=['actor'=>['role'=>'operator','password_hash'=>$hash]];
$_SESSION=['user'=>'actor','credential'=>Auth::credential($users['actor'])];$auth=new Auth($users,'');
$temp=sys_get_temp_dir().'/smf-wizard-'.bin2hex(random_bytes(6));mkdir($temp,0700);ReadCache::configure($temp,'fixture');$_SERVER['REQUEST_METHOD']='GET';$_GET=[];
try{
 foreach(['de','en'] as $language){
  LanguageManager::getInstance()->setLanguage($language);
  foreach(['proxmox'=>['vm','lxc'],'portainer'=>['container','stack'],'ispconfig'=>['website','dns_zone'],'nextcloud'=>['user','group','membership']] as $provider=>$kinds)foreach($kinds as $kind){
   WizardExperience::complete($provider,$kind,['target'=>$provider==='proxmox'?'node-a':'1','userid'=>'new-user','password'=>'never-store-password'],$auth,$inventory);
   wizardCheck(!str_contains(json_encode($_SESSION['wizard_success']),'never-store'),'minimal receipt');
   wizardCheck(WizardExperience::consume('metrics',$auth,$registry,$inventory)===null&&isset($_SESSION['wizard_success']),'other routes preserve receipt');
   $result=WizardExperience::consume($provider,$auth,$registry,$inventory);
   wizardCheck($result!==null&&count($result['links'])>=1&&count($result['links'])<=3,'one to three followups');
   foreach($result['links'] as $link){parse_str(substr($link['url'],1),$args);wizardCheck($args['route']===$provider&&!isset($args['action'],$args['draft_token']),'same provider navigation only');}
   wizardCheck(WizardExperience::consume($provider,$auth,$registry,$inventory)===null,'one-time success');
  }
 }
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);
 wizardCheck(WizardExperience::consume('proxmox',$auth,new ProviderRegistry([]),$inventory)===null,'disabled target excluded');
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);$_SESSION['wizard_success']['revision']='outdated';
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)===null,'configuration binding');
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);$_SESSION['wizard_success']['created']=time()-601;
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)===null,'receipt expiry');
 ReadCache::remember('snapshot:proxmox',static fn()=>['ok'=>false]);
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)['links']===[],'failed connection hides links');
 ReadCache::clear();
 ReadCache::remember('snapshot:proxmox',static fn()=>['ok'=>true,'guests'=>[['id'=>'101','node'=>'node-a','type'=>'qemu','name'=>'Cached VM']]]);
 ReadCache::remember('snapshot:portainer',static fn()=>['ok'=>true,'environments'=>[['id'=>'1']]]);
 ReadCache::remember('containers:1',static fn()=>[['id'=>'container-a','name'=>'Cached Container']]);
 ReadCache::remember('ispconfig:details-v1:websites:'.hash('sha256','[]'),static fn()=>['ok'=>true,'rows'=>[['domain_id'=>7,'domain'=>'cached.example.test','ssl_key'=>'never-return-key']]]);
 $rows=InventorySearch::items($registry->all(),$auth);
 wizardCheck(count($rows)===3&&!str_contains(json_encode($rows),'never-return'),'normalized resources only');
 wizardCheck(InventorySearch::items([],$auth)===[],'disabled inventory hidden');
 $viewer=new Auth(['actor'=>['role'=>'analytics','password_hash'=>$hash]],'');
 wizardCheck(InventorySearch::items($registry->all(),$viewer)===[],'analytics cannot search infrastructure');
 $draft=['actor'=>'actor','provider'=>'proxmox','kind'=>'vm','created'=>time(),'token'=>'once'];
 wizardCheck(WizardExperience::draftReady($draft,$draft,$auth),'valid review');
 wizardCheck(!WizardExperience::draftReady($draft,null,$auth),'consumed draft unusable');
 wizardCheck($spy->calls===0,'no cache warming, probes or mutations');
 echo "Wizard review, success, visibility and cached inventory contracts passed.\n";
}finally{
 $cache=$temp.'/read-cache/'.hash('sha256','fixture');foreach(glob($cache.'/*')?:[] as $file)if(is_file($file))unlink($file);
 @rmdir($cache);@rmdir($temp.'/read-cache');@rmdir($temp);
}
