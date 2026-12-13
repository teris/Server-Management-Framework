<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Providers\Provider;

/** WebUI ownership only. Network execution stays inside the public SDK. */
final class CommunityJobs
{
    public function __construct(private readonly DatabaseManager $database,private readonly Provider $provider,private readonly string $state){}
    private function rows(string $sql,array $parameters=[]): array{$s=$this->database->getConnection()->prepare($sql);$s->execute($parameters);return $s->fetchAll();}
    private function sdk(string $action,array $options): array
    {
        $result=$this->provider->hostRequest($action,['state_dir'=>$this->state.'/host-executions']+$options)->jsonSerialize();
        if(!$result['success'])throw new RuntimeException(in_array($result['error'],['ssh_invalid','ssh_auth_failed','ssh_host_key_mismatch','ssh_key_invalid','ssh_dependency_missing','ssh_job_not_found','ssh_job_not_running','ssh_storage_invalid'],true)?'pve_'.$result['error']:'pve_ssh_failed');
        return is_array($result['data'])?$result['data']:[];
    }
    public function list(Auth $auth): array
    {
        $this->cleanup();
        $rows=$this->rows('SELECT * FROM webui_host_jobs WHERE provider=?'.($auth->allows('configure')?'':' AND owner=?').' ORDER BY created_at DESC LIMIT 50',$auth->allows('configure')?['proxmox']:['proxmox',$auth->username()]);
        foreach($rows as &$row)if(in_array($row['state'],['queued','connecting','running'],true)){
            try{$status=$this->status($auth,$row['id'],0);$row['state']=$status['state'];}catch(\Throwable){}
        }unset($row);return $rows;
    }
    private function owned(Auth $auth,string $id): array
    {
        if(!$auth->allows('operate')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('pve_job_not_found');
        $row=$this->rows('SELECT * FROM webui_host_jobs WHERE id=? AND provider=?',[$id,'proxmox'])[0]??null;
        if(!$row||($row['owner']!==$auth->username()&&!$auth->allows('configure'))||(int)$row['expires_at']<time()){http_response_code(404);throw new RuntimeException('pve_job_not_found');}return $row;
    }
    public function create(Auth $auth,array $plan,array $connection,string $code,array $environment): array
    {
        $locks=$this->state.'/host-job-locks';if(!is_dir($locks)&&!mkdir($locks,0700,true)&&!is_dir($locks))throw new RuntimeException('pve_ssh_storage_invalid');
        $lock=fopen($locks.'/'.hash('sha256',$auth->username()).'.lock','c');
        if(!$lock)throw new RuntimeException('pve_job_limit');
        try{if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('pve_job_limit');return $this->createLocked($auth,$plan,$connection,$code,$environment);}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private function createLocked(Auth $auth,array $plan,array $connection,string $code,array $environment): array
    {
        if(!$auth->allows('operate')||ActionPolicy::readOnly())throw new RuntimeException('action_forbidden');
        $this->list($auth);$active=$this->rows("SELECT id FROM webui_host_jobs WHERE owner=? AND state IN ('queued','connecting','running')",[$auth->username()]);
        if(count($active)>=2)throw new RuntimeException('pve_job_limit');
        $id=bin2hex(random_bytes(16));
        $this->database->getConnection()->prepare('INSERT INTO webui_host_jobs (id,owner,provider,node,script_slug,script_name,mode,script_sha256,job_ref,state,created_at,updated_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$auth->username(),'proxmox',$plan['node'],$plan['slug'],mb_substr($plan['name'],0,200),$plan['mode'],$plan['sha256'],$id,'queued',time(),time(),time()+86400]);
        $allowed=['ctid','hostname','cpu','ram','disk','storage','template_storage','bridge','vlan','unprivileged','ip4','gateway4','iso_storage','snippet_storage'];
        $public=['slug'=>$plan['slug'],'node'=>$plan['node'],'mode'=>$plan['mode'],'parameters'=>array_intersect_key($plan['parameters']??[],array_flip($allowed))];
        $this->database->getConnection()->prepare('INSERT INTO webui_host_job_plans (job_id,plan_json) VALUES (?,?)')->execute([$id,json_encode($public,JSON_THROW_ON_ERROR)]);
        try{$this->sdk('start',['job_id'=>$id,'node'=>$plan['node'],'script'=>$code,'environment'=>$environment,'container'=>$plan['container']??null,'connection'=>$connection,'timeout'=>7200]);}
        catch(\Throwable $error){$this->database->getConnection()->prepare('UPDATE webui_host_jobs SET state=?,updated_at=? WHERE id=?')->execute(['failed',time(),$id]);throw $error;}
        $this->database->record($auth->username(),'proxmox','community_started',$plan['slug'].':'.$plan['node'],true);
        return $this->status($auth,$id,0);
    }
    public function retryPlan(Auth $auth,string $id): array
    {
        $row=$this->owned($auth,$id);
        if($row['state']!=='failed'||($this->status($auth,$id,0)['state']??'')!=='failed')throw new RuntimeException('pve_retry_failed_only');
        $saved=$this->rows('SELECT plan_json FROM webui_host_job_plans WHERE job_id=?',[$id])[0]??null;
        if(!$saved)throw new RuntimeException('pve_retry_unavailable');
        $plan=json_decode($saved['plan_json'],true,32,JSON_THROW_ON_ERROR);
        return $plan+['retry_of'=>$id];
    }
    public function status(Auth $auth,string $id,int $offset): array
    {
        $row=$this->owned($auth,$id);$data=$this->sdk('status',['id'=>$row['job_ref'],'offset'=>max(0,$offset)]);
        if(($data['state']??'')!==$row['state']){
            $this->database->getConnection()->prepare('UPDATE webui_host_jobs SET state=?,updated_at=? WHERE id=?')->execute([$data['state'],time(),$id]);
            if(in_array($data['state'],['completed','failed','cancelled'],true)){ReadCache::clear();$this->database->record($auth->username(),'proxmox','community_finished',$row['script_slug'].':'.$row['node'],$data['state']==='completed');}
        }
        return ['id'=>$id,'name'=>$row['script_name'],'node'=>$row['node'],'mode'=>$row['mode']]+$data;
    }
    public function control(Auth $auth,string $id,string $action,string $text=''): array
    {
        $row=$this->owned($auth,$id);ActionPolicy::write($auth);
        if(!in_array($action,['input','cancel'],true))throw new RuntimeException('action_forbidden');
        return $this->sdk($action,['id'=>$row['job_ref'],'text'=>$text]);
    }
    public function cleanup(): void
    {
        foreach($this->rows('SELECT id,job_ref FROM webui_host_jobs WHERE expires_at<?',[time()]) as $row){
            if(!preg_match('/^[a-f0-9]{32}$/D',$row['job_ref']))continue;
            $dir=$this->state.'/host-executions/'.$row['job_ref'];if(is_link($dir))continue;
            foreach(['info.json','output.log'] as $name){$path=$dir.'/'.$name;if(is_file($path)&&!is_link($path))unlink($path);}if(is_dir($dir))@rmdir($dir);
        }
        $this->database->getConnection()->prepare('DELETE FROM webui_host_jobs WHERE expires_at<?')->execute([time()]);
    }
}
