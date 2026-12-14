<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

final class UiState
{
    public const WIDGETS = ['summary', 'providers', 'health', 'cpu', 'memory', 'storage', 'io', 'network', 'latency', 'issues', 'capacity', 'activity', 'actions'];
    public const DEFAULT_LAYOUT = [
        ['id'=>'summary','x'=>0,'y'=>0,'w'=>12,'h'=>3], ['id'=>'cpu','x'=>0,'y'=>3,'w'=>6,'h'=>4],
        ['id'=>'memory','x'=>6,'y'=>3,'w'=>6,'h'=>4], ['id'=>'health','x'=>0,'y'=>7,'w'=>8,'h'=>4],
        ['id'=>'issues','x'=>8,'y'=>7,'w'=>4,'h'=>4], ['id'=>'providers','x'=>0,'y'=>11,'w'=>12,'h'=>7],
        ['id'=>'network','x'=>0,'y'=>18,'w'=>6,'h'=>4], ['id'=>'io','x'=>6,'y'=>18,'w'=>6,'h'=>4],
        ['id'=>'activity','x'=>0,'y'=>22,'w'=>8,'h'=>4], ['id'=>'actions','x'=>8,'y'=>22,'w'=>4,'h'=>4],
    ];

    public static function preferences(DatabaseManager $database, string $username): array
    {
        return array_replace(['theme'=>'dark','poll_interval'=>5,'timeframe'=>'1h','cpu_alert'=>90,'memory_alert'=>90,'storage_alert'=>90,'sidebar_collapsed'=>false,'auto_refresh'=>true,'portainer_environment'=>''],
            $database->setting('preferences:' . $username, []));
    }

    public static function savePreferences(DatabaseManager $database, string $username, array $values): array
    {
        $allowed = ['theme','poll_interval','timeframe','cpu_alert','memory_alert','storage_alert','sidebar_collapsed','auto_refresh','portainer_environment'];
        if (array_diff(array_keys($values), $allowed)) throw new RuntimeException('ui_state_invalid');
        $current = array_replace(self::preferences($database, $username), $values);
        if (!in_array($current['theme'], ['dark','light'], true) || !in_array($current['timeframe'], ['15m','1h','24h','7d'], true)
            || !is_int($current['poll_interval']) || $current['poll_interval'] < 5 || $current['poll_interval'] > 300 || !is_bool($current['sidebar_collapsed']) || !is_bool($current['auto_refresh'])) throw new RuntimeException('ui_state_invalid');
        foreach (['cpu_alert','memory_alert','storage_alert'] as $field) if (!is_int($current[$field]) || $current[$field] < 1 || $current[$field] > 100) throw new RuntimeException('ui_state_invalid');
        if (!is_string($current['portainer_environment']) || strlen($current['portainer_environment']) > 64
            || ($current['portainer_environment'] !== '' && !preg_match('/^[A-Za-z0-9._-]+$/', $current['portainer_environment']))) {
            throw new RuntimeException('ui_state_invalid');
        }
        $database->saveSetting('preferences:' . $username, $current);
        return $current;
    }

    public static function layout(DatabaseManager $database, string $username): array
    {
        $stored=$database->setting('dashboard:' . $username, self::DEFAULT_LAYOUT);
        if(!is_array($stored)||!array_is_list($stored))return self::DEFAULT_LAYOUT;
        $result=[];$seen=[];
        foreach($stored as $widget){
            try{self::validateLayout([$widget]);}catch(RuntimeException){continue;}
            if(isset($seen[$widget['id']]))continue;
            $seen[$widget['id']]=true;$result[]=$widget;
        }
        return $stored!==[]&&$result===[]?self::DEFAULT_LAYOUT:$result;
    }

    public static function saveLayout(DatabaseManager $database, string $username, array $layout): void
    {
        self::validateLayout($layout);
        $database->saveSetting('dashboard:' . $username, $layout);
    }

    private static function validateLayout(array $layout): void
    {
        if (!array_is_list($layout) || count($layout) > count(self::WIDGETS)) throw new RuntimeException('ui_state_invalid');
        $ids = [];
        foreach ($layout as $widget) {
            if (!is_array($widget) || array_diff(array_keys($widget), ['id','x','y','w','h']) || !in_array($widget['id'] ?? '', self::WIDGETS, true) || isset($ids[$widget['id']])) throw new RuntimeException('ui_state_invalid');
            foreach (['x','y','w','h'] as $key) if (!isset($widget[$key]) || !is_int($widget[$key])) throw new RuntimeException('ui_state_invalid');
            if ($widget['x'] < 0 || $widget['y'] < 0 || $widget['y'] > 200 || $widget['w'] < 2 || $widget['w'] > 12 || $widget['x'] + $widget['w'] > 12 || $widget['h'] < 2 || $widget['h'] > 16) throw new RuntimeException('ui_state_invalid');
            $ids[$widget['id']] = true;
        }
    }
}
