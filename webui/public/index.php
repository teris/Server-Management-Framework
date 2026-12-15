<?php
declare(strict_types=1);

// Security headers (CSP nonce, XFO, nosniff, Referrer-Policy) are emitted by FrontController.
require dirname(__DIR__) . '/bootstrap.php';
\Smf\WebUi\Core\FrontController::run(dirname(__DIR__, 2));
