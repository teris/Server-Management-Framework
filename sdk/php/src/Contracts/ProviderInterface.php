<?php
declare(strict_types=1);

namespace Smf\Sdk\Contracts;

interface ProviderInterface
{
    public function request(string $method, string $endpoint, mixed $payload = null, array $query = [], array $headers = []): ResponseInterface;

    public function rpc(string $operation, array $parameters = []): ResponseInterface;
}
