<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,DatabaseManager,Inventory,InventorySearch,LanguageManager,ReadCache,WizardDraftStore,WizardExperience};
use function Smf\WebUi\Core\t;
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
 'docker'=>['enabled'=>true,'endpoint'=>'https://docker.test','auth'=>[]],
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
 wizardCheck(WizardExperience::consume('proxmox',$auth,new ProviderRegistry(['providers'=>[]]),$inventory)===null,'disabled target excluded');
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);$_SESSION['wizard_success']['revision']='outdated';
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)===null,'configuration binding');
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);$_SESSION['wizard_success']['created']=time()-601;
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)===null,'receipt expiry');
 ReadCache::remember('snapshot:proxmox',static fn()=>['ok'=>false]);
 WizardExperience::complete('proxmox','vm',[],$auth,$inventory);
 wizardCheck(WizardExperience::consume('proxmox',$auth,$registry,$inventory)['links']===[],'failed connection hides links');
 ReadCache::clear();
 ReadCache::remember('snapshot:proxmox',static fn()=>['ok'=>true,'nodes'=>[['node'=>'node-a']],'guests'=>[['id'=>'101','node'=>'node-a','type'=>'qemu','name'=>'Cached VM']]]);
 ReadCache::remember('snapshot:portainer',static fn()=>['ok'=>true,'environments'=>[['id'=>'1','name'=>'Local']]]);
 ReadCache::remember('containers:1',static fn()=>[['id'=>'container-a','name'=>'Cached Container']]);
 ReadCache::remember('stacks:1',static fn()=>[['Id'=>9,'Name'=>'Cached Stack']]);
 ReadCache::remember('ispconfig:details-v1:websites:'.hash('sha256','[]'),static fn()=>['ok'=>true,'rows'=>[['domain_id'=>7,'domain'=>'cached.example.test','ssl_key'=>'never-return-key']]]);
 ReadCache::remember('hosting:ispconfig:0:',static fn()=>['ok'=>true,'websites'=>[],'zones'=>[['id'=>'3','domain'=>'zone.example.test']]]);
 ReadCache::remember('hosting:nextcloud:0:',static fn()=>['ok'=>true,'users'=>['alice'],'groups'=>['editors']]);
 $rows=InventorySearch::items($registry->all(),$auth);
 $encoded=json_encode($rows);
 wizardCheck(count($rows)>=6&&!str_contains($encoded,'never-return'),'normalized resources only');
 wizardCheck(str_contains($encoded,'node-a')&&str_contains($encoded,'Cached Stack')&&str_contains($encoded,'zone.example.test')&&str_contains($encoded,'alice'),'nodes stacks zones users from cache');
 wizardCheck(InventorySearch::items([],$auth)===[],'disabled inventory hidden');
 $viewer=new Auth(['actor'=>['role'=>'analytics','password_hash'=>$hash]],'');
 wizardCheck(InventorySearch::items($registry->all(),$viewer)===[],'analytics cannot search infrastructure');
 WizardExperience::complete('docker','action',['id'=>'container-a'],$auth,$inventory);
 $dockerLinks=WizardExperience::consume('docker',$auth,$registry,$inventory);
 wizardCheck($dockerLinks!==null&&count($dockerLinks['links'])>=1,'docker next actions');
 $draft=['actor'=>'actor','provider'=>'proxmox','kind'=>'vm','created'=>time(),'token'=>'once'];
 wizardCheck(WizardExperience::draftReady($draft,$draft,$auth),'valid review');
 wizardCheck(!WizardExperience::draftReady($draft,null,$auth),'consumed draft unusable');
 $draftDb=new DatabaseManager('sqlite::memory:');
 $draftDb->migrate(dirname(__DIR__,2));
 WizardDraftStore::remember($draftDb,$auth,'resource',[
  'provider'=>'proxmox','kind'=>'vm','target'=>'node-a','values'=>['name'=>'box','password'=>'never-persist'],'created'=>time(),
 ],$inventory->configurationRevision());
 $resumed=WizardDraftStore::resumeValues($draftDb,$auth,'resource','proxmox',$inventory->configurationRevision(),'vm','node-a');
 wizardCheck($resumed!==null&&($resumed['values']['name']??'')==='box'&&($resumed['values']['password']??'x')==='','persistent draft scrubbed');
 wizardCheck(!str_contains(json_encode($draftDb->setting(WizardDraftStore::settingKey('resource','actor','proxmox'))),'never-persist'),'no secrets in store');
 $_SESSION['credential']=hash('sha256','other-scope');
 wizardCheck(WizardDraftStore::resumeValues($draftDb,$auth,'resource','proxmox',$inventory->configurationRevision(),'vm','node-a')===null,'scope binding');
 $_SESSION['credential']=Auth::credential($users['actor']);
 WizardDraftStore::remember($draftDb,$auth,'resource',[
  'provider'=>'proxmox','kind'=>'vm','target'=>'node-a','values'=>['name'=>'box'],'created'=>time()-WizardDraftStore::TTL-1,
 ],$inventory->configurationRevision());
 wizardCheck(WizardDraftStore::resumeValues($draftDb,$auth,'resource','proxmox',$inventory->configurationRevision(),'vm','node-a')===null,'ttl expiry');
 foreach(['de','en'] as $language){
  LanguageManager::getInstance()->setLanguage($language);
  wizardCheck(t('wizard_draft_resumed')!=='wizard_draft_resumed'&&t('wizard_next_detail')!=='wizard_next_detail','draft resume translations');
 }
 wizardCheck($spy->calls===0,'no cache warming, probes or mutations');
 echo "Wizard review, success, visibility and cached inventory contracts passed.\n";
}finally{
 $cache=$temp.'/read-cache/'.hash('sha256','fixture');foreach(glob($cache.'/*')?:[] as $file)if(is_file($file))unlink($file);
 @rmdir($cache);@rmdir($temp.'/read-cache');@rmdir($temp);
}
