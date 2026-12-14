<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
\Smf\WebUi\Core\FrontController::run(dirname(__DIR__, 2));
