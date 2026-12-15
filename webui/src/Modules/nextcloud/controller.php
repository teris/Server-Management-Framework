<?php
declare(strict_types=1);

use Smf\WebUi\Core\{HostingCloudWorkspace, NextcloudWorkspace};

return static function (array $route, ...$arguments): void {
    $view = $_GET['view'] ?? '';
    if (in_array($view, ['wizard', 'api'], true)) {
        HostingCloudWorkspace::show($route, ...$arguments);
        return;
    }
    NextcloudWorkspace::show($route, ...$arguments);
};
