<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Auth,ConfigManager,DatabaseManager,JsonConfigError,SessionStore};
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
echo "Connection redaction, duplicate and JSON diagnostics contracts passed.\n";
