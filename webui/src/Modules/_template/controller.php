<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Auth, DatabaseManager, View};
use Smf\Sdk\Registry\ProviderRegistry;

return static function (
    array $route,
    Auth $auth,
    array $catalog,
    bool $submitted,
    array $providerRoutes,
    ?ProviderRegistry $registry = null,
    mixed $inventory = null,
    ?DatabaseManager $database = null
): void {
    $error = null;
    require $route['directory'] . '/view.php';
};
