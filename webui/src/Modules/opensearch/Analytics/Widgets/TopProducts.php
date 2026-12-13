<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class TopProducts implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'top_products','dataset'=>'orders','width'=>4,'title_key'=>'analytics_widget_top_products','defaults'=>['limit'=>10,'sort'=>'quantity','chart'=>'bar','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('top_products',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
