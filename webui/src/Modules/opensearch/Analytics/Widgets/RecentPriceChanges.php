<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class RecentPriceChanges implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'recent_price_changes','dataset'=>'prices','width'=>6,'title_key'=>'analytics_widget_recent_price_changes','defaults'=>['limit'=>10,'chart'=>'table','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('recent_price_changes',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
