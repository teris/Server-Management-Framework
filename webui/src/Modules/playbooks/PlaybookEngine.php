<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\Playbooks;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\{ActionPolicy,Auth,DatabaseManager,Inventory,IspconfigCrud,ProviderHealth,ProxmoxTasks,ReadCache,ResourceWizard};

/** Local orchestration state; every external operation uses the public PHP SDK. */
final class PlaybookEngine
{
    public const DNS_PROVIDERS=['ispconfig','ovh'];
    public function __construct(private readonly ProviderRegistry $registry,private readonly Inventory $inventory,private readonly DatabaseManager $database) {}
    private function active(): void
    {
        if($this->database->setting('module:playbooks',false)!==true)throw new RuntimeException('pb_disabled');
    }
    private static function data(\Smf\Sdk\Contracts\ResponseInterface $response,bool $pve=false): mixed
    {
        $result=$response->jsonSerialize();if(!$result['success'])throw new RuntimeException('pb_provider_failed');
        return $pve?($result['data']['data']??null):$result['data'];
    }
    public function dnsChoices(): array
    {
        return array_values(array_filter(self::DNS_PROVIDERS,fn($id)=>$this->registry->get($id)!==null));
    }
    public function preflight(string $dns,bool $cert): array
    {
        $this->active();if(!in_array($dns,self::DNS_PROVIDERS,true))throw new RuntimeException('pb_choose_dns');
        $checks=[];foreach(array_unique(['proxmox',$dns,...($cert?['letsencrypt']:[])]) as $id){
            $checks[$id]=$this->registry->get($id)?ProviderHealth::check($id,$this->registry):['ok'=>false,'status'=>0,'error'=>'provider_not_found','duration_ms'=>0];
        }
        return $checks;
    }
    private function connected(array $plan): void
    {
        foreach($this->preflight($plan['dns']['provider'],$plan['check_certificate']) as $check)if(!$check['ok'])throw new RuntimeException('pb_dependencies_failed');
    }
    public function zones(string $dns): array
    {
        if(!in_array($dns,$this->dnsChoices(),true))throw new RuntimeException('pb_choose_dns');
        $provider=$this->registry->get($dns);$zones=[];
        $rows=$dns==='ispconfig'?self::data($provider->listDnsZones(['primary_id'=>[]])):self::data($provider->request('GET','/domain/zone'));
        if(!is_array($rows))throw new RuntimeException('pb_provider_failed');
        foreach(array_slice($rows,0,1000) as $row){
            if($dns==='ispconfig'){
                if(!is_array($row)||!ctype_digit((string)($row['id']??'')))continue;
                $id=(string)$row['id'];$origin=strtolower(rtrim((string)($row['origin']??''),'.'));
                $zones[$id]=['origin'=>$origin,'server_id'=>(int)($row['server_id']??0),'client_id'=>IspconfigCrud::owner($provider,$row)];
            }elseif(is_string($row))$zones[$row]=['origin'=>strtolower(rtrim($row,'.'))];
        }
        return $zones;
    }
    public function prepare(string $node,string $dns,string $zone,string $domain,bool $cert,array $values): array
    {
        $this->active();$domain=strtolower(trim($domain));
        if(!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||!str_contains($domain,'.')||strlen($domain)>253)throw new RuntimeException('pb_invalid');
        $selected=$this->zones($dns)[$zone]??throw new RuntimeException('pb_zone_invalid');$origin=$selected['origin'];
        if($domain!==$origin&&!str_ends_with($domain,'.'.$origin))throw new RuntimeException('pb_zone_invalid');
        $nodes=$this->inventory->snapshot('proxmox',true);if(!in_array($node,array_column($nodes['nodes']??[],'node'),true))throw new RuntimeException('resource_target_invalid');
        $fields=ResourceWizard::fields('lxc',$this->inventory->metadata('proxmox',$node,'lxc'));
        $payload=ResourceWizard::payload('lxc',$values,$fields);
        if(in_array((string)$payload['vmid'],array_column($nodes['guests']??[],'id'),true))throw new RuntimeException('pve_id_in_use');
        $ip=explode('/',$values['ip4']??'')[0];if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))throw new RuntimeException('pb_static_ip');
        $plan=['template'=>'lxc-dns','node'=>$node,'lxc'=>$payload,'dns'=>['provider'=>$dns,'zone'=>$zone,'origin'=>$origin,'domain'=>$domain,'subdomain'=>$domain===$origin?'':substr($domain,0,-strlen($origin)-1),'ip'=>$ip]+$selected,'check_certificate'=>$cert];
        $plan['values']=array_intersect_key($values,$fields);
        $this->connected($plan);$this->noDuplicate($plan);return $plan;
    }
    private function noDuplicate(array $plan): void
    {
        $dns=$plan['dns'];$provider=$this->registry->get($dns['provider']);
        if($dns['provider']==='ovh'){
            $existing=self::data($provider->listDnsRecords($dns['zone'],['fieldType'=>'A','subDomain'=>$dns['subdomain']]));
            if(!is_array($existing))throw new RuntimeException('pb_provider_failed');if($existing)throw new RuntimeException('pb_dns_exists');
        }else{
            $rows=self::data($provider->rpc('dns_a_get',['primary_id'=>['zone'=>(int)$dns['zone']]]));
            if(!is_array($rows))throw new RuntimeException('pb_provider_failed');
            if(isset($rows['id']))$rows=[$rows];
            foreach($rows as $row){
                if(!is_array($row))throw new RuntimeException('pb_provider_failed');$name=strtolower(rtrim((string)($row['name']??''),'.'));
                if(in_array($name,['','@'],true))$name=$dns['origin'];elseif(!str_contains($name,'.'))$name.='.'.$dns['origin'];
                if($name===$dns['domain'])throw new RuntimeException('pb_dns_exists');
            }
        }
    }
    public function start(Auth $auth,array $plan): string
    {
        ActionPolicy::write($auth);$this->active();$this->connected($plan);
        $id=bin2hex(random_bytes(16));
        $this->database->getConnection()->prepare('INSERT INTO webui_playbook_runs (id,owner,template,state,step,revision,config_revision,plan_json,results_json,created_at,updated_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id,$auth->username(),'lxc-dns','ready',0,1,$this->inventory->configurationRevision(),json_encode($plan,JSON_THROW_ON_ERROR),'{}',time(),time(),time()+86400]);
        $this->database->record($auth->username(),'','playbook_started',$id,true);return $id;
    }
    public function get(Auth $auth,string $id): array
    {
        $this->active();if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('pb_not_found');
        $statement=$this->database->getConnection()->prepare('SELECT * FROM webui_playbook_runs WHERE id=? AND owner=?');$statement->execute([$id,$auth->username()]);$row=$statement->fetch();
        if(!$row||(int)$row['expires_at']<time())throw new RuntimeException('pb_not_found');
        $row['plan']=json_decode($row['plan_json'],true,64,JSON_THROW_ON_ERROR);$row['results']=json_decode($row['results_json'],true,32,JSON_THROW_ON_ERROR);
        return $row;
    }
    public function list(Auth $auth): array
    {
        $this->active();$this->database->getConnection()->prepare('DELETE FROM webui_playbook_runs WHERE expires_at<?')->execute([time()]);
        $statement=$this->database->getConnection()->prepare('SELECT id,state,step,created_at FROM webui_playbook_runs WHERE owner=? AND expires_at>? ORDER BY created_at DESC LIMIT 50');$statement->execute([$auth->username(),time()]);return $statement->fetchAll();
    }
    private function update(array $run,string $state,int $step,array $results): void
    {
        $this->database->getConnection()->prepare('UPDATE webui_playbook_runs SET state=?,step=?,results_json=?,updated_at=?,revision=revision+1 WHERE id=? AND owner=?')->execute([$state,$step,json_encode($results,JSON_THROW_ON_ERROR),time(),$run['id'],$run['owner']]);
    }
    public function execute(Auth $auth,string $id,int $revision): void
    {
        ActionPolicy::write($auth);$run=$this->get($auth,$id);$plan=$run['plan'];
        if($run['state']!=='ready'||(int)$run['revision']!==$revision||$run['config_revision']!==$this->inventory->configurationRevision())throw new RuntimeException('pb_conflict');
        $this->connected($plan);
        $claim=$this->database->getConnection()->prepare("UPDATE webui_playbook_runs SET state='running',revision=revision+1,updated_at=? WHERE id=? AND owner=? AND state='ready' AND revision=?");$claim->execute([time(),$id,$auth->username(),$revision]);
        if($claim->rowCount()!==1)throw new RuntimeException('pb_conflict');
        $step=(int)$run['step'];$results=$run['results'];
        try{
            if($step===0){
                $snapshot=$this->inventory->snapshot('proxmox',true);
                if(in_array((string)$plan['lxc']['vmid'],array_column($snapshot['guests']??[],'id'),true))throw new RuntimeException('pve_id_in_use');
                $fields=ResourceWizard::fields('lxc',$this->inventory->metadata('proxmox',$plan['node'],'lxc'));
                $payload=ResourceWizard::payload('lxc',$plan['values'],$fields);
                if($payload!==$plan['lxc'])throw new RuntimeException('pb_conflict');
                $upid=self::data($this->registry->get('proxmox')->createLxc($plan['node'],$payload),true);
                if(!is_string($upid)||!ProxmoxTasks::valid($plan['node'],$upid))throw new RuntimeException('pb_task_unknown');
                $results['lxc_task']=$upid;$this->update($run,'waiting',0,$results);
            }elseif($step===1){
                $dns=$plan['dns'];$current=$this->zones($dns['provider'])[$dns['zone']]??null;
                if(!$current||$current['origin']!==$dns['origin']||($current['server_id']??null)!==($dns['server_id']??null)||($current['client_id']??null)!==($dns['client_id']??null))throw new RuntimeException('pb_zone_invalid');
                $this->noDuplicate($plan);$provider=$this->registry->get($dns['provider']);
                if($dns['provider']==='ispconfig')$record=self::data($provider->rpc('dns_a_add',['client_id'=>$dns['client_id'],'params'=>['server_id'=>$dns['server_id'],'zone'=>(int)$dns['zone'],'name'=>$dns['domain'].'.','type'=>'A','data'=>$dns['ip'],'ttl'=>300,'active'=>'y'],'update_serial'=>true]));
                else{$record=self::data($provider->createDnsRecords($dns['zone'],['fieldType'=>'A','subDomain'=>$dns['subdomain'],'target'=>$dns['ip'],'ttl'=>300]));self::data($provider->refreshDns($dns['zone']));}
                $results['dns_record']=is_scalar($record)?substr((string)$record,0,64):(string)($record['id']??'');
                $this->update($run,$plan['check_certificate']?'ready':'completed',2,$results);
            }elseif($step===2&&$plan['check_certificate']){
                self::data($this->registry->get('letsencrypt')->certificateStatus());$results['certificate_inventory_checked']=true;$this->update($run,'completed',3,$results);
            }else throw new RuntimeException('pb_invalid');
            $this->database->record($auth->username(),'','playbook_step_accepted',$id.':'.$step,true);ReadCache::clear();
        }catch(\Throwable){$this->update($run,'failed',$step,$results);$this->database->record($auth->username(),'','playbook_step_failed',$id.':'.$step,false);throw new RuntimeException('pb_step_failed');}
    }
    public function poll(Auth $auth,string $id): void
    {
        $run=$this->get($auth,$id);if($run['state']!=='waiting')return;
        $plan=$run['plan'];$provider=$this->registry->get('proxmox')??throw new RuntimeException('pb_dependencies_failed');
        if($run['config_revision']!==$this->inventory->configurationRevision())throw new RuntimeException('pb_conflict');
        $status=ProxmoxTasks::status($provider,$plan['node'],$run['results']['lxc_task'],(string)$plan['lxc']['vmid']);
        if($status['terminal']){
            $statement=$this->database->getConnection()->prepare("UPDATE webui_playbook_runs SET state=?,step=?,revision=revision+1,updated_at=? WHERE id=? AND owner=? AND state='waiting' AND revision=?");
            $statement->execute([$status['state']==='completed'?'ready':'failed',$status['state']==='completed'?1:0,time(),$id,$auth->username(),$run['revision']]);
            if($statement->rowCount()===1){$this->database->record($auth->username(),'','playbook_step_completed',$id.':0',$status['state']==='completed');ReadCache::clear();}
        }
    }
}
