<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

/** Read existing normalized cache entries only; never warms or refreshes inventory. */
final class InventorySearch
{
    private static function text(mixed $value, int $max = 255): string
    {
        return is_string($value) && $value!=='' && strlen($value)<=$max && !preg_match('/[\x00-\x1f\x7f]/',$value) ? $value : '';
    }
    private static function id(mixed $value): string { return self::text(is_int($value)?(string)$value:$value,128); }
    public static function items(array $providers, Auth $auth): array
    {
        if (!$auth->allows('view')) return [];
        $items=[];
        $add=static function(string $provider,string $label,array $args)use(&$items):void{
            if($label==='')return;$url=View::url($provider,$args);
            $items[$url]=['title'=>$label,'group'=>t('wizard_inventory_cached',['provider'=>t('provider_'.$provider)]),'url'=>$url,'inventory'=>true];
        };
        if(isset($providers['proxmox']))foreach(ReadCache::peek('snapshot:proxmox')['guests']??[] as $row){
            if(!is_array($row))continue;
            $id=self::text($row['id']??null,128);$node=self::text($row['node']??null,128);$kind=$row['type']??'';
            if(!ctype_digit($id)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D',$node)||!in_array($kind,['qemu','lxc'],true))continue;
            $add('proxmox',self::text($row['name']??null),['view'=>'detail','kind'=>$kind,'node'=>$node,'id'=>$id]);
        }
        if(isset($providers['ispconfig'])){
            $current=ReadCache::peek('ispconfig:details-v1:websites:'.hash('sha256','[]'));
            $rows=($current['ok']??false)?($current['rows']??[]):(ReadCache::peek('hosting:ispconfig:0:')['websites']??[]);
            foreach($rows as $row){
                if(!is_array($row))continue;$id=self::id($row['domain_id']??$row['id']??null);
                if(ctype_digit($id))$add('ispconfig',self::text($row['domain']??null),['view'=>'detail','entity'=>'websites','id'=>$id]);
            }
        }
        if(isset($providers['portainer']))foreach(ReadCache::peek('snapshot:portainer')['environments']??[] as $environment){
            if(!is_array($environment)||!ctype_digit($id=self::text($environment['id']??null,128)))continue;
            foreach(ReadCache::peek('containers:'.$id)??[] as $row){
                if(!is_array($row))continue;$container=self::text($row['id']??null,128);
                if(preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D',$container))$add('portainer',self::text($row['name']??null),['view'=>'detail','environment'=>$id,'id'=>$container]);
            }
        }
        if(isset($providers['docker']))foreach(ReadCache::peek('containers:docker')??[] as $row){
            if(!is_array($row))continue;$container=self::text($row['id']??null,128);
            if(preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D',$container))$add('docker',self::text($row['name']??null),['view'=>'detail','id'=>$container]);
        }
        return array_values($items);
    }
}
