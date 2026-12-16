<?php
declare(strict_types=1);
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{Auth,Csrf,DatabaseManager,Inventory,IspconfigDnsWizard,IspconfigFields,IspconfigWorkspace,LanguageManager};
require dirname(__DIR__).'/bootstrap.php';
function ispUxCheck(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function ispUxReject(callable $call,string $key):void {try{$call();throw new LogicException('Expected '.$key);}catch(RuntimeException $e){ispUxCheck($e->getMessage()===$key,$key.' got '.$e->getMessage());}}
$keys=IspconfigFields::translationKeys();
foreach(['de','en'] as $language){
 LanguageManager::getInstance()->setLanguage($language);
 foreach($keys as $module=>$items)foreach($items as $key){$text=\Smf\WebUi\Core\t($key,module:$module==='module'?'ispconfig':'core');ispUxCheck(trim($text)!==''&&$text!==$key,'missing '.$language.':'.$key);}
}
LanguageManager::getInstance()->setLanguage('de');
$rows=[];for($i=80;$i>=1;$i--)$rows[]=['client_id'=>$i,'company_name'=>'Customer '.$i,'email'=>'person'.$i.'@example.test'];
$page=IspconfigWorkspace::paginate('clients',$rows,'person71',20,50);ispUxCheck($page['total']===1&&$page['page']===0&&$page['rows'][0]['client_id']===71,'global search before page');
$page=IspconfigWorkspace::paginate('clients',$rows,'',1,25);ispUxCheck($page['rows'][0]['client_id']===26&&$page['pages']===4,'deterministic natural sort');
$page=IspconfigWorkspace::paginate('clients',$rows,'missing',99,999);ispUxCheck($page['rows']===[]&&$page['page']===0&&$page['size']===25,'empty clamp and bounded page size');
$labelMaps=['websites'=>['11'=>'fixture.example.test'],'owners'=>['42'=>['label'=>'Fixture customer','id'=>'7']],'servers'=>['1'=>'fixture-host'],'clients'=>[],'databaseUsers'=>[]];
$assigned=IspconfigWorkspace::assignment($labelMaps,'ftp',['parent_domain_id'=>11,'sys_groupid'=>42]);
ispUxCheck($assigned===['entity'=>'websites','id'=>'11','label'=>'fixture.example.test'],'website assignment prefers domain name');
$owned=IspconfigWorkspace::assignment($labelMaps,'websites',['parent_domain_id'=>0,'sys_groupid'=>42]);
ispUxCheck($owned===['entity'=>'clients','id'=>'7','label'=>'Fixture customer'],'owner assignment resolves customer name');
ispUxCheck(IspconfigWorkspace::assignment($labelMaps,'clients',['sys_groupid'=>42])===null,'clients have no assignment column target');
$records=IspconfigDnsWizard::suggestions('new.example.test',['ipv4'=>'192.0.2.45','ipv6'=>'2001:db8::45','www'=>'1','mail'=>'mail.example.test']);
ispUxCheck(array_column($records,'type')===['A','AAAA','CNAME','MX'],'independent contextual proposals');
ispUxCheck(count(IspconfigDnsWizard::suggestions('example.test',['ipv4'=>'192.0.2.45']))===1,'no invented MX or alias');
ispUxReject(fn()=>IspconfigDnsWizard::suggestions('example.test',[]),'ic_dns_records_required');
ispUxReject(fn()=>IspconfigDnsWizard::suggestions('example.test',['ipv4'=>'*']),'ic_dns_address_invalid');
ispUxReject(fn()=>IspconfigDnsWizard::suggestions('example.test',['ipv6'=>'192.0.2.45']),'ic_dns_address_invalid');
ispUxReject(fn()=>IspconfigDnsWizard::suggestions('example.test',['mail'=>'malicious; command']),'ic_dns_mail_invalid');
$users=['owner'=>['role'=>'operator','password_hash'=>password_hash('fixture-password',PASSWORD_DEFAULT)]];$auth=new Auth($users,'');$_SESSION=['user'=>'owner','credential'=>Auth::credential($users['owner'])];
$registry=new ProviderRegistry(['providers'=>[]]);$inventory=new Inventory($registry,'revision-a');$url=IspconfigDnsWizard::handoff($auth,$inventory,'ispconfig','example.test',['password'=>'never-store-secret','ip_address'=>'*']);parse_str(substr($url,1),$args);$id=$args['handoff'];
ispUxCheck(!str_contains(json_encode($_SESSION['dns_handoffs']),'never-store-secret'),'minimal public context');
ispUxCheck(IspconfigDnsWizard::context($auth,$inventory,$id)['ipv4']==='','no wildcard IP guessed');
ispUxReject(fn()=>IspconfigDnsWizard::context($auth,new Inventory($registry,'revision-b'),$id),'ic_dns_handoff_expired');
$_SESSION['dns_handoffs'][$id]['created']=time()-601;ispUxReject(fn()=>IspconfigDnsWizard::context($auth,$inventory,$id),'ic_dns_handoff_expired');$_SESSION['dns_handoffs'][$id]['created']=time();
$_SESSION['dns_handoffs'][$id]['credential']='other';ispUxReject(fn()=>IspconfigDnsWizard::context($auth,$inventory,$id),'ic_dns_handoff_expired');$_SESSION['dns_handoffs'][$id]['credential']=$_SESSION['credential'];
$_SESSION['dns_handoffs'][$id]['draft']=['token'=>'fixture','created'=>time(),'provider'=>'ispconfig','zone_id'=>'1','zone'=>[],'records'=>$records];
$database=new DatabaseManager('sqlite::memory:');$database->migrate(dirname(__DIR__,2));
putenv('SMF_WEBUI_READ_ONLY=1');$_SERVER['REQUEST_METHOD']='POST';$_GET=['handoff'=>$id];$_POST=['action'=>'commit','confirm'=>'1','csrf'=>Csrf::token(),'draft_token'=>'fixture'];
ob_start();IspconfigDnsWizard::show([],$auth,[],true,[],$registry,$inventory,$database);$html=ob_get_clean();
ispUxCheck(str_contains($html,\Smf\WebUi\Core\t('read_only_notice')),'read-only blocks forged DNS commit');ispUxCheck(isset($_SESSION['dns_handoffs'][$id]['draft']),'read-only consumes no mutation draft');
putenv('SMF_WEBUI_READ_ONLY');echo "ISPConfig global pagination, dictionary, DNS proposals and owned follow-up contracts passed.\n";
