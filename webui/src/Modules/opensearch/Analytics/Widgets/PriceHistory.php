<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class PriceHistory implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'price_history','dataset'=>'prices','width'=>6,'title_key'=>'analytics_widget_price_history','defaults'=>['skus'=>'','include_sales'=>false,'chart'=>'line','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('price_history',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
