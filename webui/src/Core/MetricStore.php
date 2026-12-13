<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class MetricStore
{
    public const WINDOWS = ['15m'=>900,'1h'=>3600,'24h'=>86400,'7d'=>604800];
    public const METRICS = ['cpu_percent','memory_percent','storage_percent','disk_read_bps','disk_write_bps','network_in_bps','network_out_bps','latency_ms'];

    public static function write(DatabaseManager $database, string $provider, int $timestamp, array $values): void
    {
        foreach ($values as $metric => $value) {
            if (!in_array($metric, self::METRICS, true) || !is_numeric($value) || !is_finite((float) $value) || $value < 0) continue;
            $id = substr(hash('sha256', $provider . ':' . $metric . ':' . $timestamp), 0, 32);
            $sql = 'INSERT INTO webui_metrics (id, provider, metric, sampled_at, metric_value) VALUES (?, ?, ?, ?, ?)';
            $sql .= $database->getDriverType() === 'mysql' ? ' ON DUPLICATE KEY UPDATE metric_value = VALUES(metric_value)' : ' ON CONFLICT (id) DO UPDATE SET metric_value = excluded.metric_value';
            $database->getConnection()->prepare($sql)->execute([$id,$provider,$metric,$timestamp,(float)$value]);
        }
        if (time() - $database->setting('metrics_pruned', 0) > 3600) {
            $database->getConnection()->prepare('DELETE FROM webui_metrics WHERE sampled_at < ?')->execute([time()-604800]);
            $database->saveSetting('metrics_pruned', time());
        }
    }

    public static function snapshot(DatabaseManager $database, string $provider, array $snapshot): void
    {
        if (!isset($snapshot['checked_at'])) return;
        $timestamp = (new \DateTimeImmutable($snapshot['checked_at'], new \DateTimeZone('UTC')))->getTimestamp();
        $values = [];
        if (isset($snapshot['duration_ms'])) $values['latency_ms'] = $snapshot['duration_ms'];
        $cpu = $cores = $used = $total = $disk = $diskTotal = 0;
        $allCpu = $allMemory = $allDisk = true;
        foreach ($snapshot['capacities'] ?? [] as $row) {
            if ($row['cpu'] !== null && $row['cores'] !== null && $row['cores'] > 0) { $cpu += $row['cpu']*$row['cores']; $cores += $row['cores']; } else $allCpu=false;
            if ($row['memory_used'] !== null && $row['memory_total'] !== null) { $used+=$row['memory_used']; $total+=$row['memory_total']; } else $allMemory=false;
            if ($row['disk_used'] !== null && $row['disk_total'] !== null) { $disk+=$row['disk_used']; $diskTotal+=$row['disk_total']; } else $allDisk=false;
        }
        if ($allCpu && $cores > 0) $values['cpu_percent'] = min(100,$cpu/$cores);
        if ($allMemory && $total > 0) $values['memory_percent'] = min(100,100*$used/$total);
        if ($allDisk && $diskTotal > 0) $values['storage_percent'] = min(100,100*$disk/$diskTotal);
        self::write($database,$provider,$timestamp,$values);
    }

    public static function series(DatabaseManager $database, array $providers, string $timeframe): array
    {
        if (!isset(self::WINDOWS[$timeframe])) throw new RuntimeException('ui_state_invalid');
        if (!$providers) return ['series'=>[],'from'=>time()-self::WINDOWS[$timeframe],'to'=>time()];
        $window = self::WINDOWS[$timeframe]; $bucket = max(15,(int)ceil($window/240)); $from=time()-$window;
        $group = $database->getDriverType()==='mysql' ? 'FLOOR(sampled_at / ?)' : 'CAST(sampled_at / ? AS BIGINT)';
        $sql = 'SELECT provider, metric, ' . $group . ' AS bucket, AVG(metric_value) AS value FROM webui_metrics WHERE sampled_at >= ? AND provider IN (' . implode(',',array_fill(0,count($providers),'?')) . ') GROUP BY provider, metric, bucket ORDER BY bucket';
        $statement=$database->getConnection()->prepare($sql); $statement->execute([$bucket,$from,...$providers]);
        $series=[];
        foreach ($statement->fetchAll() as $row) {
            $key=$row['provider'].':'.$row['metric'];
            $series[$key] ??= ['provider'=>$row['provider'],'metric'=>$row['metric'],'points'=>[]];
            $series[$key]['points'][]=['x'=>(int)$row['bucket']*$bucket*1000,'y'=>(float)$row['value']];
        }
        ksort($series);
        return ['series'=>array_values($series),'from'=>$from,'to'=>time(),'bucket_seconds'=>$bucket];
    }

    public static function alerts(DatabaseManager $database,array $providers,array $preferences): array
    {
        if(!$providers)return [];
        $sql='SELECT provider, metric, metric_value, sampled_at FROM webui_metrics WHERE sampled_at >= ? AND provider IN ('.implode(',',array_fill(0,count($providers),'?')).') ORDER BY sampled_at DESC LIMIT 1000';
        $statement=$database->getConnection()->prepare($sql);$statement->execute([time()-max(120,3*$preferences['poll_interval']),...$providers]);
        $thresholds=['cpu_percent'=>$preferences['cpu_alert'],'memory_percent'=>$preferences['memory_alert'],'storage_percent'=>$preferences['storage_alert']];$seen=[];$alerts=[];
        foreach($statement->fetchAll() as $row){$key=$row['provider'].':'.$row['metric'];if(isset($seen[$key])||!isset($thresholds[$row['metric']]))continue;$seen[$key]=true;
            if($row['metric_value']>=$thresholds[$row['metric']])$alerts[]=['provider'=>$row['provider'],'metric'=>$row['metric'],'value'=>(float)$row['metric_value'],'threshold'=>$thresholds[$row['metric']],'url'=>View::url($row['provider'])];
        }
        return $alerts;
    }
}
