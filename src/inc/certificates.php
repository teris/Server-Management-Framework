<?php
if (!defined('FRAMEWORK_LOADED')) {
    http_response_code(404);
    exit;
}
ResourceAccess::requireLegacyModule('certificates');
echo $pluginManager->getModule('certificates')->getContent();
