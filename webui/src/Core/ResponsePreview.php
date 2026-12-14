<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class ResponsePreview
{
    public const LIMIT = 16384;
    public const EMBED_LIMIT = 524288;

    /** @return array{preview:string,full:?string,truncated:bool,bytes:int} */
    public static function prepare(array $result): array
    {
        $json = json_encode(
            $result,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
        if (!is_string($json)) {
            $json = '{}';
        }
        $bytes = strlen($json);
        $truncated = $bytes > self::LIMIT;
        return [
            'preview' => $truncated ? substr($json, 0, self::LIMIT) . "\n…" : $json,
            'full' => $bytes <= self::EMBED_LIMIT ? $json : null,
            'truncated' => $truncated,
            'bytes' => $bytes,
        ];
    }
}
