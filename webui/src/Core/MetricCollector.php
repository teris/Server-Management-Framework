<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use Smf\Sdk\Registry\ProviderRegistry;

final class MetricCollector
{
    public static function collect(ProviderRegistry $registry, Inventory $inventory, DatabaseManager $database, string $timeframe): array
    {
        $coverage=[];
        $seen=[];
        foreach (InstanceContext::cardKeysByRuntime($registry) as $runtimeKey => $cardKey) {
            $type=\Smf\Sdk\Config\ConfigLoader::providerType($runtimeKey);
            if (!in_array($type,['proxmox','portainer','docker'],true) || isset($seen[$cardKey])) {
                continue;
            }
            $seen[$cardKey]=true;
            $sample=ReadCache::remember('metric-collection:'.$cardKey.':'.$timeframe,static function () use ($registry,$inventory,$type,$timeframe): array {
                try { return $type==='proxmox' ? self::proxmox($registry,$inventory,$timeframe) : self::containers($registry,$inventory,$type); }
                catch (\Throwable) { return ['samples'=>[],'partial'=>true,'sampled'=>0,'total'=>null]; }
            });
            foreach ($sample['samples'] as $timestamp=>$values) MetricStore::write($database,$cardKey,(int)$timestamp,$values);
            self::counterRates($database,$cardKey,$sample);
            $coverage[$cardKey]=array_diff_key($sample,['samples'=>true,'counters'=>true]);
        }
        return $coverage;
    }

    private static function proxmox(ProviderRegistry $registry, Inventory $inventory, string $timeframe): array
    {
        $provider=$registry->get('proxmox'); $nodes=$inventory->snapshot('proxmox')['nodes']??[]; $points=[]; $read=0;
        $range=['15m'=>'hour','1h'=>'hour','24h'=>'day','7d'=>'week'][$timeframe];
        foreach (array_slice($nodes,0,20) as $node) {
            try {
                $rows=Inventory::data($provider->request('GET','/nodes/'.rawurlencode($node['node']).'/rrddata',query:['timeframe'=>$range,'cf'=>'AVERAGE']),true);
                if (!$rows) continue;
                $read++;
                foreach (array_slice($rows,-1000) as $row) {
                    if (!isset($row['time']) || !is_numeric($row['time'])) continue;
                    $time=(int)$row['time']; if($time>time()+60||$time<time()-604800)continue;
                    foreach (['netin'=>'network_in_bps','netout'=>'network_out_bps','diskread'=>'disk_read_bps','diskwrite'=>'disk_write_bps'] as $key=>$metric)
                        if(isset($row[$key])&&is_numeric($row[$key])&&$row[$key]>=0) $points[$time][$metric][]=(float)$row[$key];
                    if(isset($row['cpu'])&&is_numeric($row['cpu'])&&$row['cpu']>=0)$points[$time]['cpu_percent'][]=(float)$row['cpu']*100;
                    foreach (['memory_percent'=>['memused','memtotal'],'storage_percent'=>['rootused','roottotal']] as $metric=>[$used,$total])
                        if(isset($row[$used],$row[$total])&&is_numeric($row[$used])&&is_numeric($row[$total])&&$row[$total]>0&&$row[$used]>=0)$points[$time][$metric][]=min(100,100*$row[$used]/$row[$total]);
                }
            } catch (\Throwable) { continue; }
        }
        $samples=[];
        foreach($points as $time=>$metrics)foreach($metrics as $metric=>$values)$samples[$time][$metric]=str_ends_with($metric,'_bps')?array_sum($values):array_sum($values)/count($values);
        return ['samples'=>$samples,'partial'=>$read<count($nodes)||!$read,'sampled'=>$read,'total'=>count($nodes),'source'=>'node_rrd'];
    }

