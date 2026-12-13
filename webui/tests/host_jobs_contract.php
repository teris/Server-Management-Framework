<?php
declare(strict_types=1);
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Providers\Provider;
use Smf\WebUi\Core\{Auth,CommunityJobs,DatabaseManager};
require dirname(__DIR__).'/bootstrap.php';
final class HostFixtureProvider extends Provider
{
    public string $job='';public string $state='running';
    public function hostRequest(string $action,array $options): ResponseInterface
    {
        if($action==='start')$this->job=$options['job_id'];
        if($action==='cancel')$this->state='cancelled';
        return new Response(true,200,['id'=>$this->job,'state'=>$this->state,'offset'=>0,'text'=>'fixture output','has_more'=>false]);
    }
}
function checkJobs(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$databases=[new DatabaseManager('sqlite::memory:')];
if($dsn=getenv('SMF_TEST_DB_DSN'))$databases[]=new DatabaseManager($dsn,getenv('SMF_TEST_DB_USER')?:null,getenv('SMF_TEST_DB_PASSWORD')?:null);
$state=sys_get_temp_dir().'/smf-job-test-'.bin2hex(random_bytes(6));mkdir($state,0700);
$hash=password_hash('fixture-password',PASSWORD_DEFAULT);$users=['owner'=>['role'=>'operator','password_hash'=>$hash],'other'=>['role'=>'operator','password_hash'=>$hash],'admin'=>['role'=>'admin','password_hash'=>$hash]];
$auth=new Auth($users,$state);putenv('SMF_WEBUI_READ_ONLY=0');$_POST=['confirm'=>'1'];
try{foreach($databases as $database){
 $database->migrate(dirname(__DIR__,2));$provider=new HostFixtureProvider([]);$jobs=new CommunityJobs($database,$provider,$state);
 $_SESSION=['user'=>'owner','credential'=>Auth::credential($users['owner'])];
 $plan=['node'=>'fixture-node','slug'=>'fixture','name'=>'Fixture','mode'=>'advanced','sha256'=>str_repeat('a',64),'container'=>null,'parameters'=>['ctid'=>9033,'bridge'=>'vmbr1','password'=>'never-persist-fixture-password','private_key'=>'never-persist-private-key','ssh_public_key'=>'do-not-copy-either']];
 $job=$jobs->create($auth,$plan,['password'=>'never-persist-fixture-password'],'#!/bin/bash',[]);
 checkJobs($job['state']==='running','job starts');
 $statement=$database->getConnection()->prepare('SELECT * FROM webui_host_jobs WHERE id=?');$statement->execute([$job['id']]);$row=$statement->fetch();
 checkJobs($row['owner']==='owner'&&$row['script_sha256']===$plan['sha256']&&!str_contains(json_encode($row),'never-persist'),'private ownership metadata');
 try{$jobs->retryPlan($auth,$job['id']);throw new LogicException('retry running job accepted');}catch(RuntimeException $e){checkJobs($e->getMessage()==='pve_retry_failed_only','retry running rejected');}
 $provider->state='failed';$jobs->status($auth,$job['id'],0);$retry=$jobs->retryPlan($auth,$job['id']);
 checkJobs($retry['retry_of']===$job['id']&&$retry['parameters']===['ctid'=>9033,'bridge'=>'vmbr1']&&!str_contains(json_encode($retry),'persist'),'retry keeps public fields only');
 $provider->state='running';try{$jobs->retryPlan($auth,$job['id']);throw new LogicException('stale failed status accepted');}catch(RuntimeException $e){checkJobs($e->getMessage()==='pve_retry_failed_only','retry verifies SDK state');}
 $provider->state='failed';$jobs->status($auth,$job['id'],0);
 $_SESSION=['user'=>'other','credential'=>Auth::credential($users['other'])];
 try{$jobs->status($auth,$job['id'],0);throw new LogicException('cross-owner read accepted');}catch(RuntimeException $e){checkJobs($e->getMessage()==='pve_job_not_found','ownership error');}
 checkJobs($jobs->list($auth)===[],'other list empty');
 try{$jobs->retryPlan($auth,$job['id']);throw new LogicException('cross-owner retry accepted');}catch(RuntimeException $e){checkJobs($e->getMessage()==='pve_job_not_found','retry ownership');}
 $_SESSION=['user'=>'admin','credential'=>Auth::credential($users['admin'])];
 checkJobs(count($jobs->list($auth))===1,'admin visibility');
 checkJobs($jobs->retryPlan($auth,$job['id'])['retry_of']===$job['id'],'admin retry visibility');
 checkJobs($jobs->control($auth,$job['id'],'cancel')['state']==='cancelled','confirmed cancellation');
 checkJobs($jobs->status($auth,$job['id'],0)['state']==='cancelled','SQL terminal state');
 $database->getConnection()->prepare('UPDATE webui_host_jobs SET expires_at=? WHERE id=?')->execute([time()-1,$job['id']]);$jobs->cleanup();
 $statement->execute([$job['id']]);checkJobs($statement->fetch()===false,'expiry cleanup');
 $statement=$database->getConnection()->prepare('SELECT job_id FROM webui_host_job_plans WHERE job_id=?');$statement->execute([$job['id']]);checkJobs($statement->fetch()===false,'private retry plan cascades on cleanup');
 echo 'Host job ownership contracts passed: '.$database->getDriverType()."\n";
}}finally{
 foreach(glob($state.'/host-job-locks/*.lock')?:[] as $file)unlink($file);
 if(is_dir($state.'/host-job-locks'))rmdir($state.'/host-job-locks');rmdir($state);putenv('SMF_WEBUI_READ_ONLY');
}
