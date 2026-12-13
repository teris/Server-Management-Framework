<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Providers\Provider;

/** Proxmox task reads only; no logs or exit messages enter history/activity. */
final class ProxmoxTasks
{
    public static function valid(string $node,string $upid): bool
    {
        return strlen($upid)<=512 && preg_match('/^UPID:'.preg_quote($node,'/').':(?:[A-Fa-f0-9]+:){3}[A-Za-z0-9_.-]+:[A-Za-z0-9_.-]*:[A-Za-z0-9_.@!+-]+:$/D',$upid)===1;
    }
    public static function status(Provider $provider,string $node,string $upid,?string $guestId=null): array
    {
        if(!self::valid($node,$upid))throw new RuntimeException('pve_task_invalid');
        $data=Inventory::data($provider->request('GET','/nodes/'.rawurlencode($node).'/tasks/'.rawurlencode($upid).'/status'),true);
        if($guestId!==null&&(string)($data['id']??'')!==$guestId)throw new RuntimeException('resource_target_invalid');
        $state=match($data['status']??''){'running'=>'running','stopped'=>($data['exitstatus']??'')==='OK'?'completed':'failed',default=>'unknown'};
        return ['state'=>$state,'terminal'=>in_array($state,['completed','failed'],true)];
    }
    public static function clean(string $text): string
    {
        $text=preg_replace('/\x1b\][^\x07]*(?:\x07|\x1b\\\\)|\x1b\[[0-?]*[ -\/]*[@-~]/','',$text);
        $text=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/','',$text);
        return preg_replace('/(?:password|passwd|secret|token|authorization|private.?key)\s*[:=].*|-----.*PRIVATE KEY.*|^[A-Za-z0-9+\/=]{64,}$/mi','[redacted]',$text);
    }
    public static function poll(Provider $provider,string $node,string $upid,string $guestId,int $start): array
    {
        if($start<0||$start>1000000)throw new RuntimeException('pve_task_invalid');
        $status=self::status($provider,$node,$upid,$guestId);
        $rows=Inventory::data($provider->request('GET','/nodes/'.rawurlencode($node).'/tasks/'.rawurlencode($upid).'/log',query:['start'=>$start,'limit'=>200]),true);
        $text='';$next=$start;
        foreach(array_slice($rows,0,200) as $row){if(!is_array($row)||!is_numeric($row['n']??null))continue;$next=max($next,(int)$row['n']);$text.=self::clean(substr((string)($row['t']??''),0,10000))."\n";}
        return $status+['text'=>$text,'next'=>$next,'more'=>count($rows)>=200];
    }
}