    private static function containers(ProviderRegistry $registry, Inventory $inventory, string $id): array
    {
        $provider=$registry->get($id); $environments=$id==='docker'?[['id'=>'','docker'=>true,'status'=>'online']]:($inventory->snapshot('portainer')['environments']??[]);
        $cpu=[];$memory=[]; $read=0;$total=0;$attempted=0;$partial=false;$counters=[];$timestamp=time();
        foreach($environments as $environment) {
            if(!$environment['docker'])continue;
            if($environment['status']==='offline'){$partial=true;continue;}
            try { $containers=Inventory::data($id==='docker'?$provider->listContainers():$provider->listContainers($environment['id'])); } catch(\Throwable){$partial=true;continue;}
            foreach($containers as $container) {
                if(($container['State']??'')!=='running')continue;
                $total++;
                if($attempted>=10)continue;
                $attempted++;
                try {
                    $prefix=$id==='docker'?'':'/endpoints/'.rawurlencode($environment['id']).'/docker';
                    $stats=Inventory::data($provider->request('GET',$prefix.'/containers/'.rawurlencode($container['Id']).'/stats',query:['stream'=>'false','one-shot'=>'true']));
                    $read++;
                    $usage=$stats['memory_stats']['usage']??null;$limit=$stats['memory_stats']['limit']??null;
                    $cached=$stats['memory_stats']['stats']['inactive_file']??$stats['memory_stats']['stats']['cache']??$stats['memory_stats']['stats']['total_inactive_file']??0;
                    if(is_numeric($usage)&&is_numeric($limit)&&$limit>0)$memory[]=max(0,min(100,100*($usage-min($usage,$cached))/$limit));
                    $system=($stats['cpu_stats']['system_cpu_usage']??0)-($stats['precpu_stats']['system_cpu_usage']??0);
                    $delta=($stats['cpu_stats']['cpu_usage']['total_usage']??0)-($stats['precpu_stats']['cpu_usage']['total_usage']??0);
                    if(isset($stats['precpu_stats']['system_cpu_usage'],$stats['precpu_stats']['cpu_usage']['total_usage'])&&$stats['precpu_stats']['system_cpu_usage']>0&&$system>0&&$delta>=0)$cpu[]=min(100,100*$delta/$system);
                    $key=$environment['id'].':'.$container['Id'];$counters[$key]=['in'=>null,'out'=>null,'read'=>null,'write'=>null,'cpu'=>$stats['cpu_stats']['cpu_usage']['total_usage']??null,'system'=>$stats['cpu_stats']['system_cpu_usage']??null];
                    if(isset($stats['networks'])&&is_array($stats['networks'])) {
                        $counters[$key]['in']=array_sum(array_column($stats['networks'],'rx_bytes'));
                        $counters[$key]['out']=array_sum(array_column($stats['networks'],'tx_bytes'));
                    }
                    foreach($stats['blkio_stats']['io_service_bytes_recursive']??[] as $io) {
                        $op=strtolower($io['op']??'');if(in_array($op,['read','write'],true))$counters[$key][$op]=($counters[$key][$op]??0)+($io['value']??0);
                    }
                } catch(\Throwable){$partial=true;continue;}
            }
        }
        $values=[];
        if($cpu)$values['cpu_percent']=array_sum($cpu)/count($cpu);
        if($memory)$values['memory_percent']=array_sum($memory)/count($memory);
        return ['samples'=>$values?[$timestamp=>$values]:[],'partial'=>$partial||$read<$total||!$read,'sampled'=>$read,'total'=>$total,'source'=>'container_sample','counters'=>$counters,'timestamp'=>$timestamp];
    }

    public static function counterRates(DatabaseManager $database,string $provider,array $sample): void
    {
        if(!isset($sample['timestamp'],$sample['counters']))return;
        $previous=$database->setting('metric-counters:'.$provider,[]);$elapsed=$sample['timestamp']-($previous['timestamp']??$sample['timestamp']);$values=[];
        if($elapsed>0&&$elapsed<=600)foreach(['in'=>'network_in_bps','out'=>'network_out_bps','read'=>'disk_read_bps','write'=>'disk_write_bps'] as $key=>$metric){
            $sum=0;$known=0;
            foreach($sample['counters'] as $id=>$row){$old=$previous['counters'][$id][$key]??null;$current=$row[$key];if($old!==null&&$current!==null&&$current>=$old){$sum+=($current-$old)/$elapsed;$known++;}}
            if($known)$values[$metric]=$sum;
        }
        $cpu=[];
        if($elapsed>0&&$elapsed<=600)foreach($sample['counters'] as $id=>$row){
            $old=$previous['counters'][$id]??[];
            if(isset($row['cpu'],$row['system'],$old['cpu'],$old['system'])&&$row['system']>$old['system']&&$row['cpu']>=$old['cpu'])$cpu[]=min(100,100*($row['cpu']-$old['cpu'])/($row['system']-$old['system']));
        }
        if($cpu)$values['cpu_percent']=array_sum($cpu)/count($cpu);
        MetricStore::write($database,$provider,$sample['timestamp'],$values);
        if($elapsed>0||!$previous)$database->saveSetting('metric-counters:'.$provider,['timestamp'=>$sample['timestamp'],'counters'=>$sample['counters']]);
    }
}
