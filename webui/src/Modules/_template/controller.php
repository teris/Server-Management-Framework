<?php
declare(strict_types=1);

use Smf\WebUi\Core\{ActionPolicy, Auth, DatabaseManager, View};
use Smf\Sdk\Registry\ProviderRegistry;

/**
 * Module entry. For mutations:
 * - form: Csrf::field() + confirm checkbox
 * - server: ActionPolicy::write($auth) (CSRF + confirm + permission + read-only)
 */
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
    $notice = null;
    if ($submitted && View::text('action') === 'example') {
        try {
            ActionPolicy::write($auth);
            // Persist here, then set $notice to a lang key.
            $notice = null;
        } catch (Throwable $exception) {
            $error = View::error($exception);
        }
    }
    require $route['directory'] . '/view.php';
};
