<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Auth,ConfigManager,Connections,DatabaseManager,JsonConfigError,SessionStore};
require dirname(__DIR__).'/bootstrap.php';
function sessionCheck(bool $ok,string $why):void { if(!$ok)throw new RuntimeException($why); }
$databases=[new DatabaseManager('sqlite::memory:')];
if($dsn=getenv('SMF_TEST_DB_DSN'))$databases[]=new DatabaseManager($dsn,getenv('SMF_TEST_DB_USER')?:null,getenv('SMF_TEST_DB_PASSWORD')?:null);
$hash=password_hash('fixture-password',PASSWORD_DEFAULT);
$owner='session-'.bin2hex(random_bytes(6));$other=$owner.'-other';
$records=[$owner=>['role'=>'viewer','password_hash'=>$hash],$other=>['role'=>'viewer','password_hash'=>$hash]];
$auth=new Auth($records,'');
foreach($databases as $database){
 $database->migrate(dirname(__DIR__,2));$store=new SessionStore($database);
 try{
  $_SESSION=['user'=>$owner,'credential'=>Auth::credential($records[$owner])];
  sessionCheck($store->resume($auth),'legacy adoption');$first=$_SESSION;$firstId=$_SESSION['session_key'];
  $store->register($auth);$second=$_SESSION;$secondId=$_SESSION['session_key'];
  sessionCheck(count($store->all($auth))===2,'two sessions');
  $_SESSION=['user'=>$other,'credential'=>Auth::credential($records[$other])];$store->register($auth);$foreign=$_SESSION['session_key'];
  $_SESSION=$first;
  foreach([$firstId,$foreign,str_repeat('0',32)] as $id){
   try{$store->revoke($auth,$id);throw new LogicException('unsafe revoke');}catch(RuntimeException){}
  }
  $store->revoke($auth,$secondId);sessionCheck($store->resume($auth),'initiator retained');
  $_SESSION=$second;sessionCheck(!$store->resume($auth),'target revoked');
  $_SESSION=$first;sessionCheck(count($store->all($auth))===1,'revoked excluded');
  sessionCheck(!str_contains(json_encode($store->all($auth)),'credential_digest'),'no credential in public rows');
  $records[$owner]['session_version']=bin2hex(random_bytes(16));
  $_SESSION['credential']=Auth::credential($records[$owner]);$store->renewCurrent($owner);$auth=new Auth($records,'');
  sessionCheck($store->resume($auth),'credential renewal retained');
  $database->getConnection()->prepare('UPDATE webui_sessions SET last_seen=? WHERE id=?')->execute([time()-1801,$firstId]);
  sessionCheck(!$store->resume($auth),'idle expiry');
  echo 'Session ownership, legacy adoption, renewal and expiry contracts passed: '.$database->getDriverType()."\n";
 }finally{$database->getConnection()->prepare('DELETE FROM webui_sessions WHERE username=? OR username=?')->execute([$owner,$other]);}
}
foreach([
 "{\n\"providers\": {\n\"a\": invalid\n}}"=>3,
 "{\n\"providers\": {\n\"a\": true,\n}}"=>4,
 "{\n\"providers\" {}\n}"=>2,
 "{\n\"providers\": {}\n} trailing"=>3,
] as $json=>$line)sessionCheck((new JsonConfigError($json))->lineNumber===$line,'JSON line position');
$entry=['enabled'=>false,'endpoint'=>'https://username:secret@api.invalid/root?token=hidden#fragment','timeout'=>17,'auth'=>['password'=>'never-public'],'headers'=>['Authorization'=>'never-header'],'tls'=>['verify_ssl'=>true,'client_key'=>'/etc/private/key.pem'],'custom'=>'never-custom'];
$public=ConfigManager::publicEntry($entry);$json=json_encode($public);
foreach(['never-public','never-header','never-custom','username','secret','token=','fragment'] as $secret)sessionCheck(!str_contains($json,$secret),'redaction leak');
$duplicate=ConfigManager::duplicateEntry($entry);
sessionCheck($duplicate['auth']===[]&&!isset($duplicate['headers'],$duplicate['custom'])&&$duplicate['timeout']===17&&$duplicate['tls']['client_key']==='/etc/private/key.pem','non-secret draft');
$reset=ConfigManager::resetEntry(['enabled'=>true,'endpoint'=>'https://example.invalid','timeout'=>42,'protocol'=>'ssh','auth'=>['password'=>'secret'],'tls'=>['verify_ssl'=>false]]);
sessionCheck($reset['enabled']===false&&$reset['auth']===[]&&$reset['timeout']===42&&$reset['protocol']==='ssh'&&($reset['tls']['verify_ssl']??null)===false&&!str_contains(json_encode($reset),'secret'),'reset entry clears secrets');
$view=file_get_contents(dirname(__DIR__).'/views/connections.php');
sessionCheck(str_contains($view,'bulk_disable')&&str_contains($view,'bulk_reset')&&str_contains($view,'data-confirm'),'connections UI uses dialog confirms');
sessionCheck(substr_count($view,'name="confirm"')===0,'connections view has no repeated confirm checkboxes');
sessionCheck(str_contains($view,'connection-bulk-panel')&&str_contains($view,'connection-manage-panel'),'bulk and per-card actions are collapsed');
sessionCheck(str_contains($view,'add_instance')&&str_contains($view,'name="instance"'),'connections UI supports multi-instance actions');
$connectionsSrc=file_get_contents(dirname(__DIR__).'/src/Core/Connections.php');
sessionCheck(str_contains($connectionsSrc,"'bulk_disable'")&&str_contains($connectionsSrc,"'bulk_reset'")&&str_contains($connectionsSrc,"'reset'")&&str_contains($connectionsSrc,"'add_instance'"),'Connections handles reset/disable/add_instance actions');
sessionCheck(class_exists(\Smf\WebUi\Core\ProviderInstances::class)&&method_exists(\Smf\Sdk\Config\ConfigLoader::class,'normalize'),'multi-instance helpers present');
$normalized=\Smf\Sdk\Config\ConfigLoader::normalize(['providers'=>['docker'=>['enabled'=>false,'endpoint'=>'http://localhost','auth'=>[],'socket'=>'/var/run/docker.sock']]]);
sessionCheck(isset($normalized['providers']['docker']['instances']['default']['display_name']),'legacy migrates to instances.default');
$connJs=file_get_contents(dirname(__DIR__).'/public/ui/connections.js');
sessionCheck(str_contains($connJs,'data-confirm')&&str_contains($connJs,'window.confirm'),'connections.js confirms via dialog');
$before=json_encode(['providers'=>['a'=>['enabled'=>true,'endpoint'=>'https://a.example','auth'=>['token'=>'secret-a']]]],JSON_PRETTY_PRINT)."\n";
$after=json_encode(['providers'=>['a'=>['enabled'=>false,'endpoint'=>'https://b.example','auth'=>['token'=>'secret-b']]]],JSON_PRETTY_PRINT)."\n";
$redactedBefore=ConfigManager::redactDocument($before);$redactedAfter=ConfigManager::redactDocument($after);
sessionCheck(!str_contains($redactedBefore,'secret-a')&&!str_contains($redactedAfter,'secret-b'),'diff inputs redacted');
$diff=ConfigManager::redactedDiff($redactedBefore,$redactedAfter);
sessionCheck($diff!==[]&&!str_contains(json_encode($diff),'secret-'),'redacted diff has no secrets');
$historyDb=new DatabaseManager('sqlite::memory:');$historyDb->migrate(dirname(__DIR__,2));
Connections::rememberCheck($historyDb,'proxmox',['ok'=>true,'status'=>200,'duration_ms'=>12.5],'rev-1');
Connections::rememberCheck($historyDb,'proxmox',['ok'=>false,'status'=>401,'duration_ms'=>9.0,'error'=>'overview_auth_failed'],'rev-1');
$history=Connections::history($historyDb,'proxmox');
sessionCheck(count($history)===2&&$history[1]['ok']===false&&!str_contains(json_encode($history),'password'),'connection history ring');
Connections::rememberCheck($historyDb,'letsencrypt:default-2',['ok'=>false,'status'=>400,'duration_ms'=>566.0,'error'=>'wizard_letsencrypt_certbot_failed'],'rev-le');
$leStored=$historyDb->setting('connection-check:letsencrypt:default-2');
sessionCheck(($leStored['error']??null)==='wizard_letsencrypt_certbot_failed','LE certbot failure key persisted');
$missing=Connections::missingFields('docker',['enabled'=>true,'auth'=>[]],['auth'=>[],'socket'=>'/var/run/docker.sock']);
sessionCheck(in_array('socket',$missing,true),'docker missing socket');
$complete=Connections::missingFields('docker',['enabled'=>true,'display_name'=>'Docker','socket'=>'/var/run/docker.sock','auth'=>[]],['auth'=>[]]);
sessionCheck($complete===[],'docker socket present');
$dockerTcp=\Smf\Sdk\Config\ConfigLoader::validate('docker',[
    'enabled'=>true,'endpoint'=>'https://10.77.0.120:2376','auth'=>[],'tls'=>['verify_ssl'=>true],
    'socket'=>'/var/run/docker.sock','timeout'=>30,'display_name'=>'Docker',
]);
sessionCheck(($dockerTcp['protocol']??'')==='tcp'&&!isset($dockerTcp['socket']),'remote docker drops leftover socket');
$dockerSsh=\Smf\Sdk\Config\ConfigLoader::validate('docker',[
    'enabled'=>true,'protocol'=>'ssh','auth'=>['host'=>'10.77.0.120','username'=>'root','password'=>'x','fingerprint'=>'SHA256:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'],
    'socket'=>'/var/run/docker.sock','timeout'=>30,'display_name'=>'Docker',
]);
sessionCheck(($dockerSsh['protocol']??'')==='ssh'&&($dockerSsh['endpoint']??'')==='https://unused.invalid','docker ssh protocol');
$dockerSshSrc=(string)file_get_contents(dirname(__DIR__,2).'/sdk/php/src/Providers/DockerSsh.php');
sessionCheck(str_contains($dockerSshSrc,"#'^/")||str_contains($dockerSshSrc,'#^/'),'docker ssh path regex uses safe delimiter');
sessionCheck(is_file(dirname(__DIR__,2).'/sdk/php/src/Providers/DockerSsh.php'),'docker ssh provider present');
$leCertbot=Connections::missingFields('letsencrypt',['enabled'=>true,'display_name'=>'LE','protocol'=>'certbot','auth'=>[],'config_dir'=>'/etc/letsencrypt','archive_dir'=>'/etc/letsencrypt/archive'],['auth'=>[]]);
sessionCheck($leCertbot===[],'certbot local needs no tokens');
$leSsh=Connections::missingFields('letsencrypt',['enabled'=>true,'display_name'=>'LE','protocol'=>'ssh','auth'=>['host'=>'certs.example'],'config_dir'=>'/etc/letsencrypt','archive_dir'=>'/etc/letsencrypt/archive'],['auth'=>[]]);
sessionCheck(in_array('auth_username',$leSsh,true)&&in_array('auth_fingerprint',$leSsh,true),'ssh missing username and fingerprint');
echo "Connection redaction, duplicate and JSON diagnostics contracts passed.\n";
