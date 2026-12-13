<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics\Widgets;

use Smf\WebUi\Modules\OpenSearch\Analytics\{WidgetInterface,OpenSearchAnalyticsService};

final class CatalogDistribution implements WidgetInterface
{
    public function definition(): array
    {
        return ['id'=>'catalog_distribution','dataset'=>'products','width'=>6,'title_key'=>'analytics_widget_catalog_distribution','defaults'=>['limit'=>10,'group_by'=>'category','chart'=>'doughnut','index_filter'=>'']];
    }
    public function run(OpenSearchAnalyticsService $service,array $source,array $filters,array $parameters,bool $detail=false,?array $cursor=null,string $search=''): array
    {
        return $service->run('catalog_distribution',$source,$filters,$parameters,$detail,$cursor,$search);
    }
}
