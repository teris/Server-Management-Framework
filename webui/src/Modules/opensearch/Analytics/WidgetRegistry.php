<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

final class WidgetRegistry
{
    public const CLASSES=[
        'search_kpis'=>Widgets\SearchKpis::class,'top_search_terms'=>Widgets\TopSearchTerms::class,'zero_result_searches'=>Widgets\ZeroResultSearches::class,
        'order_kpis'=>Widgets\OrderKpis::class,'revenue_trend'=>Widgets\RevenueTrend::class,'top_products'=>Widgets\TopProducts::class,
        'price_history'=>Widgets\PriceHistory::class,'recent_price_changes'=>Widgets\RecentPriceChanges::class,
        'stock_demand_alerts'=>Widgets\StockDemandAlerts::class,'catalog_distribution'=>Widgets\CatalogDistribution::class,
    ];

    public static function get(string $id): WidgetInterface
    {
        $class=self::CLASSES[$id]??throw new AnalyticsException('invalid');return new $class();
    }
    public static function definitions(): array
    {
        $result=[];foreach(self::CLASSES as $id=>$class)$result[$id]=(new $class())->definition();return $result;
    }
    public static function parameters(string $id,array $parameters): array
    {
        $definition=self::get($id)->definition();$allowed=$definition['defaults'];
        if(array_diff(array_keys($parameters),array_keys($allowed)))throw new AnalyticsException('invalid');
        $values=array_replace($allowed,$parameters);
        foreach($values as $key=>$value){
            if(in_array($key,['limit','minimum_stock','minimum_searches','minimum_sales'],true)){
                if(!is_int($value)||$value<0||$value>100000||($key==='limit'&&!in_array($value,[10,25,50,100],true)))throw new AnalyticsException('invalid');
            }elseif($key==='chart'&&!in_array($value,['bar','line','table','doughnut'],true))throw new AnalyticsException('invalid');
            elseif($key==='interval'&&!in_array($value,['day','week'],true))throw new AnalyticsException('invalid');
            elseif($key==='sort'&&!in_array($value,['quantity','revenue'],true))throw new AnalyticsException('invalid');
            elseif($key==='group_by'&&!in_array($value,['category','manufacturer'],true))throw new AnalyticsException('invalid');
            elseif(in_array($key,['include_sales','compare_previous','alert_enabled'],true)&&!is_bool($value))throw new AnalyticsException('invalid');
            elseif($key==='alert_op'&&!in_array($value,['gte','lte'],true))throw new AnalyticsException('invalid');
            elseif($key==='alert_kpi'&&(!is_string($value)||mb_strlen($value)>64||preg_match('/[^a-z0-9_]/',$value)))throw new AnalyticsException('invalid');
            elseif($key==='alert_value'&&((!is_int($value)&&!is_float($value))||$value<0||$value>1000000000000))throw new AnalyticsException('invalid');
            elseif(in_array($key,['skus','index_filter'],true)&&(!is_string($value)||mb_strlen($value)>500||preg_match('/[\x00-\x1f\x7f]/',$value)))throw new AnalyticsException('invalid');
        }
        return $values;
    }

    public static function defaultLayout(array $source): array
    {
        $items=[];$index=0;
        foreach($source['widgets'] as $id=>$config){$definition=self::get($id)->definition();$items[]=['id'=>$id,'enabled'=>true,'width'=>$definition['width'],'position'=>$index++,'params'=>$definition['defaults']];}
        return $items;
    }
    public static function layout(array $input,array $source): array
    {
        if(!array_is_list($input)||count($input)>count(self::CLASSES))throw new AnalyticsException('invalid');
        $seen=[];
        foreach($input as $index=>&$item){
            if(!is_array($item)||array_diff(array_keys($item),['id','enabled','width','position','params'])||!is_string($item['id']??null)||!isset($source['widgets'][$item['id']])||isset($seen[$item['id']]))throw new AnalyticsException('invalid');
            if(!is_bool($item['enabled']??null)||!in_array($item['width']??null,[4,6,12],true)||!is_int($item['position']??null)||$item['position']<0||$item['position']>20)throw new AnalyticsException('invalid');
            $item['params']=self::parameters($item['id'],$item['params']??[]);$item['position']=$index;$seen[$item['id']]=true;
        }unset($item);
        // Disabled entries stay in the library; omitted entries are restored as disabled.
        foreach(self::defaultLayout($source) as $item)if(!isset($seen[$item['id']])){$item['enabled']=false;$item['position']=count($input);$input[]=$item;}
        return $input;
    }
}
