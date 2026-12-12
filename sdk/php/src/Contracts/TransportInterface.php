<?php
declare(strict_types=1);

namespace Smf\Sdk\Contracts;

interface TransportInterface
{
    public function send(string $method, string $url, ?string $body, array $headers): ResponseInterface;
}
