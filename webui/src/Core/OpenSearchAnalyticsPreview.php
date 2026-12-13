<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

use RuntimeException;

/** Authenticated presentation of the analytics design; does not query provider data. */
final class OpenSearchAnalyticsPreview
{
    private const DOCUMENTS = [
        'source' => 'analytics-source.example.json',
        'schema' => 'analytics-source.schema.json',
        'database' => 'analytics-database.proposed.json',
        'layout' => 'analytics-dashboard.example.json',
    ];

    public static function show(array $route, Auth $auth, array $catalog, bool $submitted): void
    {
        $view = $_GET['view'] ?? '';
        if ($view === 'api') {
            ProviderController::show($route, $auth, $catalog, $submitted);
            return;
        }
        if ($submitted) {
            http_response_code(405);
            throw new RuntimeException('method_unavailable');
        }
        if (!is_string($view) || !in_array($view, ['design', 'analytics-document'], true)) {
            http_response_code(404);
            throw new RuntimeException('not_found');
        }
        $directory = dirname(__DIR__, 3) . '/docs/design/';
        if ($view === 'analytics-document') {
            $document = $_GET['document'] ?? '';
            if (!is_string($document) || !isset(self::DOCUMENTS[$document])) {
                http_response_code(404);
                throw new RuntimeException('not_found');
            }
            $contents = file_get_contents($directory . self::DOCUMENTS[$document]);
            if ($contents === false) throw new RuntimeException('request_failed');
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . self::DOCUMENTS[$document] . '"');
            echo $contents;
            exit;
        }
        $source = json_decode(file_get_contents($directory . self::DOCUMENTS['source']), true, flags: JSON_THROW_ON_ERROR);
        $model = json_decode(file_get_contents($directory . self::DOCUMENTS['database']), true, flags: JSON_THROW_ON_ERROR);
        $layout = json_decode(file_get_contents($directory . self::DOCUMENTS['layout']), true, flags: JSON_THROW_ON_ERROR);
        $widgets = [
            'search_kpis' => ['SearchKpis.php','searches'],
            'top_search_terms' => ['TopSearchTerms.php','searches'],
            'zero_result_searches' => ['ZeroResultSearches.php','searches'],
            'order_kpis' => ['OrderKpis.php','orders'],
            'revenue_trend' => ['RevenueTrend.php','orders'],
            'top_products' => ['TopProducts.php','orders'],
            'price_history' => ['PriceHistory.php','prices'],
            'recent_price_changes' => ['RecentPriceChanges.php','prices'],
            'stock_demand_alerts' => ['StockDemandAlerts.php','products'],
            'catalog_distribution' => ['CatalogDistribution.php','products'],
        ];
        $documents = self::DOCUMENTS;
        require $route['directory'] . '/analytics-preview.php';
    }
}
