<?php
declare(strict_types=1);

namespace Smf\Sdk\Http;

use Smf\Sdk\Contracts\ResponseInterface;

final readonly class Response implements ResponseInterface
{
    public function __construct(
        public bool $success,
        public int $status_code,
        public mixed $data = null,
        public ?string $error = null,
        public string $raw = '',
    ) {}

    public static function http(int $status, string $raw): self
    {
        $data = null;
        if ($raw !== '') {
            try {
                $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = $raw;
            }
        }
        $success = $status >= 200 && $status < 300;
        return new self($success, $status, $data, $success ? null : "HTTP $status", $raw);
    }

    public static function failure(string $error): self
    {
        return new self(false, 0, error: $error);
    }

    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
