<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class RevenueTrend implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'revenue_trend','dataset'=>'orders','width'=>4,'title_key'=>'analytics_widget_revenue_trend','defaults'=>['interval'=>'day','chart'=>'line','compare_previous'=>false,'index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('revenue_trend',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
