<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Registry\ProviderRegistry;

final class ProxmoxBulk
{
    public static function targets(array $selected,array $snapshot,string $operation): array
    {
        if(!in_array($operation,['start','stop'],true)||!array_is_list($selected)||!$selected||count($selected)>50)throw new RuntimeException('pve_bulk_invalid');
        $found=[];$wanted=[];
        foreach($selected as $row){
            if(!is_array($row)||!is_string($row['id']??null)||!is_string($row['node']??null)||!in_array($row['kind']??'', ['qemu','lxc'],true))throw new RuntimeException('pve_bulk_invalid');
            $wanted[$row['node'].':'.$row['kind'].':'.$row['id']]=true;
        }
        foreach($snapshot['guests']??[] as $guest){
            $key=$guest['node'].':'.$guest['type'].':'.$guest['id'];if(!isset($wanted[$key]))continue;
            if(!empty($guest['template']))throw new RuntimeException('pve_bulk_template');
            $found[$key]=array_intersect_key($guest,array_flip(['id','node','type','name','status']));
        }
        if(count($found)!==count($wanted))throw new RuntimeException('resource_target_invalid');
        return array_values($found);
    }
    public static function show(ProviderRegistry $registry,Inventory $inventory,Auth $auth,DatabaseManager $database): void
    {
        if(!$auth->allows('operate')){http_response_code(403);throw new RuntimeException('action_forbidden');}
        $error=null;$draft=null;$results=null;
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new RuntimeException('pve_bulk_invalid');
            if(!Csrf::valid($_POST['csrf']??null))throw new RuntimeException('csrf_failed');
            if(View::text('action')==='review'){
                $selected=json_decode(View::text('selected'),true,32,JSON_THROW_ON_ERROR);if(!is_array($selected))throw new RuntimeException('pve_bulk_invalid');
                $operation=View::text('operation');$targets=self::targets($selected,$inventory->snapshot('proxmox',true),$operation);
                $draft=['targets'=>$targets,'operation'=>$operation,'actor'=>$auth->username(),'created'=>time(),'revision'=>$inventory->configurationRevision(),'token'=>bin2hex(random_bytes(24))];
                $draft['credential']=(string)($_SESSION['credential']??'');
                $_SESSION['pve_bulk_draft']=$draft;
            }elseif(View::text('action')==='commit'){
                ActionPolicy::write($auth);$draft=$_SESSION['pve_bulk_draft']??null;
                if(!$draft||$draft['actor']!==$auth->username()||!hash_equals($draft['credential']??'',(string)($_SESSION['credential']??''))||time()-$draft['created']>600||!hash_equals($draft['token'],View::text('draft_token'))||$draft['revision']!==$inventory->configurationRevision())throw new RuntimeException('draft_expired');
                unset($_SESSION['pve_bulk_draft']);
                if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                $provider=$registry->get('proxmox')??throw new RuntimeException('provider_not_found');$results=[];
                foreach($draft['targets'] as $guest){
                    $state='failed';
                    try{
                        $current=Inventory::data($provider->request('GET',ProxmoxManagement::path($guest).'/status/current'),true);
                        if(($current['status']??'')!==($draft['operation']==='start'?'stopped':'running'))$state='skipped';
                        else{$reply=$provider->request('POST',ProxmoxManagement::path($guest).'/status/'.$draft['operation'])->jsonSerialize();$state=$reply['success']?'accepted':'failed';}
                    }catch(\Throwable){}
                    $database->record($auth->username(),'proxmox','bulk_'.$draft['operation'],$guest['node'].':'.$guest['type'].':'.$guest['id'],$state==='accepted');
                    $results[]=['id'=>$guest['id'],'node'=>$guest['node'],'state'=>$state];
                }
                ReadCache::clear();$draft=null;
            }else throw new RuntimeException('pve_bulk_invalid');
        }catch(\Throwable $exception){$error=t($exception->getMessage(),module:'proxmox');if($error===$exception->getMessage())$error=View::error($exception);}
        require dirname(__DIR__).'/Modules/proxmox/bulk.php';
    }
}
