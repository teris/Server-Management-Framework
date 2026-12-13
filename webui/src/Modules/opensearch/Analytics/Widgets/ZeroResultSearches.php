<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class ZeroResultSearches implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'zero_result_searches','dataset'=>'searches','width'=>4,'title_key'=>'analytics_widget_zero_result_searches','defaults'=>['limit'=>10,'chart'=>'table','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('zero_result_searches',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
