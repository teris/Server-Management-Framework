<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

final class AnalyticsException extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $httpStatus = 400, public readonly array $details = [])
    {
        parent::__construct('analytics_error_' . $reason);
    }
}
