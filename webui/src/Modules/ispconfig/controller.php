<?php
declare(strict_types=1);

use Smf\WebUi\Core\{HostingCloudWorkspace, IspconfigWorkspace};

return static function (array $route, ...$arguments): void {
    if(($_GET['view']??'')==='dns-setup'){\Smf\WebUi\Core\IspconfigDnsWizard::show($route,...$arguments);return;}
    if(($_GET['view']??'')==='manage'){\Smf\WebUi\Core\IspconfigCrud::show($route,...$arguments);return;}
    if (in_array($_GET['view'] ?? '', ['wizard', 'api'], true)) {
        HostingCloudWorkspace::show($route, ...$arguments);
        return;
    }
    IspconfigWorkspace::show($route, ...$arguments);
};
