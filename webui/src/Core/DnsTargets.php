<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

use RuntimeException;
use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Registry\ProviderRegistry;

/** WebUI DNS capabilities and read models; transport/auth remain in the SDK. */
final class DnsTargets
{
    public const PROVIDERS=['ispconfig','ovh'];
    private static function data(ResponseInterface $response): mixed
    {
        $wire=$response->jsonSerialize();if(!$wire['success'])throw new RuntimeException('ic_dns_connection_failed');return $wire['data'];
    }
    public static function choices(ProviderRegistry $registry): array
    {
        $choices=[];
        foreach(self::PROVIDERS as $id){
            if(!$registry->get($id))continue;
            $ok=ReadCache::remember('dns:available:'.$id,static function()use($id,$registry):array{
                try{return ['ok'=>ProviderHealth::check($id,$registry)['ok']&&is_array(self::zones($registry,$id))];}catch(\Throwable){return ['ok'=>false];}
            });
            if($ok['ok'])$choices[$id]=ConnectionWizard::label($id);
        }
        return $choices;
    }
    public static function choiceField(ProviderRegistry $registry): array
    {
        return ['label'=>'ic_dns_optional','help'=>'ic_dns_optional_help','type'=>'select','default'=>'','required'=>false,'options'=>[''=>t('ic_dns_skip',module:'ispconfig')]+self::choices($registry),'section'=>'dns_followup','section_label'=>'ic_dns_step0'];
    }
    public static function zones(ProviderRegistry $registry,string $id): array
    {
        if(!in_array($id,self::PROVIDERS,true)||!($provider=$registry->get($id)))throw new RuntimeException('ic_dns_target_invalid');
        return ReadCache::remember('dns:zones:'.$id,static function()use($id,$provider):array{
            $raw=self::data($id==='ispconfig'?$provider->listDnsZones(['primary_id'=>[]]):$provider->request('GET','/domain/zone'));
            if(!is_array($raw))throw new RuntimeException('ic_dns_connection_failed');
            if($id==='ispconfig'&&isset($raw['id']))$raw=[$raw];
            $zones=[];
            foreach(array_slice($raw,0,5000) as $row){
                if($id==='ispconfig'){
                    if(!is_array($row)||!ctype_digit((string)($row['id']??''))||(int)($row['server_id']??0)<1)continue;
                    $origin=strtolower(rtrim((string)($row['origin']??''),'.'));
                    $zones[(string)$row['id']]=['origin'=>$origin,'server_id'=>(int)($row['server_id']??0),'sys_groupid'=>(int)($row['sys_groupid']??0)]+(isset($row['client_id'])?['client_id'=>(int)$row['client_id']]:[]);
                }elseif(is_string($row)&&self::domain($row))$zones[$row]=['origin'=>strtolower(rtrim($row,'.'))];
            }
            return $zones;
        });
    }
    public static function domain(string $domain): bool
    {
        return strlen($domain)<=253&&str_contains($domain,'.')&&(bool)filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME);
    }
    public static function belongs(string $name,string $origin): bool{return $name===$origin||str_ends_with($name,'.'.$origin);}
    private static function relative(string $name,string $origin): string{return $name===$origin?'':substr($name,0,-strlen($origin)-1);}
    public static function validate(ProviderRegistry $registry,string $id,string $zoneId,string $domain,array $records,?array $expectedZone=null): array
    {
        if(!in_array($id,self::PROVIDERS,true)||!$registry->get($id)||!ProviderHealth::check($id,$registry)['ok'])throw new RuntimeException('ic_dns_connection_failed');
        $zone=self::zones($registry,$id)[$zoneId]??throw new RuntimeException('ic_dns_zone_invalid');
        if(!self::belongs($domain,$zone['origin'])||($expectedZone!==null&&$zone!==$expectedZone))throw new RuntimeException('ic_dns_zone_invalid');
        if(!$records||count($records)>4)throw new RuntimeException('ic_dns_records_required');
        $provider=$registry->get($id);$existing=[];
        if($id==='ispconfig')foreach(['A','AAAA','CNAME','MX'] as $type){
            $rows=self::data($provider->rpc('dns_'.strtolower($type).'_get',['primary_id'=>['zone'=>(int)$zoneId]]));
            if(!is_array($rows))throw new RuntimeException('ic_dns_connection_failed');if(isset($rows['id']))$rows=[$rows];
            foreach($rows as $row){
                if(!is_array($row))throw new RuntimeException('ic_dns_connection_failed');
                $name=strtolower(rtrim((string)($row['name']??''),'.'));
                if($name===''||$name==='@')$name=$zone['origin'];elseif(!str_contains($name,'.'))$name.='.'.$zone['origin'];
                $existing[$name][$type]=true;
            }
        }
        foreach($records as $record){
            if(!self::belongs($record['name'],$zone['origin']))throw new RuntimeException('ic_dns_zone_invalid');
            $types=$record['type']==='CNAME'?['A','AAAA','CNAME','MX']:array_unique([$record['type'],'CNAME']);
            foreach($types as $type){
                if($id==='ispconfig')$duplicate=isset($existing[$record['name']][$type]);
                else{$rows=self::data($provider->listDnsRecords($zoneId,['fieldType'=>$type,'subDomain'=>self::relative($record['name'],$zone['origin'])]));if(!is_array($rows))throw new RuntimeException('ic_dns_connection_failed');$duplicate=(bool)$rows;}
                if($duplicate)throw new RuntimeException('ic_dns_existing_record');
            }
        }
        return $zone;
    }
    /** Caller owns confirmation, single-use draft and configuration binding. */
    public static function create(ProviderRegistry $registry,string $id,string $zoneId,array $zone,array $record): void
    {
        $provider=$registry->get($id)??throw new RuntimeException('ic_dns_target_invalid');
        if($id==='ispconfig')$created=self::data($provider->rpc('dns_'.strtolower($record['type']).'_add',['client_id'=>IspconfigCrud::owner($provider,$zone),'params'=>['server_id'=>$zone['server_id'],'zone'=>(int)$zoneId,'name'=>$record['name'].'.','type'=>$record['type'],'data'=>$record['type']==='MX'||$record['type']==='CNAME'?$record['target'].'.':$record['target'],'aux'=>$record['priority'],'ttl'=>300,'active'=>'Y'],'update_serial'=>true]));
        elseif($id==='ovh')$created=self::data($provider->createDnsRecords($zoneId,['fieldType'=>$record['type'],'subDomain'=>self::relative($record['name'],$zone['origin']),'target'=>$record['type']==='MX'?$record['priority'].' '.$record['target'].'.':($record['type']==='CNAME'?$record['target'].'.':$record['target']),'ttl'=>300]));
        else throw new RuntimeException('ic_dns_target_invalid');
        if($created===false||$created===null||$created===0||$created==='')throw new RuntimeException('ic_dns_connection_failed');
    }
    public static function publish(ProviderRegistry $registry,string $id,string $zone): void
    {
        if($id==='ovh')self::data($registry->get($id)->refreshDns($zone));
    }
}
