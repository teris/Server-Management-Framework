<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class OrderKpis implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'order_kpis','dataset'=>'orders','width'=>4,'title_key'=>'analytics_widget_order_kpis','defaults'=>['chart'=>'table','index_filter'=>'','alert_enabled'=>false,'alert_kpi'=>'','alert_op'=>'gte','alert_value'=>0.0]];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('order_kpis',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
