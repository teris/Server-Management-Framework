<?php
declare(strict_types=1);

/**
 * N13 performance budgets (unit-level smoke, no provider network).
 * Budgets are conservative for CI runners; tighten later with shards.
 */

require dirname(__DIR__) . '/bootstrap.php';

use Smf\WebUi\Core\{DatabaseManager, ReadCache, WebUiHealth, WebUiVersion};

function budgetCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "performance_budget_smoke failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
budgetCheck(version_compare(WebUiVersion::VERSION, '5.1.4', '>='), 'webui >= 5.1.4 for budgets');

$temp = sys_get_temp_dir() . '/smf-budget-' . bin2hex(random_bytes(4));
mkdir($temp, 0700, true);
ReadCache::configure($temp, 'budget-revision');

// Warm cache then require hit_ratio >= 0.5 after equal hit/miss traffic.
for ($i = 0; $i < 8; $i++) {
    ReadCache::remember('budget:key:' . ($i % 4), static fn (): array => ['i' => $i]);
}
for ($i = 0; $i < 8; $i++) {
    ReadCache::remember('budget:key:' . ($i % 4), static fn (): array => ['i' => -1]);
}
$status = ReadCache::status();
$ratio = $status['hit_ratio'] ?? null;
budgetCheck(is_float($ratio) || is_int($ratio), 'hit_ratio present');
budgetCheck((float) $ratio >= 0.5, 'cache hit_ratio budget >= 0.5 (got ' . $ratio . ')');

$database = new DatabaseManager('sqlite::memory:');
$database->migrate($project);

$started = hrtime(true);
$health = WebUiHealth::local($database, $project);
$elapsedMs = (hrtime(true) - $started) / 1e6;
budgetCheck(($health['success'] ?? false) === true, 'health ok');
// Local health (SQLite memory) must stay under 250ms on CI.
budgetCheck($elapsedMs < 250.0, 'health TTFB budget < 250ms (got ' . round($elapsedMs, 2) . 'ms)');

$router = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
$inv = strpos($router, "if (\$routeId === 'inventory')");
$close = strpos($router, 'session_write_close();', $inv ?: 0);
$snap = strpos($router, '$overview->snapshot', $inv ?: 0);
budgetCheck($inv !== false && $close !== false && $snap !== false && $close < $snap, 'inventory parallelism: session unlock before snapshot');

$dashboardJs = (string) file_get_contents($project . '/webui/public/ui/dashboard.js');
budgetCheck(
    str_contains($dashboardJs, 'Promise.all')
    && str_contains($dashboardJs, 'inventoryTimeoutMs'),
    'dashboard inventory uses Promise.all + timeout'
);
budgetCheck(
    str_contains($dashboardJs, 'metricsLoading')
    && str_contains($dashboardJs, 'chart-spinner')
    && str_contains($dashboardJs, 'metricsPromise'),
    'dashboard shows spinner while metrics load in parallel'
);
budgetCheck(
    str_contains($dashboardJs, 'problems_only')
    && str_contains($dashboardJs, 'dashboard_cache_hit')
    && str_contains($dashboardJs, 'data-provider-cache'),
    'dashboard persists problems_only and shows cache badges'
);

$fc = (string) file_get_contents($project . '/webui/src/Core/FrontController.php');
budgetCheck(
    str_contains($fc, "ReadCache::lastAccess()")
    && str_contains($fc, "'cache'")
    && str_contains($fc, 'cache_status'),
    'inventory JSON exposes cache hit metadata'
);
budgetCheck(
    str_contains((string) file_get_contents($project . '/webui/src/Core/ReadCache.php'), 'function lastAccess'),
    'ReadCache lastAccess helper'
);

// Second warm pass: lastAccess must report a hit after remember().
ReadCache::remember('budget:meta', static fn (): array => ['ok' => true]);
ReadCache::remember('budget:meta', static fn (): array => ['ok' => false]);
$access = ReadCache::lastAccess();
budgetCheck(is_array($access) && ($access['hit'] ?? false) === true, 'lastAccess hit after warm remember');

foreach (glob($temp . '/read-cache/*/*') ?: [] as $file) {
    @unlink($file);
}
foreach (glob($temp . '/read-cache/*') ?: [] as $dir) {
    @rmdir($dir);
}
@rmdir($temp . '/read-cache');
@rmdir($temp);

echo "performance_budget_smoke: ok (hit_ratio=" . $ratio . ", health_ms=" . round($elapsedMs, 2) . ")\n";
