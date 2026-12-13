<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class StockDemandAlerts implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'stock_demand_alerts','dataset'=>'products','width'=>6,'title_key'=>'analytics_widget_stock_demand_alerts','defaults'=>['limit'=>10,'minimum_stock'=>5,'minimum_searches'=>20,'minimum_sales'=>10,'chart'=>'table','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('stock_demand_alerts',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
